<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;
use App\Core\DiscordNotifier;

class StaffController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  public function index() {
    $this->auth->requireLogin();
    $this->rbac->require('staff.view');

    $stmt = $this->db->prepare("
      SELECT u.id,u.nick,u.discord,u.role_id,r.name role_name,r.code role_code,u.points,u.warnings_current
      FROM users u JOIN roles r ON r.id=u.role_id
      WHERE u.status='active' AND r.code <> 'ROOT' AND u.deleted_at IS NULL
      ORDER BY r.priority ASC, r.name ASC, u.nick ASC
    ");
    $stmt->execute();
    $users = $stmt->fetchAll();

    // для формы добавления (роль назначается автоматически), поэтому роли не нужны
    return View::render('staff_list', [
      'users'=>$users,'roles'=>[],
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function reserve() {
    $this->auth->requireLogin();
    $this->rbac->require('reserve.view');

    $stmt = $this->db->prepare("
      SELECT u.id,u.nick,u.discord,u.role_id,r.name role_name,r.code role_code,u.points,u.warnings_current,u.status
      FROM users u JOIN roles r ON r.id=u.role_id
      WHERE u.status='reserve' AND r.code <> 'ROOT' AND u.deleted_at IS NULL
      ORDER BY r.priority ASC, r.name ASC, u.nick ASC
    ");
    $stmt->execute();
    $users = $stmt->fetchAll();

    return View::render('staff_reserve', [
      'users'=>$users,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function resetLink() {
    $this->auth->requireLogin();
    $this->rbac->require('staff.reset_password');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/staff');
    $this->csrf->check();

    $actor = $this->auth->user();
    $userId = (int)($_POST['user_id'] ?? 0);
    if (!$userId) Helpers::redirect('/staff');

    // нельзя сбрасывать себе
    if ($actor && (int)$actor['id'] === $userId) { http_response_code(403); die('403 Forbidden'); }

    $this->rbac->requireAffectUser($userId);

    try {
      $stmt = $this->db->prepare("SELECT nick FROM users WHERE id=? LIMIT 1");
      $stmt->execute([$userId]);
      $nick = (string)($stmt->fetchColumn() ?? '');
      if ($nick === '') { $_SESSION['flash']='Пользователь не найден.'; Helpers::redirect('/staff'); }

      $token = bin2hex(random_bytes(16));
      $expiresAt = date('Y-m-d H:i:s', time() + 24 * 60 * 60);

      $stmt = $this->db->prepare("UPDATE users SET reset_token=?, reset_expires_at=?, updated_at=? WHERE id=?");
      $stmt->execute([$token, $expiresAt, Helpers::now(), $userId]);

      $_SESSION['flash'] = 'Ссылка сброса сгенерирована (действует 24 часа).';
      Helpers::redirect('/staff/profile?nick=' . urlencode($nick));
    } catch (\Throwable $e) {
      $_SESSION['flash'] = 'Ошибка генерации ссылки сброса.';
      $stmt = $this->db->prepare("SELECT nick FROM users WHERE id=?");
      $stmt->execute([$userId]);
      Helpers::redirect('/staff/profile?nick=' . urlencode((string)($stmt->fetchColumn() ?: '')));
    }
  }

  public function add() {
    $this->auth->requireLogin();
    $this->rbac->require('staff.add');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/staff');
    $this->csrf->check();

    $nick = Helpers::nick($_POST['nick'] ?? '');
    $discord = trim($_POST['discord'] ?? '');
    if (!$nick) {
      $_SESSION['flash'] = 'Некорректные данные.';
      Helpers::redirect('/staff');
    }

    // Роль по умолчанию — самая низкая по приоритету, НО только из тех, которые текущий пользователь имеет право выдавать.
    $roleId = 0;
    $roles = $this->db->query("SELECT id FROM roles WHERE code <> 'ROOT' ORDER BY priority DESC, name ASC")->fetchAll();
    foreach ($roles as $r) {
      $rid = (int)$r['id'];
      if ($this->rbac->canGrantRole($rid)) { $roleId = $rid; break; }
    }
    if (!$roleId) {
      $_SESSION['flash'] = 'Нет доступных ролей для выдачи (проверь гранты ролей).';
      Helpers::redirect('/staff');
    }

    // Если такой ник уже есть — восстановим из резерва/удалённых
    $stmt = $this->db->prepare("SELECT id,status,deleted_at FROM users WHERE nick=? LIMIT 1");
    $stmt->execute([$nick]);
    $existing = $stmt->fetch(\PDO::FETCH_ASSOC);

    if ($existing) {
      $userId = (int)$existing['id'];
      $this->rbac->requireAffectUser($userId);

      if (($existing['status'] ?? '') === 'reserve' || !empty($existing['deleted_at'])) {
        $stmt = $this->db->prepare("
          UPDATE users
          SET status='active', deleted_at=NULL, role_id=?, discord=?, updated_at=?
          WHERE id=?
        ");
        $stmt->execute([$roleId, ($discord===''?null:$discord), Helpers::now(), $userId]);

        $_SESSION['flash'] = 'Сотрудник найден в резерве/удалённых и восстановлен в состав.';
        Helpers::redirect('/staff/profile?nick=' . urlencode($nick));
      }

      $_SESSION['flash'] = 'Такой ник уже есть.';
      Helpers::redirect('/staff');
    }

    $token = bin2hex(random_bytes(16));
    $stmt = $this->db->prepare("
      INSERT INTO users(nick,role_id,status,register_token,discord,created_at)
      VALUES(?, ?, 'active', ?, ?, ?)
    ");
    $stmt->execute([$nick, $roleId, $token, ($discord===''?null:$discord), Helpers::now()]);

    // Discord
    try {
      $actor = $this->auth->user();
      $rstmt = $this->db->prepare("SELECT name FROM roles WHERE id=?");
      $rstmt->execute([$roleId]);
      $roleName = (string)($rstmt->fetchColumn() ?? $roleId);
      $msg = "➕ Сотрудник добавлен: {$nick} (роль: {$roleName}). Кто: {$actor['nick']}";
      DiscordNotifier::notify($this->db, 'staff.add', $msg);
    } catch (\Throwable $e) {
      // ignore
    }

    $_SESSION['flash'] = 'Сотрудник добавлен. Ссылка регистрации в его профиле.';
    Helpers::redirect('/staff/profile?nick=' . urlencode($nick));
  }

  public function move() {
    $this->auth->requireLogin();
    $this->rbac->require('staff.move_reserve');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/staff');
    $this->csrf->check();

    $userId = (int)($_POST['user_id'] ?? 0);
    $to = $_POST['to'] ?? 'active';
    $reason = trim($_POST['reason'] ?? '');
    if (!$userId || !in_array($to, ['active','reserve'], true) || $reason==='') {
      $_SESSION['flash'] = 'Некорректные данные.';
      Helpers::redirect('/staff');
    }

    $this->rbac->requireAffectUser($userId);

    $actor = $this->auth->user();

    $this->db->beginTransaction();
    try {
      if ($to === 'reserve') {
        $stmt = $this->db->prepare("SELECT warnings_current FROM users WHERE id=? FOR UPDATE");
        $stmt->execute([$userId]);
        $curWarn = (int)$stmt->fetchColumn();

        // переводим в резерв + сбрасываем выговоры
        $stmt = $this->db->prepare("UPDATE users SET status='reserve', warnings_current=0, updated_at=? WHERE id=?");
        $stmt->execute([Helpers::now(), $userId]);

        // аннулируем сессии и пароль (чтобы не мог зайти)
        $stmt = $this->db->prepare("UPDATE users SET password_hash=NULL, session_version=session_version+1 WHERE id=?");
        $stmt->execute([$userId]);

        // логируем снятие выговоров
        if ($curWarn > 0) {
          $ins = $this->db->prepare("INSERT INTO warnings(user_id, actor_id, action, reason, created_at) VALUES(?,?,?,?,?)");
          for ($i=0; $i<$curWarn; $i++) {
            $ins->execute([$userId, $actor['id'], 'remove', "Снято при переводе в резерв: {$reason}", Helpers::now()]);
          }
        }
      } else {
        $stmt = $this->db->prepare("UPDATE users SET status='active', updated_at=? WHERE id=?");
        $stmt->execute([Helpers::now(), $userId]);
      }

      $this->db->commit();
      $_SESSION['flash'] = 'Статус обновлён.';

      // Discord
      try {
        $stmt = $this->db->prepare("SELECT nick FROM users WHERE id=?");
        $stmt->execute([$userId]);
        $tn = (string)($stmt->fetchColumn() ?? ('#'.$userId));
        $actorNick = (string)($actor['nick'] ?? '');
        if ($to === 'reserve') {
          $msg = "📦 Перевод в резерв: {$tn}. Кто: {$actorNick}. Причина: {$reason}";
          DiscordNotifier::notify($this->db, 'staff.reserve', $msg);
        } else {
          $msg = "📤 Возврат из резерва: {$tn}. Кто: {$actorNick}. Причина: {$reason}";
          DiscordNotifier::notify($this->db, 'staff.unreserve', $msg);
        }
      } catch (\Throwable $e) {
        // ignore
      }
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Ошибка изменения статуса.';
    }

    $nick = $this->db->prepare("SELECT nick FROM users WHERE id=?");
    $nick->execute([$userId]);
    $n = $nick->fetchColumn();
    Helpers::redirect('/staff/profile?nick=' . urlencode($n ?: ''));
  }

  public function delete() {
    $this->auth->requireLogin();
    $this->rbac->require('staff.delete');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/staff/reserve');
    $this->csrf->check();

    $userId = (int)($_POST['user_id'] ?? 0);
    if (!$userId) Helpers::redirect('/staff/reserve');

    $this->rbac->requireAffectUser($userId);

    $stmt = $this->db->prepare("SELECT status FROM users WHERE id=?");
    $stmt->execute([$userId]);
    $status = (string)$stmt->fetchColumn();
    if ($status !== 'reserve') {
      $_SESSION['flash'] = 'Удалять можно только сотрудников в резерве.';
      Helpers::redirect('/staff/reserve');
    }

    // Хард-удаление по твоему требованию:
    // удаляем связанные записи, потом пользователя
    $this->db->beginTransaction();
    try {
      $stmt = $this->db->prepare("DELETE FROM warnings WHERE user_id=? OR actor_id=?");
      $stmt->execute([$userId, $userId]);

      $stmt = $this->db->prepare("DELETE FROM economy_ledger WHERE target_user_id=? OR actor_user_id=?");
      $stmt->execute([$userId, $userId]);

      // если есть role_logs
      $this->db->exec("DELETE FROM role_logs WHERE user_id={$userId} OR actor_id={$userId}");

      $stmt = $this->db->prepare("DELETE FROM users WHERE id=?");
      $stmt->execute([$userId]);

      $this->db->commit();
      $_SESSION['flash'] = 'Сотрудник удалён полностью.';

      // Discord
      try {
        $actor = $this->auth->user();
        $msg = "🗑️ Сотрудник удалён из системы: ID {$userId}. Кто: {$actor['nick']}";
        DiscordNotifier::notify($this->db, 'staff.delete', $msg);
      } catch (\Throwable $e) {
        // ignore
      }
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Ошибка удаления.';
    }

    Helpers::redirect('/staff/reserve');
  }

  public function profile() {
    $this->auth->requireLogin();
    $this->rbac->require('staff.view');

    $nick = Helpers::nick($_GET['nick'] ?? '');
    if (!$nick) Helpers::redirect('/staff');

    $stmt = $this->db->prepare("
      SELECT u.id,u.nick,u.discord,u.role_id,u.status,u.register_token,u.points,u.warnings_current,u.online_minutes,r.name role_name,r.code role_code
      FROM users u JOIN roles r ON r.id=u.role_id
      WHERE u.nick=? LIMIT 1
    ");
    $stmt->execute([$nick]);
    $u = $stmt->fetch();
    if (!$u) Helpers::redirect('/staff');

    // роли для выдачи/просмотра (для формы в профиле)
    $roles = $this->db->query("SELECT id,code,name,priority FROM roles WHERE code<>'ROOT' ORDER BY priority DESC, name")->fetchAll();

    $registerLink = null;
    if (!empty($u['register_token']) && $this->rbac->can('staff.add')) {
      $baseUrl = rtrim($this->config['public_url'] ?? '', '/');
      $registerLink = ($baseUrl ? $baseUrl : '') . "/register?token=" . urlencode($u['register_token']);
    }

    $resetLink = null;
    if ($this->rbac->can('staff.reset_password')) {
      $stmt = $this->db->prepare("SELECT reset_token, reset_expires_at FROM users WHERE id=?");
      $stmt->execute([$u['id']]);
      $rt = $stmt->fetch(\PDO::FETCH_ASSOC);
      if (!empty($rt['reset_token'])) {
        $baseUrl = rtrim($this->config['public_url'] ?? '', '/');
        $resetLink = ($baseUrl ? $baseUrl : '') . "/reset?token=" . urlencode($rt['reset_token']);
      }
    }

    // warning logs
    $warnLogs = [];
    if ($this->rbac->can('warnings.logs')) {
      $stmt = $this->db->prepare("
        SELECT w.created_at, w.action, w.reason, a.nick actor_nick
        FROM warnings w
        JOIN users a ON a.id = w.actor_id
        WHERE w.user_id=?
        ORDER BY w.id DESC
        LIMIT 200
      ");
      $stmt->execute([$u['id']]);
      $warnLogs = $stmt->fetchAll();
    }

    // economy logs (self or allowed)
    $economyLogs = [];
    $viewer = $this->auth->user();
    $canSeeEconomy = ($viewer && (int)$viewer['id'] === (int)$u['id']) || $this->rbac->can('economy.logs') || $this->rbac->can('points.manage');
    if ($canSeeEconomy) {
      $stmt = $this->db->prepare("
        SELECT l.created_at, l.delta, l.reason, a.nick actor_nick
        FROM economy_ledger l
        JOIN users a ON a.id = l.actor_user_id
        WHERE l.target_user_id=?
        ORDER BY l.id DESC
        LIMIT 250
      ");
      $stmt->execute([$u['id']]);
      $economyLogs = $stmt->fetchAll();
    }

    // role logs
    $roleLogs = [];
    if ($this->rbac->can('roles.logs')) {
      $stmt = $this->db->prepare(
        "SELECT l.created_at, l.reason, a.nick actor_nick,
                ro.name old_role_name, rn.name new_role_name
         FROM role_logs l
         JOIN users a ON a.id=l.actor_id
         JOIN roles ro ON ro.id=l.old_role_id
         JOIN roles rn ON rn.id=l.new_role_id
         WHERE l.user_id=?
         ORDER BY l.id DESC
         LIMIT 200"
      );
      $stmt->execute([$u['id']]);
      $roleLogs = $stmt->fetchAll();
    }

    return View::render('staff_profile', [
      'u'=>$u,'roles'=>$roles,'warnLogs'=>$warnLogs,'economyLogs'=>$economyLogs,
      'roleLogs'=>$roleLogs,
      'registerLink'=>$registerLink,'resetLink'=>$resetLink,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function online() {
    $this->auth->requireLogin();
    $this->rbac->require('points.manage');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/staff');
    $this->csrf->check();

    $actor = $this->auth->user();
    $userId = (int)($_POST['user_id'] ?? 0);
    if (!$userId) Helpers::redirect('/staff');

    // нельзя начислять самому себе
    if ($actor && (int)$actor['id'] === $userId) { http_response_code(403); die('403 Forbidden'); }

    $this->rbac->requireAffectUser($userId);

    $days = (int)($_POST['online_days'] ?? 0);
    $hours = (int)($_POST['online_hours'] ?? 0);
    $mins = (int)($_POST['online_mins'] ?? 0);
    if ($days < 0 || $hours < 0 || $mins < 0 || $hours > 23 || $mins > 59) {
      $_SESSION['flash'] = 'Некорректные значения онлайна.';
      $stmt = $this->db->prepare("SELECT nick FROM users WHERE id=?");
      $stmt->execute([$userId]);
      Helpers::redirect('/staff/profile?nick=' . urlencode($stmt->fetchColumn() ?: ''));
    }

    $newTotalMinutes = $days * 24 * 60 + $hours * 60 + $mins;
    $skipPay = (int)($_POST['skip_pay'] ?? 0) === 1;

    $this->db->beginTransaction();
    try {
      // lock user row
      $stmt = $this->db->prepare("SELECT nick, role_id, online_minutes FROM users WHERE id=? FOR UPDATE");
      $stmt->execute([$userId]);
      $u = $stmt->fetch(\PDO::FETCH_ASSOC);
      if (!$u) {
        $this->db->rollBack();
        $_SESSION['flash'] = 'Пользователь не найден.';
        Helpers::redirect('/staff');
      }

      $oldTotalMinutes = (int)($u['online_minutes'] ?? 0);
      $roleId = (int)($u['role_id'] ?? 0);

      // Если "откатили" онлайн назад — просто перезапишем, без начислений
      if ($newTotalMinutes <= $oldTotalMinutes) {
        $stmt = $this->db->prepare("UPDATE users SET online_minutes=?, updated_at=? WHERE id=?");
        $stmt->execute([$newTotalMinutes, Helpers::now(), $userId]);
        $this->db->commit();
        $_SESSION['flash'] = 'Онлайн обновлён (без начислений).';
        Helpers::redirect('/staff/profile?nick=' . urlencode($u['nick']));
      }

      $deltaMinutes = $newTotalMinutes - $oldTotalMinutes;

      // округление минут до часов: <30 => 0, >=30 => +1
      $deltaHours = intdiv($deltaMinutes + 30, 60);

      // если округление дало 0 часов — просто обновим онлайн
      if ($deltaHours <= 0) {
        $stmt = $this->db->prepare("UPDATE users SET online_minutes=?, updated_at=? WHERE id=?");
        $stmt->execute([$newTotalMinutes, Helpers::now(), $userId]);
        $this->db->commit();
        $_SESSION['flash'] = 'Онлайн обновлён (0 часов к оплате после округления).';
        Helpers::redirect('/staff/profile?nick=' . urlencode($u['nick']));
      }

      // Если явно попросили обновить онлайн без выплаты — не начисляем, только перезаписываем.
      if ($skipPay) {
        $stmt = $this->db->prepare("UPDATE users SET online_minutes=?, updated_at=? WHERE id=?");
        $stmt->execute([$newTotalMinutes, Helpers::now(), $userId]);
        $this->db->commit();
        $_SESSION['flash'] = 'Онлайн обновлён (без начислений по галочке).';
        Helpers::redirect('/staff/profile?nick=' . urlencode($u['nick']));
      }

      // берём настройки оплаты роли
      // hourly_rate: ставка, когда норму отыграли (оплата часов сверх нормы)
      // hourly_rate_under_norm: ставка, если норму не отыграли
      try {
        $stmt = $this->db->prepare("SELECT hourly_rate, hourly_rate_under_norm, norm_hours, norm_bonus FROM roles WHERE id=?");
        $stmt->execute([$roleId]);
        $role = $stmt->fetch(\PDO::FETCH_ASSOC);
      } catch (\Throwable $e) {
        $stmt = $this->db->prepare("SELECT hourly_rate, norm_hours, norm_bonus FROM roles WHERE id=?");
        $stmt->execute([$roleId]);
        $role = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (is_array($role)) $role['hourly_rate_under_norm'] = $role['hourly_rate'] ?? 0;
      }
      $rate = (int)($role['hourly_rate'] ?? 0);
      $rateUnder = (int)($role['hourly_rate_under_norm'] ?? $rate);
      $normHours = (int)($role['norm_hours'] ?? 0);
      $normBonus = (int)($role['norm_bonus'] ?? 0);

      if ($rate < 0 || $rateUnder < 0 || $normHours < 0 || $normBonus < 0) {
        $rate = 0; $rateUnder = 0; $normHours = 0; $normBonus = 0;
      }

      $pay = 0;
      if ($normHours > 0 && $deltaHours >= $normHours) {
        $pay = $normBonus + max(0, $deltaHours - $normHours) * $rate;
      } else {
        $pay = $deltaHours * $rateUnder;
      }

      // обновляем онлайн всегда
      $stmt = $this->db->prepare("UPDATE users SET online_minutes=?, points=points+?, updated_at=? WHERE id=?");
      $stmt->execute([$newTotalMinutes, $pay, Helpers::now(), $userId]);

      // пишем в экономику
      $reason = "Оплата онлайна: +{$deltaHours}ч";
      if ($normHours > 0) {
        $reason .= " (норма {$normHours}ч, премия {$normBonus}, ставка при норме {$rate}, ставка без нормы {$rateUnder})";
      } else {
        $reason .= " (ставка {$rateUnder})";
      }

      $stmt = $this->db->prepare("INSERT INTO economy_ledger(target_user_id, actor_user_id, delta, reason, ref_type, created_at)
                                  VALUES(?,?,?,?, 'online', ?)");
      $stmt->execute([$userId, (int)($actor['id'] ?? 0), $pay, $reason, Helpers::now()]);

      $this->db->commit();
      $_SESSION['flash'] = "Начислено: {$pay} баллов (оплачено {$deltaHours} ч).";
      Helpers::redirect('/staff/profile?nick=' . urlencode($u['nick']));
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Ошибка фиксации онлайна.';
      $stmt = $this->db->prepare("SELECT nick FROM users WHERE id=?");
      $stmt->execute([$userId]);
      Helpers::redirect('/staff/profile?nick=' . urlencode($stmt->fetchColumn() ?: ''));
    }
  }

  public function updateDiscord() {
    $this->auth->requireLogin();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/staff');
    $this->csrf->check();

    $viewer = $this->auth->user();
    $discord = trim($_POST['discord'] ?? '');
    // простая валидация: разрешаем пусто (отвязать) или 2..64 символа
    if ($discord !== '' && (mb_strlen($discord) < 2 || mb_strlen($discord) > 64)) {
      $_SESSION['flash'] = 'Discord-ник слишком короткий/длинный.';
      Helpers::redirect('/staff/profile?nick=' . urlencode($viewer['nick']));
    }

    $stmt = $this->db->prepare("UPDATE users SET discord=?, updated_at=? WHERE id=?");
    $stmt->execute([$discord === '' ? null : $discord, Helpers::now(), $viewer['id']]);

    $_SESSION['flash'] = $discord === '' ? 'Discord отвязан.' : 'Discord привязан/обновлён.';
    Helpers::redirect('/staff/profile?nick=' . urlencode($viewer['nick']));
  }
}

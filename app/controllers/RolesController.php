<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;
use App\Core\DiscordNotifier;

class RolesController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  public function index() {
    $this->auth->requireLogin();
    $this->rbac->require('roles.manage');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      $code = strtoupper(preg_replace('/[^A-Za-z0-9_]/','', $_POST['code'] ?? ''));
      $name = trim($_POST['name'] ?? '');
      $hourlyRate = (int)($_POST['hourly_rate'] ?? 0);
      if ($code && $name) {
        if ($hourlyRate < 0) { $_SESSION['flash']='Некорректная ставка.'; Helpers::redirect('/roles'); }
        try {
          // hourly_rate_under_norm появился позже (SQL-патч). Если колонки ещё нет — вставка по старой схеме.
          try {
            $stmt = $this->db->prepare("INSERT INTO roles(code,name,priority,hourly_rate,hourly_rate_under_norm,norm_hours,norm_bonus) VALUES(?,?,?,?,?,0,0)");
            $prio = (int)$this->db->query("SELECT COALESCE(MAX(priority),0)+1 FROM roles")->fetchColumn();
            $stmt->execute([$code, $name, $prio, $hourlyRate, $hourlyRate]);
          } catch (\Throwable $e) {
            $stmt = $this->db->prepare("INSERT INTO roles(code,name,priority,hourly_rate,norm_hours,norm_bonus) VALUES(?,?,?,?,0,0)");
            $prio = (int)$this->db->query("SELECT COALESCE(MAX(priority),0)+1 FROM roles")->fetchColumn();
            $stmt->execute([$code, $name, $prio, $hourlyRate]);
          }
          $_SESSION['flash'] = 'Роль создана.';
        } catch (\PDOException $e) {
          $_SESSION['flash'] = 'Ошибка: возможно, код уже занят.';
        }
      } else {
        $_SESSION['flash'] = 'Некорректные данные.';
      }
      Helpers::redirect('/roles');
    }

    $roles = $this->db->query("SELECT id,code,name,priority,hourly_rate,norm_hours,norm_bonus FROM roles ORDER BY priority DESC, name")->fetchAll();
    return View::render('roles_index', [
      'roles'=>$roles,'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  // Глобальные логи ролей (последние изменения)
  public function logs() {
    $this->auth->requireLogin();
    $this->rbac->require('roles.logs');

    $qNick = trim((string)($_GET['nick'] ?? ''));
    $limit = (int)($_GET['limit'] ?? 200);
    if ($limit < 50) $limit = 50;
    if ($limit > 500) $limit = 500;

    $params = [];
    $where = '';
    if ($qNick !== '') {
      $where = 'WHERE u.nick LIKE ? OR a.nick LIKE ?';
      $params[] = '%' . $qNick . '%';
      $params[] = '%' . $qNick . '%';
    }

    $sql = "
      SELECT l.created_at,
             u.nick user_nick,
             a.nick actor_nick,
             ro.name old_role_name,
             rn.name new_role_name,
             l.reason
      FROM role_logs l
      JOIN users u ON u.id = l.user_id
      JOIN users a ON a.id = l.actor_id
      JOIN roles ro ON ro.id = l.old_role_id
      JOIN roles rn ON rn.id = l.new_role_id
      {$where}
      ORDER BY l.id DESC
      LIMIT {$limit}
    ";

    $stmt = $this->db->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll();

    return View::render('roles_logs', [
      'logs' => $logs,
      'nick' => $qNick,
      'limit' => $limit,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  // Выдача роли пользователю (из профиля)
  public function edit() {
    $this->auth->requireLogin();
    $this->rbac->require('role.grant');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/roles');
    $this->csrf->check();

    $userId = (int)($_POST['user_id'] ?? 0);
    $roleId = (int)($_POST['role_id'] ?? 0);
    if (!$userId || !$roleId) Helpers::redirect('/staff');

    $this->rbac->requireAffectUser($userId);

    if (!$this->rbac->canGrantRole($roleId)) {
      http_response_code(403);
      return "Нельзя выдавать эту роль";
    }

    $reason = trim($_POST['reason'] ?? '');

    $actor = $this->auth->user();

    // обновляем роль + логируем
    $oldRoleId = 0;
    $didChange = false;

    $this->db->beginTransaction();
    try {
      $stmt = $this->db->prepare("SELECT role_id FROM users WHERE id=? FOR UPDATE");
      $stmt->execute([$userId]);
      $oldRoleId = (int)$stmt->fetchColumn();

      $stmt = $this->db->prepare("UPDATE users SET role_id=?, updated_at=? WHERE id=?");
      $stmt->execute([$roleId, Helpers::now(), $userId]);

      // пишем в role_logs только если роль реально поменялась
      if ($oldRoleId && $oldRoleId !== $roleId) {
        $didChange = true;
        $stmt = $this->db->prepare(
          "INSERT INTO role_logs(user_id, actor_id, old_role_id, new_role_id, reason, created_at)
           VALUES(?,?,?,?,?,?)"
        );
        $stmt->execute([
          $userId,
          (int)($actor['id'] ?? 0),
          $oldRoleId,
          $roleId,
          ($reason!=='' ? $reason : null),
          Helpers::now(),
        ]);
        $didChange = true;
      }

      $this->db->commit();
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Ошибка обновления роли.';
      Helpers::redirect('/staff');
    }

    // Discord уведомление (после успешного коммита)
    if ($didChange) {
      try {
        $stmt = $this->db->prepare("SELECT nick FROM users WHERE id=?");
        $stmt->execute([$userId]);
        $targetNick = (string)($stmt->fetchColumn() ?? '');

        $stmt = $this->db->prepare("SELECT name FROM roles WHERE id=?");
        $stmt->execute([$oldRoleId]);
        $oldName = (string)($stmt->fetchColumn() ?? $oldRoleId);

        $stmt = $this->db->prepare("SELECT name FROM roles WHERE id=?");
        $stmt->execute([$roleId]);
        $newName = (string)($stmt->fetchColumn() ?? $roleId);

        $actorNick = (string)($actor['nick'] ?? '');
        $msg = "🎖️ Изменение роли: {$targetNick} — {$oldName} → {$newName}. Кто: {$actorNick}";
        if ($reason !== '') $msg .= ". Причина: {$reason}";
        DiscordNotifier::notify($this->db, 'role.change', $msg);
      } catch (\Throwable $e) {
        // ignore
      }
    }

    $_SESSION['flash'] = 'Роль обновлена.';
    $stmt = $this->db->prepare("SELECT nick FROM users WHERE id=?");
    $stmt->execute([$userId]);
    $nick = $stmt->fetchColumn();
    Helpers::redirect('/staff/profile?nick=' . urlencode($nick ?: ''));
  }

public function move() {
  $this->auth->requireLogin();
  $this->rbac->require('roles.manage');
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/roles');
  $this->csrf->check();

  $roleId = (int)($_POST['role_id'] ?? 0);
  $dir = $_POST['dir'] ?? 'up';
  if (!$roleId || !in_array($dir, ['up','down'], true)) Helpers::redirect('/roles');

  // Нельзя двигать ROOT
  $stmt = $this->db->prepare("SELECT code, priority FROM roles WHERE id=?");
  $stmt->execute([$roleId]);
  $cur = $stmt->fetch(\PDO::FETCH_ASSOC);
  if (!$cur || $cur['code'] === 'ROOT') Helpers::redirect('/roles');
  $curP = (int)$cur['priority'];

  if ($dir === 'up') {
    // найдём роль выше (priority больше)
    $stmt = $this->db->prepare("SELECT id, priority FROM roles WHERE code<>'ROOT' AND priority > ? ORDER BY priority ASC LIMIT 1");
    $stmt->execute([$curP]);
    $other = $stmt->fetch(\PDO::FETCH_ASSOC);
  } else {
    $stmt = $this->db->prepare("SELECT id, priority FROM roles WHERE code<>'ROOT' AND priority < ? ORDER BY priority DESC LIMIT 1");
    $stmt->execute([$curP]);
    $other = $stmt->fetch(\PDO::FETCH_ASSOC);
  }

  if ($other) {
    $this->db->beginTransaction();
    try {
      $stmt = $this->db->prepare("UPDATE roles SET priority=? WHERE id=?");
      $stmt->execute([(int)$other['priority'], $roleId]);
      $stmt->execute([$curP, (int)$other['id']]);
      $this->db->commit();
    } catch (\Throwable $e) {
      $this->db->rollBack();
    }
  }

  Helpers::redirect('/roles');
}

public function perms() {

    $this->auth->requireLogin();
    $this->rbac->require('perms.manage');

    $roleId = (int)($_GET['role_id'] ?? 0);
    if (!$roleId) {
      // по умолчанию первая роль
      $roleId = (int)$this->db->query("SELECT id FROM roles ORDER BY id LIMIT 1")->fetchColumn();
    }

    $stmt = $this->db->prepare("SELECT id,code,name FROM roles WHERE id=?");
    $stmt->execute([$roleId]);
    $role = $stmt->fetch();
    if (!$role) { http_response_code(404); return "Role not found"; }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      $permIds = array_map('intval', $_POST['perm_ids'] ?? []);
      $this->db->beginTransaction();
      try {
        $stmt = $this->db->prepare("DELETE FROM role_permissions WHERE role_id=?");
        $stmt->execute([$roleId]);
        if ($permIds) {
          $stmt = $this->db->prepare("INSERT INTO role_permissions(role_id, perm_id) VALUES(?,?)");
          foreach ($permIds as $pid) $stmt->execute([$roleId, $pid]);
        }
        $this->db->commit();
        $_SESSION['flash'] = 'Права роли сохранены.';
      } catch (\Throwable $e) {
        $this->db->rollBack();
        $_SESSION['flash'] = 'Ошибка сохранения.';
      }
      Helpers::redirect('/roles/perms?role_id=' . $roleId);
    }

    $perms = $this->db->query("SELECT id,code,name FROM permissions ORDER BY code")->fetchAll();
    $enabled = $this->db->prepare("SELECT perm_id FROM role_permissions WHERE role_id=?");
    $enabled->execute([$roleId]);
    $enabled = array_map('intval', array_column($enabled->fetchAll(), 'perm_id'));

    return View::render('roles_perms', [
      'role'=>$role,'perms'=>$perms,'enabled'=>$enabled,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function delete() {
    $this->auth->requireLogin();
    $this->rbac->require('roles.manage');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/roles');
    $this->csrf->check();

    $roleId = (int)($_POST['role_id'] ?? 0);
    if (!$roleId) Helpers::redirect('/roles');

    $this->db->beginTransaction();
    try {
      // Заблокируем роль, чтобы корректно сдвинуть приоритеты
      $stmt = $this->db->prepare("SELECT id, code, priority FROM roles WHERE id=? FOR UPDATE");
      $stmt->execute([$roleId]);
      $role = $stmt->fetch(\PDO::FETCH_ASSOC);

      if (!$role) {
        $this->db->rollBack();
        $_SESSION['flash'] = 'Роль не найдена.';
        Helpers::redirect('/roles');
      }

      // ROOT удалять нельзя
      if (($role['code'] ?? '') === 'ROOT') {
        $this->db->rollBack();
        $_SESSION['flash'] = 'Эту роль удалить нельзя.';
        Helpers::redirect('/roles');
      }

      $prio = (int)($role['priority'] ?? 0);

      // Проверка: роль не должна быть у пользователей
      $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE role_id=?");
      $stmt->execute([$roleId]);
      $cnt = (int)$stmt->fetchColumn();
      if ($cnt > 0) {
        $this->db->rollBack();
        $_SESSION['flash'] = 'Нельзя удалить роль: она назначена пользователям.';
        Helpers::redirect('/roles');
      }

      // Удаляем роль (role_permissions/role_grants удалятся каскадом)
      $stmt = $this->db->prepare("DELETE FROM roles WHERE id=?");
      $stmt->execute([$roleId]);

      // Сдвигаем приоритеты «вниз» (9→8, 10→9 и т.д.)
      $stmt = $this->db->prepare("UPDATE roles SET priority = priority - 1 WHERE priority > ?");
      $stmt->execute([$prio]);

      $this->db->commit();
      $_SESSION['flash'] = 'Роль удалена.';
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Ошибка удаления роли.';
    }

    Helpers::redirect('/roles');
  }

  public function pay() {
    $this->auth->requireLogin();
    $this->rbac->require('roles.pay.manage');

    // Пытаемся читать новую колонку hourly_rate_under_norm (ставка, если норму не отыграли).
    // Если SQL-патч ещё не применён — работаем по старой схеме.
    try {
      $roles = $this->db->query("SELECT id,code,name,priority,hourly_rate,hourly_rate_under_norm,norm_hours,norm_bonus FROM roles WHERE code<>'ROOT' ORDER BY priority DESC, name")->fetchAll();
    } catch (\Throwable $e) {
      $roles = $this->db->query("SELECT id,code,name,priority,hourly_rate,norm_hours,norm_bonus FROM roles WHERE code<>'ROOT' ORDER BY priority DESC, name")->fetchAll();
      foreach ($roles as &$r) { $r['hourly_rate_under_norm'] = $r['hourly_rate']; }
      unset($r);
    }
    $roleId = (int)($_GET['role_id'] ?? ($roles[0]['id'] ?? 0));
    if (!$roleId) Helpers::redirect('/admin');


    try {
      $stmt = $this->db->prepare("SELECT id,code,name,priority,hourly_rate,hourly_rate_under_norm,norm_hours,norm_bonus FROM roles WHERE id=? AND code<>'ROOT'");
      $stmt->execute([$roleId]);
      $role = $stmt->fetch(\PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
      $stmt = $this->db->prepare("SELECT id,code,name,priority,hourly_rate,norm_hours,norm_bonus FROM roles WHERE id=? AND code<>'ROOT'");
      $stmt->execute([$roleId]);
      $role = $stmt->fetch(\PDO::FETCH_ASSOC);
      if (is_array($role) && !isset($role['hourly_rate_under_norm'])) {
        $role['hourly_rate_under_norm'] = $role['hourly_rate'];
      }
    }
    if (!$role) { http_response_code(404); return "Role not found"; }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      $hourlyRate = (int)($_POST['hourly_rate'] ?? 0);
      $hourlyRateUnderNorm = (int)($_POST['hourly_rate_under_norm'] ?? $hourlyRate);
      $normHours = (int)($_POST['norm_hours'] ?? 0);
      $normBonus = (int)($_POST['norm_bonus'] ?? 0);

      if ($hourlyRate < 0 || $hourlyRateUnderNorm < 0 || $normHours < 0 || $normBonus < 0) {
        $_SESSION['flash'] = 'Некорректные значения.';
        Helpers::redirect('/roles/pay?role_id=' . $roleId);
      }

      try {
        try {
          $stmt = $this->db->prepare("UPDATE roles SET hourly_rate=?, hourly_rate_under_norm=?, norm_hours=?, norm_bonus=? WHERE id=?");
          $stmt->execute([$hourlyRate, $hourlyRateUnderNorm, $normHours, $normBonus, $roleId]);
        } catch (\Throwable $e) {
          // патч ещё не применён
          $stmt = $this->db->prepare("UPDATE roles SET hourly_rate=?, norm_hours=?, norm_bonus=? WHERE id=?");
          $stmt->execute([$hourlyRate, $normHours, $normBonus, $roleId]);
        }
        $_SESSION['flash'] = 'Настройки оплаты сохранены.';
      } catch (\Throwable $e) {
        $_SESSION['flash'] = 'Ошибка сохранения.';
      }

      Helpers::redirect('/roles/pay?role_id=' . $roleId);
    }

    return View::render('roles_pay', [
      'roles'=>$roles,'role'=>$role,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function grants() {
    $this->auth->requireLogin();
    $this->rbac->require('roles.manage');

    $roles = $this->db->query("SELECT id,code,name,priority FROM roles ORDER BY priority DESC, name")->fetchAll();
    $giverId = (int)($_GET['giver_role_id'] ?? ($roles[0]['id'] ?? 0));
    $stmt = $this->db->prepare("SELECT id,code,name FROM roles WHERE id=?");
    $stmt->execute([$giverId]);
    $giver = $stmt->fetch();
    if (!$giver) { http_response_code(404); return "Role not found"; }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      $grantIds = array_map('intval', $_POST['grant_ids'] ?? []);
      $this->db->beginTransaction();
      try {
        $stmt = $this->db->prepare("DELETE FROM role_grants WHERE giver_role_id=?");
        $stmt->execute([$giverId]);
        if ($grantIds) {
          $stmt = $this->db->prepare("INSERT INTO role_grants(giver_role_id, can_grant_role_id) VALUES(?,?)");
          foreach ($grantIds as $rid) $stmt->execute([$giverId, $rid]);
        }
        $this->db->commit();
        $_SESSION['flash'] = 'Гранты сохранены.';
      } catch (\Throwable $e) {
        $this->db->rollBack();
        $_SESSION['flash'] = 'Ошибка сохранения.';
      }
      Helpers::redirect('/roles/grants?giver_role_id=' . $giverId);
    }

    $stmt = $this->db->prepare("SELECT can_grant_role_id FROM role_grants WHERE giver_role_id=?");
    $stmt->execute([$giverId]);
    $granted = array_map('intval', array_column($stmt->fetchAll(), 'can_grant_role_id'));

    return View::render('roles_grants', [
      'roles'=>$roles,'giver'=>$giver,'granted'=>$granted,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }
}

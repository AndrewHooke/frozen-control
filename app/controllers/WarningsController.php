<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;
use App\Core\DiscordNotifier;

class WarningsController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  public function index() {
    $this->auth->requireLogin();
    $this->rbac->require('warnings.logs');

    $rows = $this->db->query("
      SELECT w.created_at,w.action,w.reason,
             t.nick target_nick, a.nick actor_nick
      FROM warnings w
      JOIN users t ON t.id=w.user_id
      JOIN users a ON a.id=w.actor_id
      ORDER BY w.id DESC
      LIMIT 200
    ")->fetchAll();

    return View::render('warnings_index', [
      'rows'=>$rows,'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function action() {
    $this->auth->requireLogin();
    $this->rbac->require('warnings.manage');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/staff');
    $this->csrf->check();

    $userId = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? 'add';
    $reason = trim($_POST['reason'] ?? '');
    if (!$userId || !in_array($action, ['add','remove'], true) || $reason==='') {
      $_SESSION['flash'] = 'Некорректные данные.';
      Helpers::redirect('/staff');
    }

    $actor = $this->auth->user();

    $this->rbac->requireAffectUser($userId);


    $this->db->beginTransaction();
    try {
      // лог
      $stmt = $this->db->prepare("INSERT INTO warnings(user_id, actor_id, action, reason, created_at) VALUES(?,?,?,?,?)");
      $stmt->execute([$userId, $actor['id'], $action, $reason, Helpers::now()]);

      // обновить счётчик
      if ($action === 'add') {
        $stmt = $this->db->prepare("UPDATE users SET warnings_current = warnings_current + 1, updated_at=? WHERE id=?");
        $stmt->execute([Helpers::now(), $userId]);
      } else {
        $stmt = $this->db->prepare("UPDATE users SET warnings_current = GREATEST(warnings_current - 1, 0), updated_at=? WHERE id=?");
        $stmt->execute([Helpers::now(), $userId]);
      }

      $this->db->commit();
      $_SESSION['flash'] = 'Готово.';

      // Discord
      try {
        $stmt = $this->db->prepare("SELECT nick FROM users WHERE id=?");
        $stmt->execute([$userId]);
        $targetNick = (string)($stmt->fetchColumn() ?? ('#'.$userId));
        $actorNick = (string)($actor['nick'] ?? '');
        if ($action === 'add') {
          $msg = "⚠️ Выговор выдан: {$targetNick}. Кто: {$actorNick}. Причина: {$reason}";
          DiscordNotifier::notify($this->db, 'warnings.add', $msg);
        } else {
          $msg = "✅ Выговор снят: {$targetNick}. Кто: {$actorNick}. Причина: {$reason}";
          DiscordNotifier::notify($this->db, 'warnings.remove', $msg);
        }
      } catch (\Throwable $e) {
        // ignore
      }
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Ошибка.';
    }

    $stmt = $this->db->prepare("SELECT nick FROM users WHERE id=?");
    $stmt->execute([$userId]);
    $nick = $stmt->fetchColumn();
    Helpers::redirect('/staff/profile?nick=' . urlencode($nick ?: ''));
  }
}

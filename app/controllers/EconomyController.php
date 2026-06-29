<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;
use App\Core\DiscordNotifier;

class EconomyController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  public function ledger() {
    $this->auth->requireLogin();
    $this->rbac->require('economy.logs');


    $rows = $this->db->query("
      SELECT e.*, t.nick target_nick, a.nick actor_nick
      FROM economy_ledger e
      JOIN users t ON t.id=e.target_user_id
      JOIN users a ON a.id=e.actor_user_id
      ORDER BY e.id DESC
      LIMIT 200
    ")->fetchAll();

    return View::render('economy_ledger', [
      'rows'=>$rows,'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function adjust() {
    $this->auth->requireLogin();
    $this->rbac->require('points.manage');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/economy');
    $this->csrf->check();

    $actor = $this->auth->user();
    $userId = (int)($_POST['user_id'] ?? 0);
    $nick = Helpers::nick($_POST['nick'] ?? '');
    $delta = (int)($_POST['delta'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');
    if ($reason === '' || $delta === 0) {
      $_SESSION['flash'] = 'Нужно указать причину и ненулевую дельту.';
      Helpers::redirect('/economy');
    }

    if (!$userId && $nick) {
      $stmt = $this->db->prepare("SELECT id FROM users WHERE nick=? LIMIT 1");
      $stmt->execute([$nick]);
      $userId = (int)$stmt->fetchColumn();
    }
    if (!$userId) {
      $_SESSION['flash'] = 'Пользователь не найден.';
      Helpers::redirect('/economy');
    }

    $this->rbac->requireAffectUser($userId);

    // нельзя менять самому себе
    $actor = $this->auth->user();
    if ($actor && (int)$actor['id'] === (int)$userId) { http_response_code(403); die('403 Forbidden'); }

    $this->db->beginTransaction();
    try {
      $stmt = $this->db->prepare("UPDATE users SET points = points + ?, updated_at=? WHERE id=?");
      $stmt->execute([$delta, Helpers::now(), $userId]);

      $stmt = $this->db->prepare("INSERT INTO economy_ledger(target_user_id, actor_user_id, delta, reason, ref_type, created_at)
                                  VALUES(?,?,?,?, 'manual', ?)");
      $stmt->execute([$userId, $actor['id'], $delta, $reason, Helpers::now()]);

      $this->db->commit();
      $_SESSION['flash'] = 'Записано.';

      // Discord
      try {
        $stmt = $this->db->prepare("SELECT nick FROM users WHERE id=?");
        $stmt->execute([$userId]);
        $targetNick = (string)($stmt->fetchColumn() ?? ('#'.$userId));
        $actorNick = (string)($actor['nick'] ?? '');
        $sign = ($delta > 0 ? '+' : '');
        $msg = "⚖️ Изменение баланса: {$targetNick} {$sign}{$delta}⚡. Кто: {$actorNick}. Причина: {$reason}";
        DiscordNotifier::notify($this->db, 'economy.adjust', $msg);
      } catch (\Throwable $e) {
        // ignore
      }
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Ошибка.';
    }

    $stmt = $this->db->prepare("SELECT nick FROM users WHERE id=?");
    $stmt->execute([$userId]);
    $tn = $stmt->fetchColumn();
    Helpers::redirect('/staff/profile?nick=' . urlencode($tn ?: ''));
  }
}

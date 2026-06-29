<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;
use App\Core\DiscordNotifier;

class BonusesController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  public function index() {
    $this->auth->requireLogin();
    if (!$this->rbac->can('bonus.request') && !$this->rbac->can('bonus.review')) {
      http_response_code(403); return "403";
    }

    $u = $this->auth->user();

    $stmt = $this->db->prepare("SELECT * FROM bonus_requests WHERE user_id=? ORDER BY id DESC LIMIT 50");
    $stmt->execute([$u['id']]);
    $mine = $stmt->fetchAll();

    $pending = [];
    if ($this->rbac->can('bonus.review')) {
      $pending = $this->db->query("
        SELECT b.id,b.user_id,b.amount_requested,b.created_at,u.nick
        FROM bonus_requests b JOIN users u ON u.id=b.user_id
        WHERE b.status='pending'
        ORDER BY b.id ASC
        LIMIT 200
      ")->fetchAll();
    }

    return View::render('bonuses_index', [
      'mine'=>$mine,'pending'=>$pending,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function request() {
    $this->auth->requireLogin();
    $this->rbac->require('bonus.request');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/bonuses');
    $this->csrf->check();

    $amount = (int)($_POST['amount'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');
    if ($amount <= 0) {
      $_SESSION['flash'] = 'Некорректная сумма.';
      Helpers::redirect('/bonuses');
    }

    $u = $this->auth->user();
    $stmt = $this->db->prepare("INSERT INTO bonus_requests(user_id, amount_requested, reviewer_comment, created_at) VALUES(?,?,?,?)");
    $stmt->execute([$u['id'], $amount, ($comment!==''?$comment:null), Helpers::now()]);

    // Discord
    $msg = "💰 Запрос премии: {$u['nick']} запросил {$amount}⚡";
    if ($comment !== '') $msg .= ". Комментарий: {$comment}";
    DiscordNotifier::notify($this->db, 'bonus.request', $msg);

    $_SESSION['flash'] = 'Запрос отправлен.';
    Helpers::redirect('/bonuses');
  }

  public function review() {
    $this->auth->requireLogin();
    $this->rbac->require('bonus.review');

    $id = (int)($_GET['id'] ?? 0);
    if (!$id) Helpers::redirect('/bonuses');

    $stmt = $this->db->prepare("
      SELECT b.*, u.nick
      FROM bonus_requests b JOIN users u ON u.id=b.user_id
      WHERE b.id=? LIMIT 1
    ");
    $stmt->execute([$id]);
    $b = $stmt->fetch();
    if (!$b) { http_response_code(404); return "Not found"; }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      if ($b['status'] !== 'pending') {
        $_SESSION['flash'] = 'Заявка уже обработана.';
        Helpers::redirect('/bonuses');
      }

      $decision = $_POST['decision'] ?? '';
      $amountFinal = (int)($_POST['amount_final'] ?? 0);
      $comment = trim($_POST['comment'] ?? '');
      if (!in_array($decision, ['approved','rejected'], true)) Helpers::redirect('/bonuses');

      $reviewer = $this->auth->user();

      $this->db->beginTransaction();
      try {
        $stmt = $this->db->prepare("UPDATE bonus_requests
          SET status=?, amount_final=?, reviewer_id=?, reviewer_comment=?, reviewed_at=?
          WHERE id=?");
        $stmt->execute([
          $decision,
          $decision==='approved' ? $amountFinal : 0,
          $reviewer['id'],
          ($comment!==''?$comment:null),
          Helpers::now(),
          $id
        ]);

        if ($decision === 'approved' && $amountFinal > 0) {
          // начислить баллы и в лог
          $stmt = $this->db->prepare("UPDATE users SET points = points + ?, updated_at=? WHERE id=?");
          $stmt->execute([$amountFinal, Helpers::now(), $b['user_id']]);

          $ledgerReason = ($comment !== '' ? $comment : 'Премия');
          $stmt = $this->db->prepare("INSERT INTO economy_ledger(target_user_id, actor_user_id, delta, reason, ref_type, ref_id, created_at)
                                      VALUES(?,?,?,?, 'bonus', ?, ?)");
          $stmt->execute([$b['user_id'], $reviewer['id'], $amountFinal, $ledgerReason, $id, Helpers::now()]);
        }

        $this->db->commit();
        $_SESSION['flash'] = 'Готово.';

        // Discord (после успешного коммита)
        if ($decision === 'approved') {
          $msg = "✅ Премия одобрена: {$b['nick']} — {$amountFinal}⚡. Кто: {$reviewer['nick']}";
          if ($comment !== '') $msg .= ". Комментарий: {$comment}";
          DiscordNotifier::notify($this->db, 'bonus.approved', $msg);
        } else {
          $msg = "❌ Премия отклонена: {$b['nick']} — запрос {$b['amount_requested']}⚡. Кто: {$reviewer['nick']}";
          if ($comment !== '') $msg .= ". Комментарий: {$comment}";
          DiscordNotifier::notify($this->db, 'bonus.rejected', $msg);
        }
      } catch (\Throwable $e) {
        $this->db->rollBack();
        $_SESSION['flash'] = 'Ошибка.';
      }

      Helpers::redirect('/bonuses');
    }

    return View::render('bonuses_review', [
      'b'=>$b,'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }
}

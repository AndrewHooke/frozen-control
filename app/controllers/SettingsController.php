<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;

class SettingsController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  private function getLogsUi(int $userId): string {
    try {
      $stmt = $this->db->prepare("SELECT logs_ui FROM user_settings WHERE user_id=? LIMIT 1");
      $stmt->execute([$userId]);
      $v = (string)($stmt->fetchColumn() ?? '');
      if ($v === 'compact' || $v === 'classic') return $v;
    } catch (\Throwable $e) {}
    return 'classic';
  }

  public function index() {
    $this->auth->requireLogin();

    $u = $this->auth->user();
    $uid = (int)($u['id'] ?? 0);
    if (!$uid) Helpers::redirect('/login');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();

      $logsUi = trim((string)($_POST['logs_ui'] ?? ''));
      if ($logsUi !== 'classic' && $logsUi !== 'compact') $logsUi = 'classic';

      // upsert
      $stmt = $this->db->prepare(
        "INSERT INTO user_settings (user_id, logs_ui, updated_at) VALUES (?,?,NOW())\n".
        "ON DUPLICATE KEY UPDATE logs_ui=VALUES(logs_ui), updated_at=VALUES(updated_at)"
      );
      $stmt->execute([$uid, $logsUi]);

      $_SESSION['flash'] = ['type'=>'ok','text'=>'Настройки сохранены.'];
      Helpers::redirect('/settings');
    }

    $current = [
      'logs_ui' => $this->getLogsUi($uid),
    ];

    return View::render('settings', [
      'settings'=>$current,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }
}

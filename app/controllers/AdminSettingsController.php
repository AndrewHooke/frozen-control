<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;

class AdminSettingsController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  private function getSetting(string $key, string $default = ''): string {
    try {
      $stmt = $this->db->prepare("SELECT value FROM app_settings WHERE `key`=? LIMIT 1");
      $stmt->execute([$key]);
      $v = $stmt->fetchColumn();
      if ($v === false || $v === null) return $default;
      return (string)$v;
    } catch (\Throwable $e) {
      return $default;
    }
  }

  private function setSetting(string $key, string $value): void {
    $stmt = $this->db->prepare(
      "INSERT INTO app_settings(`key`,`value`,`updated_at`) VALUES(?,?,?)\n       ON DUPLICATE KEY UPDATE `value`=VALUES(`value`), `updated_at`=VALUES(`updated_at`)"
    );
    $stmt->execute([$key, $value, Helpers::now()]);
  }

  public function index() {
    $this->auth->requireLogin();
    $this->rbac->require('settings.manage');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      $reward = (int)($_POST['kb_reward_amount'] ?? 0);
      if ($reward < 0) $reward = 0;
      if ($reward > 100000000) $reward = 100000000;
      try {
        $this->setSetting('kb_reward_amount', (string)$reward);
        $_SESSION['flash'] = 'Настройки сохранены.';
      } catch (\Throwable $e) {
        $_SESSION['flash'] = 'Ошибка сохранения настроек.';
      }
      Helpers::redirect('/admin/settings');
    }

    $reward = (int)$this->getSetting('kb_reward_amount', '0');

    return View::render('admin_settings', [
      'reward'=>$reward,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }
}

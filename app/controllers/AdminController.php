<?php
namespace App\Controllers;

use App\Core\View;

class AdminController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  public function dashboard() {
    $this->auth->requireLogin();
    if (!$this->rbac->can('roles.manage') && !$this->rbac->can('perms.manage') && !$this->rbac->can('webhooks.manage') && !$this->rbac->can('roles.pay.manage') && !$this->rbac->can('settings.manage') && !$this->rbac->can('logs.manage')) {
      http_response_code(403); return "403";
    }
    return View::render('admin_dashboard', [
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }
}

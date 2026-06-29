<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;

class UsersPermsController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  public function index() {
    $this->auth->requireLogin();
    $this->rbac->require('perms.manage');

    $nick = Helpers::nick($_GET['nick'] ?? '');
    $u = null;
    $perms = $this->db->query("SELECT id,code,name FROM permissions ORDER BY code")->fetchAll();
    $userStates = [];

    if ($nick) {
      $stmt = $this->db->prepare("SELECT u.id,u.nick,r.name role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.nick=? LIMIT 1");
      $stmt->execute([$nick]);
      $u = $stmt->fetch();

      if ($u) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
          $this->csrf->check();
          $states = $_POST['perm_state'] ?? [];
          $this->db->beginTransaction();
          try {
            $stmt = $this->db->prepare("DELETE FROM user_permissions WHERE user_id=?");
            $stmt->execute([$u['id']]);

            $stmtIns = $this->db->prepare("INSERT INTO user_permissions(user_id, perm_id, allowed) VALUES(?,?,?)");
            foreach ($states as $permId => $val) {
              $permId = (int)$permId;
              if ($val === '' || $val === null) continue;
              $allowed = ((string)$val === '1') ? 1 : 0;
              $stmtIns->execute([$u['id'], $permId, $allowed]);
            }

            $this->db->commit();
            $_SESSION['flash'] = 'Права пользователя сохранены.';
          } catch (\Throwable $e) {
            $this->db->rollBack();
            $_SESSION['flash'] = 'Ошибка сохранения.';
          }
          Helpers::redirect('/users/perms?nick=' . urlencode($u['nick']));
        }

        $stmt = $this->db->prepare("SELECT perm_id, allowed FROM user_permissions WHERE user_id=?");
        $stmt->execute([$u['id']]);
        foreach ($stmt->fetchAll() as $row) {
          $userStates[(int)$row['perm_id']] = (int)$row['allowed'];
        }
      }
    }

    return View::render('users_perms', [
      'nick'=>$nick,'u'=>$u,'perms'=>$perms,'userStates'=>$userStates,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }
}

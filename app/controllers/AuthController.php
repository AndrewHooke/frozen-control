<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;

class AuthController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  public function login() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      $nick = $_POST['nick'] ?? '';
      $pass = $_POST['password'] ?? '';
      if ($this->auth->attempt($nick, $pass)) {
        $_SESSION['flash'] = 'Вход выполнен.';
        Helpers::redirect('/staff');
      }
      $_SESSION['flash'] = 'Неверный ник/пароль или аккаунт не активирован.';
      Helpers::redirect('/login');
    }
    return View::render('auth_login', ['auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config]);
  }

  public function logout() {
    $this->auth->logout();
    $_SESSION['flash'] = 'Вы вышли.';
    Helpers::redirect('/login');
  }

  public function register() {
    $token = $_GET['token'] ?? '';
    $token = preg_replace('/[^a-f0-9]/','',$token);
    if (!$token) { http_response_code(400); return "Bad token"; }

    $stmt = $this->db->prepare("SELECT * FROM users WHERE register_token=? LIMIT 1");
    $stmt->execute([$token]);
    $u = $stmt->fetch();
    if (!$u) { http_response_code(404); return "Token not found"; }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      $pass = $_POST['password'] ?? '';
      $discord = trim($_POST['discord'] ?? '');
      if (mb_strlen($pass) < 6) {
        $_SESSION['flash'] = 'Пароль слишком короткий (минимум 6).';
        Helpers::redirect('/register?token=' . urlencode($token));
      }
      $hash = password_hash($pass, PASSWORD_DEFAULT);

      $stmt = $this->db->prepare("UPDATE users SET password_hash=?, discord=?, register_token=NULL, updated_at=? WHERE id=?");
      $stmt->execute([$hash, ($discord!==''?$discord:null), Helpers::now(), $u['id']]);

      $_SESSION['flash'] = 'Готово! Теперь можно войти.';
      Helpers::redirect('/login');
    }

    return View::render('auth_register', [
      'mode'=>'register','token'=>$token,'u'=>$u,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function reset() {
    $token = $_GET['token'] ?? '';
    $token = preg_replace('/[^a-f0-9]/','',$token);
    if (!$token) { http_response_code(400); return "Bad token"; }

    $stmt = $this->db->prepare("SELECT * FROM users WHERE reset_token=? LIMIT 1");
    $stmt->execute([$token]);
    $u = $stmt->fetch();
    if (!$u) { http_response_code(404); return "Token not found"; }
    if (!$u['reset_expires_at'] || strtotime($u['reset_expires_at']) < time()) {
      http_response_code(410);
      return "Ссылка сброса истекла. Попроси новую.";
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      $pass = $_POST['password'] ?? '';
      $discord = trim($_POST['discord'] ?? '');
      if (mb_strlen($pass) < 6) {
        $_SESSION['flash'] = 'Пароль слишком короткий (минимум 6).';
        Helpers::redirect('/reset?token=' . urlencode($token));
      }
      $hash = password_hash($pass, PASSWORD_DEFAULT);

      $stmt = $this->db->prepare("UPDATE users SET password_hash=?, discord=COALESCE(?,discord), reset_token=NULL, reset_expires_at=NULL, updated_at=? WHERE id=?");
      $stmt->execute([$hash, ($discord!==''?$discord:null), Helpers::now(), $u['id']]);

      $_SESSION['flash'] = 'Пароль обновлён. Теперь можно войти.';
      Helpers::redirect('/login');
    }

    return View::render('auth_register', [
      'mode'=>'reset','token'=>$token,'u'=>$u,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }
}

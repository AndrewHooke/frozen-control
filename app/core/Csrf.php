<?php
namespace App\Core;

class Csrf {
  public function token(): string {
    if (empty($_SESSION['csrf'])) {
      $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
  }
  public function check(): void {
    $t = $_POST['_csrf'] ?? '';
    if (!$t || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
      http_response_code(400);
      die('Bad CSRF token');
    }
  }

  /**
   * Совместимость со старыми шаблонами: печать скрытого поля CSRF.
   */
  public function field(): string {
    $t = htmlspecialchars($this->token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<input type="hidden" name="_csrf" value="' . $t . '">';
  }

  /**
   * Алиас для старого кода: requireToken() == check().
   */
  public function requireToken(): void {
    $this->check();
  }
}

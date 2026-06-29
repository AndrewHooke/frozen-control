<?php
namespace App\Core;

class Auth {
  private ?array $cachedUser = null;

  public function __construct(private \PDO $db, private array $config) {}

  public function user(): ?array {
    if ($this->cachedUser !== null) return $this->cachedUser;
    $id = $_SESSION['uid'] ?? null;
    if (!$id) return $this->cachedUser = null;

    $stmt = $this->db->prepare("
      SELECT u.*, r.name role_name, r.code role_code
      FROM users u JOIN roles r ON r.id=u.role_id
      WHERE u.id=? AND u.deleted_at IS NULL AND u.status='active' LIMIT 1
    ");
    $stmt->execute([$id]);
    $u = $stmt->fetch();
    if (!$u) return $this->cachedUser = null;

    $sv = (int)($u['session_version'] ?? 0);
    if ((int)($_SESSION['sv'] ?? -1) !== $sv) {
      unset($_SESSION['uid'], $_SESSION['sv']);
      return $this->cachedUser = null;
    }

    return $this->cachedUser = $u;
  }

  public function requireLogin(): void {
    if (!$this->user()) {
      Helpers::redirect('/login');
    }
  }

  public function attempt(string $nick, string $password): bool {
    $nick = Helpers::nick($nick);
    $stmt = $this->db->prepare("SELECT * FROM users WHERE nick=? AND deleted_at IS NULL AND status='active' LIMIT 1");
    $stmt->execute([$nick]);
    $u = $stmt->fetch();
    if (!$u) return false;
    if (empty($u['password_hash'])) return false;
    if (!password_verify($password, $u['password_hash'])) return false;
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['sv'] = (int)($u['session_version'] ?? 0);
    $this->cachedUser = null;
    return true;
  }

  public function logout(): void {
    unset($_SESSION['uid'], $_SESSION['sv']);
    $this->cachedUser = null;
  }
}

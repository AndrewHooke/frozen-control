<?php
namespace App\Core;

class Rbac {
  private array $priorityCache = [];

  public function __construct(private \PDO $db, private Auth $auth) {}

  public function can(string $permCode): bool {
    $user = $this->auth->user();
    if (!$user) return false;

    // ROOT имеет полный доступ независимо от набора permissions в БД.
    // Это защищает от ситуаций, когда в коде появились новые perm-коды,
    // а SQL-патч ещё не применён.
    if (($user['role_code'] ?? '') === 'ROOT') return true;

    // 1) Индивидуальные правила по пользователю — приоритетнее роли
    $stmt = $this->db->prepare("
      SELECT up.allowed
      FROM user_permissions up
      JOIN permissions p ON p.id=up.perm_id
      WHERE up.user_id=? AND p.code=?
      LIMIT 1
    ");
    $stmt->execute([$user['id'], $permCode]);
    $row = $stmt->fetch();
    if ($row) return (int)$row['allowed'] === 1;

    // 2) Права роли
    $stmt = $this->db->prepare("
      SELECT 1
      FROM role_permissions rp
      JOIN permissions p ON p.id=rp.perm_id
      WHERE rp.role_id=? AND p.code=?
      LIMIT 1
    ");
    $stmt->execute([$user['role_id'], $permCode]);
    return (bool)$stmt->fetchColumn();
  }

  public function require(string $permCode): void {
    if (!$this->can($permCode)) {
      http_response_code(403);
      die('403 Forbidden');
    }
  }

  public function rolePriority(int $roleId): int {
    if (isset($this->priorityCache[$roleId])) return $this->priorityCache[$roleId];
    $stmt = $this->db->prepare("SELECT priority FROM roles WHERE id=?");
    $stmt->execute([$roleId]);
    $p = (int)$stmt->fetchColumn();
    $this->priorityCache[$roleId] = $p;
    return $p;
  }

  public function userPriority(int $userId): int {
    $stmt = $this->db->prepare("SELECT r.priority FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?");
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
  }

  public function canAffectUser(int $targetUserId): bool {
    $u = $this->auth->user();
    if ($u && (int)$u['id'] === $targetUserId) return false;

    $u = $this->auth->user();
    if (!$u) return false;

    $stmt = $this->db->prepare("SELECT code, priority FROM roles WHERE id=?");
    $stmt->execute([$u['role_id']]);
    $me = $stmt->fetch(\PDO::FETCH_ASSOC);

    if ($me && $me['code'] === 'ROOT') return true;

    $actorP = (int)($me['priority'] ?? 0);
    $targetP = $this->userPriority($targetUserId);
    return $actorP <= $targetP;
  }

  public function requireAffectUser(int $targetUserId): void {
    if (!$this->canAffectUser($targetUserId)) {
      http_response_code(403);
      die('403 Forbidden');
    }
  }

  public function canGrantRole(int $targetRoleId): bool {
    $u = $this->auth->user();
    if (!$u) return false;

    $stmt = $this->db->prepare("SELECT code, priority FROM roles WHERE id=?");
    $stmt->execute([$u['role_id']]);
    $me = $stmt->fetch(\PDO::FETCH_ASSOC);

    if ($me && $me['code'] === 'ROOT') return true;

    $myP = (int)($me['priority'] ?? 0);
    $targetP = $this->rolePriority($targetRoleId);
    if ($myP > $targetP) return false;

    $stmt = $this->db->prepare("SELECT 1 FROM role_grants WHERE giver_role_id=? AND can_grant_role_id=? LIMIT 1");
    $stmt->execute([$u['role_id'], $targetRoleId]);
    return (bool)$stmt->fetchColumn();
  }
}

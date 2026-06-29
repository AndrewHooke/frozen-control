<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Права роли: <?= Helpers::e($role['name']) ?> (<?= Helpers::e($role['code']) ?>)</h1>
  <form method="post" action="<?= BASE_PATH ?>/roles/perms?role_id=<?= (int)$role['id'] ?>">
    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
    <table>
      <thead><tr><th>Право</th><th>Код</th><th>Включено</th></tr></thead>
      <tbody>
        <?php foreach ($perms as $p): ?>
          <tr>
            <td><?= Helpers::e($p['name']) ?></td>
            <td class="small"><?= Helpers::e($p['code']) ?></td>
            <td>
              <input type="checkbox" name="perm_ids[]" value="<?= (int)$p['id'] ?>" <?= in_array((int)$p['id'], $enabled, true) ? 'checked' : '' ?>>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div style="margin-top:10px;display:flex;gap:10px;flex-wrap:wrap">
      <button class="btn-accent">Сохранить</button>
      <a class="chip" href="<?= BASE_PATH ?>/roles">Назад</a>
    </div>
  </form>
</div>

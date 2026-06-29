<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Роли</h1>

  <?php if ($rbac->can('roles.manage')): ?>
    <hr>
    <h2>Добавить роль</h2>
    <form method="post" action="<?= BASE_PATH ?>/roles">
      <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
      <div class="row">
        <div class="col"><label class="small">Код (латиница)</label><input name="code" required></div>
        <div class="col"><label class="small">Название</label><input name="name" required></div>
        <div class="col"><label class="small">Ставка (баллы/час)</label><input type="number" name="hourly_rate" value="0" min="0" required></div>
      </div>
      <br>
      <button class="btn-accent">Создать</button>
    </form>
  <?php endif; ?>
</div>
<br>
<div class="card">
  <table>
    <thead><tr><th>Роль</th><th>Код</th><th>Приоритет</th><th>Ставка за час</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($roles as $r): ?>
        <tr>
          <td><?= Helpers::e($r['name']) ?></td>
          <td class="small"><?= Helpers::e($r['code']) ?></td>
          <td class="small"><?= (int)$r['priority'] ?></td>
          <td class="small"><?= (int)($r['hourly_rate'] ?? 0) ?></td>
          <td>
            <div class="actions-row">
              <form method="post" action="<?= BASE_PATH ?>/roles/move" style="display:inline">
                <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                <input type="hidden" name="role_id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="dir" value="up">
                <button type="submit">▲</button>
              </form>
              <form method="post" action="<?= BASE_PATH ?>/roles/move" style="display:inline">
                <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                <input type="hidden" name="role_id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="dir" value="down">
                <button type="submit">▼</button>
              </form>
              <a class="chip" href="<?= BASE_PATH ?>/roles/perms?role_id=<?= (int)$r['id'] ?>">Права</a>
              <?php if ($rbac->can('roles.pay.manage')): ?>
                <a class="chip" href="<?= BASE_PATH ?>/roles/pay?role_id=<?= (int)$r['id'] ?>">Оплата</a>
              <?php endif; ?>
              <form method="post" action="<?= BASE_PATH ?>/roles/delete" style="display:inline">
                <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                <input type="hidden" name="role_id" value="<?= (int)$r['id'] ?>">
                <button class="btn-danger" type="submit">Удалить</button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

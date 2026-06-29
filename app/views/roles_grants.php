<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Гранты ролей</h1>
  <p class="small">Выбери роль-выдаватель, и какие роли она может выдавать.</p>

  <form method="get" action="<?= BASE_PATH ?>/roles/grants" class="row">
    <div class="col">
      <label class="small">Роль-выдаватель</label>
      <select name="giver_role_id" onchange="this.form.submit()">
        <?php foreach ($roles as $r): ?>
          <option value="<?= (int)$r['id'] ?>" <?= (int)$r['id']===(int)$giver['id']?'selected':'' ?>><?= Helpers::e($r['name']) ?> (<?= Helpers::e($r['code']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
  </form>

  <hr>

  <form method="post" action="<?= BASE_PATH ?>/roles/grants?giver_role_id=<?= (int)$giver['id'] ?>">
    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
    <table>
      <thead><tr><th>Роль</th><th>Код</th><th>Можно выдавать</th></tr></thead>
      <tbody>
        <?php foreach ($roles as $r): ?>
          <tr>
            <td><?= Helpers::e($r['name']) ?></td>
            <td class="small"><?= Helpers::e($r['code']) ?></td>
            <td><input type="checkbox" name="grant_ids[]" value="<?= (int)$r['id'] ?>" <?= in_array((int)$r['id'], $granted, true)?'checked':'' ?>></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <button class="btn-accent" style="margin-top:10px">Сохранить</button>
    <a class="chip" href="<?= BASE_PATH ?>/roles">Назад</a>
  </form>
</div>

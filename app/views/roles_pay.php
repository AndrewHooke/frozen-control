<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Настройка зарплаты для ролей</h1>
  <p class="small">Здесь задаются ставки (баллы/час), норма по часам и премия за набор нормы для каждой роли.</p>
</div>

<br>

<div class="card">
  <form method="get" action="<?= BASE_PATH ?>/roles/pay">
    <div class="row">
      <div class="col">
        <label class="small">Роль</label>
        <select name="role_id" onchange="this.form.submit()">
          <?php foreach ($roles as $r): ?>
            <option value="<?= (int)$r['id'] ?>" <?= ((int)$r['id']==(int)$role['id'])?'selected':'' ?>>
              <?= Helpers::e($r['name']) ?> (<?= Helpers::e($r['code']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </form>

  <hr>

  <h2><?= Helpers::e($role['name']) ?></h2>

  <form method="post" action="<?= BASE_PATH ?>/roles/pay?role_id=<?= (int)$role['id'] ?>">
    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">

    <div class="row">
      <div class="col">
        <label class="small">Ставка при выполненной норме (баллы/час сверх нормы)</label>
        <input type="number" name="hourly_rate" min="0" value="<?= (int)$role['hourly_rate'] ?>" required>
        <div class="small" style="margin-top:8px">Используется для часов <b>сверх нормы</b> если норма выполнена.</div>
      </div>
      <div class="col">
        <label class="small">Ставка если норма не выполнена (баллы/час)</label>
        <input type="number" name="hourly_rate_under_norm" min="0" value="<?= (int)($role['hourly_rate_under_norm'] ?? $role['hourly_rate']) ?>" required>
        <div class="small" style="margin-top:8px">Используется, если отыграно меньше нормы.</div>
      </div>
      <div class="col">
        <label class="small">Норма (часы)</label>
        <input type="number" name="norm_hours" min="0" value="<?= (int)$role['norm_hours'] ?>" required>
        <div class="small" style="margin-top:8px">0 = без нормы/премии.</div>
      </div>
      <div class="col">
        <label class="small">Премия за норму (баллы)</label>
        <input type="number" name="norm_bonus" min="0" value="<?= (int)$role['norm_bonus'] ?>" required>
      </div>
    </div>

    <div style="margin-top:12px">
      <button class="btn-accent" type="submit">Сохранить</button>
      <a class="chip" href="<?= BASE_PATH ?>/admins" style="margin-left:8px">Назад</a>
    </div>
  </form>
</div>

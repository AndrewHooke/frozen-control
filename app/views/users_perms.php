<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Индивидуальные права по нику</h1>
  <p class="small">Это “выдать возможность по нику”. Правило пользователя перекрывает правило роли.</p>

  <form method="get" action="<?= BASE_PATH ?>/users/perms" class="row">
    <div class="col">
      <label class="small">Ник</label>
      <input name="nick" value="<?= Helpers::e($nick ?? '') ?>" placeholder="введи ник" required>
    </div>
    <div class="col" style="display:flex;align-items:end">
      <button class="btn-accent">Открыть</button>
    </div>
  </form>
</div>
<br>
<?php if ($u): ?>
  <div class="card">
    <h2><?= Helpers::e($u['nick']) ?> · <?= Helpers::e($u['role_name']) ?></h2>

    <form method="post" action="<?= BASE_PATH ?>/users/perms?nick=<?= urlencode($u['nick']) ?>">
      <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
      <table>
        <thead><tr><th>Право</th><th>Код</th><th>Разрешить</th><th>Запретить</th><th>Не задано</th></tr></thead>
        <tbody>
          <?php foreach ($perms as $p): 
            $state = $userStates[$p['id']] ?? null; ?>
            <tr>
              <td><?= Helpers::e($p['name']) ?></td>
              <td class="small"><?= Helpers::e($p['code']) ?></td>
              <td><input type="radio" name="perm_state[<?= (int)$p['id'] ?>]" value="1" <?= $state===1?'checked':'' ?>></td>
              <td><input type="radio" name="perm_state[<?= (int)$p['id'] ?>]" value="0" <?= $state===0?'checked':'' ?>></td>
              <td><input type="radio" name="perm_state[<?= (int)$p['id'] ?>]" value="" <?= $state===null?'checked':'' ?>></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <button class="btn-accent" style="margin-top:10px">Сохранить</button>
    </form>
  </div>
<?php endif; ?>

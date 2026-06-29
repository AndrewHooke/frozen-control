<?php use App\Core\Helpers; ?>
<div class="card">
  <div class="row" style="align-items:flex-end">
    <div class="col" style="min-width:280px">
      <h1 style="margin-bottom:6px">Логи ролей</h1>
      <div class="small">Последние изменения ролей пользователей</div>
    </div>
    <div class="col" style="flex:1">
      <form method="get" action="<?= BASE_PATH ?>/roles/logs" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
        <div style="flex:1;min-width:240px">
          <label class="small">Поиск (ник пользователя или кто менял)</label>
          <input name="nick" value="<?= Helpers::e($nick ?? '') ?>" placeholder="например: root">
        </div>
        <div style="width:140px">
          <label class="small">Лимит</label>
          <input type="number" name="limit" min="50" max="500" value="<?= (int)($limit ?? 200) ?>">
        </div>
        <div style="display:flex;gap:10px">
          <button class="btn-accent" type="submit">Показать</button>
          <a class="btn" href="<?= BASE_PATH ?>/roles/logs">Сброс</a>
        </div>
      </form>
    </div>
  </div>
</div>
<br>
<div class="card">
  <table>
    <thead>
      <tr>
        <th>Дата</th>
        <th>Кому</th>
        <th>Кто</th>
        <th>Было</th>
        <th>Стало</th>
        <th>Причина</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($logs)): ?>
        <tr><td colspan="6" class="small">Записей нет.</td></tr>
      <?php else: ?>
        <?php foreach ($logs as $l): ?>
          <tr>
            <td class="small"><?= Helpers::e($l['created_at']) ?></td>
            <td><a href="<?= BASE_PATH ?>/staff/profile?nick=<?= urlencode($l['user_nick']) ?>"><?= Helpers::e($l['user_nick']) ?></a></td>
            <td class="small"><?= Helpers::e($l['actor_nick']) ?></td>
            <td class="small"><?= Helpers::e($l['old_role_name']) ?></td>
            <td class="small"><b><?= Helpers::e($l['new_role_name']) ?></b></td>
            <td class="small"><?= Helpers::e($l['reason'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php use App\Core\Helpers; ?>

<div class="card">
  <h1>Модерация базы знаний</h1>
  <p class="small">Тут находятся записи со статусом <b>pending</b>. Одобрение начисляет автору награду (если настроено).</p>

  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
    <a class="chip" href="<?= BASE_PATH ?>/kb">Назад в базу</a>
    <?php if ($rbac->can('settings.manage')): ?>
      <a class="chip" href="<?= BASE_PATH ?>/admin/settings">Настройки награды</a>
    <?php endif; ?>
  </div>

  <div style="margin-top:10px" class="small">Текущая награда: <b><?= (int)$reward ?>⚡</b></div>
</div>

<div class="card" style="margin-top:16px">
  <h2>Ожидают проверки</h2>
  <table>
    <thead>
      <tr>
        <th>ID</th>
        <th>Заголовок</th>
        <th>Раздел</th>
        <th>Автор</th>
        <th>Создано</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="small">#<?= (int)$r['id'] ?></td>
          <td><a href="<?= BASE_PATH ?>/kb/entry?id=<?= (int)$r['id'] ?>"><b><?= Helpers::e($r['title']) ?></b></a></td>
          <td class="small"><?= Helpers::e($r['section_title'] ?? '-') ?></td>
          <td class="small"><?= Helpers::e($r['author_nick'] ?? '-') ?></td>
          <td class="small"><?= Helpers::e($r['created_at'] ?? '') ?></td>
          <td style="white-space:nowrap">
            <form method="post" action="<?= BASE_PATH ?>/kb/review/action" style="display:inline;margin:0" onsubmit="return confirm('Одобрить запись?');">
              <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="decision" value="approved">
              <button class="btn-ok" type="submit">Одобрить</button>
            </form>
            <form method="post" action="<?= BASE_PATH ?>/kb/review/action" style="display:inline;margin:0" onsubmit="return confirm('Отклонить запись?');">
              <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="decision" value="rejected">
              <button class="btn-danger" type="submit">Отклонить</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="6" class="small">Нет записей на проверке.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

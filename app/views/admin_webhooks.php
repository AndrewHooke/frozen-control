<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Discord вебхуки</h1>
  <p class="small">Настройка рассылок сообщений в Discord через вебхук. Можно создать сколько угодно вебхуков и выбрать, какие действия отправлять в каждый.</p>
</div>

<div class="row" style="margin-top:16px">
  <div class="col card" style="margin:0">
    <h2><?= $hook ? 'Редактирование вебхука' : 'Новый вебхук' ?></h2>
    <form method="post" action="<?= BASE_PATH ?>/admin/webhooks">
      <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
      <?php if ($hook): ?>
        <input type="hidden" name="id" value="<?= (int)$hook['id'] ?>">
      <?php endif; ?>

      <label class="small">Название (необязательно)</label>
      <input name="name" placeholder="например: Логи магазина" value="<?= Helpers::e($hook['name'] ?? '') ?>">

      <div style="height:10px"></div>
      <label class="small">Ссылка вебхука Discord</label>
      <input name="url" placeholder="https://discord.com/api/webhooks/..." value="<?= Helpers::e($hook['url'] ?? '') ?>">

      <div style="height:10px"></div>
      <label class="small">ID ветки (thread_id) — необязательно</label>
      <input name="thread_id" placeholder="например: 123456789012345678" value="<?= Helpers::e($hook['thread_id'] ?? '') ?>">

      <div style="height:10px"></div>
      <label class="small">Статус</label>
      <select name="is_active">
        <option value="1" <?= (!isset($hook['is_active']) || (int)$hook['is_active']===1) ? 'selected' : '' ?>>Включен</option>
        <option value="0" <?= (isset($hook['is_active']) && (int)$hook['is_active']===0) ? 'selected' : '' ?>>Выключен</option>
      </select>

      <div style="height:12px"></div>
      <div class="small" style="margin-bottom:10px">О каких действиях слать сообщения:</div>

      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(260px,1fr));gap:10px">
        <?php foreach ($eventMap as $code => $label): ?>
          <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--line);background:rgba(255,255,255,.04);padding:10px 12px;border-radius:16px">
            <input type="checkbox" name="events[]" value="<?= Helpers::e($code) ?>" style="width:auto;margin-top:4px"
              <?= in_array($code, $selectedEvents ?? [], true) ? 'checked' : '' ?>
            >
            <span>
              <b style="color:var(--text)"><?= Helpers::e($label) ?></b>
              <div class="small"><?= Helpers::e($code) ?></div>
            </span>
          </label>
        <?php endforeach; ?>
      </div>

      <div style="margin-top:14px;display:flex;gap:10px;flex-wrap:wrap">
        <button class="btn-accent" type="submit"><?= $hook ? 'Сохранить' : 'Создать' ?></button>
        <?php if ($hook): ?>
          <a class="chip" href="<?= BASE_PATH ?>/admin/webhooks">Отмена</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <div class="col card" style="margin:0">
    <h2>Список вебхуков</h2>
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Название</th>
          <th>Статус</th>
          <th>События</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="small">#<?= (int)$r['id'] ?></td>
            <td>
              <div style="font-weight:800"><?= Helpers::e($r['name'] ?? ('Webhook #'.(int)$r['id'])) ?></div>
              <div class="small">Создал: <?= Helpers::e($r['created_by_nick'] ?? '-') ?></div>
              <?php if (!empty($r['thread_id'])): ?>
                <div class="small">Ветка: <?= Helpers::e((string)$r['thread_id']) ?></div>
              <?php endif; ?>
            </td>
            <td><?= (int)$r['is_active'] ? 'Включен' : 'Выключен' ?></td>
            <td class="small">
              <?php $evs = $eventsById[(int)$r['id']] ?? []; ?>
              <?php if ($evs): ?>
                <?= Helpers::e(implode(', ', array_map(fn($c)=>($eventMap[$c] ?? $c), $evs))) ?>
              <?php else: ?>
                -
              <?php endif; ?>
            </td>
            <td style="white-space:nowrap">
              <a class="chip" href="<?= BASE_PATH ?>/admin/webhooks?id=<?= (int)$r['id'] ?>">Изменить</a>
              <form method="post" action="<?= BASE_PATH ?>/admin/webhooks/delete" style="display:inline;margin:0" onsubmit="return confirm('Удалить вебхук?');">
                <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn-danger" type="submit">Удалить</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="5" class="small">Пока нет вебхуков.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php use App\Core\Helpers; ?>

<div class="card">
  <h1>Разделы базы знаний</h1>
  <p class="small">Создание/переименование/удаление разделов.</p>
  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
    <a class="chip" href="<?= BASE_PATH ?>/kb">Назад в базу</a>
  </div>
</div>

<div class="row" style="margin-top:16px">
  <div class="col card" style="margin:0">
    <h2>Новый раздел</h2>
    <form method="post" action="<?= BASE_PATH ?>/kb/sections/action">
      <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
      <input type="hidden" name="action" value="create">
      <label class="small">Название</label>
      <input name="title" maxlength="120" placeholder="например: Правила / Гайды / Процедуры">
      <div style="height:10px"></div>
      <label class="small">Порядок (sort_order)</label>
      <input name="sort_order" type="number" value="0">
      <label class="chk" style="margin-top:10px">
        <input type="checkbox" name="is_private_view" value="1">
        <span>Приватный просмотр (только авторизованные с правом просмотра скрытых записей)</span>
      </label>
      <div style="margin-top:14px">
        <button class="btn-accent" type="submit">Создать</button>
      </div>
    </form>
  </div>

  <div class="col card" style="margin:0">
    <h2>Существующие разделы</h2>
    <table>
      <thead>
        <tr><th>ID</th><th>Название</th><th>Порядок</th><th>Доступ</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="small">#<?= (int)$r['id'] ?></td>
            <td colspan="3">
              <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-start">
                <form method="post" action="<?= BASE_PATH ?>/kb/sections/action" style="margin:0;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-start;flex:1">
                  <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                  <input type="hidden" name="action" value="rename">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <input name="title" maxlength="120" value="<?= Helpers::e($r['title']) ?>" style="min-width:240px;flex:1">
                  <input name="sort_order" type="number" value="<?= (int)$r['sort_order'] ?>" style="width:140px">
                  <label class="chk" style="margin:0;min-height:42px">
                    <input type="checkbox" name="is_private_view" value="1" <?= (int)($r['is_private_view'] ?? 1) === 1 ? 'checked' : '' ?>>
                    <span>Приватный просмотр</span>
                  </label>
                  <button class="btn-accent" type="submit">Сохранить</button>
                </form>

                <form method="post" action="<?= BASE_PATH ?>/kb/sections/action" style="margin:0" onsubmit="return confirm('Удалить раздел? Все записи внутри будут удалены.');">
                  <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="btn-danger" type="submit">Удалить</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="5" class="small">Разделов пока нет.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

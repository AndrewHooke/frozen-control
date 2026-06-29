<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Редактирование страницы</h1>
  <form method="post" action="<?= BASE_PATH ?>/server/edit">
    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
    <label class="small">Заголовок</label>
    <input name="title" required value="<?= Helpers::e($page['title']) ?>">
    <div style="margin-top:10px">
      <label class="small">Контент (HTML)</label>
      <textarea name="content" style="min-height:240px" required><?= Helpers::e($page['content']) ?></textarea>
      <p class="small">Да, это HTML. Если хочешь Markdown — скажи, переделаю.</p>
    </div>
    <div style="margin-top:10px;display:flex;gap:10px;flex-wrap:wrap">
      <button class="btn-accent">Сохранить</button>
      <a href="<?= BASE_PATH ?>/server">Назад</a>
    </div>
  </form>
</div>

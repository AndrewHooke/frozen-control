<?php use App\Core\Helpers; ?>
<div class="card">
  <h1><?= Helpers::e($page['title']) ?></h1>
  <div><?= $page['content'] ?></div>

  <?php if ($rbac->can('server.edit')): ?>
    <hr>
    <a class="badge" href="<?= BASE_PATH ?>/server/edit">✏️ Редактировать</a>
  <?php endif; ?>
</div>

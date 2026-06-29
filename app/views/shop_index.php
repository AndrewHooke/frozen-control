<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Магазин</h1>
  <p class="small">Покупка списывает баллы и пишет лог в экономику.</p>
  <?php if ($rbac->can('shop.manage')): ?>
    <div style="margin:10px 0">
      <a class="badge" href="<?= BASE_PATH ?>/shop/edit">➕ Добавить товар</a>
    </div>
  <?php endif; ?>
</div>

<div class="shop-grid">
  <?php foreach ($items as $it): ?>
    <div class="card shop-card">
      <?php if (!empty($it['image_url'])): ?>
        <div class="shop-thumb" style="background-image:url('<?= Helpers::e($it['image_url']) ?>')"></div>
      <?php else: ?>
        <div class="shop-thumb shop-thumb-empty">Нет фото</div>
      <?php endif; ?>

      <div class="shop-body">
        <div class="shop-head">
          <div class="shop-title"><?= Helpers::e($it['title']) ?></div>
          <div class="badge"><b style="color:var(--text)"><?= (int)$it['price'] ?></b> ⚡</div>
        </div>

        <?php if (!empty($it['description'])): ?>
          <div class="shop-desc small"><?= nl2br(Helpers::e($it['description'])) ?></div>
        <?php endif; ?>

        <div class="shop-foot">
          <span class="small">Статус: <?= (int)$it['is_active'] ? 'Активен' : 'Выключен' ?></span>
          <span style="flex:1"></span>

          <?php if ($rbac->can('shop.buy') && (int)$it['is_active']): ?>
            <form method="post" action="<?= BASE_PATH ?>/shop/buy" style="margin:0">
              <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
              <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
              <button class="btn-ok">Купить</button>
            </form>
          <?php endif; ?>

          <?php if ($rbac->can('shop.manage')): ?>
            <a class="chip" href="<?= BASE_PATH ?>/shop/edit?id=<?= (int)$it['id'] ?>">Изменить</a>
            <form method="post" action="<?= BASE_PATH ?>/shop/delete" style="margin:0">
              <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
              <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
              <button class="btn-danger" type="submit">Удалить</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if (!$items): ?>
    <div class="card">Пусто</div>
  <?php endif; ?>
</div>

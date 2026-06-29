<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Премии</h1>

  <?php if ($rbac->can('bonus.request')): ?>
    <hr>
    <h2>Запросить премию</h2>
    <form method="post" action="<?= BASE_PATH ?>/bonuses/request">
      <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
      <div class="row">
        <div class="col">
          <label class="small">Сумма (баллы)</label>
          <input name="amount" type="number" min="1" required>
        </div>
        <div class="col">
          <label class="small">Комментарий (необязательно)</label>
          <input name="comment" placeholder="за что/почему">
        </div>
      </div>
      <br>
      <button class="btn-accent">Отправить</button>
    </form>
  <?php endif; ?>
</div>
<br>
<div class="card">
  <h2>Мои запросы</h2>
  <table>
    <thead><tr><th>Когда</th><th>Сумма</th><th>Статус</th><th>Итог</th><th>Комментарий</th></tr></thead>
    <tbody>
      <?php foreach ($mine as $b): ?>
        <tr>
          <td class="small"><?= Helpers::e($b['created_at']) ?></td>
          <td><?= (int)$b['amount_requested'] ?></td>
          <td><?= Helpers::e($b['status']) ?></td>
          <td><?= $b['amount_final']!==null ? (int)$b['amount_final'] : '-' ?></td>
          <td class="small"><?= Helpers::e($b['reviewer_comment'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mine): ?><tr><td colspan="5" class="small">Пусто</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<br>
<?php if ($rbac->can('bonus.review')): ?>
  <div class="card">
    <h2>Ожидают решения</h2>
    <table>
      <thead><tr><th>Когда</th><th>Кто</th><th>Запрос</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($pending as $b): ?>
          <tr>
            <td class="small"><?= Helpers::e($b['created_at']) ?></td>
            <td><a href="<?= BASE_PATH ?>/staff/profile?nick=<?= urlencode($b['nick']) ?>"><?= Helpers::e($b['nick']) ?></a></td>
            <td><?= (int)$b['amount_requested'] ?></td>
            <td><a href="<?= BASE_PATH ?>/bonuses/review?id=<?= (int)$b['id'] ?>">Рассмотреть</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$pending): ?><tr><td colspan="4" class="small">Пусто</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

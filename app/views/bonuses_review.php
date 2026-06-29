<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Рассмотрение премии</h1>
  <p class="small">
    Заявка #<?= (int)$b['id'] ?> ·
    Сотрудник: <a href="<?= BASE_PATH ?>/staff/profile?nick=<?= urlencode($b['nick']) ?>"><?= Helpers::e($b['nick']) ?></a> ·
    Запрошено: <b><?= (int)$b['amount_requested'] ?></b>
  </p>

  <form method="post" action="<?= BASE_PATH ?>/bonuses/review?id=<?= (int)$b['id'] ?>">
    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
    <div class="row">
      <div class="col">
        <label class="small">Итоговая сумма (можно изменить)</label>
        <input name="amount_final" type="number" min="0" value="<?= (int)$b['amount_requested'] ?>" required>
      </div>
      <div class="col">
        <label class="small">Комментарий</label>
        <input name="comment" placeholder="почему так" value="<?= Helpers::e($b['reviewer_comment'] ?? '') ?>">
      </div>
    </div>
    <div style="margin-top:10px;display:flex;gap:10px;flex-wrap:wrap">
      <button class="btn-ok" name="decision" value="approved">Одобрить</button>
      <button class="btn-danger" name="decision" value="rejected">Отклонить</button>
      <a class="chip" href="<?= BASE_PATH ?>/bonuses">Назад</a>
    </div>
  </form>
</div>

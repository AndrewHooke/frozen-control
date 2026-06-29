<?php use App\Core\Helpers; ?>

<div class="card">
  <h1>Настройки</h1>
  <p class="small">Глобальные настройки панели.</p>
  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
    <a class="chip" href="<?= BASE_PATH ?>/admins">Назад</a>
  </div>
</div>

<div class="card" style="margin-top:16px">
  <h2>База знаний</h2>
  <form method="post" action="<?= BASE_PATH ?>/admin/settings">
    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
    <label class="small">Награда за одобренную запись (⚡)</label>
    <input name="kb_reward_amount" type="number" value="<?= (int)$reward ?>" min="0">
    <div class="small" style="margin-top:8px">Награда начисляется 1 раз при первом одобрении записи (если у записи reward_paid=0).</div>
    <div style="margin-top:14px">
      <button class="btn-accent" type="submit">Сохранить</button>
    </div>
  </form>
</div>

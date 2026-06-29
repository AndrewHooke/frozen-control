<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Вход</h1>
  <form method="post" action="<?= BASE_PATH ?>/login">
    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
    <div class="row">
      <div class="col">
        <label class="small">Игровой ник</label>
        <input name="nick" autocomplete="username" required>
      </div>
      <div class="col">
        <label class="small">Пароль</label>
        <input name="password" type="password" autocomplete="current-password" required>
      </div>
    </div>
    <div style="margin-top:10px">
      <button class="btn-accent">Войти</button>
    </div>
    <p class="small" style="margin-top:10px">
      Если у тебя ещё нет пароля, попроси у того, кто добавлял тебя, ссылку регистрации/сброса.
    </p>
  </form>
</div>

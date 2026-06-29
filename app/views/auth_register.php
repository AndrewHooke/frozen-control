<?php use App\Core\Helpers; ?>
<div class="card">
  <h1><?= $mode === 'reset' ? 'Новый пароль' : 'Регистрация' ?></h1>
  <p class="small">Аккаунт: <b><?= Helpers::e($u['nick']) ?></b></p>
  <form method="post" action="<?= $mode === 'reset' ? (BASE_PATH.'/reset?token='.urlencode($token)) : (BASE_PATH.'/register?token='.urlencode($token)) ?>">
    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
    <div class="row">
      <div class="col">
        <label class="small">Новый пароль</label>
        <input name="password" type="password" autocomplete="new-password" required minlength="6">
      </div>
      <div class="col">
        <label class="small">Discord (необязательно)</label>
        <input name="discord" placeholder="например: user#1234 или user">
      </div>
    </div>
    <div style="margin-top:10px">
      <button class="btn-accent"><?= $mode === 'reset' ? 'Сохранить пароль' : 'Зарегистрироваться' ?></button>
    </div>
  </form>
</div>

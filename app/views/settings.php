<?php use App\Core\Helpers; ?>

<h1 style="margin:0 0 12px 0">Настройки</h1>
<p class="muted" style="margin-top:0">Персональные настройки интерфейса.</p>

<div style="display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(360px,1fr));align-items:start">
  <div class="card">
    <h3 style="margin:0 0 10px 0">Тема оформления</h3>
    <p class="muted" style="margin-top:0">Настройка применяется сразу и сохраняется в браузере.</p>

    <div class="theme-box" data-theme-box>
      <div class="theme-box__opts" role="radiogroup" aria-label="Тема">
        <button type="button" class="theme-opt" data-theme-set="light" role="radio" aria-checked="false">☀️ Светлая</button>
        <button type="button" class="theme-opt" data-theme-set="dark" role="radio" aria-checked="false">🌙 Тёмная</button>
        <button type="button" class="theme-opt" data-theme-set="system" role="radio" aria-checked="true">🖥️ Система</button>
      </div>
    </div>
  </div>

  <div class="card">
    <h3 style="margin:0 0 10px 0">Логи Minecraft</h3>
    <form method="post" action="<?= BASE_PATH ?>/settings">
      <?= $csrf->field() ?>

      <div class="form-row">
        <label for="logs_ui"><b>Вид страницы /logs</b></label>
        <select id="logs_ui" name="logs_ui" class="input">
          <option value="classic" <?= (($settings['logs_ui'] ?? '')==='classic')?'selected':'' ?>>Классический (таблица, как раньше)</option>
          <option value="compact" <?= (($settings['logs_ui'] ?? '')==='compact')?'selected':'' ?>>Компактный (карточки, новый)</option>
        </select>
      </div>

      <div class="actions" style="margin-top:14px">
        <button class="primary" type="submit">Сохранить</button>
      </div>
    </form>
  </div>
</div>

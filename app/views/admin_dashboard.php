<?php
use App\Core\Helpers;
function h($s){ return Helpers::e((string)$s); }
?>

<div class="card">
  <h1>Админ</h1>
  <p class="small">Разделы доступны по правам. Ссылки ниже показываются только если у тебя есть доступ.</p>

  <hr>

  <div class="row">
    <?php if ($rbac->can('roles.manage') || $rbac->can('perms.manage') || $rbac->can('role.grant')): ?>
      <div class="card">
        <h2>Роли и права</h2>
        <div style="display:flex; gap:10px; flex-wrap:wrap">
          <?php if ($rbac->can('roles.manage')): ?><a class="btn ghost" href="<?= BASE_PATH ?>/roles">Роли</a><?php endif; ?>
          <?php if ($rbac->can('perms.manage')): ?><a class="btn ghost" href="<?= BASE_PATH ?>/users/perms">Права пользователей</a><?php endif; ?>
          <?php if ($rbac->can('roles.logs')): ?><a class="btn ghost" href="<?= BASE_PATH ?>/roles/logs">Логи ролей</a><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($rbac->can('webhooks.manage')): ?>
      <div class="card">
        <h2>Discord вебхуки</h2>
        <a class="btn ghost" href="<?= BASE_PATH ?>/admin/webhooks">Настройка</a>
      </div>
    <?php endif; ?>

    <?php if ($rbac->can('roles.pay.manage')): ?>
      <div class="card">
        <h2>Оплата ролей</h2>
        <a class="btn ghost" href="<?= BASE_PATH ?>/roles/pay">Настройки</a>
      </div>
    <?php endif; ?>

    <?php if ($rbac->can('settings.manage')): ?>
      <div class="card">
        <h2>Настройки панели</h2>
        <a class="btn ghost" href="<?= BASE_PATH ?>/admin/settings">Открыть</a>
      </div>
    <?php endif; ?>

    <?php if ($rbac->can('logs.manage')): ?>
      <div class="card">
        <h2>Minecraft логи</h2>
        <div style="display:flex; gap:10px; flex-wrap:wrap">
          <a class="btn ghost" href="<?= BASE_PATH ?>/logs">Просмотр логов</a>
          <a class="btn ghost" href="<?= BASE_PATH ?>/logs/manage">Управление (сводки/удаление)</a>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

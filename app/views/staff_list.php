<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Состав</h1>

  <?php if ($rbac->can('staff.add')): ?>
    <div class="actions-row" style="margin:8px 0 4px">
      <button class="btn-accent" type="button" onclick="document.getElementById('addStaffPanel').classList.toggle('hidden')">Добавить сотрудника</button>
    </div>
  <?php endif; ?>

  <?php if ($rbac->can('staff.add')): ?>
    <div id="addStaffPanel" class="hidden">
    <hr>
    <h2>Добавить сотрудника</h2>
    <form method="post" action="<?= BASE_PATH ?>/staff/add">
      <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
      <div class="row">
        <div class="col">
          <label class="small">Игровой ник</label>
          <input name="nick" required>
        </div>
        <div class="col">
          <label class="small">Discord (необязательно)</label>
          <input name="discord" placeholder="например: name#1234">
          <div class="small" style="margin-top:8px">Роль назначится автоматически: самая низкая по приоритету.</div>
        </div>
      </div>
      <div style="margin-top:12px">
        <button class="btn-ok" type="submit">Добавить</button>
      </div>
    </form>

  </div>
  <?php endif; ?>
</div>
<br>
<div class="staff-grid">
  <?php foreach ($users as $u): ?>
    <div class="card staff-card">
      <div class="staff-top">
        <img class="skin-full" src="<?= BASE_PATH ?>/public/img/skin_body.php?nick=<?= urlencode($u['nick']) ?>" alt="">
        <div class="staff-info">
          <div class="staff-nick">
            <a href="<?= BASE_PATH ?>/staff/profile?nick=<?= urlencode($u['nick']) ?>"><?= Helpers::e($u['nick']) ?></a>
          </div>

          <div class="staff-lines">
            <div class="line"><span class="dot blue"></span> Роль: <b style="color:var(--text)"><?= Helpers::e($u['role_name']) ?></b></div>
            <div class="line"><span class="dot green"></span> Баланс: <b style="color:var(--text)"><?= (int)$u['points'] ?> баллов</b></div>
            <div class="line"><span class="dot red"></span> Выговоров: <b style="color:var(--text)"><?= (int)$u['warnings_current'] ?>/3</b></div>
            <div class="line"><span class="dot"></span> Discord: <b style="color:var(--text)"><?= Helpers::e($u['discord'] ?? 'не привязан') ?></b></div>
          </div>

            <div class="staff-actions">
            <?php if ($rbac->can('points.manage') && $rbac->canAffectUser((int)$u['id']) && (int)$auth->user()['id'] !== (int)$u['id']): ?>
              <?php $fid = "p".$u['id']; ?>
              <form id="<?= $fid ?>" method="post" action="<?= BASE_PATH ?>/economy/adjust" style="display:none">
                <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="delta" value="">
                <input type="hidden" name="reason" value="">
              </form>
              <div class="actions-row">
                <button class="btn-ok" type="button" onclick="frozenAction('<?= $fid ?>','points')">Изменить баллы</button>
              </div>
            <?php endif; ?>

            <?php if ($rbac->can('warnings.manage') && $rbac->canAffectUser((int)$u['id']) && (int)$auth->user()['id'] !== (int)$u['id']): ?>
              <?php $fa = "wa".$u['id']; $fr="wr".$u['id']; ?>
              <form id="<?= $fa ?>" method="post" action="<?= BASE_PATH ?>/warnings/action" style="display:none">
                <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="reason" value="">
              </form>
              <form id="<?= $fr ?>" method="post" action="<?= BASE_PATH ?>/warnings/action" style="display:none">
                <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="reason" value="">
              </form>
              <div class="actions-row">
                <button class="btn-danger" type="button" onclick="frozenAction('<?= $fa ?>','warn_add')">Выговор</button>
                <button class="btn-danger" type="button" onclick="frozenAction('<?= $fr ?>','warn_remove')">Снять выговор</button>
              </div>
            <?php endif; ?>
          </div>

        </div>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if (!$users): ?>
    <div class="card">Пусто</div>
  <?php endif; ?>
</div>

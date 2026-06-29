<?php use App\Core\Helpers; ?>
<div class="card">
  <h1>Резерв</h1>
  <p class="small">Сотрудники в резерве. Баллы сохранены, текущие выговоры обнулены (история в профиле).</p>
</div>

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
            <div class="line"><span class="dot red"></span> Статус: <b style="color:var(--text)">Резерв</b></div>
          </div>

          <div class="staff-actions">
            <div class="actions-row">
              <a class="chip" href="<?= BASE_PATH ?>/staff/profile?nick=<?= urlencode($u['nick']) ?>">Открыть профиль</a>
              <?php if ($rbac->can('staff.move_reserve')): ?>
                <?php $fm = "back".$u['id']; ?>
                <form id="<?= $fm ?>" method="post" action="<?= BASE_PATH ?>/staff/move" style="display:none">
                  <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="to" value="active">
                  <input type="hidden" name="reason" value="Возврат в актив">
                </form>
                <button class="btn-ok" type="button" onclick="document.getElementById('<?= $fm ?>').submit()">Вернуть в актив</button>
              <?php endif; ?>

              <?php if ($rbac->can('staff.delete')): ?>
                <?php $fd = 'del'.$u['id']; ?>
                <form id="<?= $fd ?>" method="post" action="<?= BASE_PATH ?>/staff/delete" style="display:none">
                  <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                </form>
                <button class="btn-danger" type="button" onclick="if(confirm('Удалить сотрудника? (мягко)')) document.getElementById('<?= $fd ?>').submit()">Удалить</button>
              <?php endif; ?>
            </div>
          </div>

        </div>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if (!$users): ?>
    <div class="card">Пусто</div>
  <?php endif; ?>
</div>

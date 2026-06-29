<?php use App\Core\Helpers; ?>
<div class="card">
  <div class="profile" style="justify-content:space-between">
    <div class="profile" style="gap:18px">
      <img class="avatar big" src="<?= BASE_PATH ?>/public/img/skin_head.php?nick=<?= urlencode($u['nick']) ?>" alt="">
      <div style="min-width:0">
        <h1 style="margin:0"><?= Helpers::e($u['nick']) ?></h1>
        <div class="small" style="margin-top:6px;white-space:normal;overflow-wrap:anywhere">
          Роль: <b style="color:var(--text)"><?= Helpers::e($u['role_name']) ?></b>
          · Статус: <b style="color:var(--text)"><?= $u['status']==='reserve'?'Резерв':'Актив' ?></b>
        </div>
        <div class="tabs" style="margin-top:12px">
          <span class="badge">💰 <b style="color:var(--text)"><?=(int)$u['points']?></b> баллов</span>
          <span class="badge">🛑 <b style="color:var(--text)"><?=(int)$u['warnings_current']?></b>/3 выговоров</span>
          <span class="badge">🎧 Discord: <b style="color:var(--text)"><?= Helpers::e($u['discord'] ?? 'не привязан') ?></b></span>
        </div>
      </div>
    </div>
  </div>
</div>
<br>
<div class="card" data-tabs>
  <div class="tabs">
    <button class="tabbtn active" type="button" data-tab-btn="profile">Профиль</button>
    <button class="tabbtn" type="button" data-tab-btn="points">Баллы</button>
    <button class="tabbtn" type="button" data-tab-btn="warnings">Выговоры</button>
    <?php if (($rbac->can('role.grant') || $rbac->can('staff.add') || $rbac->can('staff.move_reserve') || $rbac->can('staff.delete')) && $rbac->canAffectUser((int)$u['id']) && (int)$auth->user()['id'] !== (int)$u['id']): ?>
      <button class="tabbtn" type="button" data-tab-btn="admin">Админ</button>
    <?php endif; ?>
    <?php if ($auth->user() && (int)$auth->user()['id'] === (int)$u['id']): ?>
      <button class="tabbtn" type="button" data-tab-btn="settings">Настройки</button>
    <?php endif; ?>
  </div>

  <!-- Профиль -->
  <div class="tab-pane" data-tab-pane="profile">
    <h2>Коротко</h2>
    <hr>
    <div class="row">
      <div class="col">
        <div class="small">Ник</div>
        <div><b><?= Helpers::e($u['nick']) ?></b></div>
      </div>
      <div class="col">
        <div class="small">Роль</div>
        <div><b><?= Helpers::e($u['role_name']) ?></b></div>
      </div>
      <div class="col">
        <div class="small">Discord</div>
        <div><b><?= Helpers::e($u['discord'] ?? 'не привязан') ?></b></div>
      </div>
    </div>

    <?php if ($u['status']==='reserve'): ?>
      <hr>
      <div class="flash">Этот сотрудник сейчас в резерве.</div>
    <?php endif; ?>
  </div>

  <!-- Баллы -->
  <div class="tab-pane hidden" data-tab-pane="points">
    <h2>Баланс</h2>
    <?php if ($rbac->can('points.manage') && $auth->user() && (int)$auth->user()['id'] !== (int)$u['id'] && $rbac->canAffectUser((int)$u['id'])): ?>
      <hr>
      <h2>Изменить баллы</h2>
      <form method="post" action="<?= BASE_PATH ?>/economy/adjust">
        <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
        <div class="row">
          <div class="col">
            <label class="small">Сумма</label>
            <input type="number" name="delta" value="0" required>
            <div class="small" style="margin-top:8px">Положительное = выдать, отрицательное = снять.</div>
          </div>
          <div class="col">
            <label class="small">Причина</label>
            <input name="reason" required placeholder="например: премия / штраф">
          </div>
        </div>
        <div style="margin-top:12px"><button class="btn-ok" type="submit">Применить</button></div>
      </form>
    <?php endif; ?>
    <?php if ($rbac->can('points.manage') && $auth->user() && (int)$auth->user()['id'] !== (int)$u['id'] && $rbac->canAffectUser((int)$u['id'])): ?>
      <hr>
      <h2>Фиксация онлайна</h2>
      <?php
        $total = (int)($u['online_minutes'] ?? 0);
        $d = intdiv($total, 1440);
        $h = intdiv($total % 1440, 60);
        $mi = $total % 60;
      ?>
      <div class="small">Текущий зафиксированный онлайн: <b style="color:var(--text)"><?= $d ?>д <?= $h ?>ч <?= $mi ?>м</b></div>
      <form method="post" action="<?= BASE_PATH ?>/staff/online" style="margin-top:12px">
        <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
        <div class="row">
          <div class="col">
            <label class="small">Дни</label>
            <input type="number" name="online_days" min="0" value="<?= $d ?>" required>
          </div>
          <div class="col">
            <label class="small">Часы</label>
            <input type="number" name="online_hours" min="0" max="23" value="<?= $h ?>" required>
          </div>
          <div class="col">
            <label class="small">Минуты</label>
            <input type="number" name="online_mins" min="0" max="59" value="<?= $mi ?>" required>
          </div>
        </div>
        <div class="small" style="margin-top:10px">
          Если новое значение меньше старого — просто обновим онлайн без начислений.<br>
          Если больше — начислим баллы за разницу (минуты округляются: &lt;30 → 0ч, ≥30 → 1ч).
        </div>
        <label class="chk" style="margin-top:10px">
          <input type="checkbox" name="skip_pay" value="1">
          <span>Обновить онлайн <b>без выплаты зарплаты</b></span>
        </label>
        <div style="margin-top:12px"><button class="btn-ok" type="submit">Зафиксировать</button></div>
      </form>
    <?php endif; ?>
    <hr>
    <h2>История операций по баллам<h2>

    <?php if (!empty($economyLogs)): ?>
      <table>
        <thead><tr><th>Когда</th><th>Сумма</th><th>Кто</th><th>Причина</th></tr></thead>
        <tbody>
          <?php foreach ($economyLogs as $l): ?>
            <tr>
              <td class="small"><?= Helpers::e($l['created_at']) ?></td>
              <td><b><?= (int)$l['delta'] ?></b></td>
              <td><?= Helpers::e($l['actor_nick']) ?></td>
              <td><?= Helpers::e($l['reason']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <div class="small">Пусто или нет доступа.</div>
    <?php endif; ?>
  </div>

  <!-- Выговоры -->
  <div class="tab-pane hidden" data-tab-pane="warnings">
    <h2>Выговоры</h2>

    <?php if ($rbac->can('warnings.manage') && $auth->user() && (int)$auth->user()['id'] !== (int)$u['id'] && $rbac->canAffectUser((int)$u['id'])): ?>
      <hr>
      <div class="row">
        <div class="col">
          <form method="post" action="<?= BASE_PATH ?>/warnings/action">
            <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <div class="row">
              <div class="col">
                <label class="small">Действие</label>
                <select name="action">
                  <option value="add">Выдать</option>
                  <option value="remove">Снять выговор</option>
                </select>
              </div>
              <div class="col">
                <label class="small">Причина</label>
                <input name="reason" required placeholder="например: нарушение / снятие">
              </div>
            </div>
            <div style="margin-top:12px">
              <button class="btn-danger">Применить</button>
            </div>
          </form>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($rbac->can('warnings.logs')): ?>
      <hr>
      <h2>Логи выговоров</h2>
      <table>
        <thead><tr><th>Когда</th><th>Действие</th><th>Кто</th><th>Причина</th></tr></thead>
        <tbody>
          <?php foreach ($warnLogs as $w): ?>
            <tr>
              <td class="small"><?= Helpers::e($w['created_at']) ?></td>
              <td><b><?= $w['action']==='add' ? 'Выдан' : 'Снят' ?></b></td>
              <td><?= Helpers::e($w['actor_nick']) ?></td>
              <td><?= Helpers::e($w['reason']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$warnLogs): ?><tr><td colspan="4" class="small">Пусто</td></tr><?php endif; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <!-- Админ -->
  <div class="tab-pane hidden" data-tab-pane="admin">
    <h2>Админ-действия</h2>
    <?php if ($rbac->can('role.grant') && $auth->user() && (int)$auth->user()['id'] !== (int)$u['id']): ?>
      <hr>
      <form method="post" action="<?= BASE_PATH ?>/roles/edit">
        <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
        <div class="row">
          <div class="col">
            <label class="small">Выдать роль</label>
            <select name="role_id">
              <?php foreach ($roles as $r): ?>
                <?php if ($rbac->canGrantRole((int)$r['id'])): ?>
                  <option value="<?= (int)$r['id'] ?>" <?= ((int)$r['id']==(int)$u['role_id'])?'selected':'' ?>><?= Helpers::e($r['name']) ?> (<?= Helpers::e($r['code']) ?>)</option>
                <?php endif; ?>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col">
            <label class="small">Причина (необязательно)</label>
            <input name="reason" placeholder="например: повышение / перевод">
          </div>
        </div>
        <div style="margin-top:12px"><button class="btn-accent">Сохранить роль</button></div>
      </form>
    <?php endif; ?>

    <?php if ($rbac->can('staff.reset_password') && $auth->user() && (int)$auth->user()['id'] !== (int)$u['id']): ?>
  <hr>
  <h2>Сброс пароля</h2>
  <form method="post" action="<?= BASE_PATH ?>/staff/resetlink">
    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
    <button class="btn-accent" type="submit">Сгенерировать ссылку сброса</button>
  </form>
  <?php if ($resetLink): ?>
    <div class="code" style="margin-top:12px"><?= Helpers::e($resetLink) ?></div>
  <?php endif; ?>
<?php endif; ?>

<?php if ($rbac->can('roles.logs')): ?>
  <hr>
  <h2>Логи ролей</h2>
  <table>
    <thead><tr><th>Когда</th><th>Кто</th><th>Было</th><th>Стало</th><th>Причина</th></tr></thead>
    <tbody>
      <?php foreach (($roleLogs ?? []) as $l): ?>
        <tr>
          <td class="small"><?= Helpers::e($l['created_at']) ?></td>
          <td><?= Helpers::e($l['actor_nick']) ?></td>
          <td><?= Helpers::e($l['old_role_name']) ?></td>
          <td><?= Helpers::e($l['new_role_name']) ?></td>
          <td class="small"><?= Helpers::e($l['reason'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($roleLogs)): ?><tr><td colspan="5" class="small">Пусто</td></tr><?php endif; ?>
    </tbody>
  </table>
<?php endif; ?>

    <?php if ($rbac->can('staff.add') && $registerLink): ?>
      <hr>
      <h2>Регистрация сотрудника</h2>
      <div class="code"><?= Helpers::e($registerLink) ?></div>
    <?php endif; ?>

    <?php if ($rbac->can('staff.reset_password') && $resetLink): ?>
      <hr>
      <h2>Сброс пароля</h2>
      <div class="code"><?= Helpers::e($resetLink) ?></div>
    <?php endif; ?>

    <?php if ($rbac->can('staff.move_reserve') && $auth->user() && (int)$auth->user()['id'] !== (int)$u['id']): ?>
      <hr>
      <h2>Статус</h2>
      <form method="post" action="<?= BASE_PATH ?>/staff/move">
        <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
        <div class="row">
          <div class="col">
            <label class="small">Куда</label>
            <select name="to">
              <option value="active" <?= $u['status']==='active'?'selected':'' ?>>Актив</option>
              <option value="reserve" <?= $u['status']==='reserve'?'selected':'' ?>>Резерв</option>
            </select>
          </div>
          <div class="col">
            <label class="small">Причина</label>
            <input name="reason" required placeholder="например: отпуск / снятие">
          </div>
        </div>
        <div style="margin-top:12px"><button class="btn-danger">Применить</button></div>
      </form>
    <?php endif; ?>
  </div>

  <!-- Настройки -->
  <div class="tab-pane hidden" data-tab-pane="settings">
    <h2>Настройки профиля</h2>
    <form method="post" action="<?= BASE_PATH ?>/staff/discord">
      <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
      <div class="row">
        <div class="col">
          <label class="small">Discord-ник</label>
          <input name="discord" value="<?= Helpers::e($u['discord'] ?? '') ?>" placeholder="например: name#1234 или name">
          <div class="small" style="margin-top:8px">Оставь пустым, чтобы отвязать.</div>
          <div style="margin-top:12px"><button class="btn-accent" type="submit">Сохранить</button></div>
        </div>
      </div>
    </form>
  </div>
</div>

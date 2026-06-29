<?php
use App\Core\Helpers;
function h($s){ return Helpers::e((string)$s); }

$F = $filters ?? [];
$worlds = $worlds ?? [];
$actions = $actions ?? [];
$byDay = $byDay ?? [];
$top = $top ?? [];
$topTitle = (string)($topTitle ?? '');

$ACTION_LABELS = [
  'login' => 'Вход',
  'logout' => 'Выход',
  'dimension_change' => 'Смена измерения',
  'block_break' => 'Ломание блока',
  'block_place' => 'Постановка блока',
  'item_drop' => 'Выброс предмета',
  'item_pickup' => 'Подбор предмета',
  'chat_local' => 'Чат: локальный',
  'chat_global' => 'Чат: глобальный (!)',
  'chat_mod' => 'Чат: модераторский (#)',
  'pm' => 'ЛС (/m)',
  'command' => 'Команда',
  'death' => 'Смерть',
  'kill' => 'Убийство сущности',
  'inventory_snapshot' => 'Снимок инвентаря',
  'interact' => 'Взаимодействие',
];

$from = $F['from'] ?? '';
$to = $F['to'] ?? '';
$world = $F['world'] ?? '';
$dim = $F['dimension'] ?? '';
$focusDay = $F['focus_day'] ?? ($from ? substr($from,0,10) : '');
$focusAction = $F['focus_action'] ?? ($actions[0] ?? 'block_break');
?>

<div class="card">
  <div class="page-head">
    <div>
      <h1>Логи Minecraft · Управление</h1>
      <div class="sub">Сводки по периоду и точечное удаление. Страница сделана заново.</div>
    </div>
    <div class="row-actions">
      <a class="btn ghost" href="<?= BASE_PATH ?>/logs">Открыть просмотр логов</a>
    </div>
  </div>

  <form method="get" action="<?= BASE_PATH ?>/logs/manage" class="toolbar" style="margin-top:14px">
    <div class="toolbar__item">
      <label class="small">От (MSK)</label>
      <input type="datetime-local" name="from" value="<?= h($from) ?>" step="60">
    </div>
    <div class="toolbar__item">
      <label class="small">До (MSK)</label>
      <input type="datetime-local" name="to" value="<?= h($to) ?>" step="60">
    </div>
    <div class="toolbar__item">
      <label class="small">Мир</label>
      <select name="world">
        <option value="">Все миры</option>
        <?php foreach ($worlds as $w): ?>
          <option value="<?= h($w) ?>" <?= ($world===$w?'selected':'') ?>><?= h($w) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="toolbar__item" style="flex:1;min-width:260px">
      <label class="small">Измерение (часть строки)</label>
      <input type="text" name="dimension" value="<?= h($dim) ?>" placeholder="minecraft:the_nether / msminingworld:mining_world">
    </div>
    <div class="toolbar__item" style="min-width:auto">
      <button class="btn primary" type="submit">Обновить</button>
    </div>
    <div class="toolbar__item" style="min-width:auto">
      <a class="btn ghost" href="<?= BASE_PATH ?>/logs/manage">Сброс</a>
    </div>
  </form>
</div>

<div class="row" style="margin-top:14px">
  <div class="card" style="margin:0">
    <h2>Сводка по дням</h2>
    <?php if (empty($byDay)): ?>
      <div class="hint">За выбранный период данных нет.</div>
    <?php else: ?>
      <div class="hint">Нажми день, чтобы увидеть разбивку по действиям.</div>
      <div style="display:flex;flex-direction:column;gap:10px;margin-top:10px">
        <?php foreach ($byDay as $day => $map): ?>
          <?php $total = array_sum($map); ?>
          <details class="actions-box">
            <summary class="btn ghost"><?= h($day) ?> · всего <b><?= (int)$total ?></b></summary>
            <div class="actions-panel">
              <table class="table" style="margin-top:10px">
                <thead><tr><th>Действие</th><th style="width:120px">Кол-во</th></tr></thead>
                <tbody>
                <?php foreach ($map as $act => $cnt): ?>
                  <tr>
                    <td><?= h($ACTION_LABELS[$act] ?? $act) ?> <span class="hint"><code><?= h($act) ?></code></span></td>
                    <td><b><?= (int)$cnt ?></b></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </details>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="card" style="margin:0">
    <h2>Топ значений</h2>
    <div class="hint">Быстро посмотреть частые значения за выбранный день/действие.</div>

    <form method="get" action="<?= BASE_PATH ?>/logs/manage" class="toolbar" style="margin-top:12px">
      <input type="hidden" name="from" value="<?= h($from) ?>">
      <input type="hidden" name="to" value="<?= h($to) ?>">
      <input type="hidden" name="world" value="<?= h($world) ?>">
      <input type="hidden" name="dimension" value="<?= h($dim) ?>">

      <div class="toolbar__item">
        <label class="small">День (MSK)</label>
        <input type="date" name="focus_day" value="<?= h($focusDay) ?>">
      </div>
      <div class="toolbar__item" style="flex:1;min-width:260px">
        <label class="small">Действие</label>
        <select name="focus_action">
          <?php foreach ($actions as $a): ?>
            <option value="<?= h($a) ?>" <?= ($focusAction===$a?'selected':'') ?>><?= h($ACTION_LABELS[$a] ?? $a) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="toolbar__item" style="min-width:auto">
        <button class="btn" type="submit">Показать</button>
      </div>
    </form>

    <?php if ($topTitle !== ''): ?>
      <div class="small" style="margin-top:12px"><b><?= h($topTitle) ?></b></div>
    <?php endif; ?>

    <?php if (!empty($top)): ?>
      <table class="table" style="margin-top:10px">
        <thead><tr><th>Значение</th><th style="width:120px">Кол-во</th></tr></thead>
        <tbody>
          <?php foreach ($top as $r): ?>
            <tr>
              <td><?= h($r['k'] ?? '') ?></td>
              <td><b><?= (int)($r['cnt'] ?? 0) ?></b></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <div class="hint" style="margin-top:10px">Нет данных.</div>
    <?php endif; ?>
  </div>
</div>

<div class="card" style="margin-top:14px">
  <h2>Удаление записей</h2>
  <div class="hint">Удаление выполняется сразу. Для безопасности нужен хотя бы один узкий фильтр (действие/игрок/поиск/цель/block_id/item_id).</div>

  <form method="post" action="<?= BASE_PATH ?>/logs/manage/delete" class="toolbar" style="margin-top:12px">
    <?= $csrf->field() ?>
    <div class="toolbar__item">
      <label class="small">От (MSK)</label>
      <input type="datetime-local" name="from" value="<?= h($from) ?>" step="60">
    </div>
    <div class="toolbar__item">
      <label class="small">До (MSK)</label>
      <input type="datetime-local" name="to" value="<?= h($to) ?>" step="60">
    </div>
    <div class="toolbar__item">
      <label class="small">Мир</label>
      <select name="world">
        <option value="">Все миры</option>
        <?php foreach ($worlds as $w): ?>
          <option value="<?= h($w) ?>" <?= ($world===$w?'selected':'') ?>><?= h($w) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="toolbar__item" style="flex:1;min-width:260px">
      <label class="small">Измерение</label>
      <input type="text" name="dimension" value="<?= h($dim) ?>">
    </div>

    <div class="toolbar__item">
      <label class="small">Действие</label>
      <select name="action">
        <option value="">Любое</option>
        <?php foreach ($actions as $a): ?>
          <option value="<?= h($a) ?>"><?= h($ACTION_LABELS[$a] ?? $a) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="toolbar__item">
      <label class="small">Игрок (часть ника)</label>
      <input type="text" name="player" placeholder="nick">
    </div>
    <div class="toolbar__item">
      <label class="small">Цель (target содержит)</label>
      <input type="text" name="target" placeholder="ник/сущность">
    </div>
    <div class="toolbar__item">
      <label class="small">Поиск (text/data содержит)</label>
      <input type="text" name="q" placeholder="строка">
    </div>
    <div class="toolbar__item">
      <label class="small">block_id</label>
      <input type="text" name="block_id" placeholder="minecraft:stone">
    </div>
    <div class="toolbar__item">
      <label class="small">item_id</label>
      <input type="text" name="item_id" placeholder="minecraft:diamond">
    </div>

    <div class="toolbar__item" style="min-width:auto">
      <button class="btn btn-danger" type="submit">Удалить</button>
    </div>
  </form>
</div>

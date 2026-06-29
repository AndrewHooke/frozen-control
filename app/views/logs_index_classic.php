<?php
use App\Core\Helpers;

$F = $filters ?? [];
$worlds = $worlds ?? [];
$actions = $actions ?? [];
$iconBase = (string)($config['logs']['item_icon_base_url'] ?? '');
$siteNick = '';
try { $siteNick = (string)($auth->user()['nick'] ?? ''); } catch (\Throwable $e) { $siteNick = ''; }

function h($s){ return Helpers::e((string)$s); }

// Query string builder (важно: array_merge, а не +, чтобы перезаписывать page)
$qs = function(array $extra) use ($F) {
  $p = array_merge($F, $extra);
  // убрать пустые
  foreach ($p as $k=>$v) {
    if (is_array($v)) {
      $v2 = array_values(array_filter(array_map(fn($x)=>trim((string)$x), $v), fn($x)=>$x!==''));
      if (!$v2) unset($p[$k]);
      else $p[$k] = $v2;
    } else {
      if ($v === '' || $v === null) unset($p[$k]);
    }
  }
  return http_build_query($p);
};

$ACTION_LABELS = [
  'login' => 'Вход',
  'logout' => 'Выход',
  'block_break' => 'Ломание блока',
  'block_place' => 'Постановка блока',
  'item_drop' => 'Выброс предмета',
  'item_pickup' => 'Подбор предмета',
  'chat_local' => 'Чат: локальный',
  'chat_global' => 'Чат: глобальный (!)',
  'chat_mod' => 'Чат: модераторский (#)',
  'death' => 'Смерть',
  'kill' => 'Убийство сущности',
  'inventory_snapshot' => 'Снимок инвентаря',
];

$INTERACT_TYPE = [
  0 => 'в воздухе',
  1 => 'по сущности',
  2 => 'по блоку',
];

// минимальный перевод причин смерти (если не нашли — покажем ключ)
$DEATH_TYPES = [
  'fall' => 'Разбился насмерть',
  'lava' => 'Утонул в лаве',
  'inFire' => 'Сгорел заживо',
  'onFire' => 'Сгорел заживо',
  'drown' => 'Утонут',
  'explosion' => 'Взорвался',
  'explosion.player' => 'Взорвался',
  'out_of_world' => 'Упал в пустоту',
  'magic' => 'Умер от магии',
  'starve' => 'Голод',
  'freeze' => 'Замёрз насмерть',
  'hot_floor' => 'Умер от магмы',
  'lightning_bolt' => 'Молния шандарахнула',
  'wither' => 'Умер от иссушения',
  'outsideBorder' => 'Оказался за барьером',
];

function parse_json(?string $s): ?array {
  if (!$s) return null;
  $d = json_decode($s, true);
  return is_array($d) ? $d : null;
}


function exact_record_download_btn(array $r): string {
  $rawRow = json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  if (!is_string($rawRow) || $rawRow === '') return '';
  return '<button type="button" class="btn small download-exact-record" data-row-json="'.h($rawRow).'">Точная запись</button>';
}


function item_icon_src(string $iconBase, string $itemId): ?string {
  $itemId = trim($itemId);
  if ($iconBase === '' || $itemId === '') return null;
  // Ожидаем, что ты будешь хранить файлы как minecraft__stone.png (':' -> '__')
  $fn = str_replace(':', '__', $itemId) . '.png';
  return rtrim($iconBase, '/') . '/' . rawurlencode($fn);
}

function render_inventory(array $items, string $iconBase): string {
  // items: [{slot:int, item:string, count:int, nbt?:string}]
  $bySlot = [];
  foreach ($items as $it) {
    if (!is_array($it)) continue;
    $slot = isset($it['slot']) ? (int)$it['slot'] : null;
    $id = (string)($it['item'] ?? $it['id'] ?? '');
    $cnt = (int)($it['count'] ?? $it['c'] ?? 0);
    $nbt = (string)($it['nbt'] ?? '');
    if ($slot === null || $id === '' || $cnt <= 0) continue;
    $bySlot[$slot] = ['id'=>$id,'count'=>$cnt,'nbt'=>$nbt];
  }

  // Some loggers use different slot ids for armor/offhand.
  $armorMap = [
    'helmet' => [39,103],
    'chest'  => [38,102],
    'legs'   => [37,101],
    'boots'  => [36,100],
  ];
  $offhandSlots = [40,-106];

  $armor = [];
  foreach ($armorMap as $k => $cands) {
    foreach ($cands as $s) {
      if (isset($bySlot[$s])) { $armor[$k] = ['slot'=>$s,'item'=>$bySlot[$s]]; break; }
    }
  }
  $offhand = null;
  foreach ($offhandSlots as $s) {
    if (isset($bySlot[$s])) { $offhand = ['slot'=>$s,'item'=>$bySlot[$s]]; break; }
  }

  $hasSide = (!empty($armor) || $offhand !== null);

  $html = '<div class="mc-inv-wrap">';
  $html .= '<div class="mc-inv">';
  // main (9..35) as 3x9
  for ($row=0;$row<3;$row++){
    $html .= '<div class="mc-row">';
    for ($col=0;$col<9;$col++){
      $slot = 9 + $row*9 + $col;
      $html .= render_slot($slot, $bySlot[$slot] ?? null, $iconBase);
    }
    $html .= '</div>';
  }
  // hotbar (0..8)
  $html .= '<div class="mc-row mc-hotbar">';
  for ($slot=0;$slot<9;$slot++){
    $html .= render_slot($slot, $bySlot[$slot] ?? null, $iconBase);
  }
  $html .= '</div>';
  $html .= '</div>';

  if ($hasSide) {
    $html .= '<div class="mc-inv-side">';
    $order = ['helmet','chest','legs','boots'];
    foreach ($order as $k) {
      $s = $armor[$k]['slot'] ?? ($armorMap[$k][0] ?? 0);
      $it = $armor[$k]['item'] ?? null;
      $html .= '<div class="mc-side-slot">'.render_slot((int)$s, $it, $iconBase).'</div>';
    }
    if ($offhand !== null) {
      $html .= '<div class="mc-side-slot mc-side-offhand">'.render_slot((int)$offhand['slot'], $offhand['item'], $iconBase).'</div>';
    }
    $html .= '</div>';
  }

  $html .= '</div>';
  return $html;
}


function normalize_components_snbt(string $nbt): string {
  $nbt = trim($nbt);
  if ($nbt === '' || $nbt === '{}' || $nbt === '{ }') return '';

  // Если это уже похоже на components-объект 1.21 (есть minecraft:... ключи) — оставим как есть
  if (str_starts_with($nbt, '{') && str_contains($nbt, 'minecraft:')) {
    return $nbt;
  }

  // Попробуем распарсить как JSON (логгер обычно кладёт JSON-строку)
  $arr = json_decode($nbt, true);
  if (is_array($arr)) {
    // Иногда приходят полные данные вида {"components":{...}, ...}
    if (isset($arr['components']) && is_array($arr['components'])) {
      return json_encode($arr['components'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    // Старый формат NBT может содержать Damage
    if (isset($arr['Damage']) && is_numeric($arr['Damage'])) {
      return json_encode(['minecraft:damage' => (int)$arr['Damage']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    if (isset($arr['damage']) && is_numeric($arr['damage'])) {
      return json_encode(['minecraft:damage' => (int)$arr['damage']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    // Если это просто набор полей — попробуем использовать как components напрямую
    return json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  }

  // Фолбэк: вытащить Damage из строки
  if (preg_match('/"Damage"\s*:\s*(\d+)/', $nbt, $m)) {
    return json_encode(['minecraft:damage' => (int)$m[1]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  }
  if (preg_match('/Damage\s*:?\s*(\d+)/', $nbt, $m)) {
    return json_encode(['minecraft:damage' => (int)$m[1]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  }

  // Не смогли понять — не добавляем, чтобы команда не ломалась
  return '';
}


function build_ae2_give_cmd(string $siteNick, array $items): ?string {
  $siteNick = trim($siteNick);
  if ($siteNick === '') return null;

  // аггрегируем по (id + nbt), чтобы сохранялись разные варианты предметов
  $agg = []; // key => ['id'=>..., 'nbt'=>..., 'count'=>N]
  foreach ($items as $it) {
    if (!is_array($it)) continue;
    $id = (string)($it['item'] ?? $it['id'] ?? '');
    $cnt = (int)($it['count'] ?? $it['c'] ?? 0);
    $nbt = trim((string)($it['nbt'] ?? ''));
    $full_nbt = trim((string)($it['full_nbt'] ?? ''));
    if ($nbt === '' && $full_nbt !== '') $nbt = $full_nbt;
    if ($id === '' || $cnt <= 0) continue;
    $k = $id . "\n" . $nbt;
    if (!isset($agg[$k])) $agg[$k] = ['id'=>$id, 'nbt'=>$nbt, 'count'=>0];
    $agg[$k]['count'] += $cnt;
  }

  $parts = [];
  foreach ($agg as $row) {
    $id = (string)($row['id'] ?? '');
    $cnt = (int)($row['count'] ?? 0);
    $nbt = trim((string)($row['nbt'] ?? ''));
    // SNBT: ключи без кавычек ок, но значения со строками — в ""
    // count как 5L
    $idEsc = str_replace('"','\\"',$id);
    $s = '{"#":'.((int)$cnt).'L,"#t":"ae2:i",id:"'.$idEsc.'"';
    // Если в логе есть компоненты предмета (1.21+) — добавим как components:{...}
    // Пример: components:{"minecraft:damage":15}
    $nbt_comp = normalize_components_snbt($nbt);
    if ($nbt_comp !== '') {
      $s .= ',components:' . $nbt_comp;
    }
$s .= '}';
    $parts[] = $s;
  }
  $list = '[' . implode(',', $parts) . ']';
  // Исторически тут делалась замена пустых JSON-массивов "[]" на "{}" (под некоторые компоненты-объекты),
  // но она ломает компоненты, которые по схеме являются списками (например mctech:ae2_cells).
  // Оставляем поведение для совместимости, но ОБЯЗАТЕЛЬНО откатываем ключи-списки обратно в "[]".
  $newList = str_replace(['[]'], ['{}'], $list);
  foreach ([
    'mctech:ae2_cells',
    'mctech:batteries',
    'mctech:modules',
    'ae2:storage_cell_inv',
    'neoforge:cures',
    'effects',
  ] as $listKey) {
    $newList = preg_replace('/"'.preg_quote($listKey,'/').'"\s*:\s*\{\s*\}/', '"'.$listKey.'":[]', $newList);
  }

  return '/give ' . $siteNick . ' ae2:portable_item_cell_1k[ae2:stored_energy=20000.0d,ae2:storage_cell_inv=' . $newList . ']';
}

function render_slot(int $slot, ?array $item, string $iconBase): string {
  $title = "Слот {$slot}";
  $inner = '';
  if ($item) {
    $id = (string)($item['id'] ?? '');
    $cnt = (int)($item['count'] ?? 0);
    $nbt = trim((string)($item['nbt'] ?? ''));
    $title = $id . ' x' . $cnt . " (слот {$slot})";
    if ($nbt !== '' && $nbt !== '{}' && $nbt !== '{ }') {
      $title .= " +NBT";
    }
    $src = item_icon_src($iconBase, $id);
    if ($src) {
      $fallback = rtrim(dirname($src), '/') . '/error.png';
      $inner .= '<img class="mc-item" src="'.h($src).'" alt="'.h($id).'" onerror="this.onerror=null;this.src=\''.h($fallback).'\';">';
    } else {
      // fallback: текст
      $inner .= '<div class="mc-item-txt">'.h($id).'</div>';
    }
    if ($cnt > 1) $inner .= '<div class="mc-count">'.(int)$cnt.'</div>';
  }
  return '<div class="mc-slot" title="'.h($title).'">'.$inner.'</div>';
}

function format_details(array $r, array $ACTION_LABELS, array $INTERACT_TYPE, array $DEATH_TYPES, string $iconBase, string $siteNick): string {
  $a = (string)($r['action'] ?? '');
  $parts = [];

  if (!empty($r['block_id'])) $parts[] = 'Блок: <code>'.h($r['block_id']).'</code>';
  if (!empty($r['item_id']))  $parts[] = 'Предмет: <code>'.h($r['item_id']).'</code>';
  if (!empty($r['target']))   $parts[] = 'Цель: <code>'.h($r['target']).'</code>';

  $data = parse_json($r['data_json'] ?? null) ?? [];

  // Специфика по действиям
  if ($a === 'item_drop' || $a === 'item_pickup') {
    $cnt = $data['count'] ?? $data['c'] ?? null;
    if ($cnt !== null) $parts[] = 'Кол-во: <b>'.(int)$cnt.'</b>';
  }

  if ($a === 'interact') {
    $t = isset($data['type']) ? (int)$data['type'] : null;
    if ($t !== null) $parts[] = 'Тип: '.h($INTERACT_TYPE[$t] ?? ('type='.$t));
    if (!empty($data['block']))  $parts[] = 'Блок: <code>'.h((string)$data['block']).'</code>';
    if (!empty($data['entity'])) $parts[] = 'Сущность: <code>'.h((string)$data['entity']).'</code>';
  }

  if ($a === 'death') {
    $type = (string)($data['type'] ?? '');
    $src  = (string)($data['source'] ?? '');
    if ($type !== '') $parts[] = 'Причина: <b>'.h($DEATH_TYPES[$type] ?? $type).'</b>';
    if ($src !== '') $parts[] = 'Источник: <code>'.h($src).'</code>';
  }

  if ($a === 'kill') {
    $victim = (string)($data['victim'] ?? $r['target'] ?? '');
    if ($victim !== '') $parts[] = 'Кого убил: <code>'.h($victim).'</code>';
  }

  if ($a === 'pm') {
    if (!empty($r['target'])) $parts[] = 'Кому: <b>'.h($r['target']).'</b>';
    if (!empty($r['text']))   $parts[] = h($r['text']); // только текст, без префиксов
    return '<div class="log-details">'.implode('<br>', $parts).'</div>';
  }

  if ($a === 'command') {
    if (!empty($r['text'])) $parts[] = '<code>/'.h($r['text']).'</code>';
    return '<div class="log-details">'.implode('<br>', $parts).'</div>';
  }

  if (substr($a, 0, 5) === 'chat_') {
    if (!empty($r['text'])) $parts[] = h($r['text']);
    return '<div class="log-details">'.implode('<br>', $parts).'</div>';
  }

  if ($a === 'inventory_snapshot') {
    $reason = (string)($data['reason'] ?? '');
    if ($reason !== '') $parts[] = 'Причина: <code>'.h($reason).'</code>';
    $inv = $data['inv'] ?? $data['slots'] ?? null;
    if (is_array($inv)) {
      // Кнопка "Получить" (AE2 portable cell)
      $cmd = build_ae2_give_cmd($siteNick, $inv);
      if ($cmd) {
        $parts[] = '<button type="button" class="btn small copy-cmd" data-cmd="'.h($cmd).'">Получить</button>';
      }
      $parts[] = render_inventory($inv, $iconBase);
    }
    return '<div class="log-details">'.implode('<br>', $parts).'</div>';
  }

  if (!empty($r['text'])) $parts[] = h($r['text']);

  return $parts ? ('<div class="log-details">'.implode('<br>', $parts).'</div>') : '';
}
?>
<div class="card logs-classic">
  <h1>Minecraft логи</h1>
  <p class="small">
    Логи делятся по дням (MSK). Рекомендуется задавать диапазон дат и/или мир.
  </p>

  <hr>

  <?php $sel = $F['actions'] ?? []; if (!is_array($sel)) $sel = [$sel]; ?>
  <form method="get" action="<?= BASE_PATH ?>/logs" class="logs-filters">
    <div class="logs-filters__row">
      <div class="logs-filters__field" style="flex:1;min-width:220px">
        <label class="small">Поиск
          <span class="info-tip" tabindex="0" aria-label="Справка по поиску">i
            <span class="info-tip__content small">
              <div class="tt-title">Справка по поиску</div>
              <div><b>Операторы</b>: <code>И</code>/<code>AND</code>, <code>ИЛИ</code>/<code>OR</code>, <code>НЕ</code>/<code>NOT</code>/<code>!</code>, скобки <code>( )</code>. Между словами можно не писать <code>И</code> (будет считаться как И).</div>
              <ul>
                <li><code>AHooke ИЛИ markov2019</code> — любые из двух</li>
                <li><code>НЕ AHooke</code> — всё, кроме AHooke</li>
                <li><code>(AHooke ИЛИ markov2019) И НЕ test</code> — со скобками</li>
              </ul>

              <div style="margin-top:8px"><b>Поля в «Поиск»</b> (можно смешивать):</div>
              <ul>
                <li><code>message:текст</code> — по сообщениям</li>
                <li><code>target:текст</code> — по цели</li>
                <li><code>item:mod:id</code> — по предмету/дропу</li>
                <li><code>blockId:mod:id</code> или <code>block:mod:id</code> — по блоку/размещению</li>
                <li><code>server:имя</code> — по серверу</li>
              </ul>

              <div style="margin-top:8px"><b>Пример «всё вместе»</b>:</div>
              <ul>
                <li>Игрок: <code>AHooke ИЛИ markov2019</code> + Поиск: <code>(item:minecraft:diamond ИЛИ message:&quot;продал алмазы&quot;) И НЕ server:dev</code></li>
              </ul>
              <div style="margin-top:6px;color:var(--muted)">Подсказка: фразы можно брать в кавычки, например <code>&quot;продал алмазы&quot;</code>.</div>
            </span>
          </span>
        </label>
        <input type="text" name="q" value="<?= h($F['q'] ?? '') ?>" placeholder="текст / цель / предмет / блок">
      </div>
      <div class="logs-filters__field" style="width:220px">
        <label class="small">Игрок
          <span class="info-tip" tabindex="0" aria-label="Справка по поиску">i
            <span class="info-tip__content small">
              <div class="tt-title">Справка по поиску</div>
              <div><b>Операторы</b>: <code>И</code>/<code>AND</code>, <code>ИЛИ</code>/<code>OR</code>, <code>НЕ</code>/<code>NOT</code>/<code>!</code>, скобки <code>( )</code>. Между словами можно не писать <code>И</code> (будет считаться как И).</div>
              <ul>
                <li><code>AHooke ИЛИ markov2019</code> — любые из двух</li>
                <li><code>НЕ AHooke</code> — всё, кроме AHooke</li>
                <li><code>(AHooke ИЛИ markov2019) И НЕ test</code> — со скобками</li>
              </ul>

              <div style="margin-top:8px"><b>Поля в «Поиск»</b> (можно смешивать):</div>
              <ul>
                <li><code>message:текст</code> — по сообщениям</li>
                <li><code>target:текст</code> — по цели</li>
                <li><code>item:mod:id</code> — по предмету/дропу</li>
                <li><code>blockId:mod:id</code> или <code>block:mod:id</code> — по блоку/размещению</li>
                <li><code>server:имя</code> — по серверу</li>
              </ul>

              <div style="margin-top:8px"><b>Пример «всё вместе»</b>:</div>
              <ul>
                <li>Игрок: <code>AHooke ИЛИ markov2019</code> + Поиск: <code>(item:minecraft:diamond ИЛИ message:&quot;продал алмазы&quot;) И НЕ server:dev</code></li>
              </ul>
              <div style="margin-top:6px;color:var(--muted)">Подсказка: фразы можно брать в кавычки, например <code>&quot;продал алмазы&quot;</code>.</div>
            </span>
          </span>
        </label>
        <input type="text" name="player" value="<?= h($F['player'] ?? '') ?>" placeholder="nick / часть">
      </div>
      <div class="logs-filters__field" style="width:220px">
        <label class="small">Мир</label>
        <select name="world">
          <option value="">— любой —</option>
          <?php foreach ($worlds as $w): ?>
            <option value="<?= h($w) ?>" <?= (($F['world'] ?? '')===$w?'selected':'') ?>><?= h($w) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="logs-filters__row">
      <div class="logs-filters__field" style="width:260px">
        <label class="small">Дата и время от (MSK)</label>
        <input type="datetime-local" name="from" value="<?= h($F['from'] ?? '') ?>" step="60">
      </div>
      <div class="logs-filters__field" style="width:260px">
        <label class="small">Дата и время до (MSK)</label>
        <input type="datetime-local" name="to" value="<?= h($F['to'] ?? '') ?>" step="60">
      </div>
      <div class="logs-filters__field" style="flex:1;min-width:240px">
        <label class="small">Действия</label>
        <button type="button" class="btn ghost" id="openActions">Выбрать действия (<?= (int)count($sel) ?>)</button>
        <div class="small" style="margin-top:6px;color:var(--muted)">Можно оставить пустым — покажем всё.</div>
      </div>
    </div>

    <details class="logs-advanced" <?= (trim((string)($F['dimension'] ?? '')) !== '') ? 'open' : '' ?>>
      <summary class="btn ghost small">Дополнительно</summary>
      <div class="logs-advanced__body">
        <div class="logs-filters__row">
          <div class="logs-filters__field" style="flex:1;min-width:260px">
            <label class="small">Измерение (dimension)</label>
            <input type="text" name="dimension" value="<?= h($F['dimension'] ?? '') ?>" placeholder="minecraft:the_nether / msminingworld:mining_world ...">
          </div>
        </div>
      </div>
    </details>

    <div class="logs-filters__actions">
      <button class="btn" type="submit">Показать</button>
      <a class="btn ghost" href="<?= BASE_PATH ?>/logs">Сброс</a>
      
    </div>

    <!-- Actions modal -->
    <div id="actionsModal" class="modal" aria-hidden="true" style="display:none">
      <div class="modal__backdrop" data-close></div>
      <div class="modal__panel">
        <div class="modal__head">
          <div>
            <div style="font-weight:900">Фильтр по действиям</div>
            <div class="small" style="color:var(--muted)">Выбирай несколько — применятся как OR.</div>
          </div>
          <button type="button" class="btn ghost small" data-close>Закрыть</button>
        </div>
        <div class="modal__tools">
          <button type="button" class="btn ghost small" data-actions-all>Все</button>
          <button type="button" class="btn ghost small" data-actions-none>Ничего</button>
          <input type="text" class="actions-search" placeholder="поиск по названию/коду..." data-actions-search>
        </div>
        <div class="actions-list" style="max-height:420px;overflow:auto">
          <?php foreach ($actions as $a): ?>
            <label class="chk">
              <input type="checkbox" name="actions[]" value="<?= h($a) ?>" <?= in_array($a, $sel, true) ? 'checked' : '' ?>>
              <span><?= h($ACTION_LABELS[$a] ?? $a) ?></span>
              <code class="small" style="margin-left:auto"><?= h($a) ?></code>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </form>

  <hr>

  <table class="table">
    <thead>
      <tr>
        <th>Когда (MSK)</th>
        <th>Игрок</th>
        <th>Действие</th>
        <th>Где</th>
        <th>Детали</th>
      </tr>
    </thead>
    <tbody>
      <?php
        $lastDay = null;
      ?>
      <?php foreach (($rows ?? []) as $r): ?>
        <?php
          $day = (string)($r['day_msk'] ?? '');
          if ($day !== '' && $day !== $lastDay) {
            $lastDay = $day;
            echo '<tr class="day-sep"><td colspan="5">День (MSK): <b>'.h($day).'</b></td></tr>';
          }

          $pos = '';
          if ($r['x'] !== null && $r['y'] !== null && $r['z'] !== null) {
            $pos = (int)$r['x'].','.(int)$r['y'].','.(int)$r['z'];
          }

          $world = (string)($r['world'] ?? '');
          $dim = (string)($r['dimension'] ?? '');

          $tpBuildCmd = $world !== '' ? ('/tppos '.$world.' minecraft:overworld -375 80 -200') : '';
          $tpPlaceCmd = (
            $dim !== '' && $r['x'] !== null && $r['y'] !== null && $r['z'] !== null
          ) ? ('/tppos '.$dim.' '.(int)$r['x'].' '.(int)$r['y'].' '.(int)$r['z']) : '';

          $a = (string)($r['action'] ?? '');
          $aLabel = $ACTION_LABELS[$a] ?? $a;
          $detailsHtml = format_details($r, $ACTION_LABELS, $INTERACT_TYPE, $DEATH_TYPES, $iconBase, $siteNick);
        ?>
        <tr data-log-id="<?= (int)$r['id'] ?>" data-action="<?= h($a) ?>">
          <td class="small"><?= h($r['ts_msk'] ?? '') ?></td>
          <?php $pname = (string)($r['player_name'] ?? $r['player_uuid'] ?? ''); ?>
          <td>
            <?php if ($pname !== ''): ?>
              <!--
                Не используем <a href="#"> внутри формы: у части браузеров/расширений
                это приводит к нежелательному обновлению/перезагрузке страницы.
              -->
              <button type="button" class="player-link" data-player="<?= h($pname) ?>" style="padding:0;background:none;border:0;color:var(--accent);cursor:pointer;font:inherit;text-decoration:underline">
                <?= h($pname) ?>
              </button>
            <?php endif; ?>
          </td>
          <td>
            <div><b><?= h($aLabel) ?></b></div>
            <div class="small"><code><?= h($a) ?></code></div>
            <div style="margin-top:8px"><?= exact_record_download_btn($r) ?></div>
          </td>
          <td class="small">
            <div><b><?= h($world) ?></b></div>
            <?php if ($dim): ?><div class="small"><?= h($dim) ?></div><?php endif; ?>
            <?php if ($pos): ?><div class="small"><?= h($pos) ?></div><?php endif; ?>

            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px">
              <?php if ($tpBuildCmd): ?>
                <button type="button" class="btn small copy-cmd" data-cmd="<?= h($tpBuildCmd) ?>">Билд</button>
              <?php endif; ?>
              <?php if ($tpPlaceCmd): ?>
                <button type="button" class="btn small copy-cmd" data-cmd="<?= h($tpPlaceCmd) ?>" title="Для телепортации на место вы должны быть на том билде, где произошло событие">Место</button>
              <?php endif; ?>
            </div>
          </td>
          <td><?= $detailsHtml ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($rows)): ?>
        <tr><td colspan="5" class="small">Ничего не найдено.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<!-- Player modal (stats) -->
<div id="playerModal" class="modal" aria-hidden="true" style="display:none">
  <div class="modal__backdrop" data-close></div>
  <div class="modal__panel player-modal__panel">
    <div class="modal__head">
      <div>
        <div style="font-weight:900" id="pmTitle">Игрок</div>
        <div class="small" style="color:var(--muted)" id="pmSub">Подробная активность (без inventory_snapshot)</div>
      </div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <label class="small" style="display:flex;gap:8px;align-items:center">
          <span>День:</span>
          <!--
            type="date" в модалке у части браузеров/обвязок ведёт себя нестабильно
            (клиппинг поповера/некликабельный календарик/сброс ввода). Поэтому используем
            текстовый ввод YYYY-MM-DD + datalist с доступными днями.
          -->
          <input id="pmDay" type="text" inputmode="numeric" placeholder="YYYY-MM-DD" list="pmDayList" autocomplete="off" style="width:170px">
          <datalist id="pmDayList"></datalist>
        </label>
        <button type="button" class="btn ghost small" data-close>Закрыть</button>
      </div>
    </div>
    <div class="player-modal__body">
      <div class="player-modal__top">
        <div class="player-modal__skin">
          <img id="pmSkin" src="" alt="skin" loading="lazy">
        </div>
        <div class="player-modal__cards">
          <div class="pm-card">
            <div class="small">Всего событий (30д)</div>
            <div class="pm-big" id="pmTotal">—</div>
          </div>
          <div class="pm-card">
            <div class="small">Первый вход</div>
            <div class="pm-big" id="pmFirst">—</div>
          </div>
          <div class="pm-card">
            <div class="small">Последняя активность</div>
            <div class="pm-big" id="pmLast">—</div>
          </div>
        </div>
      </div>

      <div class="pm-card" style="margin-top:14px">
        <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap">
          <div style="font-weight:800">Активность за 30 дней</div>
          <div class="small" id="pmPeak"></div>
        </div>
        <div class="pm-bars" id="pmBars"></div>
      </div>

      <div class="player-modal__bottom">
        <div class="pm-card">
          <div style="font-weight:800">Время суток</div>
          <div class="small" style="margin-top:4px" id="pmDayTotal">За день: —</div>
          <div class="pm-hours" id="pmHours"></div>
        </div>
        <div class="pm-card">
          <div style="font-weight:800">Что делает за день</div>
          <div class="pm-list" id="pmActions"></div>
        </div>
        <div class="pm-card">
          <div style="font-weight:800">Серверы (миры)</div>
          <div class="pm-list" id="pmServers"></div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function(){
  // actions modal open/close
  const modal = document.getElementById('actionsModal');
  const openBtn = document.getElementById('openActions');
  // Delegated open: fixes cases when the button is re-rendered or events were lost
  document.addEventListener('click', (ev)=>{
    const b = ev.target && ev.target.closest ? ev.target.closest('#openActions') : null;
    if(!b) return;
    ev.preventDefault();
    openModal();
  });

  function openModal(){ if(!modal) return; modal.style.display='block'; modal.setAttribute('aria-hidden','false'); }
  function closeModal(){ if(!modal) return; modal.style.display='none'; modal.setAttribute('aria-hidden','true'); }
  if(openBtn) openBtn.addEventListener('click', openModal);
  if(modal){
    modal.querySelectorAll('[data-close]').forEach(el=>el.addEventListener('click', closeModal));
    document.addEventListener('keydown', (ev)=>{ if(ev.key==='Escape' && modal.style.display!=='none') closeModal(); });
  }

  // select all/none for actions
  const allBtn = document.querySelector('[data-actions-all]');
  const noneBtn = document.querySelector('[data-actions-none]');
  const search = document.querySelector('[data-actions-search]');
  const list = document.querySelector('.actions-list');
  function setAll(state){
    if(!list) return;
    list.querySelectorAll('input[type="checkbox"]').forEach(ch=>{ch.checked = state;});
  }
  if(allBtn) allBtn.addEventListener('click',()=>setAll(true));
  if(noneBtn) noneBtn.addEventListener('click',()=>setAll(false));

  if(search && list){
    search.addEventListener('input', ()=>{
      const q = (search.value||'').toLowerCase();
      list.querySelectorAll('label.chk').forEach(lbl=>{
        const t = (lbl.textContent||'').toLowerCase();
        lbl.style.display = t.includes(q) ? '' : 'none';
      });
    });
  }

  function tryParseJson(v){
    if (typeof v !== 'string' || !v.trim()) return null;
    try { return JSON.parse(v); } catch(e) { return null; }
  }

  function prettyValue(v, indent){
    const sp = '  '.repeat(indent || 0);
    if (v === null) return 'null';
    if (typeof v === 'string') return v;
    if (typeof v === 'number' || typeof v === 'boolean') return String(v);
    if (Array.isArray(v)) {
      if (!v.length) return '[]';
      return v.map((x, i)=> sp + '- ' + prettyValue(x, (indent||0)+1).replace(/\n/g, '\n' + '  '.repeat((indent||0)+1))).join('\n');
    }
    try { return JSON.stringify(v, null, 2); } catch(e) { return String(v); }
  }

  function formatExactInventoryRecordText(row){
    const lines = [];
    const push = (s='') => lines.push(String(s));
    if (!row || typeof row !== 'object') return '';

    push('inventory_snapshot (точная запись, читаемый вид)');
    push('='.repeat(60));

    const mainOrder = ['id','ts','timestamp','created_at','date','nick','action','server','world','x','y','z','dimension','build','target','block_id','item_id','text'];
    const seen = new Set();
    for (const k of mainOrder){
      if (Object.prototype.hasOwnProperty.call(row, k)) { push(`${k}: ${prettyValue(row[k])}`); seen.add(k); }
    }

    const dataRaw = typeof row.data_json === 'string' ? row.data_json : null;
    const data = tryParseJson(dataRaw);
    if (data && typeof data === 'object') {
      push('');
      push('[data_json parsed]');
      const reason = (typeof data.reason === 'string') ? data.reason : '';
      if (reason) push(`reason: ${reason}`);
      const inv = Array.isArray(data.inv) ? data.inv : (Array.isArray(data.slots) ? data.slots : null);
      if (inv) {
        push(`items_count: ${inv.length}`);
        push('');
        push('[inventory]');
        const sorted = [...inv].filter(x=>x && typeof x==='object').sort((a,b)=> (Number(a.slot)||0) - (Number(b.slot)||0));
        for (const it of sorted) {
          const slot = Number(it.slot);
          const item = it.item ?? it.id ?? '';
          const count = Number(it.count ?? it.c ?? 0);
          push(`- slot: ${Number.isFinite(slot)?slot:''}`);
          push(`  item: ${item}`);
          push(`  count: ${count}`);
          if (Object.prototype.hasOwnProperty.call(it,'nbt') && String(it.nbt||'').trim() !== '') {
            const nbtRaw = String(it.nbt);
            const nbtParsed = tryParseJson(nbtRaw);
            push('  nbt: |');
            if (nbtParsed && typeof nbtParsed === 'object') {
              const txt = JSON.stringify(nbtParsed, null, 2);
              txt.split('\n').forEach(line => push('    ' + line));
            } else {
              nbtRaw.split(/\r?\n/).forEach(line => push('    ' + line));
            }
          }
          if (Object.prototype.hasOwnProperty.call(it,'full_nbt') && String(it.full_nbt||'').trim() !== '') {
            push('  full_nbt: |');
            String(it.full_nbt).split(/\r?\n/).forEach(line => push('    ' + line));
          }
          const extraKeys = Object.keys(it).filter(k => !['slot','item','id','count','c','nbt','full_nbt'].includes(k));
          for (const k of extraKeys) push(`  ${k}: ${prettyValue(it[k], 1)}`);
        }
      }
      push('');
      push('[data_json raw]');
      if (dataRaw) dataRaw.split(/\r?\n/).forEach(line => push(line));
    } else if (dataRaw) {
      push('');
      push('[data_json raw]');
      dataRaw.split(/\r?\n/).forEach(line => push(line));
    }

    const tailKeys = Object.keys(row).filter(k => !seen.has(k) && k !== 'data_json');
    if (tailKeys.length) {
      push('');
      push('[other fields]');
      for (const k of tailKeys) push(`${k}: ${prettyValue(row[k])}`);
    }

    push('');
    push('[raw_row_json]');
    try { push(JSON.stringify(row, null, 2)); } catch(e) { push(String(row)); }
    return lines.join('\n');
  }

  function downloadTextFile(filename, text){
    const blob = new Blob([text], {type: 'text/plain;charset=utf-8'});
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(()=>URL.revokeObjectURL(url), 1500);
  }

  document.addEventListener('click', (ev)=>{
    const btn = ev.target && ev.target.closest ? ev.target.closest('.download-exact-record') : null;
    if(!btn) return;
    const raw = btn.getAttribute('data-row-json') || '';
    if(!raw) return;
    let row = null;
    try { row = JSON.parse(raw); } catch(e) {}
    const text = row ? formatExactInventoryRecordText(row) : raw;
    const nick = (row && row.nick ? String(row.nick) : 'player').replace(/[^\p{L}\p{N}_-]+/gu, '_').slice(0,64) || 'player';
    const ts0 = row && (row.ts || row.timestamp || row.created_at || row.date) ? String(row.ts || row.timestamp || row.created_at || row.date) : '';
    const ts = ts0.replace(/[^0-9T_-]+/g, '_').slice(0,40);
    const action = (row && row.action ? String(row.action) : 'record').replace(/[^a-zA-Z0-9_-]+/g, '_').slice(0,48) || 'record';
    const filename = `log_${action}_${nick}${ts ? '_' + ts : ''}.txt`;
    try {
      downloadTextFile(filename, text);
      const old = btn.textContent;
      btn.textContent = 'Скачано';
      setTimeout(()=>btn.textContent = old, 1200);
    } catch(e) {
      console.error(e);
      alert('Не удалось скачать файл');
    }
  });

  // copy commands (delegated so it works for infinite scroll appended rows)
  document.addEventListener('click', async (ev)=>{
    const btn = ev.target && ev.target.closest ? ev.target.closest('.copy-cmd') : null;
    if(!btn) return;
    const cmd = btn.getAttribute('data-cmd')||'';
    if(!cmd) return;
    try {
      await navigator.clipboard.writeText(cmd);
      const old = btn.textContent;
      btn.textContent = 'Скопировано';
      setTimeout(()=>btn.textContent = old, 1200);
    } catch(e){
      // fallback: prompt
      window.prompt('Скопируй команду:', cmd);
    }
  });
})();

  // Infinite scroll loading (uses /logs?partial=1&page=N)
  const tbody = document.querySelector('table tbody');
  const statusEl = document.getElementById('scrollStatus');
  const counterEl = document.getElementById('scrollCounter');

  let currentPage = <?= (int)($filters['page'] ?? 1) ?>;
  let hasNext = <?= !empty($hasNext) ? 'true' : 'false' ?>;
  let loading = false;
  let loadedRows = (tbody ? tbody.querySelectorAll('tr[data-log-id]').length : 0);

  function setStatus(msg){ if(statusEl) statusEl.textContent = msg || ''; }
  function setCounter(){ if(counterEl) counterEl.textContent = loadedRows ? ('Загружено записей: ' + loadedRows) : ''; }

  setStatus(hasNext ? 'Прокрути вниз, чтобы загрузить ещё…' : '');
  setCounter();

  async function loadNext(){
    if(!hasNext || loading) return;
    loading = true;
    setStatus('Загружаю…');

    const url = new URL(window.location.href);
    url.searchParams.set('page', String(currentPage + 1));
    url.searchParams.set('partial', '1');

    try{
      const res = await fetch(url.toString(), {credentials:'same-origin'});
      if(!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      if(!data || !data.ok) throw new Error('bad response');
      const tmp = document.createElement('tbody');
      tmp.innerHTML = data.html || '';
      Array.from(tmp.children).forEach(n => tbody.appendChild(n));
      currentPage = data.page || (currentPage + 1);
      hasNext = !!data.hasNext;
      loadedRows = tbody.querySelectorAll('tr[data-log-id]').length;
      setCounter();
      setStatus(hasNext ? 'Прокрути вниз, чтобы загрузить ещё…' : 'Конец логов.');
    }catch(e){
      console.error(e);
      setStatus('Ошибка подгрузки: ' + (e && e.message ? e.message : e));
    }finally{
      loading = false;
    }
  }

  function nearBottom(){
    const scrollY = window.scrollY || window.pageYOffset;
    const vh = window.innerHeight || document.documentElement.clientHeight;
    const full = document.documentElement.scrollHeight || document.body.scrollHeight;
    return (scrollY + vh) > (full - 800);
  }

  window.addEventListener('scroll', function(){
    if(nearBottom()) loadNext();
  }, {passive:true});

  if(nearBottom()) loadNext();

  // Player modal (stats)
  const playerModal = document.getElementById('playerModal');
  const pmTitle = document.getElementById('pmTitle');
  const pmSkin = document.getElementById('pmSkin');
  const pmTotal = document.getElementById('pmTotal');
  const pmFirst = document.getElementById('pmFirst');
  const pmLast = document.getElementById('pmLast');
  const pmBars = document.getElementById('pmBars');
  const pmPeak = document.getElementById('pmPeak');
  const pmDay = document.getElementById('pmDay');
  const pmHours = document.getElementById('pmHours');
  const pmActions = document.getElementById('pmActions');
  const pmServers = document.getElementById('pmServers');
  const pmDayTotal = document.getElementById('pmDayTotal');

  let pmPlayer = '';
  let pmLoading = false;

  const ACTION_LABELS = {
    login:'Вход', logout:'Выход',
    block_break:'Ломание блока', block_place:'Установка блока',
    item_drop:'Выброс предмета', item_pickup:'Поднятие предмета',
    chat_local:'Локальный чат', chat_global:'Глобальный чат', chat_mod:'Модераторский чат',
    death:'Смерть', kill:'Убийство'
  };

  function openPlayerModal(){
    if(!playerModal) return;
    playerModal.style.display='block';
    playerModal.setAttribute('aria-hidden','false');
  }
  function closePlayerModal(){
    if(!playerModal) return;
    playerModal.style.display='none';
    playerModal.setAttribute('aria-hidden','true');
    pmPlayer = '';
  }

  if(playerModal){
    playerModal.querySelectorAll('[data-close]').forEach(el=>el.addEventListener('click', closePlayerModal));
    document.addEventListener('keydown', (ev)=>{ if(ev.key==='Escape' && playerModal.style.display!=='none') closePlayerModal(); });
  }

  function fmtInt(n){
    try { return (n||0).toLocaleString('ru-RU'); } catch(e){ return String(n||0); }
  }

  function renderBars(days){
    if(!pmBars) return;
    pmBars.innerHTML = '';
    if(!Array.isArray(days) || !days.length){
      pmBars.innerHTML = '<div class="small" style="color:var(--muted)">Нет данных за последние 30 дней.</div>';
      if(pmPeak) pmPeak.textContent = '';
      return;
    }
    let max = 0; let peakDay = ''; let peakCnt = 0;
    days.forEach(d=>{ const c = Number(d.cnt||0); if(c>max) max=c; if(c>peakCnt){peakCnt=c; peakDay=String(d.day||'');} });
    if(pmPeak) pmPeak.textContent = peakDay ? ('Пик: ' + peakDay + ' (' + fmtInt(peakCnt) + ' событий)') : '';
    const scale = max > 0 ? max : 1;
    days.forEach(d=>{
      const c = Number(d.cnt||0);
      const h = Math.max(4, Math.round((c/scale)*100));
      const bar = document.createElement('div');
      bar.className = 'pm-bar';
      bar.style.height = h + '%';
      bar.title = String(d.day||'') + ': ' + fmtInt(c);
      if (pmDay && pmDay.value && String(d.day||'') === pmDay.value) bar.classList.add('active');
      pmBars.appendChild(bar);
    });
  }

  function renderHours(byHour){
    if(!pmHours) return;
    pmHours.innerHTML = '';
    const arr = Array.isArray(byHour) ? byHour : [];
    let max = 0; for(let i=0;i<24;i++){ const c = Number(arr[i]||0); if(c>max) max=c; }
    const scale = max>0 ? max : 1;
    for(let h=0;h<24;h++){
      const c = Number(arr[h]||0);
      const row = document.createElement('div');
      row.className = 'pm-hour-row';
      const label = document.createElement('div');
      label.className = 'pm-hour-label';
      label.textContent = String(h).padStart(2,'0') + ':00';
      const track = document.createElement('div');
      track.className = 'pm-hour-track';
      const fill = document.createElement('div');
      fill.className = 'pm-hour-fill';
      fill.style.width = (c>0 ? Math.max(2, Math.round((c/scale)*100)) : 0) + '%';
      track.title = label.textContent + ' — ' + fmtInt(c);
      track.appendChild(fill);
      const cnt = document.createElement('div');
      cnt.className = 'pm-hour-cnt';
      cnt.textContent = c ? fmtInt(c) : '';
      row.appendChild(label);
      row.appendChild(track);
      row.appendChild(cnt);
      pmHours.appendChild(row);
    }
  }

  function setDayOptions(maxDay){
    const dl = document.getElementById('pmDayList');
    if(!dl) return;
    dl.innerHTML = '';
    // 30 дней назад..сегодня (по дате, без времени)
    const m = String(maxDay||'');
    if(!/^\d{4}-\d{2}-\d{2}$/.test(m)) return;
    const base = new Date(m + 'T00:00:00');
    for(let i=29;i>=0;i--){
      const d = new Date(base.getTime() - i*86400000);
      const yyyy = d.getFullYear();
      const mm = String(d.getMonth()+1).padStart(2,'0');
      const dd = String(d.getDate()).padStart(2,'0');
      const v = `${yyyy}-${mm}-${dd}`;
      const opt = document.createElement('option');
      opt.value = v;
      dl.appendChild(opt);
    }
  }

  function renderList(container, rows, total, kind){
    if(!container) return;
    container.innerHTML = '';
    if(!Array.isArray(rows) || !rows.length){
      container.innerHTML = '<div class="small" style="color:var(--muted)">Нет данных.</div>';
      return;
    }
    const t = total > 0 ? total : rows.reduce((a,r)=>a+Number(r.cnt||0),0);
    rows.forEach(r=>{
      const name = kind==='action' ? (ACTION_LABELS[r.action] || r.action) : (r.server || 'unknown');
      const c = Number(r.cnt||0);
      const pct = t>0 ? ((c/t)*100) : 0;
      const row = document.createElement('div');
      row.className = 'pm-li';
      row.innerHTML = `
        <div class="pm-li__name">${escapeHtml(name)}</div>
        <div class="pm-li__cnt">${fmtInt(c)}</div>
        <div class="pm-li__pct">${pct.toFixed(1)}%</div>
      `;
      container.appendChild(row);
    });
  }

  function escapeHtml(s){
    return String(s||'')
      .replace(/&/g,'&amp;')
      .replace(/</g,'&lt;')
      .replace(/>/g,'&gt;')
      .replace(/"/g,'&quot;')
      .replace(/'/g,'&#39;');
  }

  async function loadPlayerStats(player, day){
    if(pmLoading) return;
    pmLoading = true;
    try{
      if(pmTitle) pmTitle.textContent = player;
      if(pmTotal) pmTotal.textContent = '…';
      if(pmFirst) pmFirst.textContent = '…';
      if(pmLast) pmLast.textContent = '…';
      if(pmPeak) pmPeak.textContent = '';
      if(pmBars) pmBars.innerHTML = '';
      if(pmHours) pmHours.innerHTML = '';
      if(pmActions) pmActions.innerHTML = '';
      if(pmServers) pmServers.innerHTML = '';
      if(pmDayTotal) pmDayTotal.textContent = 'За день: …';

      const url = new URL('<?= BASE_PATH ?>/logs/player', window.location.origin);
      url.searchParams.set('player', player);
      if(day) url.searchParams.set('day', day);
      const res = await fetch(url.toString(), {credentials:'same-origin'});
      if(!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      if(!data || !data.ok) throw new Error((data && data.error) ? data.error : 'bad response');

      pmPlayer = data.player || player;
      if(pmTitle) pmTitle.textContent = pmPlayer;
      if(pmSkin && data.skinUrl) pmSkin.src = data.skinUrl;

      if(pmTotal) pmTotal.textContent = fmtInt(data.total30||0);
      if(pmFirst) pmFirst.textContent = data.firstLogin || '—';
      if(pmLast) pmLast.textContent = (data.lastActivityLabel || '') + (data.lastActivity ? (' ('+data.lastActivity+')') : '');

      if(pmDay){
        pmDay.value = data.day || day || '';
        setDayOptions(data.maxDay || '');
      }

      renderBars(data.activity30||[]);
      renderHours(data.byHour||[]);
      if(pmDayTotal) pmDayTotal.textContent = 'За день (' + (data.dayLabel || data.day || '') + '): ' + fmtInt(data.dayTotal||0);
      renderList(pmActions, data.byAction||[], data.dayTotal||0, 'action');
      renderList(pmServers, data.byServer||[], data.dayTotal||0, 'server');
    }catch(e){
      console.error(e);
      if(pmTotal) pmTotal.textContent = '—';
      if(pmFirst) pmFirst.textContent = '—';
      if(pmLast) pmLast.textContent = '—';
      if(pmBars) pmBars.innerHTML = '<div class="small" style="color:var(--warn)">Не удалось загрузить данные игрока.</div>';
    }finally{
      pmLoading = false;
    }
  }

  // delegate click on player links (works for infinite scroll rows)
  document.addEventListener('click', (ev)=>{
    const el = ev.target && ev.target.closest ? ev.target.closest('.player-link') : null;
    if(!el) return;
    // на всякий случай блокируем любые побочные обработчики
    ev.preventDefault();
    ev.stopPropagation();
    const p = el.getAttribute('data-player') || (el.textContent||'');
    if(!p) return;
    openPlayerModal();
    // default date: current pmDay or today
    const d = (pmDay && pmDay.value) ? pmDay.value : '';
    loadPlayerStats(p, d);
  });

  function normalizeDayInput(v){
    v = String(v||'').trim();
    return /^\d{4}-\d{2}-\d{2}$/.test(v) ? v : '';
  }

  // чтобы ввод руками не "сбрасывался", грузим только когда введена валидная дата
  let dayDebounce = null;
  if(pmDay){
    pmDay.addEventListener('input', ()=>{
      if(!pmPlayer) return;
      const v = normalizeDayInput(pmDay.value);
      if(!v) return;
      if(dayDebounce) clearTimeout(dayDebounce);
      dayDebounce = setTimeout(()=>{
        loadPlayerStats(pmPlayer, v);
      }, 350);
    });
    pmDay.addEventListener('keydown', (ev)=>{
      if(ev.key==='Enter'){
        const v = normalizeDayInput(pmDay.value);
        if(!pmPlayer || !v) return;
        ev.preventDefault();
        loadPlayerStats(pmPlayer, v);
      }
    });
  }

</script>

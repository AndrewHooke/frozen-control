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
    

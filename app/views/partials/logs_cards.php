<?php
// Compact card renderer for /logs (used both by the main page and by infinite scroll JSON partial).
// The main /logs view historically bundled helpers inline, so we only load helpers if they aren't already loaded.
if (!function_exists('format_details')) {
  require __DIR__ . '/logs_helpers.php';
}

$lastDay = $lastDayIn ?? null;

/**
 * Returns UI meta for action: [typeLabel, typeCode, colorClass, chatKindLabel]
 */
function log_action_meta(string $a): array {
  $a = trim($a);
  if ($a === 'login')        return ['LOGIN', 'login', 'is-login', ''];
  if ($a === 'logout')       return ['LOGOUT', 'logout', 'is-logout', ''];
  if ($a === 'block_place')  return ['BLOCK_PLACE', 'block_place', 'is-place', ''];
  if ($a === 'block_break')  return ['BLOCK_BREAK', 'block_break', 'is-break', ''];
  if ($a === 'item_drop')    return ['ITEM_DROP', 'item_drop', 'is-item', ''];
  if ($a === 'item_pickup')  return ['ITEM_PICKUP', 'item_pickup', 'is-item', ''];
  if ($a === 'inventory_snapshot') return ['INV', 'inventory_snapshot', 'is-inv', ''];
  if ($a === 'death')        return ['DEATH', 'death', 'is-death', ''];
  if ($a === 'kill')         return ['KILL', 'kill', 'is-kill', ''];

  // Chat types (must be clearly marked)
  if ($a === 'chat_global')  return ['CHAT', 'chat_global', 'is-chat', 'Глобальный'];
  if ($a === 'chat_local')   return ['CHAT', 'chat_local', 'is-chat', 'Локальный'];
  if ($a === 'chat_mod')     return ['CHAT', 'chat_mod', 'is-chat', 'Модераторский'];

  return [strtoupper($a ?: 'EVENT'), $a ?: 'event', 'is-other', ''];
}

function split_ts_msk(string $ts): array {
  $ts = trim($ts);
  if (strlen($ts) >= 19) {
    return [substr($ts, 0, 10), substr($ts, 11, 8)];
  }
  return ['', $ts];
}

foreach (($rows ?? []) as $r):
  $day = (string)($r['day_msk'] ?? '');
  if ($day !== '' && $day !== $lastDay) {
    $lastDay = $day;
    echo '<div class="log-day">'.h($day).'</div>';
  }

  $a = (string)($r['action'] ?? '');
  [$typeLabel, $typeCode, $typeClass, $chatKind] = log_action_meta($a);

  $pname = (string)($r['player_name'] ?? $r['player_uuid'] ?? '');
  $server = (string)($r['server'] ?? '');
  $world = (string)($r['world'] ?? '');
  $dim = (string)($r['dimension'] ?? '');

  // Copy commands must behave exactly like in the classic UI:
  // - clicking build(world) copies fixed overworld coords
  // - clicking (dimension + coords) copies /tppos <dim> <x> <y> <z>
  $tpBuildCmd = $world !== '' ? ('/tppos '.$world.' minecraft:overworld -375 80 -200') : '';
  $tpPlaceCmd = ($dim !== '' && ($r['x'] ?? null) !== null && ($r['y'] ?? null) !== null && ($r['z'] ?? null) !== null)
    ? ('/tppos '.$dim.' '.(int)$r['x'].' '.(int)$r['y'].' '.(int)$r['z'])
    : '';

  $pos = '';
  if (($r['x'] ?? null) !== null && ($r['y'] ?? null) !== null && ($r['z'] ?? null) !== null) {
    $pos = (int)$r['x'].', '.(int)$r['y'].', '.(int)$r['z'];
  }

  $detailsHtml = format_details($r, $ACTION_LABELS, $INTERACT_TYPE, $DEATH_TYPES, $iconBase, $siteNick);
  [$datePart, $timePart] = split_ts_msk((string)($r['ts_msk'] ?? ''));

  $headUrl = '';
  if ($pname !== '') {
    $headUrl = BASE_PATH . '/public/img/skin_head.php?nick=' . rawurlencode($pname);
  }
?>

<article class="log-item <?= h($typeClass) ?>" data-log-id="<?= (int)$r['id'] ?>" data-action="<?= h($typeCode) ?>">
  <div class="log-top">
    <div class="log-left">
      <div class="log-type">
        <span class="log-pill log-pill--type"><?= h($typeLabel) ?></span>
        <?php if ($chatKind !== ''): ?>
          <span class="log-pill log-pill--sub"><?= h($chatKind) ?></span>
        <?php endif; ?>
      </div>
      <div class="log-user">
        <?php if ($headUrl): ?>
          <img class="log-avatar" src="<?= h($headUrl) ?>" alt="">
        <?php else: ?>
          <div class="log-avatar log-avatar--empty"></div>
        <?php endif; ?>

        <div class="log-user-meta">
          <div class="log-user-row">
            <?php if ($pname !== ''): ?>
              <button type="button" class="player-link log-user-name" data-player="<?= h($pname) ?>"><?= h($pname) ?></button>
            <?php else: ?>
              <div class="log-user-name">—</div>
            <?php endif; ?>

            <div class="log-loc">
              <?php if ($world !== ''): ?>
                <span class="meta copyable" role="button" tabindex="0" title="Нажми чтобы скопировать /tppos на спавн билда" data-cmd="<?= h($tpBuildCmd) ?>"><?= h($world) ?></span>
              <?php endif; ?>
              <?php if ($tpPlaceCmd !== '' && $pos !== ''): ?>
                <span class="meta copyable" role="button" tabindex="0" title="Нажми чтобы скопировать /tppos на место" data-cmd="<?= h($tpPlaceCmd) ?>"><?= h($dim) ?> • <?= h($pos) ?></span>
              <?php else: ?>
                <?php if ($dim !== '' && $pos !== ''): ?><span class="meta"><?= h($dim) ?> • <?= h($pos) ?></span><?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="log-right">
      <?php if ($timePart !== ''): ?><div class="log-time" title="<?= h($datePart) ?> (MSK)"><?= h($timePart) ?></div><?php endif; ?>
      <?php if ($datePart !== ''): ?><div class="log-date"><?= h($datePart) ?></div><?php endif; ?>
      <div style="margin-top:8px"><?= exact_record_download_btn($r) ?></div>
    </div>
  </div>

  <div class="log-body">
    <?php if ($detailsHtml): ?>
      <div class="log-details-wrap"><?= $detailsHtml ?></div>
    <?php endif; ?>

  </div>
</article>

<?php endforeach; ?>

<?php $lastDayOut = $lastDay; ?>

<?php
// Server-side renderer for log rows (keeps original HTML, including inventory icons).
require __DIR__ . '/logs_helpers.php';

$lastDay = $lastDayIn ?? null;

foreach (($rows ?? []) as $r):
  $day = (string)($r['day_msk'] ?? '');
  if ($day !== '' && $day !== $lastDay) {
    $lastDay = $day;
    echo '<tr class="day-sep"><td colspan="5">День (MSK): <b>'.h($day).'</b></td></tr>';
  }

  $pos = '';
  if (($r['x'] ?? null) !== null && ($r['y'] ?? null) !== null && ($r['z'] ?? null) !== null) {
    $pos = (int)$r['x'].','.(int)$r['y'].','.(int)$r['z'];
  }

  $world = (string)($r['world'] ?? '');
  $dim = (string)($r['dimension'] ?? '');

  $a = (string)($r['action'] ?? '');
  $aLabel = $ACTION_LABELS[$a] ?? $a;
  $detailsHtml = format_details($r, $ACTION_LABELS, $INTERACT_TYPE, $DEATH_TYPES, $iconBase, $siteNick);
?>
<tr data-log-id="<?= (int)$r['id'] ?>">
  <td class="small"><?= h($r['ts_msk'] ?? '') ?></td>
  <td><?= h($r['player_name'] ?? $r['player_uuid'] ?? '') ?></td>
  <td>
    <div><b><?= h($aLabel) ?></b></div>
    <div class="small"><code><?= h($a) ?></code></div>
    <div style="margin-top:8px"><?= exact_record_download_btn($r) ?></div>
  </td>
  <td class="small">
    <div><b><?= h($world) ?></b></div>
    <?php if ($dim): ?><div class="small"><?= h($dim) ?></div><?php endif; ?>
    <?php if ($pos): ?><div class="small"><?= h($pos) ?></div><?php endif; ?>
  </td>
  <td><?= $detailsHtml ?></td>
</tr>
<?php endforeach; ?>

<?php $lastDayOut = $lastDay; ?>

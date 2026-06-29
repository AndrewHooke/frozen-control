<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\ClickHouseClient;

class AdminLogsController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  private function mskOffsetHours(): int {
    return (int)($this->config['logs']['msk_offset_hours'] ?? 3);
  }

  private function normalizeDate(?string $s): ?string {
    if (!$s) return null;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return null;
    return $s;
  }

  private function normalizeDateTimeLocal(?string $s): ?string {
    // HTML datetime-local: 2026-02-04T13:45
    if (!$s) return null;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $s)) return null;
    return $s;
  }

  private function mskToUtc(?string $dtLocal): ?string {
    // $dtLocal is MSK in datetime-local format. Parse as UTC and subtract MSK offset.
    $dtLocal = $this->normalizeDateTimeLocal($dtLocal);
    if (!$dtLocal) return null;
    $dt = \DateTimeImmutable::createFromFormat('Y-m-d\\TH:i', $dtLocal, new \DateTimeZone('UTC'));
    if (!$dt) return null;
    $offH = $this->mskOffsetHours();
    $dtUtc = $dt->modify((-$offH >= 0 ? '+' : '') . (-$offH) . ' hours');
    return $dtUtc->format('Y-m-d H:i:s');
  }

  private function getConfiguredWorlds(): array {
    $w = $this->config['logs']['worlds'] ?? [];
    if (!is_array($w)) return [];
    $out = [];
    foreach ($w as $v) {
      $v = trim((string)$v);
      if ($v !== '') $out[] = $v;
    }
    $out = array_values(array_unique($out));
    sort($out);
    return $out;
  }

  private function defaultTodayMsk(): string {
    $offH = $this->mskOffsetHours();
    $dt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    $dtMsk = $dt->modify(($offH>=0?'+':'').$offH.' hours');
    return $dtMsk->format('Y-m-d');
  }

  public function index() {
    $this->auth->requireLogin();
    $this->rbac->require('logs.manage');

    // from/to can be either date (YYYY-MM-DD) or datetime-local (YYYY-MM-DDTHH:MM)
    $fromRaw = (string)($_GET['from'] ?? '');
    $toRaw   = (string)($_GET['to'] ?? '');

    $fromDtLocal = $this->normalizeDateTimeLocal($fromRaw);
    $toDtLocal   = $this->normalizeDateTimeLocal($toRaw);

    if (!$fromDtLocal) {
      $d = $this->normalizeDate($fromRaw);
      if ($d) $fromDtLocal = $d . 'T00:00';
    }
    if (!$toDtLocal) {
      $d = $this->normalizeDate($toRaw);
      if ($d) $toDtLocal = $d . 'T23:59';
    }

    if (!$fromDtLocal && !$toDtLocal) {
      $day = $this->defaultTodayMsk();
      $fromDtLocal = $day . 'T00:00';
      $toDtLocal   = $day . 'T23:59';
    }

    $fromUtc = $this->mskToUtc($fromDtLocal);
    $toUtc   = $this->mskToUtc($toDtLocal);
    $world = trim((string)($_GET['world'] ?? ''));
    $dim   = trim((string)($_GET['dimension'] ?? ''));

    $fromDay = substr($fromDtLocal, 0, 10);
    $focusDay = $this->normalizeDate($_GET['focus_day'] ?? null) ?? $fromDay;
    $focusAction = trim((string)($_GET['focus_action'] ?? 'block_break'));

    $byDay = [];
    $top = [];
    $topTitle = '';

    $ch = new ClickHouseClient($this->config);
    if (!$ch->isConfigured()) {
      $_SESSION['flash'] = ['type'=>'error','text'=>'ClickHouse не настроен (logs.clickhouse.db)'];
    } else {
      $bind = [];
      $where = 'WHERE 1=1';
      if ($fromUtc) { $where .= ' AND ts_utc >= ?'; $bind[] = $fromUtc; }
      if ($toUtc) { $where .= ' AND ts_utc <= ?'; $bind[] = $toUtc; }
      if ($world !== '') { $where .= ' AND world = ?'; $bind[] = $world; }
      if ($dim !== '') { $where .= ' AND dimension LIKE ?'; $bind[] = '%'.$dim.'%'; }

      $r = $ch->select("SELECT toString(day_msk) AS day_msk, action, count() cnt FROM mc_logs {$where} GROUP BY day_msk, action ORDER BY day_msk DESC, cnt DESC", $bind);
      if ($r['ok']) {
        foreach (($r['rows'] ?? []) as $row) {
          $d = (string)($row['day_msk'] ?? '');
          $a = (string)($row['action'] ?? '');
          $c = (int)($row['cnt'] ?? 0);
          if ($d === '' || $a === '') continue;
          if (!isset($byDay[$d])) $byDay[$d] = [];
          $byDay[$d][$a] = $c;
        }
      } else {
        $st = (int)($r['status'] ?? 0);
        $sn = trim((string)($r['snippet'] ?? ''));
        $msg = 'Не удалось загрузить сводку логов (ClickHouse)';
        if ($st) $msg .= " [HTTP {$st}]";
        if ($sn !== '') $msg .= ": " . mb_substr($sn, 0, 200, 'UTF-8');
        $_SESSION['flash'] = ['type'=>'error','text'=>$msg];
      }

      // top list for a focus day
      if ($focusDay === '' && $fromUtc) $focusDay = substr((string)$fromUtc, 0, 10);
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $focusDay)) $focusDay = date('Y-m-d');

      $bind2 = [$focusDay];
      $where2 = 'WHERE day_msk = ?';
      if ($world !== '') { $where2 .= ' AND world = ?'; $bind2[] = $world; }
      if ($dim !== '') { $where2 .= ' AND dimension LIKE ?'; $bind2[] = '%'.$dim.'%'; }

      $topTitle = 'Топ по игрокам';
      $sqlTop = "SELECT player_name AS k, count() cnt FROM mc_logs {$where2} AND action=? GROUP BY player_name ORDER BY cnt DESC LIMIT 30";
      $bind2[] = $focusAction;

      switch ($focusAction) {
        case 'death':
          $topTitle = 'Кто чаще всего умирал';
          $sqlTop = "SELECT player_name AS k, count() cnt FROM mc_logs {$where2} AND action='death' GROUP BY player_name ORDER BY cnt DESC LIMIT 30";
          array_pop($bind2);
          break;
        case 'kill':
          $topTitle = 'Кого чаще всего убивали (по target)';
          $sqlTop = "SELECT target AS k, count() cnt FROM mc_logs {$where2} AND action='kill' AND target<>'' GROUP BY target ORDER BY cnt DESC LIMIT 30";
          array_pop($bind2);
          break;
        case 'block_break':
        case 'block_place':
          $topTitle = ($focusAction === 'block_break') ? 'Какие блоки чаще ломали' : 'Какие блоки чаще ставили';
          $sqlTop = "SELECT block_id AS k, count() cnt FROM mc_logs {$where2} AND action=? AND block_id<>'' GROUP BY block_id ORDER BY cnt DESC LIMIT 30";
          break;
        case 'item_drop':
        case 'item_pickup':
          $topTitle = ($focusAction === 'item_drop') ? 'Какие предметы чаще выкидывали' : 'Какие предметы чаще подбирали';
          $sqlTop = "SELECT item_id AS k, count() cnt FROM mc_logs {$where2} AND action=? AND item_id<>'' GROUP BY item_id ORDER BY cnt DESC LIMIT 30";
          break;
        case 'command':
          $topTitle = 'Топ команд (по первому слову)';
          $sqlTop = "SELECT arrayElement(splitByChar(' ', text), 1) AS k, count() cnt FROM mc_logs {$where2} AND action='command' AND text<>'' GROUP BY k ORDER BY cnt DESC LIMIT 30";
          array_pop($bind2);
          break;
        case 'chat_local':
        case 'chat_global':
        case 'chat_mod':
        case 'pm':
          $topTitle = 'Кто чаще писал';
          $sqlTop = "SELECT player_name AS k, count() cnt FROM mc_logs {$where2} AND action=? GROUP BY player_name ORDER BY cnt DESC LIMIT 30";
          break;
        default:
          $topTitle = 'Топ по игрокам';
          $sqlTop = "SELECT player_name AS k, count() cnt FROM mc_logs {$where2} AND action=? GROUP BY player_name ORDER BY cnt DESC LIMIT 30";
          break;
      }

      $r2 = $ch->select($sqlTop, $bind2);
      $top = ($r2['ok'] ? ($r2['rows'] ?? []) : []);
    }

    $actions = [
      'login','logout','dimension_change',
      'block_break','block_place',
      'item_drop','item_pickup',
      'chat_local','chat_global','chat_mod','pm',
      'command','death','kill','inventory_snapshot'
    ];

    return View::render('admin_logs', [
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config,
      'worlds'=>$this->getConfiguredWorlds(),
      'filters'=>['from'=>$fromDtLocal,'to'=>$toDtLocal,'world'=>$world,'dimension'=>$dim,'focus_day'=>$focusDay,'focus_action'=>$focusAction],
      'byDay'=>$byDay,
      'top'=>$top,
      'topTitle'=>$topTitle,
      'actions'=>$actions
    ]);
  }

  // Совместимость со старой ссылкой /admin/logs
  public function legacyRedirect() {
    $this->auth->requireLogin();
    $this->rbac->require('logs.manage');
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    $to = BASE_PATH . '/logs/manage' . ($qs ? ('?' . $qs) : '');
    header('Location: ' . $to, true, 302);
    exit;
  }

  public function delete() {
    $this->auth->requireLogin();
    $this->rbac->require('logs.manage');
    $this->csrf->requireToken();

    $fromRaw = (string)($_POST['from'] ?? '');
    $toRaw   = (string)($_POST['to'] ?? '');

    $fromDtLocal = $this->normalizeDateTimeLocal($fromRaw);
    $toDtLocal   = $this->normalizeDateTimeLocal($toRaw);

    if (!$fromDtLocal) {
      $d = $this->normalizeDate($fromRaw);
      if ($d) $fromDtLocal = $d . 'T00:00';
    }
    if (!$toDtLocal) {
      $d = $this->normalizeDate($toRaw);
      if ($d) $toDtLocal = $d . 'T23:59';
    }

    $fromUtc = $this->mskToUtc($fromDtLocal);
    $toUtc   = $this->mskToUtc($toDtLocal);

    if (!$fromUtc || !$toUtc) {
      $_SESSION['flash'] = ['type'=>'error','text'=>'Укажи дату и время (от и до)'];
      header('Location: ' . BASE_PATH . '/logs/manage');
      exit;
    }

    $world = trim((string)($_POST['world'] ?? ''));
    $dim   = trim((string)($_POST['dimension'] ?? ''));
    $player = trim((string)($_POST['player'] ?? ''));
    $action = trim((string)($_POST['action'] ?? ''));
    $block  = trim((string)($_POST['block_id'] ?? ''));
    $item   = trim((string)($_POST['item_id'] ?? ''));
    $target = trim((string)($_POST['target'] ?? ''));
    $q      = trim((string)($_POST['q'] ?? ''));

    // Защита от случайного массового удаления: требуем хотя бы один «узкий» фильтр.
    if ($action==='' && $player==='' && $block==='' && $item==='' && $target==='' && $q==='') {
      $_SESSION['flash'] = ['type'=>'error','text'=>'Укажи хотя бы один фильтр: действие/игрок/блок/предмет/цель/поиск. Иначе можно случайно удалить слишком много.'];
      header('Location: ' . BASE_PATH . '/logs/manage?' . http_build_query([
        'from'=>$fromDtLocal,'to'=>$toDtLocal,'world'=>$world,'dimension'=>$dim
      ]));
      exit;
    }

    $where = [];
    $bind = [];

    $where[] = "ts_utc >= ?"; $bind[] = $fromUtc;
    $where[] = "ts_utc <= ?"; $bind[] = $toUtc;

    if ($world !== '') { $where[] = "world = ?"; $bind[] = $world; }
    if ($dim !== '') { $where[] = "dimension LIKE ?"; $bind[] = '%'.$dim.'%'; }
    if ($player !== '') { $where[] = "player_name LIKE ?"; $bind[] = '%'.$player.'%'; }
    if ($action !== '') { $where[] = "action = ?"; $bind[] = $action; }
    if ($block !== '') { $where[] = "block_id = ?"; $bind[] = $block; }
    if ($item !== '') { $where[] = "item_id = ?"; $bind[] = $item; }
    if ($target !== '') { $where[] = "target LIKE ?"; $bind[] = '%'.$target.'%'; }
    if ($q !== '') {
      $where[] = "(text LIKE ? OR data_json LIKE ?)";
      $bind[] = '%'.$q.'%';
      $bind[] = '%'.$q.'%';
    }

    $mode = 'delete';

    $ch = new ClickHouseClient($this->config);
    if (!$ch->isConfigured()) {
      $_SESSION['flash'] = ['type'=>'error','text'=>'ClickHouse не настроен (logs.clickhouse.db)'];
    } else {
      $where = [];
      $bind = [];

      $where[] = 'ts_utc >= ?'; $bind[] = $fromUtc;
      $where[] = 'ts_utc <= ?'; $bind[] = $toUtc;
      if ($world !== '') { $where[] = 'world = ?'; $bind[] = $world; }
      if ($dim !== '') { $where[] = 'dimension LIKE ?'; $bind[] = '%'.$dim.'%'; }
      if ($player !== '') { $where[] = 'player_name LIKE ?'; $bind[] = '%'.$player.'%'; }
      if ($action !== '') { $where[] = 'action = ?'; $bind[] = $action; }
      if ($block !== '') { $where[] = 'block_id = ?'; $bind[] = $block; }
      if ($item !== '') { $where[] = 'item_id = ?'; $bind[] = $item; }
      if ($target !== '') { $where[] = 'target LIKE ?'; $bind[] = '%'.$target.'%'; }
      if ($q !== '') {
        $where[] = '(text LIKE ? OR data_json LIKE ?)';
        $bind[] = '%'.$q.'%';
        $bind[] = '%'.$q.'%';
      }
      $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

      $count = $ch->scalarInt("SELECT count() c FROM mc_logs {$whereSql}", $bind);
      if ($mode === 'preview') {
        $_SESSION['flash'] = ['type'=>'info','text'=>'Под условия попадает записей: '.$count];
      } else {
        // ClickHouse deletes are background mutations.
        $whereSqlNoWhere = trim($whereSql);
        $mutSql = "ALTER TABLE mc_logs DELETE " . ($whereSqlNoWhere ? $whereSqlNoWhere : 'WHERE 1=0');
        $sqlDel = $ch->interpolate($mutSql, $bind);
        $rDel = $ch->request($sqlDel . " SETTINGS mutations_sync = 1", null, [], []);
        if (!$rDel['ok']) {
          $st = (int)($rDel['status'] ?? 0);
          $sn = trim((string)($rDel['snippet'] ?? ''));
          $msg = 'Не удалось удалить (ClickHouse)';
          if ($st) $msg .= " [HTTP {$st}]";
          if ($sn !== '') $msg .= ": " . mb_substr($sn, 0, 200, 'UTF-8');
          $_SESSION['flash'] = ['type'=>'error','text'=>$msg];
        } else {
          // best-effort wait for mutation to finish (small timeout)
          $deadline = microtime(true) + 5.0;
          $dbName = (string)($this->config['logs']['clickhouse']['db'] ?? $this->config['clickhouse']['db'] ?? '');
          while (microtime(true) < $deadline) {
            $m = $ch->scalarInt(
              "SELECT count() c FROM system.mutations WHERE database=? AND table='mc_logs' AND is_done=0",
              [$dbName]
            );
            if ($m === 0) break;
            usleep(200000);
          }
          $_SESSION['flash'] = ['type'=>'ok','text'=>'Удалено записей: '.$count];
        }
      }
    }

    header('Location: ' . BASE_PATH . '/logs/manage?' . http_build_query([
      'from'=>$fromDtLocal,'to'=>$toDtLocal,'world'=>$world,'dimension'=>$dim
    ]));
    exit;
  }
}

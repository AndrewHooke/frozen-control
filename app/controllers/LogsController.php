<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\ClickHouseClient;

class LogsController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  private function mskOffsetHours(): int {
    // MSK = UTC+3 (без перехода на летнее время)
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
    // $dtLocal is MSK in datetime-local format. We parse it as UTC and then subtract MSK offset.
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

  private function todayMsk(): string {
    $offH = $this->mskOffsetHours();
    $dt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    $dtMsk = $dt->modify(($offH>=0?'+':'').$offH.' hours');
    return $dtMsk->format('Y-m-d');
  }

  private function normalizePlayer(?string $s): string {
    $s = trim((string)$s);
    // Minecraft nick: a-zA-Z0-9_ (обычно до 16, но у нас в логах до 32)
    $s = preg_replace('/[^a-zA-Z0-9_]/', '', $s);
    return substr($s, 0, 32);
  }

  private function relDayLabel(string $dayMsk): string {
    $today = $this->todayMsk();
    if ($dayMsk === $today) return 'Сегодня';
    $y = (new \DateTimeImmutable($today, new \DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d');
    if ($dayMsk === $y) return 'Вчера';
    return $dayMsk;
  }




  // --- Boolean search parser (supports: И/AND, ИЛИ/OR, НЕ/NOT, parentheses) ---
  private function tokenizeBool(string $s): array {
    $s = trim($s);
    if ($s === '') return [];

    $len = mb_strlen($s, 'UTF-8');
    $i = 0;
    $toks = [];

    while ($i < $len) {
      $ch = mb_substr($s, $i, 1, 'UTF-8');

      // whitespace
      if (preg_match('/\s/u', $ch)) { $i++; continue; }

      // parentheses
      if ($ch === '(' || $ch === ')') { $toks[] = ['type'=>$ch]; $i++; continue; }

      // symbolic operators
      $two = ($i + 1 < $len) ? mb_substr($s, $i, 2, 'UTF-8') : '';
      if ($two === '&&') { $toks[] = ['type'=>'AND']; $i += 2; continue; }
      if ($two === '||') { $toks[] = ['type'=>'OR']; $i += 2; continue; }
      if ($ch === '!') { $toks[] = ['type'=>'NOT']; $i++; continue; }

      // quoted term
      if ($ch === '"') {
        $i++; // skip opening quote
        $start = $i;
        while ($i < $len && mb_substr($s, $i, 1, 'UTF-8') !== '"') $i++;
        $val = mb_substr($s, $start, $i - $start, 'UTF-8');
        if ($i < $len && mb_substr($s, $i, 1, 'UTF-8') === '"') $i++; // skip closing
        $val = trim($val);
        if ($val !== '') $toks[] = ['type'=>'TERM','value'=>$val];
        continue;
      }

      // word token until whitespace or paren
      $start = $i;
      while ($i < $len) {
        $ch2 = mb_substr($s, $i, 1, 'UTF-8');
        if (preg_match('/\s/u', $ch2) || $ch2 === '(' || $ch2 === ')') break;
        $i++;
      }
      $word = trim(mb_substr($s, $start, $i - $start, 'UTF-8'));
      if ($word === '') continue;

      $upper = mb_strtoupper($word, 'UTF-8');
      if ($upper === 'И' || $upper === 'AND') { $toks[] = ['type'=>'AND']; continue; }
      if ($upper === 'ИЛИ' || $upper === 'OR') { $toks[] = ['type'=>'OR']; continue; }
      if ($upper === 'НЕ' || $upper === 'NOT') { $toks[] = ['type'=>'NOT']; continue; }

      $toks[] = ['type'=>'TERM','value'=>$word];
    }

    // Insert implicit AND where appropriate (e.g. "foo bar" => foo AND bar)
    $out = [];
    $prev = null;
    foreach ($toks as $tok) {
      $needAnd = false;
      if ($prev) {
        $prevIsVal = in_array($prev['type'], ['TERM', ')'], true);
        $curIsValStart = in_array($tok['type'], ['TERM', '(', 'NOT'], true);
        if ($prevIsVal && $curIsValStart) $needAnd = true;
      }
      if ($needAnd) $out[] = ['type'=>'AND'];
      $out[] = $tok;
      $prev = $tok;
    }

    return $out;
  }

  private function parseBoolToSql(string $input, callable $termToSql): array {
    $toks = $this->tokenizeBool($input);
    if (!$toks) return ['', []];

    $prec = ['OR'=>1, 'AND'=>2, 'NOT'=>3];
    $rightAssoc = ['NOT'=>true];

    // Shunting-yard to RPN
    $out = [];
    $stack = [];

    foreach ($toks as $tok) {
      $t = $tok['type'];
      if ($t === 'TERM') {
        $out[] = $tok;
        continue;
      }
      if ($t === '(') { $stack[] = $tok; continue; }
      if ($t === ')') {
        while ($stack && end($stack)['type'] !== '(') $out[] = array_pop($stack);
        if (!$stack) throw new \RuntimeException('Mismatched parentheses');
        array_pop($stack); // pop '('
        continue;
      }
      if (!isset($prec[$t])) continue;

      while ($stack) {
        $top = end($stack)['type'];
        if (!isset($prec[$top])) break;
        $pTop = $prec[$top];
        $pCur = $prec[$t];
        $isRight = (bool)($rightAssoc[$t] ?? false);
        if ((!$isRight && $pCur <= $pTop) || ($isRight && $pCur < $pTop)) {
          $out[] = array_pop($stack);
        } else break;
      }
      $stack[] = $tok;
    }

    while ($stack) {
      $top = array_pop($stack);
      if ($top['type'] === '(' || $top['type'] === ')') throw new \RuntimeException('Mismatched parentheses');
      $out[] = $top;
    }

    // Build AST from RPN
    $nodeStack = [];
    foreach ($out as $tok) {
      $t = $tok['type'];
      if ($t === 'TERM') {
        $nodeStack[] = $tok;
        continue;
      }
      if ($t === 'NOT') {
        if (!$nodeStack) throw new \RuntimeException('Bad NOT');
        $a = array_pop($nodeStack);
        $nodeStack[] = ['type'=>'NOT', 'a'=>$a];
        continue;
      }
      if ($t === 'AND' || $t === 'OR') {
        if (count($nodeStack) < 2) throw new \RuntimeException('Bad operator');
        $b = array_pop($nodeStack);
        $a = array_pop($nodeStack);
        $nodeStack[] = ['type'=>$t, 'a'=>$a, 'b'=>$b];
        continue;
      }
    }
    if (count($nodeStack) !== 1) throw new \RuntimeException('Bad expression');
    $ast = $nodeStack[0];

    $compile = function($node) use (&$compile, $termToSql): array {
      $t = $node['type'];
      if ($t === 'TERM') {
        return $termToSql((string)($node['value'] ?? ''));
      }
      if ($t === 'NOT') {
        [$sqlA, $bindA] = $compile($node['a']);
        if ($sqlA === '') return ['', []];
        return ['NOT (' . $sqlA . ')', $bindA];
      }
      if ($t === 'AND' || $t === 'OR') {
        [$sqlA, $bindA] = $compile($node['a']);
        [$sqlB, $bindB] = $compile($node['b']);
        if ($sqlA === '') return [$sqlB, $bindB];
        if ($sqlB === '') return [$sqlA, $bindA];
        return ['(' . $sqlA . ' ' . $t . ' ' . $sqlB . ')', array_merge($bindA, $bindB)];
      }
      return ['', []];
    };

    return $compile($ast);
  }

  private function getUserLogsUi(): string {
    $u = $this->auth->user();
    if (!$u) return 'classic';
    try {
      $stmt = $this->db->prepare("SELECT logs_ui FROM user_settings WHERE user_id=? LIMIT 1");
      $stmt->execute([(int)$u['id']]);
      $v = (string)($stmt->fetchColumn() ?? '');
      if ($v === 'compact' || $v === 'classic') return $v;
    } catch (\Throwable $e) {}
    return 'classic';
  }

  public function index() {
    $this->auth->requireLogin();
    $this->rbac->require('logs.view');

    $ui = $this->getUserLogsUi();
    $uiReq = trim((string)($_GET['ui'] ?? ''));
    if ($uiReq === 'classic' || $uiReq === 'compact') $ui = $uiReq;

    $offH = $this->mskOffsetHours();

    $qPlayer = trim((string)($_GET['player'] ?? ''));
    $qWorld  = trim((string)($_GET['world'] ?? ''));      // world label (dropdown)
    $qDim    = trim((string)($_GET['dimension'] ?? ''));  // dimension text filter
    $qText   = trim((string)($_GET['q'] ?? ''));

    // actions can be single or multi
    $qActions = $_GET['actions'] ?? ($_GET['action'] ?? []);
    if (!is_array($qActions)) $qActions = [$qActions];
    $qActions = array_values(array_filter(array_map(fn($v)=>trim((string)$v), $qActions), fn($v)=>$v!==''));

    // from/to can be either date (YYYY-MM-DD) or datetime-local (YYYY-MM-DDTHH:MM)
    $fromRaw = (string)($_GET['from'] ?? '');
    $toRaw   = (string)($_GET['to'] ?? '');

    $fromDtLocal = $this->normalizeDateTimeLocal($fromRaw);
    $toDtLocal   = $this->normalizeDateTimeLocal($toRaw);

    // If only date was provided, interpret as whole day in MSK.
    if (!$fromDtLocal) {
      $d = $this->normalizeDate($fromRaw);
      if ($d) $fromDtLocal = $d . 'T00:00';
    }
    if (!$toDtLocal) {
      $d = $this->normalizeDate($toRaw);
      if ($d) $toDtLocal = $d . 'T23:59';
    }

    // default: today in MSK (00:00..23:59)
    if (!$fromDtLocal && !$toDtLocal) {
      $dt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
      $dtMsk = $dt->modify(($offH>=0?'+':'').$offH.' hours');
      $day = $dtMsk->format('Y-m-d');
      $fromDtLocal = $day . 'T00:00';
      $toDtLocal   = $day . 'T23:59';
    }

    // Bind UTC timestamps
    $fromUtc = $this->mskToUtc($fromDtLocal);
    $toUtc   = $this->mskToUtc($toDtLocal);

    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = 200;

    // Query logs directly from ClickHouse (localhost).
    $ch = new ClickHouseClient($this->config);
    if (!$ch->isConfigured()) {
      $_SESSION['flash'] = ['type'=>'error','text'=>'ClickHouse не настроен (logs.clickhouse.db)'];
      $rows = [];
      $hasNext = false;
    } else {
      $where = [];
      $bind = [];
      if ($fromUtc) { $where[] = 'ts_utc >= ?'; $bind[] = $fromUtc; }
      if ($toUtc) { $where[] = 'ts_utc <= ?'; $bind[] = $toUtc; }
      if ($qWorld !== '') { $where[] = 'world = ?'; $bind[] = $qWorld; }
      if ($qDim !== '') { $where[] = 'dimension LIKE ?'; $bind[] = '%'.$qDim.'%'; }
      if ($qPlayer !== '') {
        try {
          [$pSql, $pBind] = $this->parseBoolToSql($qPlayer, function(string $term): array {
            $term = trim($term);
            // Minecraft nick chars (partial match allowed)
            $term = preg_replace('/[^a-zA-Z0-9_]/', '', $term);
            $term = substr($term, 0, 32);
            if ($term === '') return ['', []];
            return ['player_name LIKE ?', ['%' . $term . '%']];
          });
          if ($pSql !== '') { $where[] = $pSql; foreach ($pBind as $v) $bind[] = $v; }
        } catch (\Throwable $e) {
          // fallback: old behavior
          $where[] = 'player_name LIKE ?';
          $bind[] = '%' . $qPlayer . '%';
        }
      }
      if ($qText !== '') {
        try {
          [$qSql, $qBind] = $this->parseBoolToSql($qText, function(string $term): array {
            $term = trim($term);
            if ($term === '') return ['', []];
            if (mb_strlen($term, 'UTF-8') > 200) $term = mb_substr($term, 0, 200, 'UTF-8');

            $field = null;
            $val = $term;
            $pos = mb_strpos($term, ':', 0, 'UTF-8');
            if ($pos !== false) {
              $f = mb_strtolower(mb_substr($term, 0, $pos, 'UTF-8'), 'UTF-8');
              $v = trim(mb_substr($term, $pos + 1, null, 'UTF-8'));
              if ($v !== '') {
                $map = [
                  'message' => 'message',
                  'msg' => 'message',
                  'text' => 'message',
                  'item' => 'item',
                  'itemid' => 'item',
                  'blockid' => 'block',
                  'block' => 'block',
                  'server' => 'server',
                  'target' => 'target',
                ];
                if (isset($map[$f])) { $field = $map[$f]; $val = $v; }
              }
            }

            $like = '%' . $val . '%';
            if ($field === 'message') {
              return ['text LIKE ?', [$like]];
            }
            if ($field === 'item') {
              return ['item_id LIKE ?', [$like]];
            }
            if ($field === 'block') {
              return ['block_id LIKE ?', [$like]];
            }
            if ($field === 'server') {
              return ['server LIKE ?', [$like]];
            }
            if ($field === 'target') {
              return ['target LIKE ?', [$like]];
            }

            // default: same as old behavior (text/JSON/block/item/target)
            return ['(text LIKE ? OR data_json LIKE ? OR block_id LIKE ? OR item_id LIKE ? OR target LIKE ?)',
              [$like,$like,$like,$like,$like]
            ];
          });

          if ($qSql !== '') { $where[] = $qSql; foreach ($qBind as $v) $bind[] = $v; }
        } catch (\Throwable $e) {
          // fallback: old behavior
          $where[] = '(' . 'text LIKE ? OR data_json LIKE ? ' . 'OR block_id LIKE ? OR item_id LIKE ? OR target LIKE ?' . ')';
          $like = '%' . $qText . '%';
          $bind[] = $like;
          $bind[] = $like;
          $bind[] = $like;
          $bind[] = $like;
          $bind[] = $like;
        }
      }
      if (!empty($qActions)) {
        $in = implode(',', array_fill(0, count($qActions), '?'));
        $where[] = 'action IN (' . $in . ')';
        foreach ($qActions as $a) $bind[] = $a;
      }

      $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
      $offset = ($page - 1) * $limit;
      $limitPlus = $limit + 1;
      $offH = $this->mskOffsetHours();

      $sql = "SELECT\n".
        "  id,\n".
        "  formatDateTime(ts_utc + INTERVAL {$offH} HOUR, '%Y-%m-%d %H:%i:%S') AS ts_msk,\n".
        "  toString(day_msk) AS day_msk,\n".
        "  server, player_uuid, player_name, world, dimension, action, x, y, z,\n".
        "  block_id, item_id, target, text, data_json, ip\n".
        "FROM mc_logs\n".
        "{$whereSql}\n".
        "ORDER BY ts_utc DESC, id DESC\n".
        "LIMIT {$offset}, {$limitPlus}";

      $resp = $ch->select($sql, $bind);
      if (!$resp['ok']) {
        $st = (int)($resp['status'] ?? 0);
        $sn = trim((string)($resp['snippet'] ?? ''));
        $msg = 'Не удалось загрузить логи (ClickHouse)';
        if ($st) $msg .= " [HTTP {$st}]";
        if ($sn !== '') $msg .= ": " . mb_substr($sn, 0, 200, 'UTF-8');
        $_SESSION['flash'] = ['type'=>'error','text'=>$msg];
        $rows = [];
        $hasNext = false;
      } else {
        $rows = $resp['rows'] ?? [];
        $hasNext = (is_array($rows) && count($rows) > $limit);
        if ($hasNext) array_pop($rows);
      }
    }

    // список действий для фильтра
    $actions = [
      'login','logout',
      'block_break','block_place',
      'item_drop',
      'chat_local','chat_global','chat_mod',
      'death','kill',
      'inventory_snapshot',
    ];

    if (!empty($_GET['partial'])) {
      // JSON payload with rendered rows only (for infinite scroll)
      ob_start();
      $filters = [
        'player'=>$qPlayer,
        'world'=>$qWorld,
        'dimension'=>$qDim,
        'actions'=>$qActions,
        'q'=>$qText,
        'from'=>$fromDtLocal,
        'to'=>$toDtLocal,
        'page'=>$page
      ];
      $worlds = $this->getConfiguredWorlds();
      $auth = $this->auth; $rbac = $this->rbac; $csrf = $this->csrf; $config = $this->config;
      // Render rows/cards depending on selected UI
      if ($ui === 'classic') {
        require __DIR__ . '/../views/logs_rows.php';
      } else {
        require __DIR__ . '/../views/partials/logs_cards.php';
      }
      $html = ob_get_clean();
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode(['ok'=>true,'html'=>$html,'hasNext'=>$hasNext,'page'=>$page], JSON_UNESCAPED_UNICODE);
      exit;
    }

        return View::render($ui === 'classic' ? 'logs_index_classic' : 'logs_index', [
      'rows'=>$rows,
      'actions'=>$actions,
      'worlds'=>$this->getConfiguredWorlds(),
      'filters'=>[
        'player'=>$qPlayer,
        'world'=>$qWorld,
        'dimension'=>$qDim,
        'actions'=>$qActions,
        'q'=>$qText,
        'from'=>$fromDtLocal,
        'to'=>$toDtLocal,
        'page'=>$page
      ],
      'hasNext'=>$hasNext,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function player() {
    $this->auth->requireLogin();
    $this->rbac->require('logs.view');

    $player = $this->normalizePlayer($_GET['player'] ?? '');
    if ($player === '') {
      http_response_code(400);
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode(['ok'=>false,'error'=>'missing player'], JSON_UNESCAPED_UNICODE);
      exit;
    }

    $day = $this->normalizeDate($_GET['day'] ?? null) ?? $this->todayMsk();
    $offH = $this->mskOffsetHours();

    $ch = new ClickHouseClient($this->config);
    if (!$ch->isConfigured()) {
      http_response_code(500);
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode(['ok'=>false,'error'=>'ClickHouse not configured'], JSON_UNESCAPED_UNICODE);
      exit;
    }

    $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    $from30Utc = $nowUtc->modify('-30 days')->format('Y-m-d H:i:s');

    // Summary (30 days) excluding inventory_snapshot
    $sqlTotal = "SELECT count() AS cnt\n".
      "FROM mc_logs\n".
      "WHERE player_name = ? AND ts_utc >= ? AND action != 'inventory_snapshot'";
    $rTotal = $ch->select($sqlTotal, [$player, $from30Utc]);
    $total30 = 0;
    if ($rTotal['ok'] && !empty($rTotal['rows'][0]['cnt'])) $total30 = (int)$rTotal['rows'][0]['cnt'];

    $sqlFirstLogin = "SELECT\n".
      "  formatDateTime(min(ts_utc) + INTERVAL {$offH} HOUR, '%Y-%m-%d') AS d\n".
      "FROM mc_logs\n".
      "WHERE player_name = ? AND action = 'login'";
    $rFirst = $ch->select($sqlFirstLogin, [$player]);
    $firstLogin = '';
    if ($rFirst['ok'] && isset($rFirst['rows'][0]['d'])) $firstLogin = (string)$rFirst['rows'][0]['d'];

    if ($firstLogin === '') {
      // fallback: first non-snapshot event
      $sqlFirstAny = "SELECT\n".
        "  formatDateTime(min(ts_utc) + INTERVAL {$offH} HOUR, '%Y-%m-%d') AS d\n".
        "FROM mc_logs\n".
        "WHERE player_name = ? AND action != 'inventory_snapshot'";
      $r = $ch->select($sqlFirstAny, [$player]);
      if ($r['ok'] && isset($r['rows'][0]['d'])) $firstLogin = (string)$r['rows'][0]['d'];
    }

    $sqlLast = "SELECT\n".
      "  formatDateTime(max(ts_utc) + INTERVAL {$offH} HOUR, '%Y-%m-%d %H:%i:%S') AS ts\n".
      "FROM mc_logs\n".
      "WHERE player_name = ? AND action != 'inventory_snapshot'";
    $rLast = $ch->select($sqlLast, [$player]);
    $lastTsMsk = '';
    if ($rLast['ok'] && isset($rLast['rows'][0]['ts'])) $lastTsMsk = (string)$rLast['rows'][0]['ts'];
    $lastDay = $lastTsMsk ? substr($lastTsMsk, 0, 10) : '';

    // Activity per day for last 30 days
    $sqlDays = "SELECT toString(day_msk) AS day, count() AS cnt\n".
      "FROM mc_logs\n".
      "WHERE player_name = ? AND ts_utc >= ? AND action != 'inventory_snapshot'\n".
      "GROUP BY day_msk\n".
      "ORDER BY day_msk";
    $rDays = $ch->select($sqlDays, [$player, $from30Utc]);
    $days = [];
    if ($rDays['ok'] && is_array($rDays['rows'] ?? null)) {
      foreach ($rDays['rows'] as $row) {
        $d = (string)($row['day'] ?? '');
        if ($d === '') continue;
        $days[] = ['day'=>$d, 'cnt'=>(int)($row['cnt'] ?? 0)];
      }
    }

    // Per selected day (MSK)
    $sqlByHour = "SELECT\n".
      "  toHour(ts_utc + INTERVAL {$offH} HOUR) AS h,\n".
      "  count() AS cnt\n".
      "FROM mc_logs\n".
      "WHERE player_name = ? AND day_msk = toDate(?) AND action != 'inventory_snapshot'\n".
      "GROUP BY h\n".
      "ORDER BY h";
    $rHour = $ch->select($sqlByHour, [$player, $day]);
    $byHour = array_fill(0, 24, 0);
    if ($rHour['ok'] && is_array($rHour['rows'] ?? null)) {
      foreach ($rHour['rows'] as $row) {
        $h = (int)($row['h'] ?? -1);
        if ($h >= 0 && $h <= 23) $byHour[$h] = (int)($row['cnt'] ?? 0);
      }
    }

    $sqlByAction = "SELECT action, count() AS cnt\n".
      "FROM mc_logs\n".
      "WHERE player_name = ? AND day_msk = toDate(?) AND action != 'inventory_snapshot'\n".
      "GROUP BY action\n".
      "ORDER BY cnt DESC, action ASC\n".
      "LIMIT 20";
    $rAct = $ch->select($sqlByAction, [$player, $day]);
    $actions = [];
    $totalDay = 0;
    if ($rAct['ok'] && is_array($rAct['rows'] ?? null)) {
      foreach ($rAct['rows'] as $row) {
        $a = (string)($row['action'] ?? '');
        if ($a === '') continue;
        $c = (int)($row['cnt'] ?? 0);
        $actions[] = ['action'=>$a, 'cnt'=>$c];
        $totalDay += $c;
      }
    }

    $sqlByServer = "SELECT world AS w, count() AS cnt\n".
      "FROM mc_logs\n".
      "WHERE player_name = ? AND day_msk = toDate(?) AND action != 'inventory_snapshot'\n".
      "GROUP BY w\n".
      "ORDER BY cnt DESC, w ASC\n".
      "LIMIT 20";
    $rSrv = $ch->select($sqlByServer, [$player, $day]);
    $servers = [];
    if ($rSrv['ok'] && is_array($rSrv['rows'] ?? null)) {
      foreach ($rSrv['rows'] as $row) {
        $s = (string)($row['w'] ?? '');
        if ($s === '') $s = 'unknown';
        $c = (int)($row['cnt'] ?? 0);
        $servers[] = ['server'=>$s, 'cnt'=>$c];
      }
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
      'ok'=>true,
      'player'=>$player,
      'day'=>$day,
      'dayLabel'=>$this->relDayLabel($day),
      'total30'=>$total30,
      'firstLogin'=>$firstLogin,
      'lastActivity'=>$lastTsMsk,
      'lastActivityLabel'=>$lastDay ? $this->relDayLabel($lastDay) : '',
      'activity30'=>$days,
      'dayTotal'=>$totalDay,
      'byHour'=>$byHour,
      'byAction'=>$actions,
      'byServer'=>$servers,
      'skinUrl'=>BASE_PATH . '/public/img/skin_body.php?nick=' . rawurlencode($player),
      'maxDay'=>$this->todayMsk(),
    ], JSON_UNESCAPED_UNICODE);
    exit;
  }
}

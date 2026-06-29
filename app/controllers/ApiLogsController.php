<?php
namespace App\Controllers;

use App\Core\Helpers;

class ApiLogsController {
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

  private function deny(int $code, string $msg): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>false,'error'=>$msg], JSON_UNESCAPED_UNICODE);
    exit;
  }

  private function ok(array $extra = []): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>true] + $extra, JSON_UNESCAPED_UNICODE);
  }

  private function readBody(): string {
    $raw = file_get_contents('php://input');
    if ($raw === false) return '';

    $enc = strtolower((string)($_SERVER['HTTP_CONTENT_ENCODING'] ?? ''));
    if ($enc === 'gzip') {
      $decoded = @gzdecode($raw);
      if ($decoded !== false) return $decoded;
    }
    return $raw;
  }

  public function ingest() {
    // Без сессии/логина: только token
    $token = (string)($this->config['logs']['ingest_token'] ?? '');
    if ($token === '') $this->deny(500, 'Server not configured (missing logs.ingest_token)');

    $hdr = (string)($_SERVER['HTTP_X_LOG_TOKEN'] ?? '');
    if (!hash_equals($token, $hdr)) $this->deny(401, 'Unauthorized');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') $this->deny(405, 'Method not allowed');

    $body = $this->readBody();
    if ($body === '') $this->deny(400, 'Empty body');

    $data = json_decode($body, true);
    if (!is_array($data)) $this->deny(400, 'Invalid JSON');

    // принимаем либо {events:[...]} либо [...]
    $events = $data['events'] ?? $data;
    if (!is_array($events)) $this->deny(400, 'Invalid payload');

    $max = (int)($this->config['logs']['max_events_per_request'] ?? 500);
    if (count($events) > $max) $this->deny(413, 'Too many events');

    $offH = $this->mskOffsetHours();
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

    $rows = [];
    foreach ($events as $ev) {
      if (!is_array($ev)) continue;

      $ts = $ev['ts'] ?? null; // millis UTC
      if (!is_numeric($ts)) continue;
      $ts = (int)$ts;
      if ($ts < 0) continue;

      $dtUtc = (new \DateTimeImmutable('@' . (int)floor($ts/1000)))->setTimezone(new \DateTimeZone('UTC'));
      $tsUtcStr = $dtUtc->format('Y-m-d H:i:s');

      $dtMsk = $dtUtc->modify(($offH>=0?'+':'').$offH.' hours');
      $dayMsk = $dtMsk->format('Y-m-d');

      $server = substr((string)($ev['server'] ?? ''), 0, 50);
      $playerName = substr((string)($ev['player'] ?? ''), 0, 32);
      $playerUuid = substr((string)($ev['uuid'] ?? ''), 0, 36);
      $world = substr((string)($ev['world'] ?? ''), 0, 64);
      $dimension = substr((string)($ev['dim'] ?? ''), 0, 64);
      $action = substr((string)($ev['action'] ?? ''), 0, 32);

      $x = isset($ev['x']) ? (int)$ev['x'] : null;
      $y = isset($ev['y']) ? (int)$ev['y'] : null;
      $z = isset($ev['z']) ? (int)$ev['z'] : null;

      $blockId = substr((string)($ev['block'] ?? ''), 0, 128);
      $itemId  = substr((string)($ev['item'] ?? ''), 0, 128);
      $target  = substr((string)($ev['target'] ?? ''), 0, 64);

      // text может быть большим (чат/команды) — ограничим
      $text = (string)($ev['text'] ?? '');
      if (mb_strlen($text, 'UTF-8') > 2000) {
        $text = mb_substr($text, 0, 2000, 'UTF-8') . '…';
      }

      $dataJson = null;
      if (isset($ev['data'])) {
        $dataJson = json_encode($ev['data'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
      }
      if ($dataJson !== null && strlen($dataJson) > 16000) {
        // не даём JSON разрастись до мегабайт на один лог
        $dataJson = substr($dataJson, 0, 16000) . '...';
      }

      // обязательные поля
      if ($playerName === '' && $playerUuid === '') continue;
      if ($action === '') $action = 'unknown';

      $rows[] = [
        $tsUtcStr, $dayMsk, $server,
        $playerUuid, $playerName,
        $world, $dimension, $action,
        $x, $y, $z,
        $blockId ?: null, $itemId ?: null,
        $target ?: null, $text ?: null,
        $dataJson, $ip ?: null
      ];
    }

    if (!$rows) { $this->ok(['inserted'=>0]); return; }

    // Multi-row insert
    $cols = "(ts_utc, day_msk, server, player_uuid, player_name, world, dimension, action, x, y, z, block_id, item_id, target, text, data_json, ip)";
    $ph = "(" . implode(",", array_fill(0, 17, "?")) . ")";
    $valuesSql = implode(",", array_fill(0, count($rows), $ph));

    $sql = "INSERT INTO mc_logs {$cols} VALUES {$valuesSql}";
    $flat = [];
    foreach ($rows as $r) foreach ($r as $v) $flat[] = $v;

    try {
      $stmt = $this->db->prepare($sql);
      $stmt->execute($flat);
    } catch (\Throwable $e) {
      $this->deny(500, 'DB error');
    }

    $this->ok(['inserted'=>count($rows)]);
  }
}

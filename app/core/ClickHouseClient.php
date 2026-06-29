<?php
namespace App\Core;

/**
 * Tiny ClickHouse HTTP client.
 *
 * We use the HTTP interface (8123) so it works with PHP-FPM without extra extensions.
 * ClickHouse HTTP does not support server-side prepared statements, therefore we do safe interpolation for simple
 * scalar params using JSON string encoding (same approach as in the logs-server).
 */
class ClickHouseClient {
  private string $host;
  private int $port;
  private string $db;
  private string $user;
  private string $pass;
  private bool $https;
  private int $timeout;

  public function __construct(private array $config) {
    $ch = (array)($config['logs']['clickhouse'] ?? $config['clickhouse'] ?? []);
    $this->host = (string)($ch['host'] ?? '127.0.0.1');
    $this->port = (int)($ch['port'] ?? 8123);
    $this->db   = (string)($ch['db'] ?? '');
    $this->user = (string)($ch['user'] ?? '');
    $this->pass = (string)($ch['pass'] ?? '');
    $this->https = (bool)($ch['https'] ?? false);
    $this->timeout = (int)($ch['timeout'] ?? 15);
  }

  public function isConfigured(): bool {
    return $this->db !== '';
  }

  private function url(): string {
    $scheme = $this->https ? 'https' : 'http';
    $url = $scheme . '://' . $this->host . ':' . $this->port . '/?database=' . rawurlencode($this->db);
    if ($this->user !== '') $url .= '&user=' . rawurlencode($this->user);
    if ($this->pass !== '') $url .= '&password=' . rawurlencode($this->pass);
    return $url;
  }

  

/** Build base url and append extra query params (e.g. settings like multiquery=1). */
private function urlWith(array $params): string {
  $url = $this->url();
  foreach ($params as $k => $v) {
    if ($v === null) continue;
    $url .= '&' . rawurlencode((string)$k) . '=' . rawurlencode((string)$v);
  }
  return $url;
}

/** Execute raw SQL via HTTP POST. */
  public function request(string $sql, ?string $postBody = null, array $extraHeaders = [], array $urlParams = []): array {
    if (!$this->isConfigured()) return ['ok'=>false,'status'=>500,'error'=>'ClickHouse not configured (missing logs.clickhouse.db)'];

    $headers = array_merge([
      'Accept: application/json',
      'Content-Type: text/plain; charset=utf-8',
    ], $extraHeaders);

    $body = $sql . "\n";
    if ($postBody !== null) $body .= $postBody;

    if (function_exists('curl_init')) {
      $c = curl_init();
      curl_setopt($c, CURLOPT_URL, $this->urlWith($urlParams));
      curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
      // Fail fast on small VPS: we don't want the whole site to hang.
      curl_setopt($c, CURLOPT_CONNECTTIMEOUT, 2);
      curl_setopt($c, CURLOPT_TIMEOUT, max(1, $this->timeout));
      curl_setopt($c, CURLOPT_HTTPHEADER, $headers);
      curl_setopt($c, CURLOPT_POST, true);
      curl_setopt($c, CURLOPT_POSTFIELDS, $body);
      $resp = curl_exec($c);
      $err = curl_error($c);
      $status = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
      curl_close($c);
      if ($resp === false) return ['ok'=>false,'status'=>0,'error'=>$err ?: 'ClickHouse request failed'];

      if ($status < 200 || $status >= 300) {
        $snippet = mb_substr((string)$resp, 0, 400, 'UTF-8');
        return ['ok'=>false,'status'=>$status,'error'=>'ClickHouse HTTP '.$status,'body'=>$resp,'snippet'=>$snippet];
      }
      return ['ok'=>true, 'status'=>$status, 'body'=>$resp];
    }

    $opts = [
      'http' => [
        'method' => 'POST',
        'header' => implode("\r\n", $headers) . "\r\n",
        'timeout' => max(1, $this->timeout),
        'ignore_errors' => true,
        'content' => $body,
      ],
    ];
    $ctx = stream_context_create($opts);
    $resp = @file_get_contents($this->urlWith($urlParams), false, $ctx);
    $status = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
      foreach ($http_response_header as $h) {
        if (preg_match('~^HTTP/\S+\s+(\d+)~i', $h, $m)) { $status = (int)$m[1]; break; }
      }
    }
    if ($resp === false || $resp === null) return ['ok'=>false,'status'=>$status ?: 0,'error'=>'ClickHouse request failed'];
    if ($status < 200 || $status >= 300) {
      $snippet = mb_substr((string)$resp, 0, 400, 'UTF-8');
      return ['ok'=>false,'status'=>$status,'error'=>'ClickHouse HTTP '.$status,'body'=>$resp,'snippet'=>$snippet];
    }
    return ['ok'=>true, 'status'=>$status, 'body'=>$resp];
  }

  /**
   * Interpolate simple scalar params into SQL.
   * ClickHouse uses single quotes for string literals.
   * NOTE: JSON-style double quotes are identifiers in ClickHouse by default, so we must NOT use json_encode
   * for quoting.
   */
  public function interpolate(string $sql, array $params): string {
    if (!$params) return $sql;
    foreach ($params as $p) {
      $sql = preg_replace('/\?/', $this->quote($p), $sql, 1);
    }
    return $sql;
  }

  /** Quote a scalar value for ClickHouse SQL (single quotes). */
  private function quote($v): string {
    if ($v === null) return 'NULL';
    if (is_bool($v)) return $v ? '1' : '0';
    if (is_int($v) || is_float($v)) return (string)$v;

    $s = (string)$v;

    // If it looks like a datetime, wrap in toDateTime() for reliable comparisons.
    if (preg_match('/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2}$/', $s)) {
      $esc = str_replace(['\\', "'"], ['\\\\', "\\'"], $s);
      return "toDateTime('{$esc}')";
    }

    $esc = str_replace(['\\', "'"], ['\\\\', "\\'"], $s);
    return "'{$esc}'";
  }

  /** SELECT helper returning rows as associative arrays (FORMAT JSONEachRow). */
  public function select(string $sql, array $params = []): array {
    $sql = $this->interpolate($sql, $params) . " FORMAT JSONEachRow";
    $resp = $this->request($sql);
    if (!$resp['ok']) {
      return [
        'ok'=>false,
        'status'=>$resp['status'] ?? 0,
        'error'=>$resp['error'] ?? 'DB error',
        'snippet'=>$resp['snippet'] ?? null,
      ];
    }

    $rows = [];
    $body = (string)($resp['body'] ?? '');
    foreach (preg_split("/\r?\n/", trim($body)) as $line) {
      $line = trim($line);
      if ($line === '') continue;
      $j = json_decode($line, true);
      if (is_array($j)) $rows[] = $j;
    }
    return ['ok'=>true,'status'=>200,'rows'=>$rows];
  }

  public function scalarInt(string $sql, array $params = []): int {
    $r = $this->select($sql, $params);
    if (!$r['ok']) return 0;
    $rows = $r['rows'] ?? [];
    if (!$rows) return 0;
    $first = $rows[0];
    if (!is_array($first)) return 0;
    $v = reset($first);
    return (int)$v;
  }
}

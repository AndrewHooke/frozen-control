<?php
namespace App\Core;

/**
 * Server-side proxy client to the dedicated logs host (e.g. https://ahooke.ru).
 * Keeps the remote API token on the server (config.php), so it never leaks to the browser.
 */
class LogsRemoteClient {
  private $config;

  public function __construct(array $config) {
    $this->config = $config;
  }

  private function baseUrl(): string {
    $u = (string)($this->config['logs']['remote_base_url'] ?? '');
    return rtrim($u, '/');
  }

  private function apiToken(): string {
    return (string)($this->config['logs']['remote_api_token'] ?? '');
  }

  /**
   * @return array{ok:bool, status:int, data?:mixed, error?:string}
   */
  public function get(string $path, array $params = []): array {
    $url = $this->baseUrl() . $path;
    if ($params) $url .= (strpos($url, '?') !== false ? '&' : '?') . http_build_query($params);
    return $this->request('GET', $url);
  }

  /**
   * @return array{ok:bool, status:int, data?:mixed, error?:string}
   */
  public function post(string $path, array $payload = []): array {
    $url = $this->baseUrl() . $path;
    return $this->request('POST', $url, $payload);
  }

  private function request(string $method, string $url, ?array $payload = null): array {
    $headers = [
      'Accept: application/json',
      'Content-Type: application/json',
    ];
    $token = $this->apiToken();
    // Remote read/manage API uses X-Api-Token
    if ($token !== '') $headers[] = 'X-Api-Token: ' . $token;

    // Prefer cURL, but fall back to streams (some hosts disable/ext-missing curl).
    if (function_exists('curl_init')) {
      $ch = curl_init();
      curl_setopt($ch, CURLOPT_URL, $url);
      curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
      curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
      curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
      curl_setopt($ch, CURLOPT_TIMEOUT, 20);
      curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

      if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
      }

      $body = curl_exec($ch);
      $err = curl_error($ch);
      $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
      curl_close($ch);

      if ($body === false) {
        return ['ok' => false, 'status' => 0, 'error' => $err ?: 'cURL error'];
      }

      $data = json_decode($body, true);
      if (!is_array($data)) {
        return ['ok' => false, 'status' => $status ?: 0, 'error' => 'Bad JSON from remote'];
      }

      return [
        'ok' => (bool)($data['ok'] ?? ($status >= 200 && $status < 300)),
        'status' => $status,
        'data' => $data,
        'error' => $data['error'] ?? null,
      ];
    }

    $context = [
      'http' => [
        'method' => $method,
        'header' => implode("\r\n", $headers) . "\r\n",
        'timeout' => 20,
        'ignore_errors' => true,
      ],
    ];
    if ($payload !== null) {
      $context['http']['content'] = json_encode($payload, JSON_UNESCAPED_UNICODE);
    }

    $ctx = stream_context_create($context);
    $body = @file_get_contents($url, false, $ctx);
    $status = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
      foreach ($http_response_header as $h) {
        if (preg_match('~^HTTP/\S+\s+(\d+)~i', $h, $m)) { $status = (int)$m[1]; break; }
      }
    }
    if ($body === false || $body === null) {
      return ['ok' => false, 'status' => $status ?: 0, 'error' => 'HTTP request failed'];
    }

    $data = json_decode($body, true);
    if (!is_array($data)) {
      return ['ok' => false, 'status' => $status ?: 0, 'error' => 'Bad JSON from remote'];
    }

    return [
      'ok' => (bool)($data['ok'] ?? ($status >= 200 && $status < 300)),
      'status' => $status,
      'data' => $data,
      'error' => $data['error'] ?? null,
    ];
  }
}

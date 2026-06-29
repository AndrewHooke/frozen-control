<?php
namespace App\Core;

/**
 * Простая отправка уведомлений в Discord через вебхуки.
 * Хранение настроек: таблицы discord_webhooks + discord_webhook_events.
 */
class DiscordNotifier {
  /**
   * Метаданные событий для красивых embed-уведомлений.
   * Цвета — decimal RGB (0xRRGGBB).
   */
  private static array $eventMeta = [
    // event_code => [title, color]
    'staff.add' => ['Добавление сотрудника', 0x57F287],
    'staff.delete' => ['Удаление сотрудника', 0xED4245],
    'staff.reserve' => ['Перевод в резерв', 0xFEE75C],
    'staff.unreserve' => ['Возврат из резерва', 0x57F287],
    'role.change' => ['Изменение роли', 0x5865F2],
    'bonus.request' => ['Запрос премии', 0xFEE75C],
    'bonus.approved' => ['Премия одобрена', 0x57F287],
    'bonus.rejected' => ['Премия отклонена', 0xED4245],
    'economy.adjust' => ['Изменение баланса', 0x5865F2],
    'warnings.add' => ['Выговор выдан', 0xED4245],
    'warnings.remove' => ['Выговор снят', 0x57F287],
    'shop.purchase' => ['Покупка в магазине', 0x57F287],
  ];

  public static function notify(\PDO $db, string $eventCode, string $message): void {
    $eventCode = trim($eventCode);
    if ($eventCode==='' || $message==='') return;

    // Если миграции ещё не применены — просто молча выходим
    try {
      $stmt = $db->prepare(
        "SELECT w.url, w.thread_id, w.name
         FROM discord_webhooks w
         JOIN discord_webhook_events e ON e.webhook_id=w.id
         WHERE w.is_active=1 AND e.event_code=?"
      );
      $stmt->execute([$eventCode]);
      $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
      return;
    }

    if (!$rows) return;

    $meta = self::$eventMeta[$eventCode] ?? null;
    $title = $meta[0] ?? $eventCode;
    $color = (int)($meta[1] ?? 0x2B2D31);

    $description = self::prettifyMessage($message);
    // Discord embed description max 4096
    if (mb_strlen($description) > 4096) {
      $description = mb_substr($description, 0, 4093) . '...';
    }

    foreach ($rows as $r) {
      $url = trim((string)($r['url'] ?? ''));
      if ($url==='') continue;

      $username = trim((string)($r['name'] ?? ''));
      if ($username === '') $username = 'Frozen';

      $payloadArr = [
        'content' => '',
        'username' => $username,
        'allowed_mentions' => ['parse' => []],
        'embeds' => [[
          'title' => $title,
          'description' => $description,
          'color' => $color,
          'timestamp' => date('c'),
          'footer' => ['text' => 'Frozen Panel'],
        ]],
      ];
      $payload = json_encode($payloadArr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      if ($payload === false) continue;

      // если указан thread_id — добавляем/заменяем параметр в URL
      $threadId = trim((string)($r['thread_id'] ?? ''));
      if ($threadId !== '') {
        if (preg_match('~[?&]thread_id=~', $url)) {
          $url = preg_replace('~([?&]thread_id=)[^&#]*~', '$1'.rawurlencode($threadId), $url);
        } else {
          $url .= (str_contains($url, '?') ? '&' : '?') . 'thread_id=' . rawurlencode($threadId);
        }
      }

      self::postJson($url, $payload);
    }
  }

  private static function prettifyMessage(string $message): string {
    $m = trim($message);
    if ($m === '') return '';

    // превращаем частые разделители в переносы строк
    $m = str_replace([" · ", " | ", " — ", " -> ", " → "], ["\n", "\n", " — ", " → ", " → "], $m);
    // после ". " обычно идёт новая мысль
    $m = preg_replace('~\.(\s+)~u', ".\n", $m) ?? $m;
    // после ": " удобно делать перенос, если это похоже на метку
    $m = preg_replace('~(^|\n)([^\n]{1,32}):\s+~u', "$1$2: ", $m) ?? $m;
    // небольшая чистка
    $m = preg_replace("~\n{3,}~u", "\n\n", $m) ?? $m;
    return $m;
  }

  private static function postJson(string $url, string $json): void {
    // prefer cURL
    if (function_exists('curl_init')) {
      try {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
          CURLOPT_POST => true,
          CURLOPT_POSTFIELDS => $json,
          CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_CONNECTTIMEOUT => 2,
          CURLOPT_TIMEOUT => 4,
        ]);
        curl_exec($ch);
        curl_close($ch);
      } catch (\Throwable $e) {
        // ignore
      }
      return;
    }

    // fallback: file_get_contents
    try {
      $ctx = stream_context_create([
        'http' => [
          'method' => 'POST',
          'header' => "Content-Type: application/json\r\n",
          'content' => $json,
          'timeout' => 4,
        ]
      ]);
      @file_get_contents($url, false, $ctx);
    } catch (\Throwable $e) {
      // ignore
    }
  }
}

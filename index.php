<?php
$ttl = 24 * 60 * 60;
ini_set('session.gc_maxlifetime', (string)$ttl);
session_set_cookie_params([
  'lifetime' => $ttl,
  'path' => '/',
  'httponly' => true,
  'samesite' => 'Lax',
]);
session_start();

$config = require __DIR__ . '/config.php';

// Включаем подробные ошибки только если явно включён debug.
// Это помогает быстро понять причину HTTP 500 на проде.
if (!empty($config['debug'])) {
  ini_set('display_errors', '1');
  ini_set('display_startup_errors', '1');
  error_reporting(E_ALL);
}

// BASE_PATH должен быть только путём (без протокола/домена) и без ".." сегментов.
// На проде сайт часто стоит за прокси, где SERVER_NAME/HTTP_HOST может быть внутренним.
// Поэтому любые ссылки строим *только* от текущего домена и относительного BASE_PATH.
$basePath = (string)($config['base_path'] ?? '');

// Если кто-то случайно прописал полный URL — оставим только path.
if (preg_match('#^https?://#i', $basePath)) {
  $p = parse_url($basePath, PHP_URL_PATH);
  $basePath = is_string($p) ? $p : '';
}

// Нормализация /a/../b -> /b
$basePath = '/' . ltrim($basePath, '/');
$parts = [];
foreach (explode('/', $basePath) as $seg) {
  if ($seg === '' || $seg === '.') continue;
  if ($seg === '..') { array_pop($parts); continue; }
  $parts[] = $seg;
}
$basePath = '/' . implode('/', $parts);
if ($basePath === '/' || $basePath === '/.') $basePath = '';
else $basePath = rtrim($basePath, '/');

define('BASE_PATH', $basePath);

require __DIR__ . '/app/core/Db.php';
require __DIR__ . '/app/core/Auth.php';
require __DIR__ . '/app/core/Rbac.php';
require __DIR__ . '/app/core/Csrf.php';
require __DIR__ . '/app/core/View.php';
require __DIR__ . '/app/core/Helpers.php';
require __DIR__ . '/app/core/DiscordNotifier.php';
require __DIR__ . '/app/core/LogsRemoteClient.php';
require __DIR__ . '/app/core/ClickHouseClient.php';

$db = null;
$logsDb = null;
try {
  $db = \App\Core\Db::pdo($config);
  try {
    // Отдельная БД для логов (рекомендуется). Если не задана — используем основную.
    $logsDb = \App\Core\Db::pdoFrom($config['logs_db'] ?? $config['db']);
  } catch (\Throwable $e) {
    $logsDb = $db;
  }
} catch (\Throwable $e) {
  http_response_code(500);
  header('Content-Type: text/plain; charset=utf-8');
  echo "Ошибка подключения к базе данных.\n";
  if (!empty($config['debug'])) {
    echo "\n" . $e . "\n";
  } else {
    echo "Проверь DSN/логин/пароль и наличие PDO-драйвера для вашей СУБД.\n";
  }
  exit;
}
$auth = new \App\Core\Auth($db, $config);
$rbac = new \App\Core\Rbac($db, $auth);
$csrf = new \App\Core\Csrf();

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
if (str_starts_with($path, BASE_PATH)) {
  $path = substr($path, strlen(BASE_PATH));
}
$path = trim($path, '/');
if ($path === '') $path = 'staff';

$routes = [
  'login' => ['AuthController', 'login'],
  'logout' => ['AuthController', 'logout'],
  'register' => ['AuthController', 'register'],
  'reset' => ['AuthController', 'reset'],

  'staff' => ['StaffController','index'],
  'staff/profile' => ['StaffController','profile'],
  'settings' => ['SettingsController','index'],

  'whatsnew/edit' => ['WhatsNewController','edit'],
  'staff/reserve' => ['StaffController','reserve'],
  'staff/delete' => ['StaffController','delete'],
  'staff/add' => ['StaffController','add'],
  'staff/move' => ['StaffController','move'],
  'staff/resetlink' => ['StaffController','resetLink'],
  'staff/discord' => ['StaffController','updateDiscord'],
  'staff/online' => ['StaffController','online'],

  'warnings' => ['WarningsController','index'],
  'warnings/action' => ['WarningsController','action'],

  'roles' => ['RolesController','index'],
  'roles/logs' => ['RolesController','logs'],
  'roles/edit' => ['RolesController','edit'],
  'roles/perms' => ['RolesController','perms'],
  'roles/grants' => ['RolesController','grants'],
  'roles/pay' => ['RolesController','pay'],
  'roles/move' => ['RolesController','move'],
  'roles/delete' => ['RolesController','delete'],
  'users/perms' => ['UsersPermsController','index'],

  'shop' => ['ShopController','index'],
  'shop/buy' => ['ShopController','buy'],
  'shop/edit' => ['ShopController','edit'],
  'shop/delete' => ['ShopController','delete'],
  'shop/icons' => ['ShopController','icons'],

  'economy' => ['EconomyController','ledger'],
  'economy/adjust' => ['EconomyController','adjust'],

  'bonuses' => ['BonusesController','index'],
  'bonuses/request' => ['BonusesController','request'],
  'bonuses/review' => ['BonusesController','review'],

  'server' => ['ServerController','page'],
  'server/edit' => ['ServerController','edit'],

  'admins' => ['AdminController','dashboard'],

  'admin/webhooks' => ['DiscordWebhooksController','index'],
  'admin/webhooks/delete' => ['DiscordWebhooksController','delete'],

  'admin/settings' => ['AdminSettingsController','index'],

  'logs/manage' => ['AdminLogsController','index'],
  'logs/manage/delete' => ['AdminLogsController','delete'],
  'admin/logs' => ['AdminLogsController','legacyRedirect'],
  'admin/logs/delete' => ['AdminLogsController','delete'],

  'kb' => ['KnowledgeBaseController','index'],
  'kb/entry' => ['KnowledgeBaseController','entry'],
  'kb/new' => ['KnowledgeBaseController','edit'],
  'kb/edit' => ['KnowledgeBaseController','edit'],
  'kb/save' => ['KnowledgeBaseController','save'],
  'kb/delete' => ['KnowledgeBaseController','delete'],
  'kb/review' => ['KnowledgeBaseController','review'],
  'kb/review/action' => ['KnowledgeBaseController','reviewAction'],
  'kb/sections' => ['KnowledgeBaseController','sections'],
  'kb/sections/action' => ['KnowledgeBaseController','sectionsAction'],

  'kb/search' => ['KnowledgeBaseController','search'],
  'kb/entries/action' => ['KnowledgeBaseController','entriesAction'],
  'kb/upload-image' => ['KnowledgeBaseController','uploadImage'],
  'kb/image' => ['KnowledgeBaseController','image'],

  // Minecraft logs
  'logs' => ['LogsController','index'],
  'logs/player' => ['LogsController','player'],
  'frozen/api/logs/ingest' => ['ApiLogsController','ingest'],
];

if (!isset($routes[$path])) {
  http_response_code(404);
  echo "404";
  exit;
}

[$ctrlName, $method] = $routes[$path];

$ctrlFile = __DIR__ . "/app/controllers/{$ctrlName}.php";
if (!file_exists($ctrlFile)) { http_response_code(500); die("Missing controller"); }
require $ctrlFile;

$ctrlClass = "\\App\\Controllers\\{$ctrlName}";
$useLogsDb = in_array($ctrlName, ['LogsController','ApiLogsController','AdminLogsController'], true);
$ctrl = new $ctrlClass($useLogsDb ? $logsDb : $db, $auth, $rbac, $csrf, $config);

echo $ctrl->$method();

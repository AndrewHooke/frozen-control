<?php
namespace App\Controllers;

use App\Core\Helpers;
use App\Core\View;

class WhatsNewController {
  private $db; private $auth; private $rbac; private $csrf; private $config;
  public function __construct($db, $auth, $rbac, $csrf, $config){
    $this->db=$db; $this->auth=$auth; $this->rbac=$rbac; $this->csrf=$csrf; $this->config=$config;
  }

  private function ensureRoot(){
    $u = $this->auth->user();
    if(!$u || (($u['nick'] ?? '') !== 'root')){
      $_SESSION['flash']=['type'=>'error','text'=>'Доступ запрещён: редактировать может только root.'];
      return Helpers::redirect(BASE_PATH . '/staff');
    }
    return null;
  }

  public function edit(){
    if($r = $this->ensureRoot()) return $r;

    $path = __DIR__ . '/../config/whatsnew.php';
    $data = [];
    if (is_file($path)) {
      $tmp = include $path;
      if (is_array($tmp)) $data = $tmp;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      $json = (string)($_POST['data_json'] ?? '');
      $decoded = json_decode($json, true);
      if (!is_array($decoded)) {
        $_SESSION['flash'] = ['type'=>'error','text'=>'Не удалось сохранить: неверный формат данных.'];
        return Helpers::redirect(BASE_PATH . '/whatsnew/edit');
      }

      // sanitize a bit
      $clean = [];
      foreach ($decoded as $sec) {
        if (!is_array($sec)) continue;
        $title = trim((string)($sec['title'] ?? ''));
        $date  = trim((string)($sec['date'] ?? ''));
        $items = [];
        foreach (($sec['items'] ?? []) as $it) {
          if (!is_array($it)) continue;
          $items[] = [
            'icon'  => preg_replace('/[^a-z]/', '', (string)($it['icon'] ?? 'info')) ?: 'info',
            'title' => trim((string)($it['title'] ?? '')),
            'text'  => trim((string)($it['text'] ?? '')),
          ];
        }
        $clean[] = ['title'=>$title, 'date'=>$date, 'items'=>$items];
      }

      $php = "<?php
return " . var_export($clean, true) . ";
";
      // backup
      if (is_file($path)) {
        @copy($path, $path . '.bak');
      }
      $ok = @file_put_contents($path, $php, LOCK_EX);
      if ($ok === false) {
        $_SESSION['flash'] = ['type'=>'error','text'=>'Не удалось записать файл app/config/whatsnew.php (проверь права).'];
      } else {
        $_SESSION['flash'] = ['type'=>'ok','text'=>'Сохранено.'];
      }
      return Helpers::redirect(BASE_PATH . '/whatsnew/edit');
    }

    return View::render('whatsnew_edit', [
      // layout.php expects these globals
      'auth' => $this->auth,
      'rbac' => $this->rbac,
      'config' => $this->config,

      'csrf' => $this->csrf,
      'data' => $data,
    ]);
  }
}

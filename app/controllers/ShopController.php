<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;
use App\Core\DiscordNotifier;

class ShopController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  public function index() {
    $this->auth->requireLogin();
    if (!$this->rbac->can('shop.buy') && !$this->rbac->can('shop.manage')) {
      http_response_code(403); return "403";
    }
    $items = $this->db->query("SELECT * FROM shop_items ORDER BY id DESC")->fetchAll();
    return View::render('shop_index', [
      'items'=>$items,'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function edit() {
    $this->auth->requireLogin();
    $this->rbac->require('shop.manage');

    $id = (int)($_GET['id'] ?? 0);
    $item = null;
    if ($id) {
      $stmt = $this->db->prepare("SELECT * FROM shop_items WHERE id=?");
      $stmt->execute([$id]);
      $item = $stmt->fetch();
      if (!$item) { http_response_code(404); return "Not found"; }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      $title = trim($_POST['title'] ?? '');
      $desc = trim($_POST['description'] ?? '');
      $price = (int)($_POST['price'] ?? 0);
      $active = (int)($_POST['is_active'] ?? 1);
      $imageUrl = trim($_POST['image_url'] ?? '');
      if ($imageUrl === '') $imageUrl = null;

      if ($title === '' || $price < 0) {
        $_SESSION['flash'] = 'Некорректные данные.';
        Helpers::redirect('/shop');
      }

      if ($item) {
        $stmt = $this->db->prepare("UPDATE shop_items SET title=?, description=?, price=?, is_active=?, image_url=?, updated_at=? WHERE id=?");
        $stmt->execute([$title, ($desc!==''?$desc:null), $price, $active, $imageUrl, Helpers::now(), $id]);
        $_SESSION['flash'] = 'Товар обновлён.';
      } else {
        $stmt = $this->db->prepare("INSERT INTO shop_items(title,description,price,is_active,image_url,created_at) VALUES(?,?,?,?,?,?)");
        $stmt->execute([$title, ($desc!==''?$desc:null), $price, $active, $imageUrl, Helpers::now()]);
        $_SESSION['flash'] = 'Товар создан.';
      }
      Helpers::redirect('/shop');
    }

    return View::render('shop_item_edit', [
      'item'=>$item,'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  // JSON список локальных иконок из app/storage/FROZEN_x256_icons
  // Используется в модальном выборе картинки при добавлении/редактировании товара.
  public function icons() {
    $this->auth->requireLogin();
    $this->rbac->require('shop.manage');

    header('Content-Type: application/json; charset=utf-8');

    $q = strtolower(trim((string)($_GET['q'] ?? '')));
    // ограничение, чтобы не утопить браузер при очень большом каталоге
    $limit = 500;

    $dir = __DIR__ . '/../storage/FROZEN_x256_icons';
    if (!is_dir($dir)) {
      echo json_encode(['ok'=>false,'error'=>'icons_dir_missing'], JSON_UNESCAPED_UNICODE);
      return '';
    }

    $files = [];
    foreach (scandir($dir) as $fn) {
      if ($fn === '.' || $fn === '..') continue;
      if (!str_ends_with(strtolower($fn), '.png')) continue;
      if ($q !== '' && !str_contains(strtolower($fn), $q)) continue;
      $files[] = $fn;
      if (count($files) >= $limit) break;
    }
    sort($files, SORT_NATURAL | SORT_FLAG_CASE);

    $base = rtrim((string)($this->config['public_url'] ?? ''), '/');
    if ($base === '') {
      // fallback: относительный URL
      $base = '';
    }
    $prefix = BASE_PATH . '/app/storage/FROZEN_x256_icons/';

    $items = [];
    foreach ($files as $fn) {
      $url = $prefix . rawurlencode($fn);
      if ($base !== '') $url = $base . $url;
      $items[] = ['file'=>$fn, 'url'=>$url];
    }

    echo json_encode(['ok'=>true,'items'=>$items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return '';
  }

  public function delete() {
    $this->auth->requireLogin();
    $this->rbac->require('shop.manage');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/shop');
    $this->csrf->check();

    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
      // Если по товару уже есть покупки, InnoDB FK не даст его удалить.
      // В таком случае "удаляем" как архив: выключаем товар.
      try {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM purchases WHERE item_id=?");
        $stmt->execute([$id]);
        $hasPurchases = (int)$stmt->fetchColumn() > 0;

        if ($hasPurchases) {
          $stmt = $this->db->prepare("UPDATE shop_items SET is_active=0, updated_at=? WHERE id=?");
          $stmt->execute([Helpers::now(), $id]);
          $_SESSION['flash'] = 'Товар нельзя удалить: по нему уже есть покупки. Товар выключен (скрыт).';
        } else {
          $stmt = $this->db->prepare("DELETE FROM shop_items WHERE id=?");
          $stmt->execute([$id]);
          $_SESSION['flash'] = 'Товар удалён.';
        }
      } catch (\Throwable $e) {
        $_SESSION['flash'] = 'Ошибка удаления товара.';
      }
    }
    Helpers::redirect('/shop');
  }

  public function buy() {
    $this->auth->requireLogin();
    $this->rbac->require('shop.buy');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/shop');
    $this->csrf->check();

    $itemId = (int)($_POST['item_id'] ?? 0);
    $u = $this->auth->user();
    if (!$itemId || !$u) Helpers::redirect('/shop');

    $stmt = $this->db->prepare("SELECT * FROM shop_items WHERE id=? LIMIT 1");
    $stmt->execute([$itemId]);
    $it = $stmt->fetch();
    if (!$it || !(int)$it['is_active']) {
      $_SESSION['flash'] = 'Товар недоступен.';
      Helpers::redirect('/shop');
    }

    $price = (int)$it['price'];
    $this->db->beginTransaction();
    try {
      // проверить баланс
      $stmt = $this->db->prepare("SELECT points FROM users WHERE id=? FOR UPDATE");
      $stmt->execute([$u['id']]);
      $points = (int)$stmt->fetchColumn();
      if ($points < $price) {
        $this->db->rollBack();
        $_SESSION['flash'] = 'Недостаточно баллов.';
        Helpers::redirect('/shop');
      }

      // списать
      $stmt = $this->db->prepare("UPDATE users SET points = points - ?, updated_at=? WHERE id=?");
      $stmt->execute([$price, Helpers::now(), $u['id']]);

      // покупка
      $stmt = $this->db->prepare("INSERT INTO purchases(buyer_id, item_id, price, created_at) VALUES(?,?,?,?)");
      $stmt->execute([$u['id'], $itemId, $price, Helpers::now()]);
      $pid = (int)$this->db->lastInsertId();

      // лог экономики
      $stmt = $this->db->prepare("INSERT INTO economy_ledger(target_user_id, actor_user_id, delta, reason, ref_type, ref_id, created_at)
                                  VALUES(?,?,?,?,?,?,?)");
      $stmt->execute([$u['id'], $u['id'], -$price, 'Покупка: '.$it['title'], 'purchase', $pid, Helpers::now()]);

      $this->db->commit();
      $_SESSION['flash'] = 'Покупка записана. Выдача будет произведена в ручном режиме, ожидайте.';

      // Discord
      try {
        $buyer = (string)($u['nick'] ?? '');
        $title = (string)($it['title'] ?? '');
        $msg = "🛒 Покупка: {$buyer} купил “{$title}” за {$price}⚡.";
        DiscordNotifier::notify($this->db, 'shop.purchase', $msg);
      } catch (\Throwable $e) {
        // ignore
      }
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Ошибка покупки.';
    }

    Helpers::redirect('/shop');
  }
}

<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;
use App\Core\DiscordNotifier;

class DiscordWebhooksController {
  private array $eventMap = [
    'staff.add' => 'Добавление сотрудника',
    'staff.delete' => 'Удаление сотрудника',
    'staff.reserve' => 'Перевод в резерв',
    'staff.unreserve' => 'Возврат из резерва',
    'role.change' => 'Изменение роли (повышение/понижение)',
    'bonus.request' => 'Запрос премии',
    'bonus.approved' => 'Одобрение премии',
    'bonus.rejected' => 'Отклонение премии',
    'economy.adjust' => 'Ручное изменение баланса',
    'warnings.add' => 'Выдача выговоров',
    'warnings.remove' => 'Снятие выговоров',
    'shop.purchase' => 'Покупки в магазине',
  ];

  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  public function index() {
    $this->auth->requireLogin();
    $this->rbac->require('webhooks.manage');

    $id = (int)($_GET['id'] ?? 0);
    $hook = null;
    $selectedEvents = [];

    if ($id) {
      $stmt = $this->db->prepare("SELECT * FROM discord_webhooks WHERE id=? LIMIT 1");
      $stmt->execute([$id]);
      $hook = $stmt->fetch(\PDO::FETCH_ASSOC);
      if (!$hook) { http_response_code(404); return 'Not found'; }

      $stmt = $this->db->prepare("SELECT event_code FROM discord_webhook_events WHERE webhook_id=?");
      $stmt->execute([$id]);
      $selectedEvents = array_values(array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN)));
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();

      $idPost = (int)($_POST['id'] ?? 0);
      $name = trim($_POST['name'] ?? '');
      $url = trim($_POST['url'] ?? '');
      $threadId = trim($_POST['thread_id'] ?? '');
      $isActive = (int)($_POST['is_active'] ?? 1) ? 1 : 0;
      $events = array_values(array_filter(array_map('strval', $_POST['events'] ?? [])));

      // валидация
      if ($url === '' || mb_strlen($url) > 255) {
        $_SESSION['flash'] = 'Укажи ссылку вебхука.';
        Helpers::redirect('/admin/webhooks' . ($idPost ? ('?id='.$idPost) : ''));
      }
      if (!preg_match('~^https?://~i', $url)) {
        $_SESSION['flash'] = 'Ссылка должна начинаться с http(s)://';
        Helpers::redirect('/admin/webhooks' . ($idPost ? ('?id='.$idPost) : ''));
      }

      if ($threadId !== '') {
        if (!ctype_digit($threadId) || strlen($threadId) > 32) {
          $_SESSION['flash'] = 'ID ветки должен быть числом.';
          Helpers::redirect('/admin/webhooks' . ($idPost ? ('?id='.$idPost) : ''));
        }
      }
      $threadIdDb = ($threadId !== '' ? $threadId : null);
      if (empty($events)) {
        $_SESSION['flash'] = 'Нужно выбрать хотя бы один тип события.';
        Helpers::redirect('/admin/webhooks' . ($idPost ? ('?id='.$idPost) : ''));
      }

      // оставим только известные коды
      $events = array_values(array_intersect(array_keys($this->eventMap), $events));
      if (empty($events)) {
        $_SESSION['flash'] = 'Неверный список событий.';
        Helpers::redirect('/admin/webhooks' . ($idPost ? ('?id='.$idPost) : ''));
      }

      $actor = $this->auth->user();

      $this->db->beginTransaction();
      try {
        if ($idPost) {
          $stmt = $this->db->prepare("UPDATE discord_webhooks SET name=?, url=?, thread_id=?, is_active=?, updated_at=? WHERE id=?");
          $stmt->execute([
            ($name!==''?$name:null),
            $url,
            $threadIdDb,
            $isActive,
            Helpers::now(),
            $idPost
          ]);

          $stmt = $this->db->prepare("DELETE FROM discord_webhook_events WHERE webhook_id=?");
          $stmt->execute([$idPost]);

          $stmt = $this->db->prepare("INSERT INTO discord_webhook_events(webhook_id, event_code) VALUES(?,?)");
          foreach ($events as $ev) $stmt->execute([$idPost, $ev]);

          $this->db->commit();
          $_SESSION['flash'] = 'Вебхук обновлён.';
        } else {
          $stmt = $this->db->prepare("INSERT INTO discord_webhooks(name, url, thread_id, is_active, created_by, created_at) VALUES(?,?,?,?,?,?)");
          $stmt->execute([
            ($name!==''?$name:null),
            $url,
            $threadIdDb,
            $isActive,
            (int)($actor['id'] ?? 0),
            Helpers::now(),
          ]);
          $newId = (int)$this->db->lastInsertId();

          $stmt = $this->db->prepare("INSERT INTO discord_webhook_events(webhook_id, event_code) VALUES(?,?)");
          foreach ($events as $ev) $stmt->execute([$newId, $ev]);

          $this->db->commit();
          $_SESSION['flash'] = 'Вебхук создан.';
        }
      } catch (\Throwable $e) {
        $this->db->rollBack();
        $_SESSION['flash'] = 'Ошибка сохранения.';
      }

      Helpers::redirect('/admin/webhooks');
    }

    $rows = $this->db->query(
      "SELECT w.*, u.nick created_by_nick
       FROM discord_webhooks w
       LEFT JOIN users u ON u.id=w.created_by
       ORDER BY w.id DESC"
    )->fetchAll();

    // подтянем события для списка
    $eventsById = [];
    if ($rows) {
      $ids = array_map('intval', array_column($rows, 'id'));
      $in = implode(',', array_fill(0, count($ids), '?'));
      $stmt = $this->db->prepare("SELECT webhook_id, event_code FROM discord_webhook_events WHERE webhook_id IN ($in)");
      $stmt->execute($ids);
      foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
        $wid = (int)$r['webhook_id'];
        $eventsById[$wid][] = (string)$r['event_code'];
      }
    }

    return View::render('admin_webhooks', [
      'rows'=>$rows,
      'eventsById'=>$eventsById,
      'hook'=>$hook,
      'selectedEvents'=>$selectedEvents,
      'eventMap'=>$this->eventMap,
      'auth'=>$this->auth,
      'rbac'=>$this->rbac,
      'csrf'=>$this->csrf,
      'config'=>$this->config,
    ]);
  }

  public function delete() {
    $this->auth->requireLogin();
    $this->rbac->require('webhooks.manage');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/admin/webhooks');
    $this->csrf->check();

    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
      $this->db->beginTransaction();
      try {
        $stmt = $this->db->prepare("DELETE FROM discord_webhook_events WHERE webhook_id=?");
        $stmt->execute([$id]);
        $stmt = $this->db->prepare("DELETE FROM discord_webhooks WHERE id=?");
        $stmt->execute([$id]);
        $this->db->commit();
        $_SESSION['flash'] = 'Вебхук удалён.';
      } catch (\Throwable $e) {
        $this->db->rollBack();
        $_SESSION['flash'] = 'Ошибка удаления.';
      }
    }

    Helpers::redirect('/admin/webhooks');
  }
}

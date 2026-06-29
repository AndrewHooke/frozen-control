<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;

class ServerController {
  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {}

  public function page() {
    $this->auth->requireLogin();

    $stmt = $this->db->prepare("SELECT * FROM server_pages WHERE slug='about' LIMIT 1");
    $stmt->execute();
    $page = $stmt->fetch();
    if (!$page) {
      $page = ['title'=>'О сервере','content'=>'<p>Пусто.</p>'];
    }

    return View::render('server_info', [
      'page'=>$page,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function edit() {
    $this->auth->requireLogin();
    $this->rbac->require('server.edit');

    $stmt = $this->db->prepare("SELECT * FROM server_pages WHERE slug='about' LIMIT 1");
    $stmt->execute();
    $page = $stmt->fetch();
    if (!$page) {
      // создать
      $stmt = $this->db->prepare("INSERT INTO server_pages(slug,title,content,updated_at) VALUES('about','О сервере','<p>...</p>',?)");
      $stmt->execute([Helpers::now()]);
      $stmt = $this->db->prepare("SELECT * FROM server_pages WHERE slug='about' LIMIT 1");
      $stmt->execute();
      $page = $stmt->fetch();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      $this->csrf->check();
      $title = trim($_POST['title'] ?? '');
      $content = $_POST['content'] ?? '';
      if ($title==='' || $content==='') {
        $_SESSION['flash'] = 'Некорректно.';
        Helpers::redirect('/server/edit');
      }

      $stmt = $this->db->prepare("UPDATE server_pages SET title=?, content=?, updated_at=? WHERE slug='about'");
      $stmt->execute([$title, $content, Helpers::now()]);
      $_SESSION['flash'] = 'Сохранено.';
      Helpers::redirect('/server');
    }

    return View::render('server_edit', [
      'page'=>$page,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }
}

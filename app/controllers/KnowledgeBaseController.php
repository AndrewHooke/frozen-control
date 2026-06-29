<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Helpers;

class KnowledgeBaseController {
  private string $storageDir;
  private string $projectRoot;

  public function __construct(
    private \PDO $db,
    private \App\Core\Auth $auth,
    private \App\Core\Rbac $rbac,
    private \App\Core\Csrf $csrf,
    private array $config
  ) {
    $this->projectRoot = dirname(__DIR__, 2);
    $this->storageDir = $this->projectRoot . '/app/storage/kb';
  }

  private function ensureStorageDir(): void {
    if (!is_dir($this->storageDir)) {
      @mkdir($this->storageDir, 0775, true);
    }
  }

  private function getSettingInt(string $key, int $default = 0): int {
    try {
      $stmt = $this->db->prepare("SELECT value FROM app_settings WHERE `key`=? LIMIT 1");
      $stmt->execute([$key]);
      $v = $stmt->fetchColumn();
      if ($v === false || $v === null) return $default;
      return (int)$v;
    } catch (\Throwable $e) {
      return $default;
    }
  }

  
  private array $kbColumnsCache = [];

  private function kbHasColumn(string $table, string $column): bool {
    $key = $table . '.' . $column;
    if (array_key_exists($key, $this->kbColumnsCache)) return $this->kbColumnsCache[$key];
    try {
      $stmt = $this->db->prepare("SHOW COLUMNS FROM `{$table}` LIKE ?");
      $stmt->execute([$column]);
      $ok = (bool)$stmt->fetch(\PDO::FETCH_ASSOC);
      $this->kbColumnsCache[$key] = $ok;
      return $ok;
    } catch (\Throwable $e) {
      $this->kbColumnsCache[$key] = false;
      return false;
    }
  }

  private function normContentForSearch(string $content): string {
    // Храним "плоский" текст (без лишних пробелов), чтобы быстро искать по SQL LIKE
    $content = str_replace(["\r\n","\r"], "\n", $content);
    $content = preg_replace('/\s+/u', ' ', $content) ?? $content;
    $content = trim($content);
    // ограничим, чтобы не раздувать БД
    if (mb_strlen($content, 'UTF-8') > 20000) {
      $content = mb_substr($content, 0, 20000, 'UTF-8') . '…';
    }
    return $content;
  }

private function readContent(string $contentPath): string {
    $contentPath = trim($contentPath);
    if ($contentPath === '') return '';
    $full = $this->projectRoot . '/' . ltrim($contentPath, '/');
    if (!is_file($full)) return '';
    $raw = @file_get_contents($full);
    if ($raw === false) return '';
    $j = json_decode($raw, true);
    if (!is_array($j)) return '';
    return (string)($j['content'] ?? '');
  }

  private function writeContent(string $contentPath, string $content): bool {
    $this->ensureStorageDir();
    $full = $this->projectRoot . '/' . ltrim($contentPath, '/');
    $dir = dirname($full);
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $payload = json_encode([
      'content' => $content,
      'updated_at' => Helpers::now(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payload === false) return false;
    return @file_put_contents($full, $payload) !== false;
  }



  private function canViewPrivateKb(): bool {
    $u = $this->auth->user();
    if (!$u) return false;
    return $this->rbac->can('kb.view');
  }

  private function sectionIsPublic(array $section): bool {
    if (!$this->kbHasColumn('kb_sections', 'is_private_view')) return false;
    return (int)($section['is_private_view'] ?? 0) === 0;
  }

  private function canAccessSection(array $section): bool {
    return $this->sectionIsPublic($section) || $this->canViewPrivateKb();
  }

  private function canViewEntry(array $entry): bool {
    // Сначала проверяем доступ к разделу (если поле есть и передано в JOIN).
    if (array_key_exists('is_private_view', $entry)) {
      $isPrivate = (int)($entry['is_private_view'] ?? 0) === 1;
      if ($isPrivate && !$this->canViewPrivateKb()) return false;
    }

    $u = $this->auth->user();
    if (($entry['status'] ?? '') === 'approved') return true;
    if (!$u) return false;
    if ($this->rbac->can('kb.entry.approve')) return true;
    return (int)($entry['created_by'] ?? 0) === (int)$u['id'];
  }



  private function kbImgDir(): string {
    return $this->storageDir . '/img';
  }

  private function normalizeKbImageUrl(string $url): string {
    $u = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($u === '') return $u;

    // Полные URL -> оставим только path+query, если это наш же роут картинки
    $parsed = @parse_url($u);
    if (is_array($parsed) && !empty($parsed['path'])) {
      $path = (string)($parsed['path'] ?? '');
      $query = (string)($parsed['query'] ?? '');
      $candidate = $path . ($query !== '' ? ('?' . $query) : '');
      if (preg_match('#(?:^|/)kb/image\?f=#i', $candidate)) {
        $u = $candidate;
      }
    }

    // Уже корректный роут отдачи (с BASE_PATH, без BASE_PATH, относительный)
    if (preg_match('#^(?:'.preg_quote((string)BASE_PATH,'#').')?/kb/image\?f=([^&\s]+)#i', $u, $m)) {
      $name = rawurldecode((string)$m[1]);
      if (preg_match('/^[a-zA-Z0-9._-]+$/', $name)) {
        return BASE_PATH . '/kb/image?f=' . rawurlencode($name);
      }
    }
    if (preg_match('#^(?:\.?/)?image\?f=([^&\s]+)#i', $u, $m)) {
      $name = rawurldecode((string)$m[1]);
      if (preg_match('/^[a-zA-Z0-9._-]+$/', $name)) {
        return BASE_PATH . '/kb/image?f=' . rawurlencode($name);
      }
    }
    if (preg_match('#^(?:\.?/)?kb/image\?f=([^&\s]+)#i', $u, $m)) {
      $name = rawurldecode((string)$m[1]);
      if (preg_match('/^[a-zA-Z0-9._-]+$/', $name)) {
        return BASE_PATH . '/kb/image?f=' . rawurlencode($name);
      }
    }

    // Старые/внутренние пути к файлам
    if (preg_match('#(?:^|/)(?:public/uploads/kb|app/storage/kb/img)/([a-zA-Z0-9._-]+)$#', $u, $m)) {
      return BASE_PATH . '/kb/image?f=' . rawurlencode($m[1]);
    }

    return $u;
  }

  private function sanitizeHtml(string $html): string {
    $html = preg_replace('#<\s*(script|style|iframe|object|embed)[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html) ?? $html;
    $html = strip_tags($html, '<p><br><strong><b><em><i><u><ul><ol><li><h1><h2><h3><h4><h5><h6><blockquote><code><pre><a><img><hr>');
    // Удаляем inline-обработчики и style
    $html = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/iu', '', $html) ?? $html;
    $html = preg_replace('/\s+style\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/iu', '', $html) ?? $html;
    $html = preg_replace_callback('/<img\b([^>]*?)\ssrc\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))([^>]*)>/iu', function($m){
      $src = (string)($m[3] !== '' ? $m[3] : ($m[4] !== '' ? $m[4] : ($m[5] ?? '')));
      $src = $this->normalizeKbImageUrl($src);
      return '<img'.$m[1].' src="'.Helpers::e($src).'"'.$m[6].'>';
    }, $html) ?? $html;
    return $html;
  }

  private function inlineMd(string $s): string {
    $placeholders = [];

    // Сначала вырезаем markdown-картинки (до escape), чтобы не ломались query/скобки/html entities
    $s = preg_replace_callback('/!\[([^\]]*)\]\(([^)]+)\)/u', function($m) use (&$placeholders){
      $alt = Helpers::e((string)$m[1]);
      $raw = trim((string)$m[2]);
      if (preg_match('/^<(.+)>$/u', $raw, $mm)) $raw = $mm[1];
      if (preg_match('/^(\S+)\s+".*"$/u', $raw, $mm)) $raw = $mm[1];
      $src = Helpers::e($this->normalizeKbImageUrl($raw));
      $key = '@@IMG' . count($placeholders) . '@@';
      $placeholders[$key] = '<img src="'.$src.'" alt="'.$alt.'">';
      return $key;
    }, $s) ?? $s;

    // Ссылки тоже до escape, потом вернём плейсхолдеры
    $s = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/u', function($m) use (&$placeholders){
      $text = Helpers::e((string)$m[1]);
      $href = Helpers::e((string)$m[2]);
      $key = '@@LNK' . count($placeholders) . '@@';
      $placeholders[$key] = '<a href="'.$href.'" target="_blank" rel="noopener noreferrer">'.$text.'</a>';
      return $key;
    }, $s) ?? $s;

    $s = Helpers::e($s);
    $s = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $s) ?? $s;
    $s = preg_replace('/\*\*([^*]+)\*\*/u', '<strong>$1</strong>', $s) ?? $s;
    $s = preg_replace('/__([^_]+)__/u', '<strong>$1</strong>', $s) ?? $s;
    $s = preg_replace('/\+\+([^+]+)\+\+/u', '<u>$1</u>', $s) ?? $s;
    $s = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/u', '<em>$1</em>', $s) ?? $s;
    $s = preg_replace('/(?<!_)_([^_]+)_(?!_)/u', '<em>$1</em>', $s) ?? $s;

    if ($placeholders) {
      $s = strtr($s, $placeholders);
    }
    return $s;
  }

  private function markdownToHtml(string $md): string {
    $md = str_replace(["\r\n", "\r"], "\n", $md);
    $codeBlocks = [];
    $md = preg_replace_callback('/```([\s\S]*?)```/u', function($m) use (&$codeBlocks) {
      $i = count($codeBlocks);
      $codeBlocks[$i] = '<pre><code>' . Helpers::e(trim((string)$m[1], "\n")) . '</code></pre>';
      return "\n@@CODE{$i}@@\n";
    }, $md) ?? $md;

    $lines = explode("\n", $md);
    $out = [];
    $inUl = false; $inOl = false; $inP = false;
    $flushP = function() use (&$out, &$inP) { if ($inP) { $out[] = '</p>'; $inP = false; } };
    $closeLists = function() use (&$out, &$inUl, &$inOl) { if ($inUl) { $out[] = '</ul>'; $inUl=false; } if ($inOl) { $out[] = '</ol>'; $inOl=false; } };

    foreach ($lines as $line) {
      $trim = trim($line);
      if ($trim === '') { $flushP(); $closeLists(); continue; }
      if (preg_match('/^@@CODE\d+@@$/', $trim)) { $flushP(); $closeLists(); $out[] = $trim; continue; }
      if (preg_match('/^(#{1,6})\s+(.*)$/u', $line, $m)) { $flushP(); $closeLists(); $lvl = strlen($m[1]); $out[] = '<h'.$lvl.'>'.$this->inlineMd($m[2]).'</h'.$lvl.'>'; continue; }
      if (preg_match('/^\s*[-*]\s+(.*)$/u', $line, $m)) { $flushP(); if ($inOl) { $out[]='</ol>'; $inOl=false; } if (!$inUl) { $out[]='<ul>'; $inUl=true; } $out[] = '<li>'.$this->inlineMd($m[1]).'</li>'; continue; }
      if (preg_match('/^\s*\d+[\.)]\s+(.*)$/u', $line, $m)) { $flushP(); if ($inUl) { $out[]='</ul>'; $inUl=false; } if (!$inOl) { $out[]='<ol>'; $inOl=true; } $out[] = '<li>'.$this->inlineMd($m[1]).'</li>'; continue; }
      if (preg_match('/^>\s?(.*)$/u', $line, $m)) { $flushP(); $closeLists(); $out[] = '<blockquote>'.$this->inlineMd($m[1]).'</blockquote>'; continue; }
      if (!$inP) { $out[] = '<p>'; $inP = true; } else { $out[] = '<br>'; }
      $out[] = $this->inlineMd($line);
    }
    $flushP(); $closeLists();
    $html = implode("\n", $out);
    foreach ($codeBlocks as $i => $block) {
      $html = str_replace("@@CODE{$i}@@", $block, $html);
    }
    return $this->sanitizeHtml($html);
  }

  private function renderKbContent(string $content): string {
    $trim = trim($content);
    if ($trim === '') return '';
    if (preg_match('/<\s*(p|div|br|strong|b|em|i|u|ul|ol|li|h[1-6]|blockquote|code|pre|a|img)\b/i', $trim)) {
      return $this->sanitizeHtml($trim);
    }
    return $this->markdownToHtml($trim);
  }

  public function index() {

    $sections = [];
    try {
      $canPrivate = $this->canViewPrivateKb();
      if ($this->kbHasColumn('kb_sections', 'is_private_view')) {
        $sqlSections = "SELECT * FROM kb_sections" . ($canPrivate ? "" : " WHERE is_private_view=0") . " ORDER BY sort_order ASC, id ASC";
        $sections = $this->db->query($sqlSections)->fetchAll(\PDO::FETCH_ASSOC);
      } else {
        $sections = $this->db->query("SELECT * FROM kb_sections ORDER BY sort_order ASC, id ASC")->fetchAll(\PDO::FETCH_ASSOC);
        if (!$canPrivate) $sections = [];
      }
    } catch (\Throwable $e) {
      // tables not migrated yet
      $_SESSION['flash'] = 'База знаний не установлена: примените SQL патч.';
      return View::render('kb_index', [
        'sections'=>[], 'entries'=>[], 'selectedSection'=>null,
        'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
      ]);
    }

    // Если section не выбран явно — показываем только список разделов (без автоподстановки первого).
    $selectedId = (int)($_GET['section'] ?? 0);
    $selectedSection = null;
    if ($selectedId) {
      foreach ($sections as $s) {
        if ((int)$s['id'] === $selectedId) { $selectedSection = $s; break; }
      }
    }

    if ($selectedId && !$selectedSection) {
      http_response_code(404);
      return 'Раздел не найден или недоступен';
    }

    $entries = [];
    if ($selectedSection) {
      $u = $this->auth->user();
      $meId = (int)($u['id'] ?? 0);
      $canApprove = $u ? $this->rbac->can('kb.entry.approve') : false;
      $sql = "SELECT e.*, u.nick author_nick
              FROM kb_entries e
              JOIN users u ON u.id=e.created_by
              WHERE e.section_id=?";
      $args = [(int)$selectedSection['id']];
      if ($canApprove) {
        // без ограничений по статусу
      } elseif ($u) {
        $sql .= " AND (e.status='approved' OR e.created_by=?)";
        $args[] = $meId;
      } else {
        $sql .= " AND e.status='approved'";
      }
      if ($this->kbHasColumn('kb_entries','is_pinned') && $this->kbHasColumn('kb_entries','sort_order')) {
        $sql .= " ORDER BY e.status='pending' DESC, e.is_pinned DESC, e.sort_order ASC, e.id ASC";
      } else {
        $sql .= " ORDER BY e.status='pending' DESC, e.id DESC";
      }
      $stmt = $this->db->prepare($sql);
      $stmt->execute($args);
      $entries = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    // Выбранная запись для предпросмотра (правая панель)
    $selectedEntry = null;
    $selectedContent = '';
    if ($selectedSection && $entries) {
      $entryId = (int)($_GET['entry'] ?? 0);
      if ($entryId <= 0) {
        $entryId = (int)($entries[0]['id'] ?? 0);
      }

      if ($entryId > 0) {
        $stmt = $this->db->prepare(
          "SELECT e.*, s.title section_title, s.is_private_view, u.nick author_nick
           FROM kb_entries e
           JOIN kb_sections s ON s.id=e.section_id
           JOIN users u ON u.id=e.created_by
           WHERE e.id=? AND e.section_id=? LIMIT 1"
        );
        $stmt->execute([$entryId, (int)$selectedSection['id']]);
        $e = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($e && $this->canViewEntry($e)) {
          $selectedEntry = $e;
          $selectedContent = $this->readContent((string)($e['content_path'] ?? ''));
        }
      }
    }

    return View::render('kb_index', [
      'sections'=>$sections,
      'selectedSection'=>$selectedSection,
      'entries'=>$entries,
      'selectedEntry'=>$selectedEntry,
      'selectedContent'=>$selectedContent,
      'selectedContentHtml'=>$this->renderKbContent($selectedContent),
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function entry() {
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) Helpers::redirect('/kb');

    $stmt = $this->db->prepare(
      "SELECT e.*, s.title section_title, s.is_private_view, u.nick author_nick
       FROM kb_entries e
       JOIN kb_sections s ON s.id=e.section_id
       JOIN users u ON u.id=e.created_by
       WHERE e.id=? LIMIT 1"
    );
    $stmt->execute([$id]);
    $e = $stmt->fetch(\PDO::FETCH_ASSOC);
    if (!$e || !$this->canViewEntry($e)) { http_response_code(404); return 'Not found'; }

    $content = $this->readContent((string)($e['content_path'] ?? ''));

    return View::render('kb_entry', [
      'e'=>$e,
      'content'=>$content,
      'contentHtml'=>$this->renderKbContent($content),
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }


  public function search() {
    $q = trim((string)($_GET['q'] ?? ''));
    header('Content-Type: application/json; charset=utf-8');

    if ($q === '' || mb_strlen($q, 'UTF-8') < 2) {
      echo json_encode(['ok'=>true,'items'=>[]], JSON_UNESCAPED_UNICODE);
      exit;
    }
    if (mb_strlen($q, 'UTF-8') > 120) $q = mb_substr($q, 0, 120, 'UTF-8');

    $u = $this->auth->user();
    $meId = (int)($u['id'] ?? 0);
    $canApprove = $u ? $this->rbac->can('kb.entry.approve') : false;

    $like = '%' . $q . '%';
    $items = [];

    $hasContentText = $this->kbHasColumn('kb_entries', 'content_text');

    // 1) Быстрый поиск по SQL (title + content_text)
    $sql = "SELECT e.id, e.title, e.section_id, s.title section_title, e.status, e.created_by, e.content_path"
         . ($hasContentText ? ", e.content_text" : "")
         . " FROM kb_entries e JOIN kb_sections s ON s.id=e.section_id WHERE (e.title LIKE ?"
         . ($hasContentText ? " OR e.content_text LIKE ?" : "")
         . ")";
    $args = [$like];
    if ($hasContentText) $args[] = $like;

    if ($this->kbHasColumn('kb_sections','is_private_view')) {
      if (!$this->canViewPrivateKb()) {
        $sql .= " AND s.is_private_view=0";
      }
    }

    if ($canApprove) {
      // без ограничений по статусу
    } elseif ($u) {
      $sql .= " AND (e.status='approved' OR e.created_by=?)";
      $args[] = $meId;
    } else {
      $sql .= " AND e.status='approved'";
    }
    $sql .= " ORDER BY e.status='pending' DESC, e.id DESC LIMIT 12";

    try {
      $stmt = $this->db->prepare($sql);
      $stmt->execute($args);
      $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
      $rows = [];
    }

    foreach ($rows as $r) {
      $snippet = '';
      if ($hasContentText) {
        $ct = (string)($r['content_text'] ?? '');
        $pos = mb_stripos($ct, $q, 0, 'UTF-8');
        if ($pos !== false) {
          $start = max(0, $pos - 60);
          $snippet = mb_substr($ct, $start, 140, 'UTF-8');
          if ($start > 0) $snippet = '…' . $snippet;
          if (($start + 140) < mb_strlen($ct, 'UTF-8')) $snippet .= '…';
        }
      }
      $items[] = [
        'id' => (int)$r['id'],
        'title' => (string)$r['title'],
        'section_id' => (int)$r['section_id'],
        'section_title' => (string)$r['section_title'],
        'status' => (string)$r['status'],
        'snippet' => $snippet,
      ];
    }

    // 2) Если content_text ещё не внедрён/не заполнен — добиваем поиском по файлам (ограниченно)
    if (!$hasContentText || count($items) < 6) {
      try {
        $sql2 = "SELECT e.id, e.title, e.section_id, s.title section_title, e.status, e.created_by, e.content_path
                 FROM kb_entries e JOIN kb_sections s ON s.id=e.section_id
                 WHERE 1=1";
        $args2 = [];
        if ($this->kbHasColumn('kb_sections','is_private_view') && !$this->canViewPrivateKb()) {
          $sql2 .= " AND s.is_private_view=0";
        }
        if ($canApprove) {
          // no status limit
        } elseif ($u) {
          $sql2 .= " AND (e.status='approved' OR e.created_by=?)";
          $args2[] = $meId;
        } else {
          $sql2 .= " AND e.status='approved'";
        }
        $sql2 .= " ORDER BY e.id DESC LIMIT 220";
        $stmt2 = $this->db->prepare($sql2);
        $stmt2->execute($args2);
        $cands = $stmt2->fetchAll(\PDO::FETCH_ASSOC);

        $seen = [];
        foreach ($items as $it) $seen[(int)$it['id']] = true;

        foreach ($cands as $r) {
          $id = (int)$r['id'];
          if (isset($seen[$id])) continue;

          $content = $this->readContent((string)($r['content_path'] ?? ''));
          if ($content === '') continue;

          if (mb_stripos($content, $q, 0, 'UTF-8') === false && mb_stripos((string)$r['title'], $q, 0, 'UTF-8') === false) continue;

          $pos = mb_stripos($content, $q, 0, 'UTF-8');
          $snippet = '';
          if ($pos !== false) {
            $start = max(0, $pos - 60);
            $snippet = mb_substr($content, $start, 140, 'UTF-8');
            if ($start > 0) $snippet = '…' . $snippet;
            if (($start + 140) < mb_strlen($content, 'UTF-8')) $snippet .= '…';
          }

          $items[] = [
            'id' => $id,
            'title' => (string)$r['title'],
            'section_id' => (int)$r['section_id'],
            'section_title' => (string)$r['section_title'],
            'status' => (string)$r['status'],
            'snippet' => $snippet,
          ];
          $seen[$id] = true;
          if (count($items) >= 12) break;
        }
      } catch (\Throwable $e) {}
    }

    echo json_encode(['ok'=>true,'items'=>$items], JSON_UNESCAPED_UNICODE);
    exit;
  }

  public function entriesAction() {
    $this->auth->requireLogin();
    $this->rbac->require('kb.view');
    $this->rbac->require('kb.section.manage');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/kb');
    $this->csrf->check();

    $id = (int)($_POST['id'] ?? 0);
    $op = (string)($_POST['op'] ?? '');
    $sectionId = (int)($_POST['section_id'] ?? 0);

    if (!$id || !in_array($op, ['pin','unpin','up','down'], true)) {
      Helpers::redirect('/kb' . ($sectionId ? ('?section=' . $sectionId) : ''));
    }

    // если колонок нет — просто уходим (без фатала)
    if (!$this->kbHasColumn('kb_entries','is_pinned') || !$this->kbHasColumn('kb_entries','sort_order')) {
      $_SESSION['flash'] = 'Функции закрепления/сортировки не установлены: примени SQL патч.';
      Helpers::redirect('/kb' . ($sectionId ? ('?section=' . $sectionId) : ''));
    }

    $this->db->beginTransaction();
    try {
      $stmt = $this->db->prepare("SELECT id, section_id, is_pinned, sort_order FROM kb_entries WHERE id=? LIMIT 1");
      $stmt->execute([$id]);
      $e = $stmt->fetch(\PDO::FETCH_ASSOC);
      if (!$e) throw new \RuntimeException('not found');
      $sec = (int)$e['section_id'];
      $isPinned = (int)($e['is_pinned'] ?? 0);
      $order = (int)($e['sort_order'] ?? 0);

      if ($op === 'pin' && !$isPinned) {
        $stmt = $this->db->prepare("UPDATE kb_entries SET is_pinned=1 WHERE id=?");
        $stmt->execute([$id]);
      } elseif ($op === 'unpin' && $isPinned) {
        $stmt = $this->db->prepare("UPDATE kb_entries SET is_pinned=0 WHERE id=?");
        $stmt->execute([$id]);
      } elseif ($op === 'up' || $op === 'down') {
        // найдём соседа в текущем порядке и поменяем sort_order местами
        $dir = ($op === 'up') ? 'ASC' : 'DESC';
        $cmp = ($op === 'up') ? '<' : '>';
        $ordDir = ($op === 'up') ? 'DESC' : 'ASC';

        // Важное: порядок списка = pinned desc, sort_order asc, id asc.
        // Для перемещения вверх: ищем предыдущий элемент в этом порядке.
        // Упростим: возьмём текущую "позицию" как (is_pinned, sort_order, id) и ищем соседа по sort_order.
        // Сдвигаем только внутри той же pinned-группы (так логичнее).
        $stmt = $this->db->prepare(
          "SELECT id, sort_order FROM kb_entries
           WHERE section_id=? AND is_pinned=? AND sort_order {$cmp} ?
           ORDER BY sort_order {$ordDir}, id {$ordDir}
           LIMIT 1"
        );
        $stmt->execute([$sec, $isPinned, $order]);
        $n = $stmt->fetch(\PDO::FETCH_ASSOC);

        // Если сосед не найден по sort_order (например одинаковые/нулевые), делаем fallback по id
        if (!$n) {
          $stmt = $this->db->prepare(
            "SELECT id, sort_order FROM kb_entries
             WHERE section_id=? AND is_pinned=? AND id {$cmp} ?
             ORDER BY id {$ordDir}
             LIMIT 1"
          );
          $stmt->execute([$sec, $isPinned, $id]);
          $n = $stmt->fetch(\PDO::FETCH_ASSOC);
        }

        if ($n) {
          $nid = (int)$n['id'];
          $norder = (int)$n['sort_order'];

          // swap
          $stmt = $this->db->prepare("UPDATE kb_entries SET sort_order=? WHERE id=?");
          $stmt->execute([$norder, $id]);
          $stmt->execute([$order, $nid]);
        }
      }

      $this->db->commit();
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Не удалось выполнить действие.';
    }

    // редирект назад в раздел
    Helpers::redirect('/kb' . ($sectionId ? ('?section=' . $sectionId . '&entry=' . $id) : ''));
  }

  public function delete() {
    $this->auth->requireLogin();
    $this->rbac->require('kb.view');
    $this->rbac->require('kb.entry.delete');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/kb');
    $this->csrf->check();

    $id = (int)($_POST['id'] ?? 0);
    if (!$id) Helpers::redirect('/kb');

    $this->db->beginTransaction();
    $contentPath = '';
    $sectionId = 0;
    try {
      $stmt = $this->db->prepare("SELECT id, section_id, content_path FROM kb_entries WHERE id=? LIMIT 1");
      $stmt->execute([$id]);
      $e = $stmt->fetch(\PDO::FETCH_ASSOC);
      if (!$e) throw new \RuntimeException('not found');
      $contentPath = (string)($e['content_path'] ?? '');
      $sectionId = (int)($e['section_id'] ?? 0);

      $stmt = $this->db->prepare("DELETE FROM kb_entries WHERE id=?");
      $stmt->execute([$id]);

      $this->db->commit();

      // контент-файл удаляем уже после коммита
      if ($contentPath !== '') {
        $full = $this->projectRoot . '/' . ltrim($contentPath, '/');
        if (is_file($full)) @unlink($full);
      }

      $_SESSION['flash'] = 'Запись удалена.';
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Ошибка удаления записи.';
    }

    if ($sectionId > 0) {
      Helpers::redirect('/kb?section=' . $sectionId);
    }
    Helpers::redirect('/kb');
  }

  public function edit() {
    $this->auth->requireLogin();
    $this->rbac->require('kb.view');

    $id = (int)($_GET['id'] ?? 0);
    $u = $this->auth->user();
    $meId = (int)$u['id'];

    $sections = $this->db->query("SELECT * FROM kb_sections ORDER BY sort_order ASC, id ASC")->fetchAll(\PDO::FETCH_ASSOC);

    $entry = null;
    $content = '';
    if ($id) {
      $stmt = $this->db->prepare("SELECT * FROM kb_entries WHERE id=? LIMIT 1");
      $stmt->execute([$id]);
      $entry = $stmt->fetch(\PDO::FETCH_ASSOC);
      if (!$entry) { http_response_code(404); return 'Not found'; }

      $canEditAny = $this->rbac->can('kb.entry.edit');
      $canEditOwn = $this->rbac->can('kb.entry.create') && (int)$entry['created_by'] === $meId && (string)$entry['status'] === 'pending';
      if (!$canEditAny && !$canEditOwn) { http_response_code(403); return '403'; }
      $content = $this->readContent((string)($entry['content_path'] ?? ''));
    } else {
      $this->rbac->require('kb.entry.create');
    }

    return View::render('kb_edit', [
      'entry'=>$entry,
      'sections'=>$sections,
      'content'=>$content,
      'contentHtml'=>$this->renderKbContent($content),
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function save() {
    $this->auth->requireLogin();
    $this->rbac->require('kb.view');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/kb');
    $this->csrf->check();

    $u = $this->auth->user();
    $meId = (int)$u['id'];

    $id = (int)($_POST['id'] ?? 0);
    $sectionId = (int)($_POST['section_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $rawContent = $_POST['content'] ?? ($_POST['content_md'] ?? '');
    if (!is_string($rawContent)) $rawContent = '';
    // fallback: иногда браузер/скрипты ломают textarea, но hidden-mirror доезжает
    if ($rawContent === '' && isset($_POST['content_md']) && is_string($_POST['content_md'])) { $rawContent = $_POST['content_md']; }
    // крайний fallback: парсим сырой body формы
    if ($rawContent === '') {
      $rawBody = @file_get_contents('php://input');
      if (is_string($rawBody) && $rawBody !== '') {
        $tmpPost = []; parse_str($rawBody, $tmpPost);
        foreach (['content','content_md'] as $k) {
          if (isset($tmpPost[$k]) && is_string($tmpPost[$k]) && $tmpPost[$k] !== '') { $rawContent = $tmpPost[$k]; break; }
        }
      }
    }
    $content = trim($rawContent);

    if ($sectionId <= 0) {
      $_SESSION['flash'] = 'Нужно выбрать раздел.';
      Helpers::redirect('/kb');
    }
    if ($title === '' || mb_strlen($title) > 200) {
      $_SESSION['flash'] = 'Некорректный заголовок.';
      Helpers::redirect('/kb');
    }
    if ($content === '') {
      $_SESSION['flash'] = 'Текст не может быть пустым.';
      Helpers::redirect('/kb');
    }

    $hasContentText = $this->kbHasColumn('kb_entries','content_text');
    $hasSort = $this->kbHasColumn('kb_entries','sort_order');
    $hasPinned = $this->kbHasColumn('kb_entries','is_pinned');
    $contentText = $this->normContentForSearch($content);

    // Проверим, что раздел существует
    $stmt = $this->db->prepare("SELECT 1 FROM kb_sections WHERE id=? LIMIT 1");
    $stmt->execute([$sectionId]);
    if (!$stmt->fetchColumn()) {
      $_SESSION['flash'] = 'Раздел не найден.';
      Helpers::redirect('/kb');
    }

    $this->db->beginTransaction();
    try {
      if ($id) {
        $stmt = $this->db->prepare("SELECT * FROM kb_entries WHERE id=? LIMIT 1");
        $stmt->execute([$id]);
        $entry = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$entry) throw new \RuntimeException('not found');
        $oldSectionId = (int)($entry['section_id'] ?? 0);

        $canEditAny = $this->rbac->can('kb.entry.edit');
        $canEditOwn = $this->rbac->can('kb.entry.create') && (int)$entry['created_by'] === $meId && (string)$entry['status'] === 'pending';
        if (!$canEditAny && !$canEditOwn) { http_response_code(403); return '403'; }

        $newStatus = (string)$entry['status'];
        $clearReview = false;
        if ($newStatus !== 'pending') {
          $newStatus = 'pending';
          $clearReview = true;
        }

        $stmt = $this->db->prepare("UPDATE kb_entries
          SET section_id=?, title=?, status=?, updated_at=?, " . ($clearReview ? "approved_by=NULL, approved_at=NULL, " : "") . "content_path=content_path
          WHERE id=?");
        $stmt->execute([$sectionId, $title, $newStatus, Helpers::now(), $id]);

        $contentPath = (string)$entry['content_path'];
        if ($contentPath === '') {
          $contentPath = 'app/storage/kb/entry_' . $id . '.json';
          $stmt = $this->db->prepare("UPDATE kb_entries SET content_path=? WHERE id=?");
          $stmt->execute([$contentPath, $id]);
        }
        if (!$this->writeContent($contentPath, $content)) {
          throw new \RuntimeException('write failed');
        }

        // обновим кэшируемый текст для поиска (если включено в БД)
        if ($hasContentText) {
          $stmt = $this->db->prepare("UPDATE kb_entries SET content_text=? WHERE id=?");
          $stmt->execute([$contentText, $id]);
        }
        // если запись перенесли в другой раздел — назначим ей хвостовой sort_order
        if ($hasSort && isset($oldSectionId) && (int)$oldSectionId !== (int)$sectionId) {
          $stmt = $this->db->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM kb_entries WHERE section_id=?");
          $stmt->execute([$sectionId]);
          $next = (int)$stmt->fetchColumn();
          $sqlU = "UPDATE kb_entries SET sort_order=?";
          if ($hasPinned) $sqlU .= ", is_pinned=0";
          $sqlU .= " WHERE id=?";
          $stmt = $this->db->prepare($sqlU);
          $stmt->execute([$next, $id]);
        }

        $this->db->commit();
        $_SESSION['flash'] = 'Запись сохранена.';
        Helpers::redirect('/kb?section=' . (int)$sectionId . '&entry=' . $id);
      } else {
        $this->rbac->require('kb.entry.create');

        // временно вставим с заглушкой пути
        $stmt = $this->db->prepare("INSERT INTO kb_entries(section_id, title, content_path, status, created_by, created_at)
                                    VALUES(?, ?, '', 'pending', ?, ?)");
        $stmt->execute([$sectionId, $title, $meId, Helpers::now()]);
        $newId = (int)$this->db->lastInsertId();

        $contentPath = 'app/storage/kb/entry_' . $newId . '.json';
        $stmt = $this->db->prepare("UPDATE kb_entries SET content_path=? WHERE id=?");
        $stmt->execute([$contentPath, $newId]);

        if (!$this->writeContent($contentPath, $content)) {
          throw new \RuntimeException('write failed');
        }

        // обновим кэшируемый текст для поиска (если включено в БД)
        if ($hasContentText) {
          $stmt = $this->db->prepare("UPDATE kb_entries SET content_text=? WHERE id=?");
          $stmt->execute([$contentText, $newId]);
        }
        // sort_order для новой записи
        if ($hasSort) {
          $stmt = $this->db->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM kb_entries WHERE section_id=?");
          $stmt->execute([$sectionId]);
          $next = (int)$stmt->fetchColumn();
          $sqlU = "UPDATE kb_entries SET sort_order=?";
          if ($hasPinned) $sqlU .= ", is_pinned=0";
          $sqlU .= " WHERE id=?";
          $stmt = $this->db->prepare($sqlU);
          $stmt->execute([$next, $newId]);
        }

        $this->db->commit();
        $_SESSION['flash'] = 'Запись создана и отправлена на проверку.';
        Helpers::redirect('/kb?section=' . (int)$sectionId . '&entry=' . $newId);
      }
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Ошибка сохранения.';
      Helpers::redirect('/kb');
    }
  }



  public function uploadImage() {
    $this->auth->requireLogin();
    $this->rbac->require('kb.view');
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['ok'=>false,'error'=>'method']); exit; }
    $this->csrf->check();
    if (empty($_FILES['image']) || !is_array($_FILES['image'])) { echo json_encode(['ok'=>false,'error'=>'Файл не передан']); exit; }
    $f = $_FILES['image'];
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) { echo json_encode(['ok'=>false,'error'=>'Ошибка загрузки']); exit; }
    if (($f['size'] ?? 0) <= 0 || ($f['size'] ?? 0) > 10*1024*1024) { echo json_encode(['ok'=>false,'error'=>'Размер до 10 МБ']); exit; }
    $tmp = (string)$f['tmp_name'];
    $mime = @mime_content_type($tmp) ?: '';
    $map = ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/gif'=>'gif'];
    if (!isset($map[$mime])) { echo json_encode(['ok'=>false,'error'=>'Только png/jpg/webp/gif']); exit; }
    $dir = $this->kbImgDir();
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $name = 'kb_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $map[$mime];
    $dst = $dir . '/' . $name;
    if (!@move_uploaded_file($tmp, $dst)) {
      if (!@rename($tmp, $dst)) { echo json_encode(['ok'=>false,'error'=>'Не удалось сохранить файл']); exit; }
    }
    @chmod($dst, 0644);
    $url = BASE_PATH . '/kb/image?f=' . rawurlencode($name);
    echo json_encode(['ok'=>true,'url'=>$url,'name'=>$name], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit;
  }

  public function image() {
    $name = rawurldecode((string)($_GET['f'] ?? ''));
    if (!preg_match('/^[a-zA-Z0-9._-]+$/', $name)) { http_response_code(404); return '404'; }
    $candidates = [
      $this->kbImgDir() . '/' . $name,
      $this->projectRoot . '/public/uploads/kb/' . $name,
    ];
    $file = '';
    foreach ($candidates as $cand) {
      if (is_file($cand)) { $file = $cand; break; }
    }
    if ($file === '') { http_response_code(404); return '404'; }
    $mime = @mime_content_type($file) ?: 'application/octet-stream';
    header('Content-Type: '.$mime);
    header('Content-Length: '.filesize($file));
    header('Cache-Control: public, max-age=604800');
    readfile($file);
    exit;
  }

  public function review() {
    $this->auth->requireLogin();
    $this->rbac->require('kb.view');
    $this->rbac->require('kb.entry.approve');

    $rows = $this->db->query(
      "SELECT e.id, e.title, e.created_at, u.nick author_nick, s.title section_title
       FROM kb_entries e
       JOIN users u ON u.id=e.created_by
       JOIN kb_sections s ON s.id=e.section_id
       WHERE e.status='pending'
       ORDER BY e.id ASC
       LIMIT 300"
    )->fetchAll(\PDO::FETCH_ASSOC);

    $reward = $this->getSettingInt('kb_reward_amount', 0);

    return View::render('kb_review', [
      'rows'=>$rows,
      'reward'=>$reward,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function reviewAction() {
    $this->auth->requireLogin();
    $this->rbac->require('kb.view');
    $this->rbac->require('kb.entry.approve');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/kb/review');
    $this->csrf->check();

    $id = (int)($_POST['id'] ?? 0);
    $decision = (string)($_POST['decision'] ?? '');
    if (!$id || !in_array($decision, ['approved','rejected'], true)) {
      Helpers::redirect('/kb/review');
    }

    $reviewer = $this->auth->user();
    $reward = $this->getSettingInt('kb_reward_amount', 0);

    $this->db->beginTransaction();
    try {
      $stmt = $this->db->prepare("SELECT * FROM kb_entries WHERE id=? LIMIT 1");
      $stmt->execute([$id]);
      $e = $stmt->fetch(\PDO::FETCH_ASSOC);
      if (!$e) throw new \RuntimeException('not found');
      if ((string)$e['status'] !== 'pending') throw new \RuntimeException('already');

      $stmt = $this->db->prepare("UPDATE kb_entries
        SET status=?, approved_by=?, approved_at=?
        WHERE id=?");
      $stmt->execute([$decision, (int)$reviewer['id'], Helpers::now(), $id]);

      if ($decision === 'approved' && $reward > 0 && (int)($e['reward_paid'] ?? 0) === 0) {
        // начислить
        $stmt = $this->db->prepare("UPDATE users SET points = points + ?, updated_at=? WHERE id=?");
        $stmt->execute([$reward, Helpers::now(), (int)$e['created_by']]);

        $reason = 'Награда за запись базы знаний: ' . (string)($e['title'] ?? ('#'.$id));
        if (mb_strlen($reason) > 255) $reason = mb_substr($reason, 0, 255);

        $stmt = $this->db->prepare("INSERT INTO economy_ledger(target_user_id, actor_user_id, delta, reason, ref_type, ref_id, created_at)
                                    VALUES(?,?,?,?, 'kb', ?, ?)");
        $stmt->execute([(int)$e['created_by'], (int)$reviewer['id'], (int)$reward, $reason, $id, Helpers::now()]);

        $stmt = $this->db->prepare("UPDATE kb_entries SET reward_paid=1 WHERE id=?");
        $stmt->execute([$id]);
      }

      $this->db->commit();
      $_SESSION['flash'] = ($decision === 'approved' ? 'Запись одобрена.' : 'Запись отклонена.');
    } catch (\Throwable $e) {
      $this->db->rollBack();
      $_SESSION['flash'] = 'Ошибка модерации.';
    }

    Helpers::redirect('/kb/review');
  }

  public function sections() {
    $this->auth->requireLogin();
    $this->rbac->require('kb.view');
    $this->rbac->require('kb.section.manage');

    $rows = $this->db->query("SELECT * FROM kb_sections ORDER BY sort_order ASC, id ASC")->fetchAll(\PDO::FETCH_ASSOC);
    return View::render('kb_sections', [
      'rows'=>$rows,
      'auth'=>$this->auth,'rbac'=>$this->rbac,'csrf'=>$this->csrf,'config'=>$this->config
    ]);
  }

  public function sectionsAction() {
    $this->auth->requireLogin();
    $this->rbac->require('kb.view');
    $this->rbac->require('kb.section.manage');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') Helpers::redirect('/kb/sections');
    $this->csrf->check();

    $action = (string)($_POST['action'] ?? '');
    $title = trim($_POST['title'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $sort = (int)($_POST['sort_order'] ?? 0);
    $isPrivateView = isset($_POST['is_private_view']) ? 1 : 0;

    $actor = $this->auth->user();

    if ($action === 'create') {
      if ($title === '' || mb_strlen($title) > 120) {
        $_SESSION['flash'] = 'Некорректное название раздела.';
        Helpers::redirect('/kb/sections');
      }
      $stmt = $this->db->prepare("INSERT INTO kb_sections(title, sort_order, is_private_view, created_by, created_at) VALUES(?,?,?,?,?)");
      $stmt->execute([$title, $sort, $isPrivateView, (int)$actor['id'], Helpers::now()]);
      $_SESSION['flash'] = 'Раздел создан.';
      Helpers::redirect('/kb/sections');
    }

    if ($action === 'rename') {
      if (!$id) Helpers::redirect('/kb/sections');
      if ($title === '' || mb_strlen($title) > 120) {
        $_SESSION['flash'] = 'Некорректное название раздела.';
        Helpers::redirect('/kb/sections');
      }
      $stmt = $this->db->prepare("UPDATE kb_sections SET title=?, sort_order=?, is_private_view=?, updated_at=? WHERE id=?");
      $stmt->execute([$title, $sort, $isPrivateView, Helpers::now(), $id]);
      $_SESSION['flash'] = 'Раздел обновлён.';
      Helpers::redirect('/kb/sections');
    }

    if ($action === 'delete') {
      if (!$id) Helpers::redirect('/kb/sections');

      // удалим контент-файлы записей раздела, потом сам раздел (записи удалятся каскадом)
      $this->db->beginTransaction();
      try {
        $stmt = $this->db->prepare("SELECT content_path FROM kb_entries WHERE section_id=?");
        $stmt->execute([$id]);
        $paths = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        $stmt = $this->db->prepare("DELETE FROM kb_sections WHERE id=?");
        $stmt->execute([$id]);

        $this->db->commit();

        foreach ($paths as $p) {
          $p = (string)$p;
          if ($p==='') continue;
          $full = $this->projectRoot . '/' . ltrim($p, '/');
          if (is_file($full)) @unlink($full);
        }

        $_SESSION['flash'] = 'Раздел удалён.';
      } catch (\Throwable $e) {
        $this->db->rollBack();
        $_SESSION['flash'] = 'Ошибка удаления раздела.';
      }

      Helpers::redirect('/kb/sections');
    }

    Helpers::redirect('/kb/sections');
  }
}

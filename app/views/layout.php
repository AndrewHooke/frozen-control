<?php use App\Core\Helpers; ?>
<!doctype html>
<html lang="ru" data-theme="light" data-theme-pref="system">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Frozen — Team Panel</title>
  <?php
    // Cache-bust CSS so users don't see "unstyled" UI after deployments until hard refresh.
    $cssPath = __DIR__ . '/../../public/css/style.css';
    $cssVer = @filemtime($cssPath);
    if (!$cssVer) $cssVer = time();
  ?>
  <link rel="stylesheet" href="<?= BASE_PATH ?>/public/css/style.css?v=<?= (int)$cssVer ?>">
</head>
<body>
<?php
  $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
  $reqPathNoBase = $reqPath;
  if (defined('BASE_PATH') && BASE_PATH && strpos($reqPathNoBase, BASE_PATH) === 0) {
    $reqPathNoBase = substr($reqPathNoBase, strlen(BASE_PATH));
    if ($reqPathNoBase === '') $reqPathNoBase = '/';
  }
  $isActive = function(string $startsWith) use ($reqPathNoBase): bool {
    if ($startsWith === '/') return $reqPathNoBase === '/' || $reqPathNoBase === '';
    return strpos($reqPathNoBase, $startsWith) === 0;
  };
  $icon = function(string $name){
    $s = [
      'users' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0ZM6 20a6 6 0 1 1 12 0v1H6v-1Z"/></svg>',
      'team' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 11a3 3 0 1 0-6 0 3 3 0 0 0 6 0Zm-9 9a5 5 0 1 1 10 0v1H7v-1Zm11-9a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM18 14c2.21 0 4 1.79 4 4v3h-3v-3a3 3 0 0 0-1.2-2.4A4.98 4.98 0 0 1 18 14Z"/></svg>',
      'book' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4h10a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H6a3 3 0 0 0-3 3V7a3 3 0 0 1 3-3Zm0 14h11a1 1 0 0 1 1 1V7a1 1 0 0 0-1-1H6a1 1 0 0 0-1 1v13a1 1 0 0 1 1-2Z"/></svg>',
      'cart' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 18a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm10 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4ZM6.2 6l.6 3h12.7l-1.2 6H7.4L5.2 4H2V2h4l.2 1h15.4a1 1 0 0 1 1 1l-1.8 9a1 1 0 0 1-1 .8H7.1a1 1 0 0 1-1-.8L4.9 4H6.2Z"/></svg>',
      'gift' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 7h-2.18A3 3 0 1 0 12 5.24 3 3 0 1 0 6.18 7H4a2 2 0 0 0-2 2v3h10V7h2v5h10V9a2 2 0 0 0-2-2ZM9 5a1 1 0 0 1 2 0v2H9V5Zm6 0a1 1 0 1 1-2 0v2h2V5ZM2 14v7a1 1 0 0 0 1 1h9v-8H2Zm12 8h9a1 1 0 0 0 1-1v-7h-10v8Z"/></svg>',
      'coins' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2C7.58 2 4 3.79 4 6v12c0 2.21 3.58 4 8 4s8-1.79 8-4V6c0-2.21-3.58-4-8-4Zm0 2c3.87 0 6 .99 6 2s-2.13 2-6 2-6-.99-6-2 2.13-2 6-2Zm6 6c0 1.01-2.13 2-6 2s-6-.99-6-2V8.65C7.23 9.49 9.46 10 12 10s4.77-.51 6-1.35V10Zm0 4c0 1.01-2.13 2-6 2s-6-.99-6-2v-1.35c1.23.84 3.46 1.35 6 1.35s4.77-.51 6-1.35V14Z"/></svg>',
      'shield' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 3 6v7c0 5 3.8 9.74 9 11 5.2-1.26 9-6 9-11V6l-9-4Zm0 20c-3.7-1.1-7-5.1-7-9V7.3L12 4l7 3.3V13c0 3.9-3.3 7.9-7 9Z"/></svg>',
      'list' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h2v2H4V6Zm4 0h14v2H8V6ZM4 11h2v2H4v-2Zm4 0h14v2H8v-2ZM4 16h2v2H4v-2Zm4 0h14v2H8v-2Z"/></svg>',
      'admin' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 1 3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4Zm2.2 15.6L12 15.4l-2.2 1.2.4-2.5-1.8-1.7 2.5-.4 1.1-2.3 1.1 2.3 2.5.4-1.8 1.7.4 2.5Z"/></svg>',
      'settings' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19.14 12.94c.04-.31.06-.63.06-.94s-.02-.63-.06-.94l2.03-1.58a.5.5 0 0 0 .12-.64l-1.92-3.32a.5.5 0 0 0-.6-.22l-2.39.96a7.2 7.2 0 0 0-1.63-.94l-.36-2.54A.5.5 0 0 0 13.9 1h-3.8a.5.5 0 0 0-.49.42l-.36 2.54c-.58.23-1.12.54-1.63.94l-2.39-.96a.5.5 0 0 0-.6.22L2.71 7.98a.5.5 0 0 0 .12.64l2.03 1.58c-.04.31-.06.63-.06.94s.02.63.06.94l-2.03 1.58a.5.5 0 0 0-.12.64l1.92 3.32c.13.23.4.32.64.22l2.39-.96c.5.4 1.05.71 1.63.94l.36 2.54c.04.24.25.42.49.42h3.8c.24 0 .45-.18.49-.42l.36-2.54c.58-.23 1.12-.54 1.63-.94l2.39.96c.24.1.51.01.64-.22l1.92-3.32a.5.5 0 0 0-.12-.64l-2.03-1.58ZM12 15.5A3.5 3.5 0 1 1 12 8a3.5 3.5 0 0 1 0 7.5Z"/></svg>',
      'logout' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17v-2h4v-2h-4v-2l-3 3 3 3Zm9-13H9a2 2 0 0 0-2 2v3h2V6h10v12H9v-3H7v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Z"/></svg>',
      'home' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2 12h3v8h6v-5h2v5h6v-8h3L12 3Z"/></svg>',
      'edit' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25Zm18-11.5a1 1 0 0 0 0-1.41l-1.34-1.34a1 1 0 0 0-1.41 0l-1.13 1.13 3.75 3.75L21 5.75Z"/></svg>',
      'spark' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 2 9 9 2 11l7 2 2 7 2-7 7-2-7-2-2-7Zm8 9-1.3 3.7L14 16l3.7 1.3L19 21l1.3-3.7L24 16l-3.7-1.3L19 11Z"/></svg>',
    ];
    return $s[$name] ?? '';
  };
?>

<div class="app-shell" data-shell>
  <aside class="sidebar" data-sidebar>
    <div class="sidebar__top">
      <a class="sidebar__brand" href="<?= BASE_PATH ?>/server"><img src="<?= BASE_PATH ?>/public/img/logo_header.png" alt="Frozen Tech"></a>
      <button class="sidebar__burger" type="button" data-burger aria-label="Меню"><span></span><span></span><span></span></button>
      <button class="sidebar__collapse" type="button" data-sidebar-collapse aria-label="Скрыть меню">⟷</button>
    </div>

    <nav class="sidebar__nav">
      <?php if ($auth->user()): ?>
        <a class="nav-item <?= ($isActive('/server') || $isActive('/')) ? 'active' : '' ?>" href="<?= BASE_PATH ?>/server"><?= $icon('home') ?><span>О сервере</span></a>
        <?php // /staff/reserve is its own section; don't highlight "Состав" there ?>
        <a class="nav-item <?= ($isActive('/staff') && !$isActive('/staff/reserve')) ? 'active' : '' ?>" href="<?= BASE_PATH ?>/staff"><?= $icon('team') ?><span>Состав</span></a>
        <?php if ($rbac->can('kb.view')): ?><a class="nav-item <?= $isActive('/kb') ? 'active' : '' ?>" href="<?= BASE_PATH ?>/kb"><?= $icon('book') ?><span>База знаний</span></a><?php endif; ?>
        <?php if ($rbac->can('shop.buy') || $rbac->can('shop.manage')): ?><a class="nav-item <?= $isActive('/shop') ? 'active' : '' ?>" href="<?= BASE_PATH ?>/shop"><?= $icon('cart') ?><span>Магазин</span></a><?php endif; ?>
        <?php if ($rbac->can('bonus.request') || $rbac->can('bonus.review')): ?><a class="nav-item <?= $isActive('/bonuses') ? 'active' : '' ?>" href="<?= BASE_PATH ?>/bonuses"><?= $icon('gift') ?><span>Премии</span></a><?php endif; ?>
        <?php if ($rbac->can('economy.logs') || $rbac->can('points.manage')): ?><a class="nav-item <?= $isActive('/economy') ? 'active' : '' ?>" href="<?= BASE_PATH ?>/economy"><?= $icon('coins') ?><span>Экономика</span></a><?php endif; ?>
        <?php if ($rbac->can('warnings.logs') || $rbac->can('warnings.manage')): ?><a class="nav-item <?= $isActive('/warnings') ? 'active' : '' ?>" href="<?= BASE_PATH ?>/warnings"><?= $icon('shield') ?><span>Выговоры</span></a><?php endif; ?>
        <?php if ($rbac->can('logs.view')): ?><a class="nav-item <?= $isActive('/logs') ? 'active' : '' ?>" href="<?= BASE_PATH ?>/logs"><?= $icon('list') ?><span>Логи MC</span></a><?php endif; ?>
        <?php if ($rbac->can('reserve.view')): ?><a class="nav-item <?= $isActive('/staff/reserve') ? 'active' : '' ?>" href="<?= BASE_PATH ?>/staff/reserve"><?= $icon('users') ?><span>Резерв</span></a><?php endif; ?>
        <?php if ($rbac->can('roles.manage') || $rbac->can('perms.manage') || $rbac->can('webhooks.manage') || $rbac->can('roles.pay.manage') || $rbac->can('settings.manage') || $rbac->can('logs.manage')): ?><a class="nav-item <?= $isActive('/admins') ? 'active' : '' ?>" href="<?= BASE_PATH ?>/admins"><?= $icon('admin') ?><span>Админ</span></a><?php endif; ?>
      <?php else: ?>
        <a class="nav-item <?= $isActive('/kb') ? 'active' : '' ?>" href="<?= BASE_PATH ?>/kb"><?= $icon('book') ?><span>База знаний</span></a>
        <a class="nav-item <?= $isActive('/login') ? 'active' : '' ?>" href="<?= BASE_PATH ?>/login"><?= $icon('users') ?><span>Войти</span></a>
      <?php endif; ?>
    </nav>

	    <?php if ($auth->user()): ?>
	      <div class="sidebar__bottom">
	        <a class="nav-item nav-item--bottom" href="#" data-whatsnew-open title="Что нового?" aria-label="Что нового?">
            <?= $icon('spark') ?><span>Что нового?</span>
          </a>
	      </div>

      <?php $nick = (string)$auth->user()['nick']; ?>
      <div class="sidebar__user user-menu" data-user-menu>
        <button type="button" class="user-menu-btn" data-user-menu-btn aria-haspopup="true" aria-expanded="false">
          <img class="user-ava" src="<?= BASE_PATH ?>/public/img/skin_head.php?nick=<?= urlencode($nick) ?>" alt="">
          <span class="user-menu-name">
            <b><?= Helpers::e($nick) ?></b>
            <span class="small muted"><?= Helpers::e($auth->user()['role_name']) ?></span>
          </span>
          <span class="user-menu-caret" aria-hidden="true">▾</span>
        </button>

        <div class="user-menu-pop" data-user-menu-pop>
          <div class="user-menu-card">
            <div class="user-menu-row">
              <div class="user-menu-metrics">
                <div><span class="muted">Баланс</span>&nbsp;<b><?= (int)$auth->user()['points'] ?></b>&nbsp;<span class="muted">⚡</span></div>
                <div><span class="muted">Выговоры</span>&nbsp;<b><?= (int)($auth->user()['warnings_current'] ?? 0) ?></b></div>
              </div>
            </div>

            <div class="user-menu-actions">
              <a class="btn" href="<?= BASE_PATH ?>/staff/profile?nick=<?= urlencode($nick) ?>"><?= $icon('users') ?> Профиль</a>
              <a class="btn" href="<?= BASE_PATH ?>/settings"><?= $icon('settings') ?> Настройки</a>

              <div class="theme-box" data-theme-box>
                <div class="theme-box__title">Тема оформления</div>
                <div class="theme-box__opts" role="radiogroup" aria-label="Тема">
                  <button type="button" class="theme-opt" data-theme-set="light" role="radio" aria-checked="false">☀️ Светлая</button>
                  <button type="button" class="theme-opt" data-theme-set="dark" role="radio" aria-checked="false">🌙 Тёмная</button>
                  <button type="button" class="theme-opt" data-theme-set="system" role="radio" aria-checked="true">🖥️ Система</button>
                </div>
              </div>

              <a class="btn danger" href="<?= BASE_PATH ?>/logout"><?= $icon('logout') ?> Выйти</a>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </aside>
  <div class="content">
    <main>
      <div class="wrap">
        <?php if (!empty($_SESSION['flash'])): ?>
          <?php
            // Backward/forward compatible flash payload:
            // - legacy: string
            // - newer: ['type' => 'error|info|ok', 'text' => '...']
            $f = $_SESSION['flash'];
            $txt = is_array($f) ? (string)($f['text'] ?? '') : (string)$f;
            unset($_SESSION['flash']);
          ?>
          <div class="flash"><?= Helpers::e($txt) ?></div>
        <?php endif; ?>

        <?= $content ?>
      </div>
    </main>
  </div>
</div>
<div id="frozen-loader" role="status" aria-live="polite" aria-busy="true">
  <div class="card">
    <div class="row">
      <div class="spinner" aria-hidden="true"></div>
      <div>
        <h3 id="frozen-loader-title">Загружаем страницу…</h3>
        <p id="frozen-loader-text">Если соединение нестабильное, это может занять чуть дольше.</p>
      </div>
    </div>
    <div class="actions" id="frozen-loader-actions" style="display:none">
      <button class="primary" id="frozen-retry">Повторить</button>
      <button id="frozen-hardnav">Открыть обычным способом</button>
    </div>
    <small id="frozen-loader-hint" style="display:none"></small>
  </div>
</div>

<?php
  // "Что нового?" контент (без БД, редактируется в app/config/whatsnew.php)
  $whatsNew = [];
  $whatsNewPath = __DIR__ . '/../config/whatsnew.php';
  if (is_file($whatsNewPath)) {
    $whatsNew = include $whatsNewPath;
    if (!is_array($whatsNew)) $whatsNew = [];
  }
?>

<div class="modal" id="whatsnew" aria-hidden="true">
  <div class="modal__backdrop" data-whatsnew-close></div>
  <div class="modal__panel" role="dialog" aria-modal="true" aria-labelledby="whatsnew-title">
    <button class="modal__close" type="button" data-whatsnew-close aria-label="Закрыть">×</button>
    <div class="whatsnew__head">
      <div>
        <div class="whatsnew__kicker">Что нового?</div>
        <div class="whatsnew__sub">Будьте первыми, кто узнает об изменениях</div>
      <?php if (($auth->user()['nick'] ?? '') === 'root'): ?>
        <div style="margin-top:10px"><a class="btn" href="<?= BASE_PATH ?>/whatsnew/edit" data-whatsnew-edit><?= $icon('edit') ?> Редактировать</a></div>
      <?php endif; ?>
      </div>
    </div>
    <div class="whatsnew__body">
      <div id="whatsnew-list"></div>
    </div>
  </div>
</div>

<script>
// "Что нового?" — модальное окно (контент из PHP -> JSON)
window.addEventListener('DOMContentLoaded', function(){
  const data = <?php echo json_encode($whatsNew, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>;
  const modal = document.getElementById('whatsnew');
  const list = document.getElementById('whatsnew-list');
  if(!modal || !list) return;

  const ICONS = {
    shield: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 3 6v7c0 5 3.8 9.74 9 11 5.2-1.26 9-6 9-11V6l-9-4Zm0 20c-3.7-1.1-7-5.1-7-9V7.3L12 4l7 3.3V13c0 3.9-3.3 7.9-7 9Z"/></svg>',
    users:  '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0ZM6 20a6 6 0 1 1 12 0v1H6v-1Z"/></svg>',
    clock:  '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 11h5v-2h-4V7h-2v6Z"/></svg>',
    edit:   '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25Zm18-11.5a1 1 0 0 0 0-1.41l-1.34-1.34a1 1 0 0 0-1.41 0l-1.13 1.13 3.75 3.75L21 5.75Z"/></svg>',
    info:   '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-6h2v6Zm0-8h-2V7h2v2Z"/></svg>'
  };

  function render(){
    if(!Array.isArray(data) || data.length===0){
      list.innerHTML = '<div class="whatsnew__empty">Пока нет записей.</div>';
      return;
    }
    list.innerHTML = data.map(section => {
      const items = (section.items||[]).map(it => {
        const ico = ICONS[it.icon] || ICONS.info;
        return `
          <div class="wn-item">
            <div class="wn-ico">${ico}</div>
            <div class="wn-txt">
              <div class="wn-title">${escapeHtml(it.title||'')}</div>
              <div class="wn-text">${escapeHtml(it.text||'')}</div>
            </div>
          </div>
        `;
      }).join('');
      return `
        <div class="wn-section">
          <div class="wn-section-head">
            <div class="wn-section-title">${escapeHtml(section.title||'')}</div>
            <div class="wn-section-date">${escapeHtml(section.date||'')}</div>
          </div>
          <div class="wn-section-body">${items}</div>
        </div>
      `;
    }).join('');
  }

  function open(){ modal.classList.add('show'); modal.setAttribute('aria-hidden','false'); }
  function close(){ modal.classList.remove('show'); modal.setAttribute('aria-hidden','true'); }

  function escapeHtml(s){
    return String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  }

  render();

  document.querySelectorAll('[data-whatsnew-open]').forEach(btn => {
    btn.addEventListener('click', function(e){ e.preventDefault(); open(); });
  });
  document.querySelectorAll('[data-whatsnew-close]').forEach(btn => {
    btn.addEventListener('click', function(e){ e.preventDefault(); close(); });
  });
  // When going to the editor, close the modal immediately
  document.querySelectorAll('[data-whatsnew-edit]').forEach(a => {
    a.addEventListener('click', function(){ close(); });
  });
  document.addEventListener('keydown', function(e){ if(e.key==='Escape') close(); });
});
</script>


<script>
// Frozen UI init (theme, sidebar, user menu) — supports SPA swaps
(function(){
  const root = document.documentElement;
  const THEME_KEY = 'frozen_theme';
  const SIDEBAR_KEY = 'frozen_sidebar_collapsed';

  function applyTheme(pref){
    let p = pref || 'system';
    let theme = p;
    if(p === 'system'){
      const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
      theme = prefersDark ? 'dark' : 'light';
    }
    root.dataset.theme = theme;
    root.dataset.themePref = p;
    try{ localStorage.setItem(THEME_KEY, p); }catch(e){}

    document.querySelectorAll('[data-theme-set]').forEach(btn=>{
      const on = (btn.dataset.themeSet === p);
      btn.classList.toggle('active', on);
      btn.setAttribute('aria-checked', on ? 'true' : 'false');
    });
  }

  function initTheme(scope){
    (scope||document).querySelectorAll('[data-theme-set]').forEach(btn=>{
      if(btn.__boundTheme) return;
      btn.__boundTheme = true;
      btn.addEventListener('click', (e)=>{ e.preventDefault(); applyTheme(btn.dataset.themeSet); });
    });
  }

  function initUserMenu(){
    const box = document.querySelector('[data-user-menu]');
    if(!box) return;
    const btn = box.querySelector('[data-user-menu-btn]');
    if(!btn || btn.__boundUM) return;
    btn.__boundUM = true;

    function open(){ box.classList.add('open'); btn.setAttribute('aria-expanded','true'); }
    function close(){ box.classList.remove('open'); btn.setAttribute('aria-expanded','false'); }
    btn.addEventListener('click', (e)=>{ e.preventDefault(); box.classList.contains('open') ? close() : open(); });
    document.addEventListener('click', (e)=>{
      if(!box.classList.contains('open')) return;
      if(box.contains(e.target)) return;
      close();
    });
    document.addEventListener('keydown', (e)=>{ if(e.key==='Escape') close(); });
  }

  function initSidebar(){
    const shell = document.querySelector('[data-shell]');
    const sidebar = document.querySelector('[data-sidebar]');
    if(!shell || !sidebar) return;

    // mobile overlay
    function toggleMobile(){ shell.classList.toggle('sidebar-open'); }
    document.querySelectorAll('[data-burger]').forEach(b=>{
      if(b.__boundBurger) return;
      b.__boundBurger = true;
      b.addEventListener('click', (e)=>{ e.preventDefault(); toggleMobile(); });
    });
    document.addEventListener('click', (e)=>{
      if(!shell.classList.contains('sidebar-open')) return;
      const inside = sidebar.contains(e.target) || (e.target.closest && e.target.closest('[data-burger]'));
      if(!inside) shell.classList.remove('sidebar-open');
    });

    // desktop collapse
    function setCollapsed(v){
      shell.classList.toggle('sidebar-collapsed', !!v);
      try{ localStorage.setItem(SIDEBAR_KEY, v ? '1':'0'); }catch(e){}
    }
    function toggleCollapsed(){ setCollapsed(!shell.classList.contains('sidebar-collapsed')); }
    try{ setCollapsed(localStorage.getItem(SIDEBAR_KEY)==='1'); }catch(e){}

    document.querySelectorAll('[data-sidebar-collapse]').forEach(btn=>{
      if(btn.__boundColl) return;
      btn.__boundColl = true;
      btn.addEventListener('click', (e)=>{ e.preventDefault(); toggleCollapsed(); });
    });

    // active link sync
    function updateActive(){
      const curPath = window.location.pathname;
      document.querySelectorAll('.sidebar__nav .nav-item').forEach(a=>{
        const href = a.getAttribute('href')||'';
        if(!href || href==='#') return;
        // href already includes BASE_PATH
        let on = (curPath === href || curPath.startsWith(href + '/'));
        // /staff/reserve should not highlight /staff
        if (href.endsWith('/staff') && (curPath === href + '/reserve' || curPath.startsWith(href + '/reserve/'))) {
          on = false;
        }
        a.classList.toggle('active', on);
      });
    }
    updateActive();
    window.frozenSidebar = { updateActive };
  }

  function initAll(scope){
    // apply saved theme once
    if(!root.dataset.themePref){
      let saved=null; try{ saved = localStorage.getItem(THEME_KEY); }catch(e){}
      applyTheme(saved || 'system');
    }
    initTheme(scope||document);
    initUserMenu();
    initSidebar();
  }

  window.frozenTheme = { apply: applyTheme, init: initTheme };
  window.frozenInit = initAll;

  document.addEventListener('DOMContentLoaded', ()=>{
    let saved=null; try{ saved = localStorage.getItem(THEME_KEY); }catch(e){}
    applyTheme(saved || 'system');
    initAll(document);

    if(window.matchMedia){
      const mq = window.matchMedia('(prefers-color-scheme: dark)');
      mq.addEventListener?.('change', ()=>{
        if((root.dataset.themePref||'system')==='system') applyTheme('system');
      });
    }
  });
})();
</script>

<script>
// Tabs + quick actions helpers (used in staff/profile pages)
(function(){
  window.frozenTabs = function(scope){
    const root = scope || document;
    root.querySelectorAll('[data-tabs]').forEach(box=>{
      const btns = box.querySelectorAll('[data-tab-btn]');
      const panes = box.querySelectorAll('[data-tab-pane]');
      if(!btns.length || !panes.length) return;

      function activate(name){
        btns.forEach(b=>b.classList.toggle('active', b.dataset.tabBtn === name));
        panes.forEach(p=>p.classList.toggle('hidden', p.dataset.tabPane !== name));
      }

      btns.forEach(b=>{
        if(b.__boundTab) return;
        b.__boundTab = true;
        b.addEventListener('click', (e)=>{ e.preventDefault(); activate(b.dataset.tabBtn); });
      });

      // keep current active (or first)
      const cur = box.querySelector('[data-tab-btn].active');
      activate(cur ? cur.dataset.tabBtn : btns[0].dataset.tabBtn);
    });
  };

  window.frozenAction = function(formId, kind){
    const f = document.getElementById(formId);
    if(!f) return;
    function set(name, val){
      const el = f.querySelector('[name="'+name+'"]');
      if(el) el.value = val;
    }

    if(kind === 'points'){
      const delta = prompt('Сколько баллов изменить?\nПоложительное число = выдать, отрицательное = снять', '0');
      if(delta === null) return;
      const d = String(delta).trim();
      if(!d) return;
      const reason = prompt('Причина', '')
      if(reason === null) return;
      set('delta', d);
      set('reason', reason.trim());
      f.submit();
      return;
    }

    if(kind === 'warn_add' || kind === 'warn_remove'){
      const reason = prompt('Причина', '');
      if(reason === null) return;
      set('reason', reason.trim());
      f.submit();
      return;
    }
  };

  document.addEventListener('DOMContentLoaded', ()=>{ try{ window.frozenTabs(); }catch(e){} });
})();
</script>

<script>
/* Frozen: SPA-переходы с таймаутом, чтобы вместо ERR_TIMED_OUT показывать понятное сообщение */
window.frozenSpaNav = (function(){
  const BASE_PATH = "<?= BASE_PATH ?>";
  const loader = document.getElementById('frozen-loader');
  const titleEl = document.getElementById('frozen-loader-title');
  const textEl = document.getElementById('frozen-loader-text');
  const actionsEl = document.getElementById('frozen-loader-actions');
  const hintEl = document.getElementById('frozen-loader-hint');
  const btnRetry = document.getElementById('frozen-retry');
  const btnHard = document.getElementById('frozen-hardnav');

  let lastUrl = null;
  let inFlight = null;

  function showLoading(url){
    lastUrl = url;
    loader.classList.add('show');
    titleEl.textContent = 'Загружаем страницу…';
    textEl.textContent = 'Если соединение нестабильное, это может занять чуть дольше.';
    actionsEl.style.display = 'none';
    hintEl.style.display = 'none';
  }
  function showError(err){
    titleEl.textContent = 'Не удалось загрузить страницу';
    textEl.textContent = 'Похоже, сервер не ответил вовремя или соединение пропало. Можно попробовать ещё раз.';
    actionsEl.style.display = '';
    hintEl.style.display = '';
    hintEl.textContent = (err && err.name === 'AbortError')
      ? 'Превышено время ожидания ответа (таймаут на клиенте).'
      : 'Ошибка сети/подключения.';
  }
  function hide(){ loader.classList.remove('show'); }

  function isInternalLink(a){
    if(!a || !a.href) return false;
    const raw = a.getAttribute('href') || '';
    if(raw.startsWith('#')) return false;
    if(raw.toLowerCase().startsWith('javascript:')) return false;
    if(a.dataset && (a.dataset.noSpa === '1' || a.dataset.noSpa === 'true')) return false;
    if(a.closest && a.closest('[data-no-spa]')) return false;
    if(a.target && a.target !== '_self') return false;
    if(a.hasAttribute('download')) return false;
    const url = new URL(a.href, window.location.href);
    if(url.origin !== window.location.origin) return false;
    // ограничиваемся нашим BASE_PATH
    if(BASE_PATH && !url.pathname.startsWith(BASE_PATH + '/')
       && url.pathname !== BASE_PATH) return false;
    // исключим logout (лучше как обычная навигация)
    const rel = BASE_PATH ? url.pathname.slice(BASE_PATH.length) : url.pathname;
    if(rel === '/logout') return false;
    return true;
  }

  async function fetchAndSwap(url){
    if(inFlight) { try{ inFlight.abort(); }catch(e){} }
    const ac = new AbortController();
    inFlight = ac;

    // Мягкий таймер: через N секунд показываем, что соединение медленное,
    // но НЕ обрываем запрос (иначе ошибка появляется раньше реального таймаута браузера).
    const softAfterMs = 10000;
    const hardAfterMs = 45000;

    const softTimer = setTimeout(()=>{
      // если всё ещё ждём — просто показываем действия, не считая это ошибкой
      titleEl.textContent = "Всё ещё загружаем…";
      textEl.textContent = "Соединение сейчас медленное. Можно подождать, повторить попытку или открыть обычным способом.";
      actionsEl.style.display = "";
      hintEl.style.display = "";
      hintEl.textContent = "Страница пока не получена от сервера — ждём ответ…";
    }, softAfterMs);

    const hardTimer = setTimeout(()=>{
      try{ ac.abort(); }catch(e){}
    }, hardAfterMs);

    showLoading(url);

    try{
      const res = await fetch(url, {
        method:'GET',
        credentials:'same-origin',
        headers:{ 'X-Frozen-Navigation':'1' },
        signal: ac.signal
      });
      if(!res.ok) throw new Error('HTTP '+res.status);
      const html = await res.text();
      const doc = new DOMParser().parseFromString(html, 'text/html');

      // меняем <title>
      if(doc.title) document.title = doc.title;

      // меняем содержимое <main>
      const newMainWrap = doc.querySelector('main > .wrap');
      const curMainWrap = document.querySelector('main > .wrap');
      if(!newMainWrap || !curMainWrap) throw new Error('layout mismatch');

      curMainWrap.innerHTML = newMainWrap.innerHTML;

      (function runInlineScripts(root){
        const scripts = root.querySelectorAll('script');
        scripts.forEach(old => {
          const s = document.createElement('script');
          for (const a of old.attributes) s.setAttribute(a.name, a.value);
          s.text = old.textContent || '';
          old.parentNode && old.parentNode.replaceChild(s, old);
        });
      })(curMainWrap);

      // обновляем адрес
      history.pushState(null, '', url);

      // прокрутка вверх
      window.scrollTo({top:0, behavior:'auto'});

      // восстановить табы/любой init
      try{ window.frozenTabs && window.frozenTabs(); }catch(e){}
      try{ window.frozenInit && window.frozenInit(curMainWrap); }catch(e){}
      try{ window.frozenSidebar && window.frozenSidebar.updateActive && window.frozenSidebar.updateActive(); }catch(e){}
      hide();
    }catch(err){
      console.warn('[FrozenNav]', err);
      showError(err);
    }finally{
      clearTimeout(softTimer);
      clearTimeout(hardTimer);
      if(inFlight === ac) inFlight = null;
    }
  }

  function onClick(e){
    const a = e.target.closest ? e.target.closest('a') : null;
    if(!isInternalLink(a)) return;
    // модификаторы/новая вкладка
    if(e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    fetchAndSwap(a.href);
  }

  // back/forward: делаем обычный перезагруз, чтобы не усложнять логику форм
  window.addEventListener('popstate', ()=>{ window.location.reload(); });

  document.addEventListener('click', onClick);

  btnRetry.addEventListener('click', ()=>{ if(lastUrl) fetchAndSwap(lastUrl); });
  btnHard.addEventListener('click', ()=>{ if(lastUrl) window.location.href = lastUrl; });

  // Escape закрывает оверлей (если ошибка)
  document.addEventListener('keydown', (e)=>{ if(e.key === 'Escape') hide(); });

  return { fetchAndSwap };
})();

/* PWA: сервис-воркер для кэша статики и оффлайн-страницы */
(function(){
  if(!('serviceWorker' in navigator)) return;
  const swUrl = "<?= BASE_PATH ?>/sw.js";
  window.addEventListener('load', ()=>{ navigator.serviceWorker.register(swUrl).catch(()=>{}); });
})();
</script>

</body>
</html>

<?php use App\Core\Helpers; ?>

<?php
  $selectedSectionId = (int)($selectedSection['id'] ?? 0);
  $selectedEntryId = (int)($_GET['entry'] ?? 0);
  if ($selectedEntryId <= 0 && !empty($selectedEntry['id'])) {
    $selectedEntryId = (int)$selectedEntry['id'];
  }
?>

<div class="card">
  <h1>База знаний</h1>
  <p class="small">Тематические разделы и записи. Новые/изменённые записи попадают на модерацию.</p>

  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
    <?php if ($selectedSectionId > 0): ?>
      <a class="chip" href="<?= BASE_PATH ?>/kb">← Разделы</a>
    <?php endif; ?>
    <?php if ($rbac->can('kb.entry.create')): ?>
      <a class="chip" href="<?= BASE_PATH ?>/kb/new">+ Новая запись</a>
    <?php endif; ?>
    <?php if ($rbac->can('kb.entry.approve')): ?>
      <a class="chip" href="<?= BASE_PATH ?>/kb/review">Модерация</a>
    <?php endif; ?>
    <?php if ($rbac->can('kb.section.manage')): ?>
      <a class="chip" href="<?= BASE_PATH ?>/kb/sections">Разделы (управление)</a>
    <?php endif; ?>
  </div>

</div>

<div class="card" style="margin-top:16px">
  <h2 style="margin-bottom:10px">Поиск</h2>
  <div style="position:relative">
    <input id="kbSearch" type="text" placeholder="Искать по названию и содержимому…" autocomplete="off">
    <div class="small" style="margin-top:8px">Начни вводить (от 2 символов) — появятся подсказки.</div>
  </div>
</div>

<div id="kbSearchDropdown" class="kb-search-dd"></div>

<script>
(function(){
  var inp = document.getElementById('kbSearch');
  var dd  = document.getElementById('kbSearchDropdown');
  if(!inp || !dd) return;

  var t = null;
  var last = '';
  function hide(){ dd.style.display='none'; dd.innerHTML=''; }
  function place(){
    var r = inp.getBoundingClientRect();
    dd.style.left = Math.max(10, r.left) + 'px';
    dd.style.top = (r.bottom + 6) + 'px';
    dd.style.width = Math.min(900, Math.max(280, r.width)) + 'px';
  }
  window.addEventListener('resize', function(){ if(dd.style.display!=='none') place(); });

  function esc(s){ return (s||'').replace(/[&<>"']/g, function(c){ return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]); }); }

  function render(items){
    if(!items || !items.length){ hide(); return; }
    place();
    var html = '<div style="max-height:360px;overflow:auto">';
    for(var i=0;i<items.length;i++){
      var it = items[i];
      var url = '<?= BASE_PATH ?>/kb?section=' + encodeURIComponent(it.section_id) + '&entry=' + encodeURIComponent(it.id);
      html += '<a href="'+url+'" style="display:block;padding:12px 14px;border-bottom:1px solid var(--line);text-decoration:none;color:var(--text)">';
      html += '<div style="font-weight:800;overflow-wrap:anywhere">'+esc(it.title)+'</div>';
      html += '<div class="small" style="margin-top:6px;color:var(--muted)">'+esc(it.section_title)+' · '+esc(it.status)+'</div>';
      if(it.snippet){ html += '<div class="small" style="margin-top:8px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+esc(it.snippet)+'</div>'; }
      html += '</a>';
    }
    html += '</div>';
    dd.innerHTML = html;
    dd.style.display = 'block';
  }

  async function doSearch(q){
    try{
      var res = await fetch('<?= BASE_PATH ?>/kb/search?q=' + encodeURIComponent(q), {credentials:'same-origin'});
      var j = await res.json();
      if(!j || !j.ok) { hide(); return; }
      render(j.items || []);
    }catch(e){ hide(); }
  }

  inp.addEventListener('input', function(){
    var q = (inp.value||'').trim();
    if(q.length < 2){ hide(); return; }
    if(q === last) return;
    last = q;
    if(t) clearTimeout(t);
    t = setTimeout(function(){ doSearch(q); }, 180);
  });

  inp.addEventListener('focus', function(){
    var q = (inp.value||'').trim();
    if(q.length >= 2) doSearch(q);
  });

  document.addEventListener('click', function(ev){
    if(ev.target === inp) return;
    if(dd.contains(ev.target)) return;
    hide();
  });
})();
</script>

<?php if ($selectedSectionId <= 0): ?>


  <div class="card" style="margin-top:16px">
    <h2>Разделы</h2>
    <?php if (!$sections): ?>
      <div class="small">Пока нет ни одного раздела. <?php if ($rbac->can('kb.section.manage')): ?>Создай его в разделе «Разделы (управление)».<?php endif; ?></div>
    <?php else: ?>
      <div style="display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));">
        <?php foreach ($sections as $s): ?>
          <a class="chip" href="<?= BASE_PATH ?>/kb?section=<?= (int)$s['id'] ?>" style="justify-content:space-between">
            <span><?= Helpers::e($s['title']) ?></span>
            <span class="small">#<?= (int)$s['id'] ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

<?php else: ?>

  <style>
    .kb-split{display:grid;grid-template-columns:380px 1fr;gap:14px;align-items:start;margin-top:16px}
    @media (max-width:980px){.kb-split{grid-template-columns:1fr;}}
    .kb-list{display:flex;flex-direction:column;gap:10px}
    .kb-item{
      display:flex;gap:10px;align-items:flex-start;justify-content:space-between;
      padding:12px 14px;border-radius:16px;
      border:1px solid var(--line);
      background:var(--surface);
      color:var(--text);
    }
    .kb-item:hover{border-color:rgba(255,255,255,.26);text-decoration:none}
    .kb-item.active{background:rgba(96,165,250,.16);border-color:rgba(96,165,250,.40)}
    .kb-item-title{font-weight:800;line-height:1}
    .kb-item-meta{margin-top:6px}
    .kb-preview-body{white-space:pre-wrap;line-height:1}
  </style>

  <div class="kb-split">
    <div class="card" style="margin:0">
      <h2><?= Helpers::e($selectedSection['title'] ?? 'Раздел') ?></h2>

      <?php if (!$entries): ?>
        <div class="small">В этом разделе пока нет видимых записей.</div>
      <?php else: ?>
        <div class="kb-list">
          <?php foreach ($entries as $e): ?>
            <?php $isActive = (int)$e['id'] === (int)$selectedEntryId; ?>
            <div class="kb-item <?= $isActive ? 'active' : '' ?>">
              <a href="<?= BASE_PATH ?>/kb?section=<?= $selectedSectionId ?>&entry=<?= (int)$e['id'] ?>" style="flex:1;min-width:0;display:block;color:inherit;text-decoration:none">
                <div class="kb-item-title" style="overflow-wrap:anywhere">
                  <?= Helpers::e($e['title']) ?>
                </div>
                <div class="kb-item-meta small">
                  <?= Helpers::e($e['author_nick'] ?? '-') ?> · <?= Helpers::e($e['created_at'] ?? '') ?>
                </div>
                <div style="margin-top:8px">
                  <?php if ($e['status'] === 'approved'): ?>
                    <span class="chip" style="border-color:rgba(22,163,74,.35);background:rgba(22,163,74,.10);color:var(--ok)">Одобрено</span>
                  <?php elseif ($e['status'] === 'pending'): ?>
                    <span class="chip" style="border-color:rgba(96,165,250,.45);background:rgba(96,165,250,.12)">На проверке</span>
                  <?php else: ?>
                    <span class="chip" style="border-color:rgba(251,113,133,.40);background:rgba(251,113,133,.10)">Отклонено</span>
                  <?php endif; ?>
                </div>
              </a>

              <?php if ($rbac->can('kb.section.manage')): ?>
                <?php $pinned = (int)($e['is_pinned'] ?? 0) === 1; ?>
                <div style="display:flex;flex-direction:column;gap:6px">
                  <form method="post" action="<?= BASE_PATH ?>/kb/entries/action" style="margin:0">
                    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                    <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                    <input type="hidden" name="section_id" value="<?= (int)$selectedSectionId ?>">
                    <button type="submit" name="op" value="<?= $pinned ? 'unpin' : 'pin' ?>" title="<?= $pinned ? 'Открепить' : 'Закрепить' ?>" style="padding:8px 10px;border-radius:12px"><?= $pinned ? '📌' : '📍' ?></button>
                  </form>
                  <form method="post" action="<?= BASE_PATH ?>/kb/entries/action" style="margin:0">
                    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                    <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                    <input type="hidden" name="section_id" value="<?= (int)$selectedSectionId ?>">
                    <button type="submit" name="op" value="up" title="Вверх" style="padding:8px 10px;border-radius:12px">↑</button>
                  </form>
                  <form method="post" action="<?= BASE_PATH ?>/kb/entries/action" style="margin:0">
                    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                    <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                    <input type="hidden" name="section_id" value="<?= (int)$selectedSectionId ?>">
                    <button type="submit" name="op" value="down" title="Вниз" style="padding:8px 10px;border-radius:12px">↓</button>
                  </form>
                </div>
              <?php endif; ?>

              <?php if ($rbac->can('kb.entry.delete')): ?>
                <form method="post" action="<?= BASE_PATH ?>/kb/delete" style="margin:0" onsubmit="return confirm('Удалить запись?');">
                  <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                  <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                  <button class="btn-danger" type="submit" title="Удалить">✖</button>
                </form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card" style="margin:0">
      <?php if (!$selectedEntry): ?>
        <h2>Предпросмотр</h2>
        <div class="small">Выбери запись слева, чтобы увидеть её содержимое.</div>
      <?php else: ?>
        <?php
          $me = $auth->user();
          $canEditAny = $rbac->can('kb.entry.edit');
          $canEditOwn = $rbac->can('kb.entry.create') && (int)($selectedEntry['created_by'] ?? 0) === (int)($me['id'] ?? 0) && (string)($selectedEntry['status'] ?? '') === 'pending';
          $canDelete = $rbac->can('kb.entry.delete');
        ?>

        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start">
          <div>
            <h2 style="margin-bottom:8px"><?= Helpers::e($selectedEntry['title']) ?></h2>
            <div class="small">Автор: <?= Helpers::e($selectedEntry['author_nick'] ?? '-') ?></div>
            <div class="small" style="margin-top:6px">
              Статус: <b><?= Helpers::e((string)($selectedEntry['status'] ?? '')) ?></b>
              <?php if (!empty($selectedEntry['approved_at'])): ?> · Проверено: <?= Helpers::e((string)$selectedEntry['approved_at']) ?><?php endif; ?>
            </div>
          </div>

          <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-start">
            <a class="chip" href="<?= BASE_PATH ?>/kb/entry?id=<?= (int)$selectedEntry['id'] ?>">Открыть</a>
            <?php if ($canEditAny || $canEditOwn): ?>
              <a class="chip" href="<?= BASE_PATH ?>/kb/edit?id=<?= (int)$selectedEntry['id'] ?>">Редактировать</a>
            <?php endif; ?>
            <?php if ($canDelete): ?>
              <form method="post" action="<?= BASE_PATH ?>/kb/delete" style="margin:0" onsubmit="return confirm('Удалить запись? Это действие нельзя отменить.');">
                <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
                <input type="hidden" name="id" value="<?= (int)$selectedEntry['id'] ?>">
                <button class="btn-danger" type="submit">Удалить</button>
              </form>
            <?php endif; ?>
          </div>
        </div>

        <hr>

        <?php if (trim((string)$selectedContent) === ''): ?>
          <div class="small">Текст не найден (возможно, файл был удалён).</div>
        <?php else: ?>
          <style>.kb-render{line-height:1.5}.kb-render img{max-width:100%;height:auto;border-radius:10px}.kb-render pre{overflow:auto}.kb-render code{background:rgba(255,255,255,.06);padding:1px 4px;border-radius:6px}.kb-render pre code{background:transparent;padding:0}.kb-render p{margin:.5em 0}.kb-render ul,.kb-render ol{padding-left:1.2em}.kb-render blockquote{margin:.7em 0;padding:.4em .8em;border-left:3px solid rgba(255,255,255,.2);opacity:.95}</style><div class="kb-render"><?= (string)$selectedContentHtml ?></div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

<?php endif; ?>

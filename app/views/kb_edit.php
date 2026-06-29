<?php use App\Core\Helpers; ?>

<div class="card">
  <h1><?= $entry ? 'Редактирование записи' : 'Новая запись' ?></h1>
  <p class="small">После сохранения запись будет в статусе <b>pending</b> и появится в модерации.</p>

  <form method="post" action="<?= BASE_PATH ?>/kb/save" id="kbForm">
    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
    <?php if ($entry): ?>
      <input type="hidden" name="id" value="<?= (int)$entry['id'] ?>">
    <?php endif; ?>

    <label class="small">Раздел</label>
    <select name="section_id">
      <?php foreach ($sections as $s): ?>
        <?php $sel = (int)($entry['section_id'] ?? 0) === (int)$s['id']; ?>
        <option value="<?= (int)$s['id'] ?>" <?= $sel ? 'selected' : '' ?>><?= Helpers::e($s['title']) ?></option>
      <?php endforeach; ?>
    </select>

    <div style="height:10px"></div>
    <label class="small">Заголовок</label>
    <input name="title" maxlength="200" value="<?= Helpers::e($entry['title'] ?? '') ?>" placeholder="Коротко и по делу">

    <div style="height:10px"></div>
    <label class="small">Текст (Markdown + изображения)</label>

    <div id="kbToolbar" style="display:flex;gap:8px;flex-wrap:wrap;margin:8px 0 10px">
      <button type="button" class="chip" data-wrap="**|**" title="Жирный"><b>B</b></button>
      <button type="button" class="chip" data-wrap="*|*" title="Курсив"><i>I</i></button>
      <button type="button" class="chip" data-wrap="++|++" title="Подчёркнутый"><u>U</u></button>
      <button type="button" class="chip" data-prefix="## " title="Заголовок">H2</button>
      <button type="button" class="chip" data-prefix="- " title="Список">• Список</button>
      <button type="button" class="chip" id="kbBtnLink" title="Ссылка">🔗 Ссылка</button>
      <button type="button" class="chip" id="kbBtnImgUrl" title="Картинка по URL">🖼 URL</button>
      <label class="chip" style="cursor:pointer" title="Загрузить изображение">
        ⬆ Загрузить изображение
        <input type="file" id="kbImageInput" accept="image/png,image/jpeg,image/webp,image/gif" style="display:none">
      </label>
      <button type="button" class="chip" id="kbBtnPreview">Предпросмотр</button>
    </div>

    <textarea id="kbEditor" name="content" placeholder="Пиши сразу сюда. Никакие режимы включать не нужно. Поддерживается Markdown и вставка изображений (Ctrl+V)." style="min-height:340px;font-family:ui-monospace, SFMono-Regular, Menlo, monospace;"><?= Helpers::e($content ?? '') ?></textarea>
    <input type="hidden" name="content_md" id="kbEditorMirror" value="">
    <div id="kbStatus" class="small" style="margin-top:8px;color:var(--muted)">Можно вставить скриншот через Ctrl+V прямо в поле.</div>
    <div id="kbPreview" class="card" style="display:none;margin-top:12px;padding:14px"></div>

    <div style="margin-top:14px;display:flex;gap:10px;flex-wrap:wrap">
      <button class="btn-accent" type="submit">Сохранить</button>
      <a class="chip" href="<?= BASE_PATH ?>/kb<?= $entry ? ('/entry?id='.(int)$entry['id']) : '' ?>">Отмена</a>
    </div>
  </form>
</div>

<?php if (!$sections): ?>
  <div class="card" style="margin-top:16px"><div class="small">Разделов нет. Попроси администратора создать разделы базы знаний.</div></div>
<?php endif; ?>

<script>
(function(){
  var form = document.getElementById('kbForm');
  var ta = document.getElementById('kbEditor');
  var statusEl = document.getElementById('kbStatus');
  var mirror = document.getElementById('kbEditorMirror');
  var prev = document.getElementById('kbPreview');
  var btnPrev = document.getElementById('kbBtnPreview');
  var fileInput = document.getElementById('kbImageInput');
  if(!form || !ta) return;

  function syncMirror(){ if (mirror) mirror.value = ta.value || ''; }
  function setStatus(msg, err){ statusEl.textContent = msg || ''; statusEl.style.color = err ? '#ff9aa8' : 'var(--muted)'; }
  function insertAtCursor(text){
    ta.focus();
    var start = ta.selectionStart || 0, end = ta.selectionEnd || 0;
    var v = ta.value;
    ta.value = v.slice(0,start) + text + v.slice(end);
    var pos = start + text.length;
    ta.setSelectionRange(pos,pos);
    ta.dispatchEvent(new Event('input', {bubbles:true}));
  }
  function wrapSelection(left,right,placeholder){
    ta.focus();
    var start = ta.selectionStart || 0, end = ta.selectionEnd || 0;
    var v = ta.value, sel = v.slice(start,end) || (placeholder||'текст');
    var out = left + sel + right;
    ta.value = v.slice(0,start) + out + v.slice(end);
    ta.setSelectionRange(start + left.length, start + left.length + sel.length);
    ta.dispatchEvent(new Event('input', {bubbles:true}));
  }
  function prefixLine(prefix){
    ta.focus();
    var s = ta.selectionStart || 0, e = ta.selectionEnd || 0, v = ta.value;
    var ls = v.lastIndexOf('\n', s-1) + 1;
    var le = v.indexOf('\n', e); if (le < 0) le = v.length;
    var chunk = v.slice(ls, le).split('\n').map(function(line){ return prefix + line; }).join('\n');
    ta.value = v.slice(0,ls) + chunk + v.slice(le);
    ta.setSelectionRange(ls, ls + chunk.length);
    ta.dispatchEvent(new Event('input', {bubbles:true}));
  }

  document.getElementById('kbToolbar').addEventListener('click', function(ev){
    var b = ev.target.closest('button'); if(!b) return;
    var w = b.getAttribute('data-wrap');
    var p = b.getAttribute('data-prefix');
    if (w){ ev.preventDefault(); var parts = w.split('|'); wrapSelection(parts[0]||'', parts[1]||''); return; }
    if (p){ ev.preventDefault(); prefixLine(p); return; }
  });

  document.getElementById('kbBtnLink').addEventListener('click', function(){
    var url = prompt('URL ссылки:', 'https://');
    if(!url) return;
    wrapSelection('[', '](' + url + ')', 'ссылка');
  });
  document.getElementById('kbBtnImgUrl').addEventListener('click', function(){
    var url = prompt('URL изображения:', 'https://');
    if(!url) return;
    insertAtCursor('\n![](' + url + ')\n');
  });

  function esc(s){ return (s||'').replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
  function mdToHtml(md){
    md = (md||'').replace(/\r\n?/g,'\n');
    var code = [];
    md = md.replace(/```([\s\S]*?)```/g, function(_,c){ var i=code.length; code.push('<pre><code>'+esc(c.trim())+'</code></pre>'); return '\n@@CODE'+i+'@@\n'; });
    function inline(s){
      s = esc(s);
      s = s.replace(/`([^`]+)`/g,'<code>$1</code>');
      s = s.replace(/!\[([^\]]*)\]\(([^)\s]+)\)/g,'<img src="$2" alt="$1">');
      s = s.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g,'<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
      s = s.replace(/\*\*([^*]+)\*\*/g,'<strong>$1</strong>');
      s = s.replace(/\+\+([^+]+)\+\+/g,'<u>$1</u>');
      s = s.replace(/(^|[^*])\*([^*]+)\*(?!\*)/g,'$1<em>$2</em>');
      return s;
    }
    var out=[], lines=md.split('\n'), inUl=false, inOl=false, inP=false;
    function flushP(){ if(inP){ out.push('</p>'); inP=false; } }
    function closeL(){ if(inUl){out.push('</ul>');inUl=false;} if(inOl){out.push('</ol>');inOl=false;} }
    lines.forEach(function(line){
      var t=line.trim();
      if(!t){ flushP(); closeL(); return; }
      if(/^@@CODE\d+@@$/.test(t)){ flushP(); closeL(); out.push(t); return; }
      var m;
      if((m=/^(#{1,6})\s+(.*)$/.exec(line))){ flushP(); closeL(); var n=m[1].length; out.push('<h'+n+'>'+inline(m[2])+'</h'+n+'>'); return; }
      if((m=/^\s*[-*]\s+(.*)$/.exec(line))){ flushP(); if(inOl){out.push('</ol>');inOl=false;} if(!inUl){out.push('<ul>');inUl=true;} out.push('<li>'+inline(m[1])+'</li>'); return; }
      if((m=/^\s*\d+[\.)]\s+(.*)$/.exec(line))){ flushP(); if(inUl){out.push('</ul>');inUl=false;} if(!inOl){out.push('<ol>');inOl=true;} out.push('<li>'+inline(m[1])+'</li>'); return; }
      if((m=/^>\s?(.*)$/.exec(line))){ flushP(); closeL(); out.push('<blockquote>'+inline(m[1])+'</blockquote>'); return; }
      if(!inP){ out.push('<p>'); inP=true; } else out.push('<br>');
      out.push(inline(line));
    });
    flushP(); closeL();
    var html = out.join('\n');
    code.forEach(function(v,i){ html = html.replace('@@CODE'+i+'@@', v); });
    return html;
  }

  var previewOpen = false;
  btnPrev.addEventListener('click', function(){
    previewOpen = !previewOpen;
    prev.style.display = previewOpen ? 'block' : 'none';
    btnPrev.textContent = previewOpen ? 'Скрыть предпросмотр' : 'Предпросмотр';
    if (previewOpen) prev.innerHTML = mdToHtml(ta.value);
  });
  ta.addEventListener('input', function(){ syncMirror(); if (previewOpen) prev.innerHTML = mdToHtml(ta.value); });

  async function uploadFile(file){
    var fd = new FormData();
    fd.append('_csrf', '<?= $csrf->token() ?>');
    fd.append('image', file, file.name || 'paste.png');
    setStatus('Загружаю изображение...');
    try {
      var res = await fetch('<?= BASE_PATH ?>/kb/upload-image', {method:'POST', body:fd, credentials:'same-origin'});
      var j = await res.json();
      if(!j || !j.ok || !j.url) throw new Error((j && j.error) || 'Ошибка загрузки');
      insertAtCursor('\n![](' + j.url + ')\n');
      setStatus('Изображение вставлено.');
    } catch(e) {
      setStatus(e.message || 'Ошибка загрузки', true);
    }
  }

  fileInput.addEventListener('change', function(){ if(this.files && this.files[0]) uploadFile(this.files[0]); this.value=''; });

  ta.addEventListener('paste', function(ev){
    var items = (ev.clipboardData && ev.clipboardData.items) ? ev.clipboardData.items : [];
    for (var i=0;i<items.length;i++){
      var it = items[i];
      if (it.kind === 'file' && /^image\//.test(it.type)) {
        var f = it.getAsFile();
        if (f) { ev.preventDefault(); uploadFile(f); return; }
      }
    }
  });

  syncMirror();
  form.addEventListener('submit', function(){
    ta.value = (ta.value || '').replace(/\u00A0/g, ' ');
    syncMirror();
  });
})();
</script>

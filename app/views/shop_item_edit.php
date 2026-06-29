<?php use App\Core\Helpers; ?>
<div class="card">
  <h1><?= $item ? 'Редактировать товар' : 'Новый товар' ?></h1>
  <form method="post" action="<?= BASE_PATH ?>/shop/edit<?= $item ? '?id='.(int)$item['id'] : '' ?>">
    <input type="hidden" name="_csrf" value="<?= $csrf->token() ?>">
    <div class="row">
      <div class="col">
        <label class="small">Название</label>
        <input name="title" required value="<?= $item ? Helpers::e($item['title']) : '' ?>">
      </div>
      <div class="col">
        <label class="small">Цена (баллы)</label>
        <input name="price" type="number" required min="0" value="<?= $item ? (int)$item['price'] : 0 ?>">
      </div>
    </div>
    <div style="margin-top:10px">
      <label class="small">Картинка (URL)</label>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
        <div style="flex:1;min-width:260px">
          <input id="shopImageUrl" name="image_url" value="<?= Helpers::e($item['image_url'] ?? '') ?>" placeholder="https://...">
        </div>
        <button id="openIconPicker" type="button" class="btn ghost">Выбрать из иконок</button>
      </div>
      <div id="shopImagePreview" class="small" style="margin-top:10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap"></div>
      <div class="small" style="margin-top:8px">
        Можно указать URL (imgur/yapx/диск) либо выбрать локальную иконку из каталога <code>FROZEN_x256_icons</code>.
        | Фото не обязательно.
      </div>
      <hr>
      <label class="small">Описание</label>
      <textarea name="description"><?= $item ? Helpers::e($item['description'] ?? '') : '' ?></textarea>
    </div>

    <!-- Icon picker modal -->
    <div id="iconPicker" class="modal" aria-hidden="true" style="display:none">
      <div class="modal__backdrop" data-close></div>
      <div class="modal__panel" style="max-width:980px">
        <div class="modal__head">
          <div>
            <div style="font-weight:900">Выбор картинки из локального хранилища</div>
            <div class="small" style="color:var(--muted)">Иконки из <code>app/storage/FROZEN_x256_icons</code>. Клик по картинке подставит ссылку.</div>
          </div>
          <button type="button" class="btn ghost small" data-close>Закрыть</button>
        </div>
        <div class="modal__tools">
          <input id="iconSearch" type="text" class="actions-search" placeholder="поиск по названию файла...">
          <button type="button" class="btn ghost small" id="iconReload">Обновить</button>
        </div>
        <div id="iconGrid" style="max-height:520px;overflow:auto;padding:12px;display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(120px,1fr))"></div>
      </div>
    </div>

    <script>
    (function(){
      const inp = document.getElementById('shopImageUrl');
      const prev = document.getElementById('shopImagePreview');
      function renderPreview(){
        if(!inp || !prev) return;
        const url = (inp.value||'').trim();
        if(!url){ prev.innerHTML = '<span style="color:var(--muted)">Предпросмотр: нет картинки</span>'; return; }
        prev.innerHTML = '<span style="color:var(--muted)">Предпросмотр:</span>' +
          '<img src="'+url.replace(/"/g,'&quot;')+'" alt="" style="width:64px;height:64px;border-radius:14px;border:1px solid var(--line);background:rgba(255,255,255,.03)" onerror="this.style.display=\'none\'">' +
          '<code class="small" style="overflow-wrap:anywhere">'+url.replace(/&/g,'&amp;').replace(/</g,'&lt;')+'</code>';
      }
      if(inp){ inp.addEventListener('input', renderPreview); renderPreview(); }

      const modal = document.getElementById('iconPicker');
      const open = document.getElementById('openIconPicker');
      const grid = document.getElementById('iconGrid');
      const search = document.getElementById('iconSearch');
      const reload = document.getElementById('iconReload');
      let t = null;

      function openModal(){ if(!modal) return; modal.style.display='block'; modal.setAttribute('aria-hidden','false'); doLoad(); setTimeout(()=>search && search.focus(), 50); }
      function closeModal(){ if(!modal) return; modal.style.display='none'; modal.setAttribute('aria-hidden','true'); }

      if(open) open.addEventListener('click', openModal);
      if(modal){
        modal.querySelectorAll('[data-close]').forEach(el=>el.addEventListener('click', closeModal));
        document.addEventListener('keydown', (ev)=>{ if(ev.key==='Escape' && modal.style.display!=='none') closeModal(); });
      }

      function esc(s){ return (s||'').replace(/[&<>"']/g, c=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c])); }

      async function doLoad(){
        if(!grid) return;
        const q = (search && search.value ? search.value.trim() : '');
        grid.innerHTML = '<div class="small" style="color:var(--muted)">Загрузка…</div>';
        try{
          const res = await fetch('<?= BASE_PATH ?>/shop/icons?q=' + encodeURIComponent(q), {credentials:'same-origin'});
          const j = await res.json();
          if(!j || !j.ok){ grid.innerHTML = '<div class="small" style="color:var(--muted)">Не удалось загрузить список иконок.</div>'; return; }
          const items = j.items || [];
          if(!items.length){ grid.innerHTML = '<div class="small" style="color:var(--muted)">Ничего не найдено.</div>'; return; }
          let html = '';
          for(const it of items){
            html += '<button type="button" class="icon-pick" data-url="'+esc(it.url)+'" style="display:flex;flex-direction:column;gap:8px;align-items:center;justify-content:center;padding:12px;border-radius:16px;min-height:120px">' +
                    '<img src="'+esc(it.url)+'" alt="" style="width:72px;height:72px;image-rendering:pixelated">' +
                    '<div class="small" style="max-width:160px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+esc(it.file)+'</div>' +
                    '</button>';
          }
          grid.innerHTML = html;
          grid.querySelectorAll('[data-url]').forEach(btn=>{
            btn.addEventListener('click', ()=>{
              const url = btn.getAttribute('data-url')||'';
              if(inp) inp.value = url;
              renderPreview();
              closeModal();
            });
          });
        }catch(e){
          grid.innerHTML = '<div class="small" style="color:var(--muted)">Ошибка загрузки списка иконок.</div>';
        }
      }

      if(search){
        search.addEventListener('input', ()=>{
          if(t) clearTimeout(t);
          t = setTimeout(doLoad, 180);
        });
      }
      if(reload) reload.addEventListener('click', doLoad);
    })();
    </script>
    <div class="row" style="margin-top:10px">
      <div class="col">
        <label class="small">Активен</label>
        <select name="is_active">
          <option value="1" <?= !$item || (int)$item['is_active']===1 ? 'selected' : '' ?>>Да</option>
          <option value="0" <?= $item && (int)$item['is_active']===0 ? 'selected' : '' ?>>Нет</option>
        </select>
      </div>
      <div class="col" style="display:flex;align-items:end;gap:10px">
        <button class="btn-accent">Сохранить</button>
        <a class="chip" href="<?= BASE_PATH ?>/shop">Назад</a>
      </div>
    </div>
  </form>
</div>

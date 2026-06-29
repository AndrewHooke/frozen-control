<?php use App\Core\Helpers; ?>

<div class="card">
  <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap">
    <div>
      <h1 style="margin:0 0 6px 0">Что нового — редактор</h1>
      <p class="muted" style="margin:0">Доступно только пользователю <b>root</b>. Сохраняется в <code>app/config/whatsnew.php</code>.</p>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <a class="btn" href="<?= BASE_PATH ?>/staff">Назад</a>
      <a class="btn" href="#" data-whatsnew-open>Предпросмотр</a>
    </div>
  </div>
</div>

<form method="post" action="<?= BASE_PATH ?>/whatsnew/edit" style="margin-top:16px">
  <?= $csrf->field() ?>
  <input type="hidden" name="data_json" id="wnDataJson" value="">

  <div class="card" style="margin-top:0">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
      <h2 style="margin:0">Записи</h2>
      <button type="button" class="btn" id="wnAddSection">+ Добавить запись</button>
    </div>

    <div id="wnEditor" style="margin-top:14px"></div>

    <div class="actions" style="margin-top:16px">
      <button class="primary" type="submit">Сохранить</button>
    </div>
  </div>
</form>

<script>
(function(){
  const initial = <?php echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?>;
  const root = document.getElementById('wnEditor');
  const btnAddSection = document.getElementById('wnAddSection');
  const hidden = document.getElementById('wnDataJson');
  if(!root || !btnAddSection || !hidden) return;

  const ICONS = [
    ['shield','Щит'],
    ['users','Пользователи'],
    ['clock','Часы'],
    ['edit','Редактирование'],
    ['info','Инфо'],
  ];

  function el(tag, attrs, children){
    const n = document.createElement(tag);
    if(attrs){
      for(const k in attrs){
        if(k==='class') n.className = attrs[k];
        else if(k==='html') n.innerHTML = attrs[k];
        else n.setAttribute(k, attrs[k]);
      }
    }
    (children||[]).forEach(c=> n.appendChild(c));
    return n;
  }

  function sectionCard(sec){
    const card = el('div', {class:'card', style:'margin-top:12px;background:var(--surface2)'});

    const head = el('div', {style:'display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between'});
    const left = el('div', {style:'display:flex;gap:10px;flex-wrap:wrap;align-items:end;flex:1;min-width:260px'});

    const tWrap = el('div', {style:'flex:1;min-width:220px'});
    tWrap.appendChild(el('div',{class:'small muted',html:'Заголовок'}));
    const title = el('input',{type:'text',value:sec.title||'',placeholder:'Напр.: Репутация пользователя'});
    tWrap.appendChild(title);

    const dWrap = el('div', {style:'min-width:200px'});
    dWrap.appendChild(el('div',{class:'small muted',html:'Дата'}));
    const date = el('input',{type:'text',value:sec.date||'',placeholder:'Напр.: 9 Декабря 2025'});
    dWrap.appendChild(date);

    left.appendChild(tWrap);
    left.appendChild(dWrap);

    const right = el('div',{style:'display:flex;gap:10px;align-items:center'});
    const btnAddItem = el('button',{type:'button',class:'btn'},[document.createTextNode('+ Пункт')]);
    const btnDel = el('button',{type:'button',class:'btn danger'},[document.createTextNode('Удалить')]);
    right.appendChild(btnAddItem);
    right.appendChild(btnDel);

    head.appendChild(left);
    head.appendChild(right);

    const itemsWrap = el('div',{style:'margin-top:12px;display:flex;flex-direction:column;gap:10px'});

    function itemRow(it){
      const row = el('div',{style:'display:grid;grid-template-columns:170px 1fr 1fr 120px;gap:10px;align-items:start'});
      row.style.background = 'var(--surface)';
      row.style.border = '1px solid var(--line)';
      row.style.borderRadius = '14px';
      row.style.padding = '12px';

      const iWrap = el('div',{});
      iWrap.appendChild(el('div',{class:'small muted',html:'Иконка'}));
      const sel = el('select',{});
      ICONS.forEach(([v,l])=>{
        const o = el('option',{value:v});
        o.textContent = l;
        if((it.icon||'info')===v) o.selected = true;
        sel.appendChild(o);
      });
      iWrap.appendChild(sel);

      const tiWrap = el('div',{});
      tiWrap.appendChild(el('div',{class:'small muted',html:'Заголовок пункта'}));
      const itTitle = el('input',{type:'text',value:it.title||'',placeholder:'Напр.: Чёрный список стал Репутацией'});
      tiWrap.appendChild(itTitle);

      const txWrap = el('div',{});
      txWrap.appendChild(el('div',{class:'small muted',html:'Текст'}));
      const itText = el('textarea',{rows:'2',placeholder:'Короткое описание…'});
      itText.value = it.text||'';
      txWrap.appendChild(itText);

      const aWrap = el('div',{});
      aWrap.appendChild(el('div',{class:'small muted',html:'Действия'}));
      const del = el('button',{type:'button',class:'btn danger',style:'width:100%;justify-content:center'},[document.createTextNode('Удалить')]);
      aWrap.appendChild(del);

      del.addEventListener('click', ()=>{ row.remove(); });

      row.appendChild(iWrap);
      row.appendChild(tiWrap);
      row.appendChild(txWrap);
      row.appendChild(aWrap);

      // expose getters
      row.__get = ()=>({ icon: sel.value, title: itTitle.value, text: itText.value });
      return row;
    }

    (sec.items||[]).forEach(it=> itemsWrap.appendChild(itemRow(it)));

    btnAddItem.addEventListener('click', ()=>{
      itemsWrap.appendChild(itemRow({icon:'info',title:'',text:''}));
    });
    btnDel.addEventListener('click', ()=>{ card.remove(); });

    card.appendChild(head);
    card.appendChild(itemsWrap);

    card.__get = ()=>({
      title: title.value,
      date: date.value,
      items: Array.from(itemsWrap.children).map(n=> n.__get ? n.__get() : null).filter(Boolean)
    });

    return card;
  }

  function rebuild(){
    root.innerHTML = '';
    (Array.isArray(initial) ? initial : []).forEach(sec=> root.appendChild(sectionCard(sec)));
    if(root.children.length===0){
      root.appendChild(sectionCard({title:'',date:'',items:[]}));
    }
  }

  function serialize(){
    const out = Array.from(root.children).map(c=> c.__get ? c.__get() : null).filter(Boolean);
    hidden.value = JSON.stringify(out);
    return out;
  }

  btnAddSection.addEventListener('click', ()=>{
    root.appendChild(sectionCard({title:'',date:'',items:[]}));
  });

  // update hidden before submit
  document.addEventListener('submit', (e)=>{
    if(e.target && e.target.matches('form')) serialize();
  });

  rebuild();
  serialize();
})();
</script>

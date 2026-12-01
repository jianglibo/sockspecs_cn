(function () {
  'use strict';
  const config = JSON.parse(document.getElementById('food-config').textContent);
  let foods = config.catalogue.foods.slice(), byId = new Map(foods.map(f => [f.id, f]));
  const $ = id => document.getElementById(id), fmt = n => new Intl.NumberFormat('zh-CN', { maximumFractionDigits: 1 }).format(n);
  const blank = () => ({ version: 1, mode: 'protein', proteinMode: 'weight', weight: null, factor: .8, proteinTarget: null, calorieTarget: null, items: [], customFoods: [], bodyState:'', height:null, age:null, sex:'', activity:'' });
  let library = config.library, activeId = library.activeId, activePlan = library.plans.find(p=>p.id===activeId);
  let state = { ...blank(), ...(activePlan?.settings || library.profile || {}), items:activePlan?.settings.items || [], customFoods:activePlan?.settings.customFoods || [] }, category = '全部', expanded = false, busy = false, result;
  const draftKey = 'sscn-food-login-draft-v1';
  // Only the explicit login button creates a short-lived draft, never an authenticated user's profile.
  if (config.loggedIn) {
    try {
      const draft = JSON.parse(sessionStorage.getItem(draftKey) || 'null');
      sessionStorage.removeItem(draftKey);
      if (draft && Date.now() - draft.at < 30 * 60 * 1000 && draft.at <= Date.now() && draft.state.version === 1 && Array.isArray(draft.state.items) && draft.state.items.length <= 12 && draft.state.items.every(i => byId.has(i.id) || (draft.state.customFoods||[]).some(f=>f.id===i.id)) && (draft.state.items.length === 0 || window.FoodMath.calculate(draft.state, [...foods,...(draft.state.customFoods||[])]).ok)) {
        state = { ...blank(), ...draft.state }; activeId='';
        $('save-status').textContent = '已带回登录前的搭配，点击保存即可存入当前账户。';
      }
    } catch (_) { /* Private browsing/storage denial must not prevent calculation. */ }
  }
  const el = (tag, text, cls) => { const n = document.createElement(tag); if (text !== undefined) n.textContent = text; if (cls) n.className = cls; return n; };
  const button = (text, handler, cls) => { const n = el('button', text, cls); n.type = 'button'; n.addEventListener('click', handler); return n; };
  function refreshFoods() {
    const map=new Map(config.catalogue.foods.map(f=>[f.id,f]));
    for(const f of library.foods)map.set(f.id,f);
    for(const f of state.customFoods||[])map.set(f.id,f);
    foods=[...map.values()];byId=map;
  }
  function dirty() { window.FoodWorkspace?.changed(); $('save-status').textContent = '设置已修改，尚未保存。'; $('example-note').hidden = true; }
  function readNumber(id) { const input = $(id); return input.value !== '' && input.validity.valid ? Number(input.value) : null; }
  function syncFields() {
    for (const [id, key] of [['weight','weight'], ['factor','factor'], ['protein-target','proteinTarget'], ['calorie-target','calorieTarget']]) $(id).value = state[key] ?? '';
    $('protein-mode').value = state.proteinMode;
    setModeVisibility();
  }
  function setModeVisibility() {
    document.querySelectorAll('[data-mode]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.mode === state.mode)));
    $('protein-fields').hidden = state.mode !== 'protein'; $('calorie-fields').hidden = state.mode !== 'kcal';
    $('weight-fields').hidden = state.proteinMode !== 'weight'; $('factor-help').hidden = state.proteinMode !== 'weight'; $('direct-field').hidden = state.proteinMode !== 'direct';
    $('allocation-help').textContent = '自动用量按' + (state.mode === 'protein' ? '蛋白质' : '热量') + '份额分配；可调整比例，或固定某种食物的用量。';
  }
  function addFood(f) {
    if (state.items.some(i => i.id === f.id)) {
      const card = $('selected-' + f.id); card?.scrollIntoView({ behavior: 'smooth', block: 'center' }); return;
    }
    if (state.items.length >= 12) { $('save-status').textContent = '每组最多12种食物，请先移除不需要的食物。'; return; }
    if(f.id.startsWith('c_') && !state.customFoods.some(x=>x.id===f.id))state.customFoods.push({...f});
    state.items.push({ id: f.id, fixed: f[state.mode] === 0, share: 1, grams: f.unit === '个' ? 100 : f.category === '油脂' ? 10 : 100 });
    dirty(); renderSelected(); renderOptions(); update();
  }
  function renderCategories() {
    $('categories').replaceChildren();
    ['全部', ...new Set(foods.map(f => f.category))].forEach(c => {
      const b = button(c, () => { category = c; expanded = false; renderCategories(); renderOptions(); }, 'chip'); b.setAttribute('aria-pressed', String(c === category)); $('categories').append(b);
    });
  }
  function renderOptions() {
    const query = $('food-search').value.trim().toLowerCase();
    const matches = foods.filter(f => (category === '全部' || f.category === category) && (f.name + f.state).toLowerCase().includes(query));
    const shown = expanded || query ? matches : matches.slice(0, 6);
    $('food-options').replaceChildren();
    for (const f of shown) {
      const selected = state.items.some(i => i.id === f.id);
      const b = button('', () => addFood(f), 'food-option');
      b.disabled = !selected && state.items.length >= 12;
      b.setAttribute('aria-label', (selected ? '已选，查看' : '添加') + f.name + '，' + f.state);
      b.setAttribute('aria-pressed', String(selected));
      const description = el('span'); description.append(el('strong', f.name), el('small', f.state + ' · 蛋白质 ' + fmt(f.protein) + ' g · ' + fmt(f.kcal) + ' 千卡'));
      b.append(description, el('span', selected ? '✓' : '+', 'add-symbol')); $('food-options').append(b);
    }
    if (!matches.length) $('food-options').append(el('p', '暂未收录这个食物，试试其他名称或分类。', 'help'));
    $('more-foods').hidden = !!query || matches.length <= 6;
    $('more-foods').textContent = expanded ? '收起食物列表' : '展开其余 ' + (matches.length - 6) + ' 种';
    $('selected-count').textContent = state.items.length + ' / 12';
  }
  function renderSelected() {
    $('selected-foods').replaceChildren(); $('empty-state').hidden = !!state.items.length;
    for (const i of state.items) {
      const f = byId.get(i.id), card = el('article', undefined, 'selected-card'); card.id = 'selected-' + i.id;
      const head = el('div', undefined, 'food-head'), title = el('div'); title.append(el('h3', f.name), el('span', f.state + ' · 可食部分', 'food-state'));
      const remove = button('×', () => { state.items = state.items.filter(x => x.id !== i.id); state.customFoods=state.customFoods.filter(f=>state.items.some(x=>x.id===f.id)); refreshFoods(); dirty(); renderSelected(); renderOptions(); update(); }, 'remove'); remove.setAttribute('aria-label', '移除' + f.name);
      head.append(title, remove); card.append(head);
      const amount = el('div', undefined, 'amount'); amount.id = 'amount-' + i.id; card.append(amount);
      const nutrients = el('p', '', 'food-nutrients'); nutrients.id = 'nutrients-' + i.id; card.append(nutrients);
      const controls = el('div', undefined, 'food-controls'), fixedLabel = el('label', undefined, 'fixed-label');
      const check = el('input'); check.type = 'checkbox'; check.checked = i.fixed; check.setAttribute('aria-label', '固定' + f.name + '用量');
      fixedLabel.append(check, document.createTextNode('固定用量')); controls.append(fixedLabel);
      const quantityLabel = el('label', undefined, 'quantity-label'); quantityLabel.append(el('span', f.name + '固定用量', 'sr-only'));
      const quantity = el('input'); quantity.type = 'number'; quantity.inputMode = 'decimal'; quantity.min = '0'; quantity.max = String(10000 / f.unitGrams); quantity.step = 'any'; quantity.value = String(i.grams / f.unitGrams);
      quantityLabel.append(quantity, el('span', f.unit)); quantityLabel.hidden = !i.fixed; controls.append(quantityLabel); card.append(controls);
      const rangeLabel = el('label', undefined, 'range-label'); rangeLabel.hidden = i.fixed;
      const rangeText = el('span', '分配比例 ' + i.share + ' 份');
      const range = el('input'); range.type = 'range'; range.min = '1'; range.max = '5'; range.step = '1'; range.value = String(i.share); range.setAttribute('aria-label', f.name + '分配比例');
      rangeLabel.append(rangeText, range); card.append(rangeLabel);
      check.addEventListener('change', () => { i.fixed = check.checked; quantityLabel.hidden = !i.fixed; rangeLabel.hidden = i.fixed; dirty(); update(); });
      quantity.addEventListener('input', () => { i.grams = quantity.value !== '' && quantity.validity.valid ? Number(quantity.value) * f.unitGrams : NaN; dirty(); update(); });
      range.addEventListener('input', () => { i.share = Number(range.value); rangeText.textContent = '分配比例 ' + i.share + ' 份'; dirty(); update(); });
      const source = el(f.url ? 'a' : 'span', f.url ? '数据 ↗' : '我的标签 · 当前方案的数值', 'source-link'); if(f.url)source.href = f.url; source.target = '_blank'; source.rel = 'noopener noreferrer'; source.setAttribute('aria-label', f.name + '，' + f.state + '营养数据来源'); card.append(source);
      if (f.unit === '个') card.append(el('small', '每个按去壳 50 g 估算；固定整数更方便。', 'egg-note'));
      $('selected-foods').append(card);
    }
  }
  function update() {
    const goal = window.FoodMath.target(state);
    $('target-line').textContent = goal === null ? '填写目标后，即可计算。' : '每日目标 ' + fmt(goal) + (state.mode === 'protein' ? ' g 蛋白质' : ' 千卡');
    result = window.FoodMath.calculate(state, foods);
    const messages = result.ok ? [...result.notes] : (state.items.length ? [result.reason] : []);
    $('result-message').hidden = !messages.length; $('result-message').textContent = messages.join(' ');
    for (const i of state.items) {
      const r = result.rows.find(r => r.id === i.id), amount = $('amount-' + i.id), nutrients = $('nutrients-' + i.id);
      if (!result.ok || !r) { amount.textContent = '—'; nutrients.textContent = '填写目标后显示用量'; continue; }
      amount.replaceChildren(el('strong', (i.fixed?'':'约 ') + fmt(window.FoodMath.displayGrams(r.grams,i.fixed))), el('span', ' g / 天'));
      if (r.food.unit === '个') amount.append(el('small', '≈ ' + fmt(r.grams / r.food.unitGrams) + ' 个'));
      nutrients.textContent = '约 ' + Math.round(r.protein) + ' g 蛋白质 · ' + Math.round(r.kcal) + ' 千卡';
    }
    $('total-protein').textContent = result.ok ? Math.round(result.protein) : '—'; $('total-kcal').textContent = result.ok ? Math.round(result.kcal) : '—';
    $('copy-result').disabled = !result.ok; $('clear-foods').disabled = !state.items.length;
    $('save-settings').disabled = busy || !result.ok; if($('save-new-plan'))$('save-new-plan').disabled=busy||!result.ok;
    $('mobile-summary-text').textContent = result.ok ? Math.round(result.protein) + ' g 蛋白质' : '选食物，算用量';
    $('mobile-summary-detail').textContent = result.ok ? Math.round(result.kcal) + ' 千卡 · ' + state.items.length + ' 种食物' : '每日参考';
  }
  document.querySelectorAll('[data-mode]').forEach(b => b.addEventListener('click', () => { state.mode = b.dataset.mode; dirty(); setModeVisibility(); update(); }));
  $('protein-mode').addEventListener('change', () => { state.proteinMode = $('protein-mode').value; dirty(); setModeVisibility(); update(); });
  for (const [id, key] of [['weight','weight'], ['factor','factor'], ['protein-target','proteinTarget'], ['calorie-target','calorieTarget']]) $(id).addEventListener('input', () => { state[key] = readNumber(id); dirty(); update(); });
  $('food-search').addEventListener('input', renderOptions);
  $('more-foods').addEventListener('click', () => { expanded = !expanded; renderOptions(); });
  $('example').addEventListener('click', () => {
    state = { ...blank(), weight: 60, items: [{ id: '174030', fixed: false, share: 1, grams: 100 }, { id: '171287', fixed: true, share: 1, grams: 100 }, { id: '172476', fixed: false, share: 1, grams: 100 }] };
    dirty(); renderAll(); window.FoodWorkspace?.syncPersonal(); $('example-note').hidden = false;
  });
  $('clear-foods').addEventListener('click', () => { if (!confirm('清空当前所选食物？已保存的搭配不会删除。')) return; state.items = []; state.customFoods=[]; refreshFoods(); dirty(); renderSelected(); renderOptions(); update(); });
  $('jump-result').addEventListener('click', () => $('result-heading').scrollIntoView({ behavior: 'smooth', block: 'start' }));
  function login() {
    try { sessionStorage.setItem(draftKey, JSON.stringify({ at: Date.now(), state })); } catch (_) { /* Login remains usable without draft storage. */ }
    location.href = $('account-link').href;
  }
  $('account-link').addEventListener('click', e => { if (!config.loggedIn) { e.preventDefault(); login(); } });
  $('save-settings').addEventListener('click', () => window.FoodWorkspace.save(false));
  $('copy-result').addEventListener('click', async () => {
    if (!result.ok) return;
    const text = ['每日参考用量', $('target-line').textContent, ...result.rows.map(r => r.food.name + '（' + r.food.state + '）' + '约 ' + fmt(window.FoodMath.displayGrams(r.grams,r.fixed)) + ' g' + (r.food.unit === '个' ? '，约 ' + fmt(r.grams / 50) + ' 个' : '')), '合计约：蛋白质 ' + Math.round(result.protein) + ' g，热量 ' + Math.round(result.kcal) + ' 千卡', ...result.notes, '所选食物的折算用量，不代表完整食谱。', location.origin + location.pathname].join('\n');
    try { await navigator.clipboard.writeText(text); $('save-status').textContent = '搭配已复制。'; }
    catch (_) {
      let box = $('copy-fallback');
      if (!box) { box = el('textarea'); box.id = 'copy-fallback'; box.readOnly = true; box.setAttribute('aria-label', '搭配文本，长按复制'); $('copy-result').parentElement.after(box); }
      box.value = text; box.focus(); box.select(); $('save-status').textContent = '请长按下方文字，选择复制。';
    }
  });
  function renderAll(){refreshFoods();syncFields();renderCategories();renderOptions();renderSelected();update();}
  window.FoodApp={config,blank,get state(){return state;},get library(){return library;},get activeId(){return activeId;},set activeId(id){activeId=id;},get result(){return result;},get foods(){return foods;},setState(s){state={...blank(),...s};renderAll();},setLibrary(d){library=d;refreshFoods();renderCategories();renderOptions();},addFood,dirty,login,renderAll,setBusy(v){busy=v;update();}};
  renderAll();
})();

(function(){
  'use strict';
  const portions=window.FoodPortions;
  const $=id=>document.getElementById(id),config=JSON.parse($('food-config').textContent),clone=v=>JSON.parse(JSON.stringify(v));
  const privateFoods=config.library.foods||[],today=()=>{const d=new Date();return [d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-');};
  const clock=()=>{const d=new Date();return String(d.getHours()).padStart(2,'0')+':'+String(d.getMinutes()).padStart(2,'0');};
  const number=v=>Math.round(v*10)/10,uuid=()=> 'd_'+Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,'0')).join('');
  const blank=s=>({type:'rest',targets:clone(s),entries:[]}),draftKey='sscn-diary-login-v1';
  let selectedDate=today(),doc={revision:0,settings:config.diarySettings,date:selectedDate,day:blank(config.diarySettings),recent:[]},guestDays={},busy=false,ready=!config.loggedIn,entryMode='reference',selectedFood=null,entryId=uuid(),editing=false,dirty=false,estimateProfile=null,nutritionManual=false;
  const node=(tag,text)=>{const e=document.createElement(tag);if(text!==undefined)e.textContent=text;return e;};
  function button(text,fn){const b=node('button',text);b.type='button';b.className='text-button';b.addEventListener('click',fn);return b;}
  function status(text){$('diary-status').textContent=text;}
  function payloadEntry(){return {nutritionMode:nutritionManual?'manual':'auto',reference:selectedFood?{name:selectedFood.name,state:selectedFood.state,kcalPer100g:selectedFood.kcal,proteinPer100g:selectedFood.protein,portion:portions.config(selectedFood)}:undefined,id:entryId,time:$('intake-time').value,name:$('intake-name').value.trim(),amount:$('intake-amount').value.trim(),kcal:$('intake-kcal').value===''?null:Number($('intake-kcal').value),protein:$('intake-protein').value===''?null:Number($('intake-protein').value),source:entryMode==='reference'&&selectedFood?'reference':'manual',foodId:selectedFood?.id,grams:portions.grams(selectedFood,Number($('intake-grams').value),$('intake-unit').value),portion:entryMode==='reference'?{quantity:Number($('intake-grams').value),unit:$('intake-unit').value}:undefined};}
  function login(){
    try{sessionStorage.setItem(draftKey,JSON.stringify({at:Date.now(),date:selectedDate,entry:dirty?payloadEntry():null,settings:readSettings(false)}));}catch(_){}
    location.href='/cal?login=1';
  }
  // Adapt the existing independent weight tracker without coupling measurements to goals.
  window.FoodApp={config,state:{weight:null},login,renderAll(){},dirty(){}};
  window.FoodWorkspace={syncPersonal(){}};
  function busyUI(v){busy=v;document.querySelectorAll('#diary-controls input,#diary-controls select,#diary-controls button,#diary-goal-form input,#diary-goal-form select,#diary-goal-form button,#intake-form input,#intake-form select,#intake-form button').forEach(e=>e.disabled=v);nutritionUI();}
  async function request(payload,extra={}){
    const c=new AbortController(),timer=setTimeout(()=>c.abort(),15000);
    try{
      const endpoint=new URL(config.diaryApi,location.href);
      if(!payload)for(const [k,v] of Object.entries({date:selectedDate,offset:new Date().getTimezoneOffset(),...extra}))endpoint.searchParams.set(k,String(v));
      const r=await fetch(endpoint,{method:payload?'POST':'GET',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':config.nonce},body:payload?JSON.stringify({...payload,date:payload.date||selectedDate,offset:new Date().getTimezoneOffset(),revision:doc.revision}):undefined,signal:c.signal});
      const data=await r.json();if(!r.ok){if(r.status===409||r.status===401||r.status===403)$('diary-reload').hidden=false;throw new Error(r.status===401||r.status===403?'登录已过期，请刷新页面后重新登录。':data.message||'暂时无法保存，请重试。');}return data;
    }finally{clearTimeout(timer);}
  }
  async function perform(payload,done=()=>{}){
    if(busy)return false;busyUI(true);status(payload?'正在保存…':'正在读取…');$('intake-status').textContent=payload?'正在保存…':'';
    try{
      if(config.loggedIn){doc=await request(payload);if(doc.date!==selectedDate)doc=await request(null);ready=true;}
      else{
        if(payload?.action==='settings'){doc.settings=clone(payload.settings);const t=today();guestDays[t]=guestDays[t]||blank(doc.settings);guestDays[t].targets=clone(doc.settings);}
        else if(payload?.action==='type')doc.day.type=payload.type;
        else if(payload?.action==='entry_save'){const i=doc.day.entries.findIndex(e=>e.id===payload.entry.id);if(i<0)doc.day.entries.push(clone(payload.entry));else doc.day.entries[i]=clone(payload.entry);}
        else if(payload?.action==='entry_delete')doc.day.entries=doc.day.entries.filter(e=>e.id!==payload.id);
        else if(payload?.action==='clear'){guestDays={};doc.settings=null;doc.day=blank(null);}
        if(payload?.action!=='settings')guestDays[selectedDate]=clone(doc.day);
        doc.day=clone(guestDays[selectedDate]||blank(doc.settings));doc.date=selectedDate;doc.recent=doc.day.entries.slice(-10).reverse();
      }
      render();status(config.loggedIn?'':'当前为临时试算，登录后可保存。');done();return true;
    }catch(e){const message=e.name==='AbortError'?'连接超时，请刷新记录确认是否已保存；再次保存同一记录不会重复计入。':e.message;status(message);$('ai-status').textContent=message;$('intake-status').textContent=message;$('goal-status').textContent=message;$('diary-reload').hidden=false;return false;}
    finally{busyUI(false);if($('intake-status').textContent==='正在保存…')$('intake-status').textContent='';}
  }
  function render(){
    const d=doc.day,s=window.DiaryMath.summary(d);$('diary-date').max=today();$('diary-date').value=selectedDate;$('entry-date-label').textContent=selectedDate===today()?'今天':selectedDate;
    document.querySelectorAll('[data-day-type]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.dayType===d.type?'true':'false'));
    const hasDayTargets=s.energyGoal!==null&&s.energyGoal>0&&s.proteinGoal!==null&&s.proteinGoal>0;
    $('goal-onboarding').hidden=hasDayTargets;$('diary-meters').hidden=!hasDayTargets;
    const historical=selectedDate!==today()&&!!doc.settings;
    $('goal-onboarding-title').textContent=historical?'这一天没有目标记录':'先设置每日目标';
    $('goal-onboarding-description').textContent=historical?'新设置的目标用于今天及之后，不会改变以前的记录。':'填写基本信息帮你估算，也可以直接输入已有目标。';
    $('goal-onboarding-recorded').hidden=!d.entries.length;$('goal-onboarding-recorded').textContent='已记录 '+Math.round(s.kcal)+' 千卡 · '+(s.unknown?'已知蛋白质 ':'蛋白质 ')+number(s.protein)+' g';
    $('setup-goal').hidden=historical;
    $('goal-summary').textContent=doc.settings?'休息日 '+number(doc.settings.rest)+' / 运动日 '+number(doc.settings.training)+' 千卡 · 蛋白质 '+number(doc.settings.protein)+' g':'还没有设置 · 点这里开始';
    $('day-target-note').textContent=d.targets?'目标：'+number(s.energyGoal)+' 千卡 · '+number(s.proteinGoal)+' g 蛋白质'+(selectedDate===today()?'':'（该日期保存的目标）'):'先设置目标，也可以先记录饮食。';
    $('energy-caption').textContent=s.energyRemaining!==null&&s.energyRemaining<0?'超出目标':'剩余热量';$('energy-remaining').textContent=s.energyRemaining===null?'—':Math.abs(Math.round(s.energyGoal)-Math.round(s.kcal));$('energy-remaining').closest('.diary-meter').classList.toggle('over',s.energyRemaining!==null&&s.energyRemaining<0);
    const pct=s.energyRemainingPercent;$('energy-percent').hidden=pct===null;$('energy-percent').textContent=pct===null?'':(pct!==0&&Math.abs(pct)<.1?'<0.1':number(Math.abs(pct)))+'%';
    $('energy-help-summary').textContent=s.energyGoal===null?'设置每日目标后，这里会随饮食记录显示剩余热量及百分比。':'这一天的目标是 '+number(s.energyGoal)+' 千卡，已记录 '+number(s.kcal)+' 千卡，'+(s.energyRemaining<0?'超出 ':'剩余 ')+number(Math.abs(s.energyRemaining))+' 千卡（'+$('energy-percent').textContent+'）。';
    $('protein-help-summary').textContent=s.proteinGoal===null?'设置每日蛋白质目标后，这里会显示还差多少。':'这一天的蛋白质目标是 '+number(s.proteinGoal)+' g，'+(s.unknown?'已知摄入 ':'已记录摄入 ')+number(s.protein)+' g。'+(s.unknown?'还有 '+s.unknown+' 条记录未填写蛋白质，暂不计算差额。':s.proteinRemaining===0?'已达到你设定的目标。':'还差 '+number(s.proteinRemaining)+' g。');
    $('energy-detail').textContent='已摄入 '+Math.round(s.kcal)+' / '+(s.energyGoal===null?'未设目标':number(s.energyGoal))+' 千卡';$('energy-progress').value=s.energyGoal?Math.min(100,s.kcal/s.energyGoal*100):0;
    $('protein-caption').textContent=s.unknown?'蛋白质待补充':s.proteinRemaining===0?'蛋白质已达目标':'还差蛋白质';$('protein-remaining').textContent=s.proteinRemaining===null?'—':number(s.proteinRemaining);
    $('protein-detail').textContent=(s.unknown?'已知 ':'已摄入 ')+number(s.protein)+' g'+(s.unknown?' · '+s.unknown+' 条未填':' / '+(s.proteinGoal===null?'未设目标':number(s.proteinGoal)+' g'));$('protein-progress').value=s.proteinGoal?Math.min(100,s.protein/s.proteinGoal*100):0;
    $('diary-alert').textContent=s.energyRemaining!==null&&s.energyRemaining<0?'已超过本日热量目标 '+(Math.round(s.kcal)-Math.round(s.energyGoal))+' 千卡。':'';
    $('diary-count').textContent=d.entries.length+' 条';$('diary-entries').replaceChildren();
    if(!d.entries.length)$('diary-entries').append(node('p','这一天还没有饮食记录。'));
    for(const e of [...d.entries].sort((a,b)=>b.time.localeCompare(a.time))){
      const row=node('article');row.className='diary-entry';const top=node('div');top.className='diary-entry-top';top.append(node('strong',e.name),node('time',e.time));row.append(top,node('p',(e.amount||'未填写份量')+(e.nutritionMode==='manual'?' · 手动调整':e.source==='ai'?' · 估算/识别':'')),node('p',Math.round(e.kcal)+' 千卡 · '+(e.protein===null?'蛋白质未填':number(e.protein)+' g 蛋白质')),button('修改',()=>edit(e)),button('删除',()=>{if(!busy&&confirm('删除这条“'+e.name+'”记录？'))perform({action:'entry_delete',id:e.id},()=>{if(entryId===e.id)resetEntry();});}));$('diary-entries').append(row);
    }
    quick();if(!document.getElementById('intake-search').value.trim())options();document.dispatchEvent(new CustomEvent('food-diary-render'));
  }
  function setGoalMode(mode){document.querySelectorAll('[data-goal-mode]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.goalMode===mode?'true':'false'));$('diary-estimator').hidden=mode==='direct';$('diary-estimator').disabled=mode==='direct';}
  let manualGoal=false;
  function fillGoals(s){
    manualGoal=!!s;
    if(s){$('dg-rest').value=s.rest;$('dg-training').value=s.training;$('dg-protein').value=s.protein;setGoalMode('direct');}
    const p=s?.profile;if(!p)return;
    for(const [field,key]of [['dg-weight','weight'],['dg-height','height'],['dg-age','age'],['dg-sex','sex'],['dg-purpose','bodyState'],['dg-strength','exerciseHabit'],['dg-rest-activity','activity'],['dg-training-activity','trainingActivity']])if(p[key])$(field).value=p[key];
    estimateProfile=p;
  }
  function readSettings(validate=true){
    const s={rest:Number($('dg-rest').value),training:Number($('dg-training').value),protein:Number($('dg-protein').value),profile:estimateProfile};
    if(!Number.isFinite(s.rest)||s.rest<100||s.rest>10000||!Number.isFinite(s.training)||s.training<100||s.training>10000||!Number.isFinite(s.protein)||s.protein<1||s.protein>500){if(validate)throw new Error('请填写两种日期的热量目标和每天的蛋白质目标。');return null;}return s;
  }
  function estimateGoals(force=false){
    if(manualGoal&&!force){$('dg-estimate-status').textContent='选项已更改。保留你填写的目标；如需重算，请点“估算我的目标”。';return;}
    const s={weight:Number($('dg-weight').value),height:Number($('dg-height').value),age:Number($('dg-age').value),sex:$('dg-sex').value,bodyState:$('dg-purpose').value,exerciseHabit:$('dg-strength').value,activity:$('dg-rest-activity').value,trainingActivity:$('dg-training-activity').value};
    const rest=window.FoodMath.estimate(s),training=window.FoodMath.estimate({...s,activity:s.trainingActivity}),protein=window.FoodMath.estimateProtein(s);
    if(!rest||!training||!protein){$('dg-estimate-status').textContent='请填写体重、身高、成年年龄、生理性别和运动习惯，再估算目标。';return;}
    if(Number(s.trainingActivity)<Number(s.activity)){$('dg-estimate-status').textContent='运动日包含全天活动，活动量不应低于休息日；请检查两项选择。';return;}
    manualGoal=false;$('dg-rest').value=rest.calories;$('dg-training').value=training.calories;$('dg-protein').value=protein.grams;
    estimateProfile={...s,factor:protein.factor,proteinMode:'direct',proteinTarget:protein.grams,calorieTarget:rest.calories};
    $('dg-protein-basis').textContent='蛋白质参考：'+s.weight+' kg × '+protein.factor+' g/kg ≈ '+protein.grams+' g/天。'+protein.reason+'。这是可调整的起始值。'+(s.exerciseHabit==='low'&&s.bodyState!=='maintain'?'想增加肌肉，也需要逐步加入力量练习。':'');
    $('dg-estimate-status').textContent='参考值已更新，可直接修改数字，确认后保存。';
    // Only an explicit successful estimate moves the viewport; field changes stay put.
    if(force){$('dg-results-heading').focus({preventScroll:true});window.FoodPanels.reveal('dg-results','dg-save');}
  }
  $('dg-estimate').addEventListener('click',()=>estimateGoals(true));
  $('diary-estimator').addEventListener('change',()=>estimateGoals());
  for(const id of ['dg-rest','dg-training','dg-protein'])$(id).addEventListener('input',()=>{manualGoal=true;$('dg-protein-basis').textContent='当前使用你填写的目标。';});
  $('diary-goal-form').addEventListener('submit',async e=>{
    e.preventDefault();if(!ready){status('记录尚未读取，请先刷新。');return;}
    try{const settings=readSettings();const date=today();const ok=await perform({action:'settings',date,settings},()=>{window.FoodPanels.close();$('goal-status').textContent='目标已保存。';status('目标已保存。');});if(ok&&selectedDate!==date)await perform(null);}catch(err){$('goal-status').textContent=err.message;}
  });
  function setEntryMode(mode){entryMode=mode;document.querySelectorAll('[data-entry-mode]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.entryMode===mode?'true':'false'));$('intake-grams-label').hidden=mode==='manual';$('intake-grams').required=mode==='reference';$('intake-name').readOnly=false;$('intake-kcal').readOnly=false;$('intake-protein').readOnly=false;$('intake-amount').readOnly=mode==='reference';$('intake-reference').textContent=mode==='manual'?'按包装、餐厅提供的数据或你的估计填写。':'';$('intake-help').hidden=mode==='reference';nutritionUI();}
  let searchSequence=0,searchController=null,searchTimer=null;
  async function options(){
    const sequence=++searchSequence,term=$('intake-search').value.trim();
    if(term.length>60||/[，。！\n]/.test(term)){$('intake-options').replaceChildren();return;}
    searchController?.abort();searchController=new AbortController();
    const controller=searchController,timer=setTimeout(()=>controller.abort(),10000);
    $('intake-options').replaceChildren(node('p','正在搜索…'));
    try{
      const url=new URL(config.catalogueApi,location.href);url.searchParams.set('q',term);url.searchParams.set('v',config.catalogueVersion||'');
      const r=await fetch(url,{credentials:'omit',signal:controller.signal}),data=await r.json();
      if(sequence!==searchSequence)return;
      if(!r.ok)throw new Error(data.message||'暂时无法搜索。');
      const personal=privateFoods.filter(f=>f.name.toLowerCase().includes(term.toLowerCase())).slice(0,10);
      const pool=term?[...personal,...data.foods]:[...(doc.frequentFoods||[]),...personal,...data.foods];const seen=new Set();const list=pool.filter(f=>{if(seen.has(f.id))return false;seen.add(f.id);return true;});const counts=doc.foodFrequency||{};list.sort((a,b)=>(counts[b.id]||0)-(counts[a.id]||0));$('intake-options').replaceChildren();
      for(const f of list){const b=button(f.name,()=>chooseFood(f));b.dataset.foodId=f.id;b.setAttribute('aria-pressed',selectedFood?.id===f.id?'true':'false');b.append(node('small',f.state+' · 每100 g：'+number(f.kcal)+' 千卡 / '+number(f.protein)+' g 蛋白质'));$('intake-options').append(b);}
      if(!list.length)$('intake-options').append(node('p','库里没有匹配项，可以点击“识别”估算。'));
      if(data.more&&term)$('intake-options').append(node('p','还有更多结果，请输入更具体的名称。'));
    }catch(e){
      if(sequence!==searchSequence)return;
      $('intake-options').replaceChildren(node('p',e.name==='AbortError'?'搜索超时，请重试或点击识别。':e instanceof TypeError?'网络连接失败，请重试或点击识别。':e.message),button('重试搜索',options));
    }finally{clearTimeout(timer);}
  }
  function amount(){
    if(nutritionManual||entryMode!=='reference'||!selectedFood)return;const quantity=Number($('intake-grams').value),unit=$('intake-unit').value,grams=portions.grams(selectedFood,quantity,unit);
    if(!Number.isFinite(grams)||grams<=0){$('intake-kcal').value='';$('intake-protein').value='';return;}
    $('intake-kcal').value=Math.round(selectedFood.kcal*grams)/100;$('intake-protein').value=Math.round(selectedFood.protein*grams)/100;$('intake-amount').value=portions.label(selectedFood,quantity,unit);
  }
  function nutritionUI(){
    const locked=busy||nutritionManual;
    $('intake-grams').disabled=locked;$('intake-unit').disabled=locked;
    $('intake-portions').querySelectorAll('button').forEach(b=>b.disabled=locked);
    $('intake-override').hidden=!nutritionManual||!selectedFood;
  }
  function manualNutrition(){if(entryMode==='reference'&&selectedFood){nutritionManual=true;nutritionUI();}}
  for(const id of ['intake-kcal','intake-protein','intake-name'])$(id).addEventListener('input',manualNutrition);
  $('intake-auto').addEventListener('click',()=>{if(busy||!selectedFood)return;nutritionManual=false;$('intake-name').value=selectedFood.name;nutritionUI();amount();dirty=true;});
  function portionButtons(){
    const p=portions.config(selectedFood),unit=$('intake-unit').value;
    $('intake-portions').replaceChildren();
    for(const q of unit===p.unit?p.shortcuts:[50,100,150,200])$('intake-portions').append(button(q+' '+unit,()=>{if(nutritionManual||busy)return;$('intake-grams').value=q;dirty=true;amount();}));
  }
  let previousUnit='g';
  function setupPortion(f){
    const p=portions.config(f);$('intake-unit').replaceChildren();
    for(const u of [...new Set([p.unit,'g'])]){const o=node('option',u==='g'?'克':u==='ml'?'毫升':u);o.value=u;$('intake-unit').append(o);}
    previousUnit=p.unit;$('intake-unit').value=p.unit;$('intake-grams').value=p.quantity;
    $('intake-grams').max=10000/(p.unit==='g'?1:p.gramsPerUnit);portionButtons();
  }
  $('intake-unit').addEventListener('change',()=>{
    if(nutritionManual||busy)return;
    const p=portions.config(selectedFood),unit=$('intake-unit').value,g=portions.grams(selectedFood,Number($('intake-grams').value),previousUnit);
    $('intake-grams').value=Number.isFinite(g)?Math.round(g/(unit==='g'?1:p.gramsPerUnit)*1000)/1000:'';
    $('intake-grams').max=10000/(unit==='g'?1:p.gramsPerUnit);previousUnit=unit;dirty=true;portionButtons();amount();
  });
  function chooseFood(f){$('intake-form').hidden=false;selectedFood=f;nutritionManual=false;setEntryMode('reference');$('intake-name').value=f.name;setupPortion(f);amount();$('intake-reference').textContent=f.state+' · '+(f.note||'按可食部分的重量填写。')+' '+portions.config(f).note;document.querySelectorAll('[data-food-id]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.foodId===f.id?'true':'false'));if(f.url){const a=node('a','查看 USDA 来源');a.href=f.url;a.target='_blank';a.rel='noopener noreferrer';$('intake-reference').append(document.createTextNode(' '),a);}dirty=true;window.FoodPanels.reveal('intake-form');}
  function resetEntry(refresh=true){$('intake-form').hidden=true;selectedFood=null;nutritionManual=false;entryId=uuid();editing=false;dirty=false;$('intake-form').reset();$('intake-time').value=clock();$('intake-cancel').hidden=true;$('intake-save').textContent=config.loggedIn?'记入当天':'临时记入当天';$('intake-status').textContent='';setEntryMode('reference');if(refresh)options();}
  function populate(e){
    // Existing entries keep their stored totals even when a reference label changes.
    $('intake-form').hidden=false;selectedFood=null;nutritionManual=false;setEntryMode('manual');for(const [field,key]of [['intake-name','name'],['intake-time','time'],['intake-amount','amount'],['intake-kcal','kcal'],['intake-protein','protein']])$(field).value=e[key]??'';
    if(e.source==='reference'&&e.reference&&e.grams>0){
      const ref=e.reference;selectedFood={id:e.foodId,name:ref.name||e.name,state:ref.state||e.amount.split(' · ').pop(),kcal:ref.kcalPer100g,protein:ref.proteinPer100g,portion:ref.portion||(e.portion?{unit:e.portion.unit,quantity:e.portion.quantity,gramsPerUnit:e.grams/e.portion.quantity,shortcuts:[e.portion.quantity],note:''}:undefined)};
      setEntryMode('reference');setupPortion(selectedFood);
      $('intake-unit').value=e.portion?.unit||'g';previousUnit=$('intake-unit').value;
      $('intake-grams').value=e.portion?.quantity??e.grams;$('intake-grams').max=10000/(previousUnit==='g'?1:portions.config(selectedFood).gramsPerUnit);portionButtons();
      nutritionManual=e.nutritionMode==='manual';nutritionUI();
    }
    dirty=true;
  }
  function edit(e){if(busy)return;if(dirty&&!confirm('放弃当前未保存输入，修改这条记录？'))return;populate(e);entryId=e.id;editing=true;$('intake-cancel').hidden=false;$('intake-save').textContent='保存修改';$('intake-status').textContent='正在修改 '+e.time+' 的记录。';window.FoodPanels.reveal('intake-form');}
  function quick(){
    $('diary-quick').replaceChildren();for(const e of doc.recent||[])$('diary-quick').append(button(e.name+' · '+e.amount,()=>{if(dirty&&!confirm('替换当前未保存的输入？'))return;resetEntry(false);populate({...e,time:clock()});window.FoodPanels.reveal('intake-form');}));
    $('diary-favorites').hidden=!$('diary-quick').children.length;
  }
  $('intake-form').addEventListener('submit',async e=>{
    e.preventDefault();if(!ready){status('记录尚未读取，请先刷新。');return;}if(entryMode==='reference'&&!selectedFood){$('intake-status').textContent='先选择一种食物，或切换到直接填写。';return;}
    amount();const entry=payloadEntry();
    if(!entry.name||!Number.isFinite(entry.kcal)||entry.kcal<0||entry.kcal>10000||(entry.protein!==null&&(!Number.isFinite(entry.protein)||entry.protein<0||entry.protein>500||entry.kcal+5<entry.protein*4))){$('intake-status').textContent='请检查本次摄入的热量和蛋白质数值。';return;}
    await perform({action:'entry_save',entry},()=>{$('intake-search').value='';resetEntry();window.FoodPanels.close();status('已记入 '+selectedDate+(config.loggedIn?'。':'（临时试算）。')); });
  });
  $('intake-manual').addEventListener('click',()=>{$('intake-form').hidden=false;selectedFood=null;nutritionManual=false;setEntryMode('manual');window.FoodPanels.reveal('intake-form');});
  $('intake-cancel').addEventListener('click',resetEntry);$('intake-search').addEventListener('input',()=>{++searchSequence;searchController?.abort();clearTimeout(searchTimer);searchTimer=setTimeout(options,250);});$('intake-form').addEventListener('input',()=>{dirty=true;amount();});
  document.querySelectorAll('[data-entry-mode]').forEach(b=>b.addEventListener('click',()=>{setEntryMode(b.dataset.entryMode);dirty=true;}));document.querySelectorAll('[data-goal-mode]').forEach(b=>b.addEventListener('click',()=>setGoalMode(b.dataset.goalMode)));
  document.querySelectorAll('[data-day-type]').forEach(b=>b.addEventListener('click',()=>{if(ready)perform({action:'type',type:b.dataset.dayType});}));
  async function dateChange(date){
    if(date===selectedDate)return;if(!date||date>today()){$('diary-date').value=selectedDate;return;}if(dirty&&!confirm('当前输入还未保存，切换日期吗？')){$('diary-date').value=selectedDate;return;}
    const old=selectedDate;selectedDate=date;
    if(!config.loggedIn){guestDays[old]=clone(doc.day);doc.day=clone(guestDays[date]||blank(doc.settings));}
    ready=!config.loggedIn;const ok=await perform(null);if(ok)resetEntry();else {selectedDate=old;ready=false;$('diary-date').value=old;}
  }
  $('diary-date').addEventListener('change',()=>dateChange($('diary-date').value));$('diary-today').addEventListener('click',()=>dateChange(today()));
  $('diary-reload').addEventListener('click',()=>perform(null,()=>{$('diary-reload').hidden=true;status('记录已刷新，尚未保存的输入仍保留。');}));
  $('account-link').addEventListener('click',e=>{if(!config.loggedIn){e.preventDefault();login();}});
  $('diary-clear').addEventListener('click',()=>{if(busy||!confirm('删除全部饮食记录和目标？体重记录会保留。'))return;perform({action:'clear'},()=>{resetEntry();$('diary-goal-form').reset();setGoalMode('estimate');$('diary-data-status').textContent='饮食记录和目标已删除。';});});
  $('diary-export').addEventListener('click',async()=>{
    if(busy)return;try{const data=config.loggedIn?(await request(null,{export:'1'})).export:{settings:doc.settings,days:guestDays};const blob=new Blob([JSON.stringify(data,null,2)],{type:'application/json'}),url=URL.createObjectURL(blob),a=node('a');a.href=url;a.download='饮食记录-'+today()+'.json';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);$('diary-data-status').textContent='已生成下载文件。';}catch(e){$('diary-data-status').textContent=e.message;}
  });
  // A new date is shown explicitly; never silently move an unsaved entry across midnight.
  document.addEventListener('visibilitychange',()=>{if(!document.hidden){$('diary-date').max=today();if(selectedDate!==today())status('当前查看 '+selectedDate+'，可点“今天”记录新的饮食。');}});
  fillGoals(doc.settings);$('diary-goals').open=true;resetEntry();render();
  async function start(){
    if(config.loggedIn)await perform(null,()=>{fillGoals(doc.settings);$('diary-goals').open=true;});
    try{const d=JSON.parse(sessionStorage.getItem(draftKey)||'null');if(config.loggedIn&&d&&Date.now()-d.at<1800000&&Date.now()>=d.at){sessionStorage.removeItem(draftKey);if(d.settings){fillGoals(d.settings);window.FoodPanels.open('goals');$('goal-status').textContent='已带回登录前填写的目标，确认后保存。';}if(d.entry){if(d.date&&d.date!==selectedDate)await dateChange(d.date);populate(d.entry);window.FoodPanels.reveal('intake-form');entryId=d.entry.id;$('intake-status').textContent='已带回登录前的输入，请确认后记入当天。';}}}catch(_){}
  }
  // Hover/focus help on desktop, tap to pin on touch screens.
  const helpButton=$('strength-help-button'), helpText=$('strength-help-text'), helpWrap=helpButton.closest('.strength-help');
  let helpPinned=false;
  function showStrengthHelp(open){helpText.hidden=!open;helpButton.setAttribute('aria-expanded',String(open));}
  helpWrap.addEventListener('pointerenter',e=>{if(e.pointerType==='mouse')showStrengthHelp(true);});
  helpWrap.addEventListener('pointerleave',()=>{if(!helpPinned&&document.activeElement!==helpButton)showStrengthHelp(false);});
  helpButton.addEventListener('focus',()=>showStrengthHelp(true));
  helpButton.addEventListener('blur',()=>{if(!helpPinned)showStrengthHelp(false);});
  helpButton.addEventListener('click',()=>{helpPinned=!helpPinned;showStrengthHelp(helpPinned);});
  document.addEventListener('click',e=>{if(!helpWrap.contains(e.target)){helpPinned=false;showStrengthHelp(false);}});
  document.addEventListener('keydown',e=>{if(e.key==='Escape'){helpPinned=false;showStrengthHelp(false);}});
  window.FoodDiary={config,perform,revision:()=>doc.revision,selectDate:dateChange,ready:()=>ready&&!busy,date:()=>selectedDate,dirty(v){dirty=v;},clock,resetEntry,login};
  window.FoodDiary.initialized=start();
})();

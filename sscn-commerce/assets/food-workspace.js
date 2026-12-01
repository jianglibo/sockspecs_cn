(function () {
  'use strict';
  const A=window.FoodApp, $=id=>document.getElementById(id), clone=x=>JSON.parse(JSON.stringify(x));
  const keys=['weight','factor','proteinMode','proteinTarget','calorieTarget','bodyState','height','age','sex','activity'];
  const directions={slim:'增肌优先。参考蛋白质系数以规律力量训练为前提；热量估算会在维持量上增加5%。',fat:'减脂、保留肌肉。参考系数以规律力量训练为前提；热量估算会在维持量上减少10%。',recomp:'兼顾增肌与减脂。参考系数以规律力量训练为前提；热量先以估算的维持量为起点。',maintain:'保持现状。普通成人可参考0.8 g/kg；规律运动者可调整。热量按维持量估算。'};
  let busy=false, changed=false, baseline='', estimateValue=null;
  const node=(tag,text)=>{const e=document.createElement(tag);if(text!==undefined)e.textContent=text;return e;};
  function fingerprint(){return JSON.stringify({state:A.state,name:$('plan-name').value});}
  function setClean(){changed=false;baseline=fingerprint();}
  function profileState(){return Object.fromEntries(keys.map(k=>[k,A.state[k]??(k==='factor'?.8:['bodyState','sex','activity'].includes(k)?'':null)]));}
  function personalValid(){const s=A.state;return Number.isFinite(s.factor)&&s.factor>=.1&&s.factor<=3&&(s.weight===null||(s.weight>=20&&s.weight<=300))&&(s.age===null||(Number.isInteger(s.age)&&s.age>=18&&s.age<=100))&&(s.height===null||(s.height>=100&&s.height<=230));}
  function direction(){
    const b=A.state.bodyState||'';$('body-state').value=b;$('body-direction').textContent=directions[b]||'也可以直接填写已知目标。';
    $('apply-protein').hidden=!b;$('apply-protein').textContent='采用 '+(b==='maintain'?'0.8':'1.6')+' g/kg 参考系数';
  }
  function syncPersonal(){
    direction();for(const k of ['height','age','sex','activity'])$(k).value=A.state[k]??'';
    $('estimate-weight').value=A.state.weight??'';estimateValue=null;$('estimate-output').textContent='填好后再估算，不会随输入自动修改目标。';
  }
  function renderPlans(){
    const picker=$('plan-picker');picker.replaceChildren(new Option('新的搭配',''));
    for(const p of A.library.plans)picker.add(new Option(p.name,p.id));picker.value=A.activeId;
    $('save-settings').textContent=!A.config.loggedIn?'登录后保存':A.activeId?'保存修改':'保存新方案';
    $('save-new-plan').hidden=!A.activeId;$('delete-plan').hidden=!A.activeId;
    $('apply-profile').hidden=!A.library.profile;
    $('plan-context').textContent=A.activeId?'当前使用方案保存时的目标。更新个人设置不会改变它。':'不同食物，分别存一套。';
    renderPrivateFoods();
  }
  function renderPrivateFoods(){
    $('my-foods').replaceChildren();
    if(!A.library.foods.length)return;
    $('my-foods').append(node('h3','我的食物'));
    for(const f of A.library.foods){
      const row=node('div');row.className='private-food-row';row.append(node('strong',f.name),node('small',f.state+' · 每100 g：'+Math.round(f.protein*10)/10+' g 蛋白质 / '+Math.round(f.kcal)+' 千卡'));
      for(const [label,fn] of [['加入',()=>{if(busy)return;A.addFood(f);}],['编辑标签',()=>editFood(f)],['删除',()=>deleteFood(f)]]){const b=node('button',label);b.type='button';b.className='text-button';b.addEventListener('click',fn);row.append(b);}
      $('my-foods').append(row);
    }
  }
  async function request(payload){
    const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),15000);
    try{
      const response=await fetch(A.config.libraryApi,{method:payload?'POST':'GET',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':A.config.nonce},body:payload?JSON.stringify({...payload,revision:A.library.revision}):undefined,signal:controller.signal});
      const data=await response.json();
      if(!response.ok){if(response.status===409)$('reload-library').hidden=false;throw new Error(response.status===401||response.status===403?'登录已过期，请刷新后重新登录。':data.message||'暂时无法保存，请重试。');}
      A.setLibrary(data.library);return data.library;
    }finally{clearTimeout(timeout);}
  }
  async function perform(payload, success, status='save-status'){
    if(busy)return false;
    if(!A.config.loggedIn){A.login();return false;}
    busy=true;A.setBusy(true);$('save-profile').disabled=true;$(status).textContent='正在保存…';
    try{const d=await request(payload);if(success)success(d);renderPlans();return true;}
    catch(e){$(status).textContent=e.name==='AbortError'?'连接超时，请重试。':e.message;return false;}
    finally{busy=false;A.setBusy(false);$('save-profile').disabled=false;}
  }
  function loadPlan(id){
    if(busy)return;
    if(changed&&fingerprint()!==baseline&&!confirm('当前修改尚未保存，切换搭配吗？')){$('plan-picker').value=A.activeId;return;}
    const p=A.library.plans.find(p=>p.id===id);A.activeId=p?.id||'';
    A.setState(p?clone(p.settings):{...A.blank(),...(A.library.profile||{}),items:[],customFoods:[]});
    $('plan-name').value=p?.name||'';$('profile-status').textContent='';syncPersonal();renderPlans();setClean();
    $('save-status').textContent=p?'已载入方案。可以直接使用，也可以修改后另存。':'新搭配已采用最新个人设置。';
  }
  async function save(asNew){
    if(busy||!A.result?.ok)return;
    if(!A.config.loggedIn){A.login();return;}
    let name=$('plan-name').value.trim();
    if(asNew&&A.library.plans.some(p=>p.name===name))name=(name.slice(0,32)||'搭配')+'（副本）';
    if(!name){$('save-status').textContent='给这套搭配起个名字，方便下次找到。';$('plan-name').focus();return;}
    $('plan-name').value=name;
    const snapshot=fingerprint(), settings=clone(A.state);
    settings.customFoods=(settings.customFoods||[]).filter(f=>settings.items.some(i=>i.id===f.id));
    await perform({action:'plan_save',id:asNew?'':A.activeId,name,settings},d=>{
      A.activeId=d.activeId;
      if(fingerprint()===snapshot){setClean();$('save-status').textContent='方案已保存，下次可以直接选用。';}
      else $('save-status').textContent='已保存刚才的搭配，后续修改尚未保存。';
    });
  }
  function editFood(f){
    if(busy)return;
    $('custom-id').value=f.id;$('custom-name').value=f.name;$('custom-state').value=f.state;$('custom-protein').value=f.protein;$('custom-energy').value=f.kcal;$('custom-energy-unit').value='kcal';
    document.querySelector('.custom-editor').open=true;$('cancel-food-edit').hidden=false;$('save-food').textContent='更新标签并加入当前搭配';$('custom-name').focus();
    $('custom-status').textContent='修改只用于你的食物库和当前搭配，其他已保存方案不变。';
  }
  function resetFoodForm(){$('custom-food-form').reset();$('custom-id').value='';$('cancel-food-edit').hidden=true;$('save-food').textContent=A.config.loggedIn?'保存并加入搭配':'加入当前搭配';}
  async function deleteFood(f){
    if(busy||!confirm('从我的食物库删除“'+f.name+'”？已有方案的标签快照会保留。'))return;
    if(!A.config.loggedIn){A.setLibrary({...A.library,foods:A.library.foods.filter(x=>x.id!==f.id)});renderPlans();return;}
    await perform({action:'food_delete',id:f.id},()=>{$('custom-status').textContent='已从个人食物库删除，已有方案不变。';},'custom-status');
  }
  $('custom-food-form').addEventListener('submit',async e=>{
    e.preventDefault();if(busy)return;
    const grams=Number($('custom-protein').value),energy=Number($('custom-energy').value),kcal=$('custom-energy-unit').value==='kj'?energy/4.184:energy;
    if(!Number.isFinite(grams)||!Number.isFinite(kcal)||grams<0||grams>100||kcal<0||kcal>900||kcal+5<grams*4){$('custom-status').textContent='请核对每100克的营养值和能量单位，热量不应低于蛋白质本身提供的能量。';return;}
    let id=$('custom-id').value;if(!id){const bytes=new Uint8Array(8);crypto.getRandomValues(bytes);id='c_'+Array.from(bytes,x=>x.toString(16).padStart(2,'0')).join('');}
    if(A.state.items.length>=12&&!A.state.items.some(i=>i.id===id)){$('custom-status').textContent='当前已有12种食物，请先移除一种再添加。';return;}
    const f={id,name:$('custom-name').value.trim(),state:$('custom-state').value.trim()||'按包装标签',protein:grams,kcal:Math.round(kcal*100)/100,category:'我的食物',unit:'g',unitGrams:1};
    if(!f.name||/[<>]/.test(f.name+f.state)){$('custom-status').textContent='请输入普通文字名称和称量状态。';return;}
    const apply=()=>{
      const s=clone(A.state);s.customFoods=(s.customFoods||[]).filter(x=>x.id!==f.id);s.customFoods.push(f);A.setState(s);
      if(!s.items.some(i=>i.id===f.id))A.addFood(f);A.dirty();resetFoodForm();renderPlans();
      $('custom-status').textContent=A.config.loggedIn?'已保存到我的食物，并加入当前搭配。':'已加入当前搭配，登录保存方案时会一并保存。';
    };
    if(A.config.loggedIn)await perform({action:'food_save',food:f},apply,'custom-status');
    else{A.setLibrary({...A.library,foods:[...A.library.foods.filter(x=>x.id!==id),f]});apply();}
  });
  $('cancel-food-edit').addEventListener('click',resetFoodForm);
  $('body-state').addEventListener('change',()=>{A.state.bodyState=$('body-state').value;direction();A.dirty();});
  $('apply-protein').addEventListener('click',()=>{A.state.factor=A.state.bodyState==='maintain'?.8:1.6;A.state.proteinMode='weight';A.state.mode='protein';A.renderAll();A.dirty();$('profile-status').textContent='已采用参考系数，可继续修改。';});
  for(const k of ['height','age','sex','activity','estimate-weight'])$(k).addEventListener('input',()=>{
    const e=$(k),numeric=['height','age','estimate-weight'].includes(k);A.state[k==='estimate-weight'?'weight':k]=numeric?(e.value!==''&&e.validity.valid?Number(e.value):null):e.value;
    if(k==='estimate-weight')A.renderAll();A.dirty();
  });
  $('weight').addEventListener('input',()=>{$('estimate-weight').value=A.state.weight??'';});
  $('estimate-calories').addEventListener('click',()=>{
    estimateValue=FoodMath.estimate(A.state);
    if(!estimateValue){$('estimate-output').textContent='请填写有效的体重、身高、年龄，并选择性别和活动量。';return;}
    if(estimateValue.calories<1200||estimateValue.calories>6000){$('estimate-output').textContent='估算值超出本工具的自动填入范围，请核对输入或直接填写已有目标。';return;}
    A.state.calorieTarget=estimateValue.calories;A.state.mode='kcal';A.renderAll();A.dirty();
    $('estimate-output').textContent='估算维持量约 '+Math.round(estimateValue.maintenance)+' 千卡；已按所选方向填入 '+estimateValue.calories+' 千卡，可修改。';
  });
  $('save-profile').addEventListener('click',async()=>{
    if(!personalValid()){$('profile-status').textContent='请先检查个人参数和目标。';return;}
    await perform({action:'profile',profile:profileState()},()=>{$('profile-status').textContent='个人设置已保存；已有方案不变。';},'profile-status');
  });
  $('apply-profile').addEventListener('click',()=>{
    if(!A.library.profile||busy)return;
    A.setState({...A.state,...clone(A.library.profile)});syncPersonal();A.dirty();$('profile-status').textContent='已用最新个人设置重新计算，保存修改后才会更新此方案。';
  });
  $('plan-picker').addEventListener('change',()=>loadPlan($('plan-picker').value));$('new-plan').addEventListener('click',()=>loadPlan(''));
  $('plan-name').addEventListener('input',()=>{changed=true;});$('save-new-plan').addEventListener('click',()=>save(true));
  $('delete-plan').addEventListener('click',async()=>{
    if(!A.activeId||busy||!confirm('删除这套已保存方案？当前搭配仍保留在页面中。'))return;
    await perform({action:'plan_delete',id:A.activeId},()=>{A.activeId='';changed=true;$('save-status').textContent='方案已删除，当前搭配仍可另存。';});
  });
  $('delete-all').addEventListener('click',async()=>{
    if(busy||!confirm('删除账户中的全部个人设置、自定义食物和方案？此操作无法撤销。'))return;
    await perform({action:'clear'},()=>{A.activeId='';A.setState(A.blank());$('plan-name').value='';syncPersonal();setClean();$('save-status').textContent='所有工具数据已删除。';});
  });
  $('reload-library').addEventListener('click',async()=>{if(busy)return;busy=true;try{await request();renderPlans();$('reload-library').hidden=true;$('save-status').textContent='已载入最新的保存列表，本页尚未保存的搭配保留。';}catch(e){$('save-status').textContent=e.message;}finally{busy=false;}});
  const help=$('goal-help'), helpOpen=$('goal-help-open');
  helpOpen.addEventListener('click',()=>{help.showModal();document.body.classList.add('goal-help-active');});
  $('goal-help-close').addEventListener('click',()=>help.close());
  help.addEventListener('close',()=>{document.body.classList.remove('goal-help-active');helpOpen.focus({preventScroll:true});});
  help.addEventListener('click',e=>{const r=help.getBoundingClientRect();if(e.target===help&&(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom))help.close();});
  window.FoodWorkspace={save,syncPersonal,changed(){changed=true;}};
  $('plan-name').value=A.library.plans.find(p=>p.id===A.activeId)?.name||'';
  syncPersonal();renderPlans();resetFoodForm();setClean();
})();

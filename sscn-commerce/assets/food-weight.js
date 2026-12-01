(function(){
  'use strict';
  const A=window.FoodApp,M=window.WeightMath,$=id=>document.getElementById(id);
  let log=A.config.weightLog,busy=false,editing='',visible=20,points=[],selected=-1;
  const draftKey='sscn-weight-login-draft-v1';
  const today=()=>{const d=new Date();return [d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-');};
  const number=n=>n.toFixed(1),short=d=>d.slice(5).replace('-','/');
  function node(tag,text){const e=document.createElement(tag);if(text!==undefined)e.textContent=text;return e;}
  function button(text,fn){const b=node('button',text);b.type='button';b.className='text-button';b.addEventListener('click',fn);return b;}
  function setBusy(v){busy=v;$('weight-form').querySelectorAll('input,button').forEach(e=>e.disabled=v);$('weight-date').disabled=v||!!editing;$('weight-clear').disabled=v;$('weight-reload').disabled=v;}
  function resetForm(){editing='';$('weight-date').disabled=false;$('weight-date').max=today();$('weight-date').value=today();$('weight-kg').value='';$('weight-cancel').hidden=true;$('weight-save').textContent=A.config.loggedIn?'保存记录':'登录保存记录';}
  async function request(payload){
    const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),15000);
    try{
      const r=await fetch(A.config.weightApi,{method:payload?'POST':'GET',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':A.config.nonce},body:payload?JSON.stringify({...payload,revision:log.revision,offset:new Date().getTimezoneOffset()}):undefined,signal:controller.signal});
      const data=await r.json();
      if(!r.ok){if(r.status===409)$('weight-reload').hidden=false;throw new Error(r.status===401||r.status===403?'登录已过期，请刷新页面后重新登录。':data.message||'暂时无法保存，请重试。');}
      log=data.log;render();return true;
    }finally{clearTimeout(timer);}
  }
  async function perform(payload,done){
    if(busy)return;setBusy(true);$('weight-status').textContent=payload?'正在保存…':'正在刷新…';
    try{await request(payload);done();}catch(e){$('weight-status').textContent=e.name==='AbortError'?'连接超时，请重试。':e.message;}finally{setBusy(false);}
  }
  function edit(entry){if(busy)return;editing=entry.date;$('weight-date').value=entry.date;$('weight-date').disabled=true;$('weight-kg').value=entry.kg;$('weight-cancel').hidden=false;$('weight-save').textContent='保存修改';$('weight-status').textContent='正在修改 '+entry.date+' 的记录。';$('weight-form').scrollIntoView({behavior:'smooth',block:'center'});$('weight-kg').focus({preventScroll:true});}
  function history(){
    const entries=[...log.entries].reverse();$('weight-records').replaceChildren();
    for(const e of entries.slice(0,visible)){
      const row=node('div');row.className='weight-record';const label=node('span',e.date);label.append(node('strong',number(e.kg)+' kg'));row.append(label,
        button('修改',()=>edit(e)),button('删除',()=>{if(busy||!confirm('删除 '+e.date+' 的体重记录？'))return;perform({action:'delete',date:e.date},()=>{if(editing===e.date)resetForm();$('weight-status').textContent='记录已删除，移动平均已重新计算。';});}));
      $('weight-records').append(row);
    }
    $('weight-more').hidden=entries.length<=visible;
  }
  function detail(index){
    if(!points.length)return;selected=Math.max(0,Math.min(points.length-1,index));const p=points[selected];
    $('weight-point').textContent=p.date+' · 称重 '+(p.kg===null?'未记录':number(p.kg)+' kg')+' · 7日平均 '+(p.average===null?'暂无数据':number(p.average)+' kg（'+p.count+'/7天）');
    const svg=$('weight-chart').querySelector('svg'),marker=svg?.querySelector('[data-cursor]');
    if(marker){const x=48+selected*Number(svg.dataset.plotWidth)/Math.max(1,points.length-1);marker.setAttribute('x1',x);marker.setAttribute('x2',x);marker.style.display='';}
  }
  function chart(){
    const holder=$('weight-chart');holder.replaceChildren();points=M.series(log.entries,today(),Number($('weight-range').value));selected=-1;
    const values=points.flatMap(p=>[p.kg,p.average]).filter(v=>v!==null);
    if(!values.length){holder.append(node('p','所选时间范围内暂无记录。'));$('weight-point').textContent='';return;}
    const ns='http://www.w3.org/2000/svg';
    function svgNode(tag,attrs={},text){const n=document.createElementNS(ns,tag);for(const [k,v]of Object.entries(attrs))n.setAttribute(k,String(v));if(text!==undefined)n.textContent=text;return n;}
    const width=Math.max(260,Math.min(640,holder.clientWidth)),right=width-12,plotWidth=width-60;
    const svg=svgNode('svg',{'data-plot-width':plotWidth,viewBox:'0 0 '+width+' 246',role:'img',tabindex:0,'aria-label':'体重曲线：浅色点是实际称重，绿色线是7日移动平均。左右箭头查看每天的数值。','aria-describedby':'weight-point'});
    const lo=Math.min(...values),hi=Math.max(...values),pad=Math.max(.4,(hi-lo)*.15),min=lo-pad,max=hi+pad;
    const x=i=>48+i*plotWidth/(points.length-1),y=v=>18+(max-v)/(max-min)*188;
    for(let i=0;i<=4;i++){const val=min+(max-min)*i/4,py=y(val);svg.append(svgNode('line',{x1:48,x2:right,y1:py,y2:py,stroke:'#dce3d9','stroke-width':1}),svgNode('text',{x:40,y:py+4,'text-anchor':'end',fill:'#62716a','font-size':12},number(val)));}
    svg.append(svgNode('text',{x:12,y:12,fill:'#62716a','font-size':11},'kg'));
    for(const i of [0,Math.floor((points.length-1)/2),points.length-1])svg.append(svgNode('text',{x:x(i),y:232,'text-anchor':i===0?'start':i===points.length-1?'end':'middle',fill:'#62716a','font-size':12},short(points[i].date)));
    let path='',continuing=false;
    points.forEach((p,i)=>{if(p.average===null){continuing=false;return;}path+=(continuing?' L':' M')+x(i)+','+y(p.average);continuing=true;});
    svg.append(svgNode('path',{d:path,fill:'none',stroke:'#234f42','stroke-width':3,'stroke-linejoin':'round','stroke-linecap':'round'}));
    points.forEach((p,i)=>{if(p.kg!==null)svg.append(svgNode('circle',{cx:x(i),cy:y(p.kg),r:4,fill:'#a3b4a9'}));if(p.average!==null)svg.append(svgNode('circle',{cx:x(i),cy:y(p.average),r:2.3,fill:'#234f42'}));});
    svg.append(svgNode('line',{'data-cursor':1,x1:0,x2:0,y1:18,y2:206,stroke:'#63785e','stroke-dasharray':'3 4',style:'display:none'}));
    svg.addEventListener('click',e=>{const pt=svg.createSVGPoint();pt.x=e.clientX;pt.y=e.clientY;const local=pt.matrixTransform(svg.getScreenCTM().inverse());detail(Math.round((local.x-48)/plotWidth*(points.length-1)));});
    svg.addEventListener('keydown',e=>{if(e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();detail((selected<0?points.length-1:selected)+(e.key==='ArrowLeft'?-1:1));}else if(e.key==='Home'||e.key==='End'){e.preventDefault();detail(e.key==='Home'?0:points.length-1);}});
    holder.append(svg);$('weight-point').textContent='点击曲线查看对应日期，键盘可用左右箭头切换。';
  }
  function render(){
    $('weight-date').max=today();const has=log.entries.length>0;$('weight-empty').hidden=has;$('weight-results').hidden=!has;
    $('weight-empty').textContent=A.config.loggedIn?'记录后，这里会显示体重曲线和7日移动平均线。':'登录后可保存体重，查看自己的7日移动平均曲线。';
    if(!has){history();return;}
    const latest=log.entries[log.entries.length-1],avg=M.series(log.entries,today(),1)[0];
    $('weight-last').textContent=number(latest.kg)+' kg';$('weight-last-date').textContent=latest.date;
    $('weight-average').textContent=avg.average===null?'—':number(avg.average)+' kg';$('weight-coverage').textContent=avg.count?'最近7天已记录 '+avg.count+' 天':'最近7天暂无记录';$('weight-use').hidden=avg.average===null||!!A.config.diaryApi&&document.body.classList.contains('diary-page');
    chart();history();
  }
  $('weight-form').addEventListener('submit',e=>{
    e.preventDefault();if(busy)return;$('weight-date').max=today();
    const date=$('weight-date').value,kg=Number($('weight-kg').value);
    if(M.day(date)===null||date>today()||!$('weight-kg').validity.valid||!Number.isFinite(kg)||kg<20||kg>300){$('weight-status').textContent='请检查日期和体重。';return;}
    if(!A.config.loggedIn){try{sessionStorage.setItem(draftKey,JSON.stringify({date,kg,at:Date.now()}));}catch(_){}A.login();return;}
    const existing=log.entries.find(r=>r.date===date);
    if(existing&&!editing&&!confirm(date+' 已有 '+number(existing.kg)+' kg 的记录，替换为 '+number(kg)+' kg 吗？'))return;
    perform({action:'save',date,kg},()=>{resetForm();$('weight-status').textContent=date+' · '+number(kg)+' kg 已保存。';});
  });
  $('weight-cancel').addEventListener('click',()=>{if(!busy){resetForm();$('weight-status').textContent='';}});
  $('weight-range').addEventListener('change',chart);
  $('weight-more').addEventListener('click',()=>{visible+=20;history();});
  $('weight-reload').addEventListener('click',()=>perform(null,()=>{$('weight-reload').hidden=true;$('weight-status').textContent='已刷新记录，可继续保存你的输入。';}));
  $('weight-clear').addEventListener('click',()=>{if(busy||!confirm('删除全部体重记录？此操作无法撤销。'))return;perform({action:'clear'},()=>{resetForm();$('weight-status').textContent='体重记录已全部删除。';});});
  $('weight-use').addEventListener('click',()=>{const avg=M.series(log.entries,today(),1)[0];if(avg.average===null)return;A.state.weight=Math.round(avg.average*10)/10;A.renderAll();window.FoodWorkspace.syncPersonal();A.dirty();$('weight-use-status').textContent='当前计算体重已更新为 '+number(A.state.weight)+' kg。直接填写的目标不变；如需保留，请保存个人设置或方案。';});
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)render();});
  let resizeTimer;window.addEventListener('resize',()=>{clearTimeout(resizeTimer);resizeTimer=setTimeout(()=>{if(log.entries.length)chart();},100);});
  resetForm();render();
  if(A.config.loggedIn)try{const d=JSON.parse(sessionStorage.getItem(draftKey)||'null');sessionStorage.removeItem(draftKey);if(d&&d.at<=Date.now()&&Date.now()-d.at<1800000&&M.day(d.date)!==null&&d.date<=today()&&typeof d.kg==='number'&&d.kg>=20&&d.kg<=300){$('weight-date').value=d.date;$('weight-kg').value=d.kg;$('weight-status').textContent='已带回登录前的输入，点击保存记录即可。';}}catch(_){}
})();

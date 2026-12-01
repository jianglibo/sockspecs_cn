(function(){
'use strict';
const D=window.FoodDiary,$=id=>document.getElementById(id),C=D.config;
const node=(tag,text)=>{const e=document.createElement(tag);if(text!==undefined)e.textContent=text;return e;};
const uid=()=>crypto.randomUUID?crypto.randomUUID():[8,4,4,4,12].map(n=>Array.from(crypto.getRandomValues(new Uint8Array(n/2)),v=>v.toString(16).padStart(2,'0')).join('')).join('-');
let media=null,working=false,pending=null,review=[],reviewDate=null,externalSave=null;
const sessionKey='sscn-food-ai-pending';
function status(s){$('ai-status').textContent=s;}
function locked(v){working=v;for(const id of ['ai-submit','ai-image','ai-camera','ai-voice','intake-search','ai-save','ai-discard','intake-manual'])$(id).disabled=v;$('ai-submit').textContent=v?'识别中…':'识别';$('ai-review').querySelectorAll('input,select,button').forEach(e=>e.disabled=v);reviewLocks.forEach(sync=>sync());}
function allowed(){if(!C.loggedIn){status('登录后可以使用 AI 识别，食物库搜索不受影响。');const b=node('button','登录');b.type='button';b.addEventListener('click',D.login);$('ai-status').append(b);return false;}if(!C.aiEnabled){status('AI 暂未开放，可以先搜索食物库。');return false;}return true;}
function remember(v){pending=v;try{v?sessionStorage.setItem(sessionKey,JSON.stringify(v)):sessionStorage.removeItem(sessionKey);}catch(_){}$('ai-recover').hidden=!v;}
async function fetchAI(url,body){const ctrl=new AbortController(),timer=setTimeout(()=>ctrl.abort(),55000);try{const r=await fetch(url,{method:body?'POST':'GET',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':C.nonce},body:body?JSON.stringify(body):undefined,signal:ctrl.signal});const d=await r.json();if(!r.ok){const e=new Error(r.status===401||r.status===403?'登录已过期，请刷新页面重新登录。':d.message||'识别失败，请稍后重试。');e.http=r.status;throw e;}return d;}finally{clearTimeout(timer);}}
let photoViewer=null,photoReturn=null,photoBackground=[];
function closePhoto(){
 if(!photoViewer||photoViewer.hidden)return;
 photoViewer.hidden=true;photoViewer.querySelector('img').removeAttribute('src');
 for(const {el,inert,aria} of photoBackground){el.inert=inert;if(aria===null)el.removeAttribute('aria-hidden');else el.setAttribute('aria-hidden',aria);}photoBackground=[];
 if(photoReturn?.isConnected)photoReturn.focus({preventScroll:true});
}
function openPhoto(trigger){
 if(!media)return;
 if(!photoViewer){
  photoViewer=node('div');photoViewer.className='food-photo-viewer';photoViewer.hidden=true;photoViewer.setAttribute('role','dialog');photoViewer.setAttribute('aria-modal','true');photoViewer.setAttribute('aria-label','查看食物照片');
  const toolbar=node('div');toolbar.className='food-photo-toolbar';
  const zoom=node('button','放大细节'),close=node('button','关闭');zoom.type=close.type='button';close.setAttribute('aria-label','关闭照片');
  const viewport=node('div');viewport.className='food-photo-viewport';const img=node('img');img.alt='上传的食物照片';viewport.append(img);toolbar.append(zoom,close);photoViewer.append(toolbar,viewport);document.body.append(photoViewer);
  close.addEventListener('click',closePhoto);viewport.addEventListener('click',e=>{if(e.target===viewport)closePhoto();});
  zoom.addEventListener('click',()=>{const expanded=viewport.classList.toggle('is-zoomed');zoom.textContent=expanded?'适合屏幕':'放大细节';zoom.setAttribute('aria-pressed',String(expanded));viewport.scrollTop=viewport.scrollLeft=0;});
  document.addEventListener('keydown',e=>{if(photoViewer.hidden)return;if(e.key==='Escape'){e.preventDefault();e.stopImmediatePropagation();closePhoto();}else if(e.key==='Tab'){e.preventDefault();e.stopImmediatePropagation();(document.activeElement===close?zoom:close).focus();}},true);
 }
 photoReturn=trigger;photoBackground=[...document.body.children].filter(el=>el!==photoViewer).map(el=>({el,inert:el.inert,aria:el.getAttribute('aria-hidden')}));
 for(const {el} of photoBackground){el.inert=true;el.setAttribute('aria-hidden','true');}
 photoViewer.inert=false;photoViewer.removeAttribute('aria-hidden');photoViewer.hidden=false;photoViewer.querySelector('img').src=media;
 photoViewer.querySelector('.food-photo-viewport').classList.remove('is-zoomed');const zoom=photoViewer.querySelector('button');zoom.textContent='放大细节';zoom.setAttribute('aria-pressed','false');photoViewer.querySelector('[aria-label="关闭照片"]').focus({preventScroll:true});
}
function resetMedia(){closePhoto();media=null;$('ai-media-preview').replaceChildren();$('ai-media-preview').hidden=true;}
function showMedia(data){closePhoto();media=data;const box=$('ai-media-preview');box.hidden=false;box.replaceChildren();const img=node('img');img.src=data;img.alt='待识别的照片';const preview=node('button');preview.type='button';preview.className='food-photo-thumb';preview.setAttribute('aria-label','放大查看食物照片');preview.setAttribute('aria-haspopup','dialog');preview.append(img,node('span','点击放大'));preview.addEventListener('click',()=>openPhoto(preview));const b=node('button','移除图片');b.type='button';b.className='text-button';b.addEventListener('click',resetMedia);box.append(preview,b);}
async function imageFile(file){if(!file)return;if(file.size>20000000){status('图片过大，请选择20MB以内的照片。');return;}try{const blobURL=URL.createObjectURL(file),img=new Image();try{img.src=blobURL;await img.decode();const scale=Math.min(1,1280/Math.max(img.width,img.height));const canvas=document.createElement('canvas');canvas.width=Math.round(img.width*scale);canvas.height=Math.round(img.height*scale);const ctx=canvas.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(img,0,0,canvas.width,canvas.height);showMedia(canvas.toDataURL('image/jpeg',.82));status('图片已准备好，可以补充份量，再点击识别。');D.dirty(true);}finally{URL.revokeObjectURL(blobURL);}}catch(_){status('浏览器无法读取这张图片，请使用 JPG、PNG 或截图。');}}
for(const [button,input]of [['ai-image','ai-image-file'],['ai-camera','ai-camera-file']]){$(button).addEventListener('click',()=>{if(allowed()&&!working)$(input).click();});$(input).addEventListener('change',()=>{imageFile($(input).files[0]);$(input).value='';});}
function accept(result,meta){
 remember(null);externalSave=meta.onSave||null;
 if(meta.kind==='audio'){$('intake-search').value=result.text||'';$('intake-search').dispatchEvent(new Event('input'));D.dirty(true);status('语音已转成文字，核对后点击识别。');return;}
 $('intake-form').hidden=true;review=(result.items||[]).map(e=>({...e,time:e.time||D.clock(),aiNote:e.aiNote||e.note||''}));reviewDate=meta.date;drawReview(result.message||'请核对食物和实际份量。估算值可修改。');status(review.length?'识别完成，尚未记入当天。':result.message||'没有识别出食物，请补充描述。');D.dirty(review.length>0);if(review.length)window.FoodPanels.reveal('ai-review');
}
async function submit(kind,text,mediaData){
 if(working||!allowed())return;
 if(review.length&&!confirm('放弃尚未保存的识别结果，重新识别？'))return;
 if(pending&&!confirm('上次识别可能仍在处理。建议先查看上次结果，确定要重新识别吗？'))return;
 const meta={requestId:uid(),kind,date:D.date(),at:Date.now()};remember(meta);locked(true);status(kind==='audio'?'正在转成文字…':'正在识别食物和份量…');
 try{accept(await fetchAI(C.aiApi,{requestId:meta.requestId,kind,text,media:mediaData||''}),meta);}
 catch(e){status(e.name==='AbortError'?'等待超时，可能仍在处理。请点“查看上次识别结果”，无需重复识别。':e.message);if(e.http&&e.http!==409){remember(null);}if(e.http===402){const b=node('button','查看余额与充值');b.type='button';b.className='text-button';b.addEventListener('click',()=>window.FoodPanels.open('wallet'));$('ai-status').append(b);}}
 finally{locked(false);updateSave();window.FoodWallet?.refresh();}
}
$('ai-submit').addEventListener('click',()=>{const text=$('intake-search').value.trim();if(!text&&!media){status('请输入吃了什么，或者选择一张照片。');return;}submit(media?'image':'text',text,media);});
$('ai-recover').addEventListener('click',async()=>{if(!pending||working)return;locked(true);try{const url=new URL(C.aiResultApi,location.href);url.searchParams.set('requestId',pending.requestId);const d=await fetchAI(url);if(d.status==='complete'&&d.result)accept(d.result,pending);else if(d.status==='pending')status('请求还在处理，稍后再查看。');else{remember(null);status('没有可恢复的识别结果，可以重新识别。');}}catch(e){status(e.message);}finally{locked(false);}});
function field(label,value,type,change){const l=node('label',label),i=node('input');i.type=type;i.value=value??'';if(type==='number'){i.min='0';i.max=label.includes('蛋白质')?'500':label.includes('重量')?'10000':'10000';i.step='any';i.inputMode='decimal';}else i.maxLength=100;i.addEventListener('input',()=>change(i.value));l.append(i);return {l,i};}
let reviewLocks=[];
function drawReview(message){
 const box=$('ai-review-items');box.replaceChildren();reviewLocks=[];$('ai-review').hidden=!review.length;
 $('ai-review-message').textContent=(reviewDate?'记录日期：'+reviewDate+'。':'')+message;
 for(const e of review){
  e._original=e._original||{name:e.name,amount:e.amount,kcal:e.kcal,protein:e.protein};
  const reference=e.source==='reference'&&!!e.food;
  const row=node('article');row.className='ai-food-card';
  const top=node('div');top.className='weight-heading';const badge=node('small');top.append(node('strong',e.name),badge);row.append(top);
  let quantity=null,units=null,unit=e.portion?.unit||'g';
  const markManual=()=>{e.nutritionMode='manual';sync();updateTotal();D.dirty(true);};
  const name=field('食物',e.name,'text',v=>{e.name=v;if(reference)markManual();});
  const amount=field('份量 / 说明',e.amount,'text',v=>{e.amount=v;});
  row.append(name.l,amount.l);
  const grid=node('div');grid.className='field-grid';
  const kcal=field('热量（千卡）',e.kcal,'number',v=>{e.kcal=v===''?null:Number(v);markManual();});
  const protein=field('蛋白质（g）',e.protein,'number',v=>{e.protein=v===''?null:Number(v);markManual();});grid.append(kcal.l,protein.l);
  const recalc=()=>{
   if(e.nutritionMode==='manual'||working||!reference)return;
   const q=Number(quantity.i.value);e.portion={quantity:q,unit};e.grams=window.FoodPortions.grams(e.food,q,unit);
   e.kcal=Number.isFinite(e.grams)?Math.round(e.food.kcal*e.grams)/100:null;e.protein=Number.isFinite(e.grams)?Math.round(e.food.protein*e.grams)/100:null;
   e.amount=Number.isFinite(e.grams)?window.FoodPortions.label(e.food,q,unit):'';
   kcal.i.value=e.kcal??'';protein.i.value=e.protein??'';amount.i.value=e.amount;updateTotal();
  };
  if(reference){
   amount.i.readOnly=true;const p=window.FoodPortions.config(e.food);
   quantity=field('这次吃了多少',e.portion?.quantity??e.grams,'number',recalc);quantity.i.min='0.1';
   units=node('select');units.setAttribute('aria-label','份量单位');
   for(const u of [...new Set([p.unit,'g'])]){const o=node('option',u==='g'?'克':u==='ml'?'毫升':u);o.value=u;units.append(o);}units.value=unit;
   units.addEventListener('change',()=>{if(e.nutritionMode==='manual'||working)return;const g=e.grams;unit=units.value;quantity.i.value=Number.isFinite(g)?Math.round(g/(unit==='g'?1:p.gramsPerUnit)*1000)/1000:'';recalc();});
   quantity.l.append(units);row.append(quantity.l);
  }
  row.append(grid);
  const help=node('p','已手动调整，数量不再参与计算。');help.className='help';
  const reset=node('button','恢复自动计算');reset.type='button';reset.className='text-button';
  reset.addEventListener('click',()=>{if(working)return;e.nutritionMode='auto';
   if(reference){e.name=e.food.name;name.i.value=e.name;recalc();}
   else{Object.assign(e,e._original);name.i.value=e.name;amount.i.value=e.amount;kcal.i.value=e.kcal??'';protein.i.value=e.protein??'';}
   sync();updateTotal();D.dirty(true);
  });
  function sync(){const manual=e.nutritionMode==='manual';badge.textContent=manual?'手动调整':e.basis==='database'?'食物库':e.basis==='label'?'包装标签识别':'AI 估算';help.hidden=!manual;reset.hidden=!manual;reset.disabled=working;if(quantity){quantity.i.disabled=working||manual;units.disabled=working||manual;}amount.i.disabled=working||manual;}
  row.append(help,reset);reviewLocks.push(sync);sync();
  if(e.note)row.append(node('p',e.note));
  const remove=node('button','移除');remove.type='button';remove.className='text-button';remove.addEventListener('click',()=>{review=review.filter(x=>x!==e);drawReview(message);});row.append(remove);box.append(row);
 }
 updateTotal();updateSave();
}
function updateTotal(){
 $('ai-review-total').hidden=review.length<2;
 const valid=v=>Number.isFinite(v)&&v>=0;
 const kcal=review.map(e=>e.kcal),protein=review.map(e=>e.protein),known=protein.filter(valid);
 const sum=values=>Number(values.reduce((a,b)=>a+b,0).toFixed(1)).toLocaleString('zh-CN',{maximumFractionDigits:1});
 $('ai-total-kcal').textContent=kcal.every(valid)?'约 '+sum(kcal)+' 千卡':'热量待核对';
 const invalid=protein.some(v=>v!==null&&!valid(v));
 $('ai-total-protein').textContent=invalid?'蛋白质待核对':!known.length?'蛋白质未填写':known.length<protein.length?'蛋白质已知 '+sum(known)+' g（部分未填）':'蛋白质 '+sum(known)+' g';
}
function updateSave(){const mismatch=reviewDate!==D.date();$('ai-save').disabled=working||mismatch;$('ai-save').textContent=mismatch?'请先切回 '+reviewDate:'全部记入 '+reviewDate;}
document.addEventListener('food-diary-render',updateSave);
$('ai-discard').addEventListener('click',()=>{review=[];$('ai-review').hidden=true;D.dirty(false);status('已放弃，未记入当天。');});
$('ai-save').addEventListener('click',async()=>{
 if(working||!review.length||!D.ready()||reviewDate!==D.date())return;
 for(const e of review)if(!e.name.trim()||!Number.isFinite(e.kcal)||e.kcal<0||e.kcal>10000||(e.source==='reference'&&(!Number.isFinite(e.grams)||e.grams<=0||e.grams>10000))||(e.protein!==null&&(!Number.isFinite(e.protein)||e.protein<0||e.protein>500||e.kcal+5<e.protein*4))){status('请核对每项食物的份量和数值。');return;}
 locked(true);const entries=review.map(({food,note,basis,_original,...e})=>e);
 try{const ok=externalSave?await externalSave(entries):await D.perform({action:'entries_save',date:reviewDate,entries});if(ok){review=[];$('ai-review').hidden=true;resetMedia();$('intake-search').value='';D.resetEntry();D.dirty(false);status('已记入 '+reviewDate+'。');window.FoodPanels.close(true);$('diary-status').textContent='已记入 '+reviewDate+'。';}}
 finally{locked(false);updateSave();window.FoodWallet?.refresh();}
});
window.FoodAI={reviewChat:(result,date,onSave)=>accept(result,{kind:"text",date,onSave})};
// Browser capture -> PCM WAV; server independently verifies actual duration and size.
async function wav(blob,ctx){const audio=await ctx.decodeAudioData(await blob.arrayBuffer());const rate=16000,len=Math.min(960000,Math.floor(audio.duration*rate)),out=new ArrayBuffer(44+len*2),v=new DataView(out);const text=(at,s)=>{for(let j=0;j<s.length;j++)v.setUint8(at+j,s.charCodeAt(j));};text(0,'RIFF');v.setUint32(4,36+len*2,true);text(8,'WAVEfmt ');v.setUint32(16,16,true);v.setUint16(20,1,true);v.setUint16(22,1,true);v.setUint32(24,rate,true);v.setUint32(28,rate*2,true);v.setUint16(32,2,true);v.setUint16(34,16,true);text(36,'data');v.setUint32(40,len*2,true);const channels=Array.from({length:audio.numberOfChannels},(_,i)=>audio.getChannelData(i));for(let i=0;i<len;i++){const at=i*audio.sampleRate/rate,a=Math.floor(at),b=Math.min(a+1,audio.length-1);let s=0;for(const c of channels)s+=c[a]+(c[b]-c[a])*(at-a);s=Math.max(-1,Math.min(1,s/channels.length));v.setInt16(44+i*2,s<0?s*32768:s*32767,true);}return new Promise((resolve,reject)=>{const r=new FileReader();r.onload=()=>resolve(r.result);r.onerror=reject;r.readAsDataURL(new Blob([out],{type:'audio/wav'}));});}
const nativeVoice=window.FoodWechatVoice(C);
if(nativeVoice&&C.loggedIn&&C.aiEnabled)nativeVoice.prepare().catch(()=>{});
const voice=window.FoodHoldRecord({
 native:nativeVoice,onText:text=>{ $('intake-search').value=text;$('intake-search').dispatchEvent(new Event('input'));D.dirty(true);status('语音已转成文字，核对后点击识别。'); },
 button:$('ai-voice'),status,allowed,busy:()=>working,
 encode:wav,submit:data=>submit('audio','',data),
 setBusy:v=>{for(const id of ['ai-submit','ai-image','ai-camera','intake-search','ai-save','ai-discard','intake-manual','ai-recover'])$(id).disabled=v||working;if(!v)updateSave();}
});
document.addEventListener('food-panel-beforeclose',e=>{if(e.detail.name==='intake'){voice.cancel();if(working||voice.busy()){e.preventDefault();status('正在处理，请稍候。');}}});
try{const p=JSON.parse(sessionStorage.getItem(sessionKey)||'null');if(p&&C.loggedIn&&Date.now()-p.at<86400000){remember(p);status('有一条尚未确认的识别请求，可查看上次结果。');}}catch(_){}
})();

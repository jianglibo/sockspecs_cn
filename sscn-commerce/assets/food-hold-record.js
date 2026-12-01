(function(root){
'use strict';
// One gesture owns one stream. Late permission results can never revive a released gesture.
root.FoodHoldRecord=function({button,status,allowed,busy,encode,submit,setBusy,native=null,onText}){
 let active=null,processing=false,permissionReady=false;
 const idle='按住说话';
 const cancelZone=document.createElement('div');cancelZone.className='voice-cancel-zone';cancelZone.hidden=true;cancelZone.setAttribute('aria-hidden','true');document.body.append(cancelZone);
 function gesture(on){
  document.documentElement.classList.toggle('voice-holding',on);
  if(!on){cancelZone.hidden=true;return;}
  root.getSelection?.()?.removeAllRanges();
  // Make room above the button if the sheet has been scrolled while editing.
  const body=button.closest('.tool-sheet-body');let r=button.getBoundingClientRect();
  if(body&&r.top<170){body.scrollTop=Math.max(0,body.scrollTop-(170-r.top));r=button.getBoundingClientRect();}
  const width=Math.min(220,root.innerWidth-24),left=Math.max(12,Math.min(root.innerWidth-width-12,r.left+r.width/2-width/2));
  cancelZone.style.width=width+'px';cancelZone.style.left=left+'px';cancelZone.style.top=Math.max(8,r.top-144)+'px';
  cancelZone.textContent='拖到这里取消';cancelZone.classList.remove('is-active');cancelZone.hidden=false;
 }
 function zoneState(s){cancelZone.classList.toggle('is-active',!!s?.cancel);cancelZone.textContent=s?.cancel?'松开取消录音':'拖到这里取消';}
 function paint(s){zoneState(s);button.textContent=s? (s.cancel?'松开取消':`松开识别 ${Math.floor((Date.now()-s.started)/1000)}s`):idle;button.classList.toggle('is-recording',!!s);button.classList.toggle('is-cancelling',!!s?.cancel);}
 function tracks(s){s.stream?.getTracks().forEach(t=>t.stop());s.stream=null;}
 function clean(s){clearTimeout(s.timer);clearInterval(s.tick);tracks(s);s.ctx?.close().catch(()=>{});if(active===s){active=null;gesture(false);paint(null);setBusy(false);}}
 function finish(cancel=false,message=''){
  const s=active;if(!s?.held)return;
  s.held=false;gesture(false);s.cancel=s.cancel||cancel;if(s.cancel)s.discard=true;
  clearTimeout(s.timer);clearInterval(s.tick);
  if(s.rec&&(s.rec.state==='recording'||s.rec.state==='starting')){
   s.discard=s.cancel||!s.started||Date.now()-s.started<600;
   if(s.discard)status(message||(s.cancel?'已取消录音。':'录音太短，请按住按钮说话。'));
   else status('正在转成文字…');
   processing=true;setBusy(true);s.rec.stop();tracks(s);paint(null);
  }else{clean(s);if(message)status(message);}
 }
 async function begin(key,x,y){
  if(active||processing||busy()||!allowed())return;
  if(native&&!native.ready()){status('正在准备微信录音…');native.prepare().then(()=>status('微信录音已准备好，请按住说话。')).catch(e=>status(e.message));return;}
  if(!native&&(!navigator.mediaDevices?.getUserMedia||!root.MediaRecorder)){status('此浏览器不支持录音，可以使用手机键盘的语音输入。');return;}
  const s={key,x,y,held:true,cancel:false,started:0,stream:null,ctx:null,rec:null};active=s;
  gesture(true);button.textContent='正在开启麦克风…';setBusy(true);
  try{
   if(!native){
    s.ctx=new(root.AudioContext||root.webkitAudioContext)();await s.ctx.resume();
    let granted=permissionReady;
    if(!granted){try{granted=(await navigator.permissions?.query({name:'microphone'}))?.state==='granted';}catch(_){}}
    if(active!==s||!s.held)return;
    const stream=await navigator.mediaDevices.getUserMedia({audio:true});
    if(active!==s||!s.held){stream.getTracks().forEach(t=>t.stop());permissionReady=true;return;}
    s.stream=stream;permissionReady=true;
    if(!granted){clean(s);status('已允许麦克风，请重新按住说话。');return;}
   }
   const type=native?'':['audio/webm;codecs=opus','audio/mp4','audio/webm'].find(x=>root.MediaRecorder.isTypeSupported(x));
   const rec=s.rec=native?native.create():new root.MediaRecorder(s.stream,type?{mimeType:type}:{}),chunks=[];
   rec.ondataavailable=e=>{if(e.data.size)chunks.push(e.data);};
   rec.onerror=()=>finish(true,'录音中断，请重新按住说话。');
   rec.onstop=async()=>{
    // Also handles an unexpected device stop, without submitting incomplete audio.
    if(s.held){s.discard=!(native&&s.started&&Date.now()-s.started>=58000&&!s.cancel);s.held=false;if(s.discard)status('录音已中断，请重新按住说话。');}
    if(rec.error){s.discard=true;status(rec.error);}
    processing=true;gesture(false);setBusy(true);tracks(s);clearTimeout(s.timer);clearInterval(s.tick);paint(null);
    try{if(!s.discard){if(native){status('正在转成文字…');await onText(await native.translate(rec.localId));}else{const data=await encode(new Blob(chunks,{type:rec.mimeType||type||'audio/webm'}),s.ctx);await submit(data);}}}
    catch(e){status(native?e.message:'无法读取这段录音，请重试或使用键盘语音输入。');}
    finally{clean(s);processing=false;setBusy(false);}
   };
   const requested=Date.now();
   const started=()=>{
    if(active!==s||!s.held){rec.stop();return;}
    // A slow first native start usually includes authorization UI: require a fresh hold.
    const warmup=native&&!permissionReady&&Date.now()-requested>800;permissionReady=true;
    s.started=Date.now();if(warmup){finish(true,'已允许麦克风，请重新按住说话。');return;}
    paint(s);status('松开识别，拖到上方区域取消。');
    s.tick=setInterval(()=>paint(s),1000);s.timer=setTimeout(()=>finish(false),native?59000:60000);
   };
   if(native)rec.onstart=started;
   rec.start();if(!native)started();
  }catch(_){const current=active===s;clean(s);if(current)status(native?'微信录音不可用，请刷新页面或使用键盘语音输入。':'未能开启麦克风，请允许录音权限，或使用手机键盘的语音输入。');}
 }
 function move(key,x,y){
  const s=active;if(!s?.held||s.key!==key)return;
  const r=cancelZone.getBoundingClientRect();
  // No distance-only cancellation: both coordinates must be inside the visible target.
  s.cancel=x>=r.left&&x<=r.right&&y>=r.top&&y<=r.bottom;
  zoneState(s);if(s.started)paint(s);
 }
 function release(key,cancel=false){if(active?.key===key)finish(cancel);}
 button.textContent=idle;button.setAttribute('aria-label','按住说话，松开识别，拖到上方区域取消；键盘可按 Escape 取消');
 button.addEventListener('click',e=>e.preventDefault());
 button.addEventListener('contextmenu',e=>e.preventDefault());
 // Some embedded browsers still perform touch selection/scroll despite Pointer Events.
 // Suppress native gestures only while this button owns a hold, never for normal editing.
 button.addEventListener('touchstart',e=>{if(root.PointerEvent&&e.touches.length===1)e.preventDefault();},{passive:false});
 document.addEventListener('touchmove',e=>{if(active?.held)e.preventDefault();},{passive:false,capture:true});
 document.addEventListener('selectstart',e=>{if(active?.held)e.preventDefault();},true);
 document.addEventListener('contextmenu',e=>{if(active?.held)e.preventDefault();},true);
 if(root.PointerEvent){
  button.addEventListener('pointerdown',e=>{if(e.isPrimary===false||e.button!==0)return;e.preventDefault();if(active||processing||busy())return;button.focus({preventScroll:true});button.setPointerCapture(e.pointerId);begin(e.pointerId,e.clientX,e.clientY);});
  button.addEventListener('pointermove',e=>{if(active?.held)e.preventDefault();move(e.pointerId,e.clientX,e.clientY);});
  button.addEventListener('pointerup',e=>{e.preventDefault();move(e.pointerId,e.clientX,e.clientY);release(e.pointerId);});
  button.addEventListener('pointercancel',e=>release(e.pointerId,true));
  button.addEventListener('lostpointercapture',e=>{if(active?.held)release(e.pointerId,true);});
 }else{
  // Older embedded browsers may still lack Pointer Events.
  let lastTouch=0;
  button.addEventListener('touchstart',e=>{e.preventDefault();lastTouch=Date.now();if(e.touches.length===1)begin('touch',e.touches[0].clientX,e.touches[0].clientY);},{passive:false});
  button.addEventListener('touchmove',e=>{e.preventDefault();if(e.touches.length===1)move('touch',e.touches[0].clientX,e.touches[0].clientY);else release('touch',true);},{passive:false});
  button.addEventListener('touchend',e=>{e.preventDefault();const t=e.changedTouches?.[0];if(t)move('touch',t.clientX,t.clientY);release('touch');},{passive:false});
  button.addEventListener('touchcancel',()=>release('touch',true));
  button.addEventListener('mousedown',e=>{if(e.button===0&&Date.now()-lastTouch>800){e.preventDefault();begin('mouse',e.clientX,e.clientY);}});
  root.addEventListener('mousemove',e=>move('mouse',e.clientX,e.clientY));root.addEventListener('mouseup',e=>{move('mouse',e.clientX,e.clientY);release('mouse');});
 }
 button.addEventListener('keydown',e=>{if(e.code==='Space'||e.code==='Enter'){e.preventDefault();if(!e.repeat)begin('key',0,0);}else if(e.key==='Escape')finish(true,'已取消录音。');});
 button.addEventListener('keyup',e=>{if(e.code==='Space'||e.code==='Enter'){e.preventDefault();release('key');}});
 button.addEventListener('blur',()=>{if(active?.key==='key')finish(true,'已取消录音。');});
 const interrupt=()=>{if(active?.held)finish(true,'录音已取消，请重新按住说话。');};
 root.addEventListener('blur',interrupt);root.addEventListener('pagehide',interrupt);
 document.addEventListener('visibilitychange',()=>{if(document.hidden)interrupt();});
 return {cancel:interrupt,busy:()=>!!active||processing};
};
})(window);

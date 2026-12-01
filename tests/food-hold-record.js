'use strict';
const vm=require('node:vm'),fs=require('node:fs'),assert=require('node:assert/strict');
const source=fs.readFileSync('sscn-commerce/assets/food-hold-record.js','utf8');
function target(){const classes=new Set();return {events:{},textContent:'',style:{},hidden:false,classes,classList:{toggle(k,v){v?classes.add(k):classes.delete(k);},remove(k){classes.delete(k);}},setAttribute(){},focus(){},closest(){return null;},getBoundingClientRect(){const left=parseFloat(this.style.left)||12,top=parseFloat(this.style.top)||200,width=parseFloat(this.style.width)||110,height=this.style.top?72:44;return {left,top,width,height,right:left+width,bottom:top+height};},setPointerCapture(){},addEventListener(n,f){(this.events[n]??=[]).push(f);},fire(n,props={}){for(const f of this.events[n]||[])f({preventDefault(){},button:0,isPrimary:true,pointerId:1,clientX:60,clientY:200,...props});}};}
async function flush(){for(let i=0;i<15;i++)await Promise.resolve();}
function setup({permission='granted',delayed=false,pointer=true}={}){
 const button=target(),window=target(),document=target(),timers=new Map();let time=1000,id=0,resolveStream;
 document.createElement=()=>target();document.documentElement=target();document.body={append:e=>document.zone=e};window.innerWidth=390;
 const logs=[],streams=[],contexts=[],calls=[];let captures=0,encoded=0;
 class Recorder{static isTypeSupported(){return true;}constructor(){this.state='inactive';}start(){this.state='recording';}stop(){this.state='inactive';this.ondataavailable({data:new Blob(['voice'])});queueMicrotask(()=>this.onstop());}}
 class Context{constructor(){contexts.push(this);this.closed=false;}resume(){return Promise.resolve();}close(){this.closed=true;return Promise.resolve();}}
 Object.assign(window,{PointerEvent:pointer?function(){}:undefined,MediaRecorder:Recorder,AudioContext:Context});
 const sandbox={window,document,navigator:{permissions:{query:async()=>({state:permission})},mediaDevices:{getUserMedia(){captures++;const track={stopped:false,stop(){this.stopped=true;}};streams.push(track);const stream={getTracks:()=>[track]};return delayed?new Promise(r=>resolveStream=()=>r(stream)):Promise.resolve(stream);}}},Blob,Date:{now:()=>time},setInterval:f=>{timers.set(++id,f);return id;},setTimeout:f=>{timers.set(++id,f);return id;},clearInterval:i=>timers.delete(i),clearTimeout:i=>timers.delete(i)};
 vm.runInNewContext(source,sandbox);
 const api=window.FoodHoldRecord({button,status:s=>logs.push(s),allowed:()=>true,busy:()=>false,encode:async()=>{encoded++;return 'wav';},submit:async d=>calls.push(d),setBusy:()=>{}});
 return {button,window,document,api,logs,streams,contexts,calls,timers,advance:n=>time+=n,resolve:()=>resolveStream(),get captures(){return captures;},get encoded(){return encoded;},released(){assert(streams.every(s=>s.stopped));assert(contexts.every(s=>s.closed));assert.equal(api.busy(),false);assert(document.zone.hidden);assert(!document.documentElement.classes.has('voice-holding'));}};
}
(async()=>{
 let t=setup();t.button.fire('pointerdown');await flush();t.advance(1400);t.button.fire('pointerup');await flush();assert.equal(t.calls.length,1);t.released();
 t=setup();t.button.fire('pointerdown');await flush();t.advance(1500);t.button.fire('pointermove',{clientY:100});t.button.fire('pointerup',{clientY:100});await flush();assert.equal(t.calls.length,0);assert.equal(t.encoded,0);t.released();
 t=setup();t.button.fire('pointerdown');await flush();t.advance(1500);t.button.fire('pointermove',{clientY:100});t.button.fire('pointermove',{clientY:190});t.button.fire('pointerup');await flush();assert.equal(t.calls.length,1);t.released();
 t=setup();t.button.fire('pointerdown');await flush();t.advance(100);t.button.fire('pointerup');await flush();assert.equal(t.calls.length,0);assert(t.logs.at(-1).includes('太短'));t.released();
 for(const point of [{clientX:62,clientY:193},{clientX:60,clientY:145},{clientX:300,clientY:100},{clientX:60,clientY:30}]){
  t=setup();t.button.fire('pointerdown');await flush();t.advance(1500);t.button.fire('pointermove',point);t.button.fire('pointerup',point);await flush();assert.equal(t.calls.length,1,'Only a point inside the target cancels');t.released();
 }
 t=setup();t.button.fire('pointerdown');await flush();t.advance(1500);t.button.fire('pointermove',{clientY:100});t.button.fire('pointerup',{clientY:180});await flush();assert.equal(t.calls.length,1,'Release outside target resumes submission');t.released();
 t=setup({pointer:false});t.button.fire('touchstart',{touches:[{clientX:60,clientY:200}]});await flush();t.advance(1400);t.button.fire('touchmove',{touches:[{clientX:60,clientY:100}]});t.button.fire('touchend',{changedTouches:[{clientX:60,clientY:100}]});await flush();assert.equal(t.calls.length,0,'Legacy touch cancels only in target');t.released();
 t=setup();t.button.fire('pointerdown');await flush();let prevented=false;t.document.fire('touchmove',{preventDefault(){prevented=true;}});assert(prevented);t.advance(1000);t.button.fire('pointerup');await flush();prevented=false;t.document.fire('touchmove',{preventDefault(){prevented=true;}});assert(!prevented,'Normal scrolling restored');t.released();
 t=setup({permission:'prompt'});t.button.fire('pointerdown');await flush();assert(t.logs.at(-1).includes('重新按住'));t.button.fire('pointerup');t.released();t.button.fire('pointerdown');await flush();t.advance(1500);t.button.fire('pointerup');await flush();assert.equal(t.calls.length,1);t.released();
 t=setup({delayed:true});t.button.fire('pointerdown');await flush();t.button.fire('pointerup');t.resolve();await flush();assert.equal(t.calls.length,0);t.released();
 for(const event of ['pointercancel','lostpointercapture','blur','pagehide','visibilitychange']){
  t=setup();t.button.fire('pointerdown');await flush();t.advance(1400);
  if(event==='visibilitychange'){t.document.hidden=true;t.document.fire(event);}else if(['blur','pagehide'].includes(event))t.window.fire(event);else t.button.fire(event);
  await flush();assert.equal(t.calls.length,0,event);t.released();
 }
 t=setup();t.button.fire('keydown',{code:'Space'});await flush();t.button.fire('keydown',{code:'Space',repeat:true});assert.equal(t.captures,1);t.advance(1400);t.button.fire('keyup',{code:'Space'});await flush();assert.equal(t.calls.length,1);t.released();
 t=setup();t.button.fire('pointerdown');await flush();t.advance(60000);Array.from(t.timers.values()).at(-1)();await flush();assert.equal(t.calls.length,1);t.button.fire('pointerup');await flush();assert.equal(t.calls.length,1);t.released();
 t=setup({pointer:false});t.button.fire('touchstart',{touches:[{clientY:200}]});await flush();t.advance(1400);t.button.fire('touchend');await flush();assert.equal(t.calls.length,1);t.released();
 console.log('PASS hold recording: release, slide cancel/return, short input, permission warmup, late grant, interruptions, keyboard, time limit, touch fallback; no cancelled ASR calls or leaked streams.');
})();

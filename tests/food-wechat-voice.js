'use strict';
const vm=require('node:vm'),fs=require('node:fs'),assert=require('node:assert/strict');
const adapterSource=fs.readFileSync('sscn-commerce/assets/food-wechat-voice.js','utf8'),holdSource=fs.readFileSync('sscn-commerce/assets/food-hold-record.js','utf8');
function target(){const classes=new Set();return {events:{},textContent:'',style:{},hidden:false,classes,classList:{toggle(k,v){v?classes.add(k):classes.delete(k);},remove(k){classes.delete(k);}},setAttribute(){},focus(){},closest(){return null;},getBoundingClientRect(){const left=parseFloat(this.style.left)||12,top=parseFloat(this.style.top)||200,width=parseFloat(this.style.width)||110,height=this.style.top?72:44;return {left,top,width,height,right:left+width,bottom:top+height};},setPointerCapture(){},addEventListener(n,f){(this.events[n]??=[]).push(f);},fire(n,props={}){for(const f of this.events[n]||[])f({preventDefault(){},button:0,isPrimary:true,pointerId:1,clientX:60,clientY:200,...props});}};}
async function flush(){for(let i=0;i<15;i++)await Promise.resolve();}
async function setup({slow=false,unsupported=false}={}){
 const window=target(),document=target(),button=target(),logs=[],texts=[],timers=new Map();let time=1000,timerId=0;
 document.createElement=()=>target();document.documentElement=target();document.body={append:e=>document.zone=e};window.innerWidth=390;
 const calls={start:0,stop:0,translate:0,signature:0},pending={};let signedUrl;
 const wx={ready:f=>pending.ready=f,error:f=>pending.error=f,config:c=>{assert(!('ticket' in c));assert.deepEqual(Array.from(c.jsApiList),['startRecord','stopRecord','onVoiceRecordEnd','translateVoice']);pending.ready();},checkJsApi:o=>o.success({checkResult:{startRecord:true,stopRecord:true,translateVoice:!unsupported}}),onVoiceRecordEnd:o=>pending.auto=o.complete,
 startRecord:o=>{calls.start++;pending.start=o;if(!slow)o.success();},stopRecord:o=>{calls.stop++;pending.stop=o;o.success?.({localId:'local-recording'});},translateVoice:o=>{calls.translate++;assert.equal(o.localId,'local-recording');o.success({translateResult:'两个鸡蛋'});}};
 Object.assign(window,{wx,PointerEvent:function(){}});
 const ctx={window,document,navigator:{userAgent:'MicroMessenger Android',mediaDevices:{getUserMedia(){throw Error('Must never use browser microphone inside WeChat');}}},location:{href:'https://sockspecs.cn/cal?b=2&a=1#intake-form'},AbortController,Blob,Date:{now:()=>time},setTimeout:(f,ms)=>{timers.set(++timerId,{f,ms});return timerId;},clearTimeout:id=>timers.delete(id),setInterval:(f,ms)=>{timers.set(++timerId,{f,ms});return timerId;},clearInterval:id=>timers.delete(id),fetch:async(url,opts)=>{calls.signature++;signedUrl=JSON.parse(opts.body).url;return {ok:true,json:async()=>({appId:'wx-test',nonceStr:'nonce',timestamp:123,signature:'signed'})};}};
 vm.runInNewContext(adapterSource,ctx);vm.runInNewContext(holdSource,ctx);
 const native=window.FoodWechatVoice({wechatVoiceApi:'/signature',nonce:'nonce'});
 const error=await native.prepare().then(()=>null,e=>e);
 const api=window.FoodHoldRecord({button,status:s=>logs.push(s),allowed:()=>true,busy:()=>false,native,onText:t=>texts.push(t),encode:()=>{throw Error('No browser decoder');},submit:()=>{throw Error('No paid ASR request');},setBusy:()=>{}});
 return {window,document,button,logs,texts,calls,pending,timers,native,api,error,signedUrl,advance:ms=>time+=ms};
}
(async()=>{
 let t=await setup();assert.equal(t.signedUrl,'https://sockspecs.cn/cal?b=2&a=1');await t.native.prepare();assert.equal(t.calls.signature,1);
 t.button.fire('pointerdown');t.advance(1000);t.button.fire('pointerup');await flush();assert.deepEqual(t.texts,['两个鸡蛋']);assert.equal(t.calls.translate,1);assert(!t.api.busy());
 for(const cancel of ['slide','pointercancel','blur','hidden','pagehide']){
  t=await setup();t.button.fire('pointerdown');t.advance(1000);
  if(cancel==='slide'){t.button.fire('pointermove',{clientY:100});t.button.fire('pointerup',{clientY:100});}else if(cancel==='hidden'){t.document.hidden=true;t.document.fire('visibilitychange');}else if(cancel==='pointercancel')t.button.fire(cancel);else t.window.fire(cancel);
  await flush();assert.equal(t.calls.stop,1);assert.equal(t.calls.translate,0);assert.equal(t.texts.length,0);assert(!t.api.busy());
 }
 t=await setup({slow:true});t.button.fire('pointerdown');t.advance(1200);t.button.fire('pointerup');t.button.fire('pointerdown');assert.equal(t.calls.start,1);t.pending.start.success();await flush();assert.equal(t.calls.stop,1);assert.equal(t.calls.translate,0);assert(!t.api.busy());
 t=await setup({slow:true});t.button.fire('pointerdown');t.advance(1500);t.pending.start.success();await flush();assert.equal(t.calls.translate,0);assert(t.logs.includes('已允许麦克风，请重新按住说话。'));assert(!t.api.busy());
 t=await setup();t.button.fire('pointerdown');t.advance(100);t.button.fire('pointerup');await flush();assert.equal(t.calls.translate,0);
 t=await setup();t.button.fire('pointerdown');t.advance(60000);t.pending.auto({localId:'local-recording'});await flush();t.button.fire('pointerup');assert.equal(t.calls.translate,1);assert(!t.api.busy());
 t=await setup();t.button.fire('pointerdown');t.advance(1000);t.pending.auto({localId:'local-recording'});await flush();assert.equal(t.calls.translate,0);
 t=await setup({slow:true});t.button.fire('pointerdown');const timeout=[...t.timers.values()].find(x=>x.ms===20000);timeout.f();await flush();assert(!t.api.busy());assert(!t.native.ready());t.pending.start.success();await flush();assert.equal(t.calls.stop,1);assert.equal(t.calls.translate,0);await assert.rejects(t.native.prepare(),/刷新/);
 t=await setup({unsupported:true});assert(t.error);assert(!t.native.ready());assert.equal(t.calls.start,0);
 console.log('PASS WeChat native recording: exact URL signature, configuration cache, hold/release, cancel/interruption, late permission, first-grant warmup, short taps, auto-stop and timeout poisoning; no browser capture, paid ASR or cancelled transcription.');
})();

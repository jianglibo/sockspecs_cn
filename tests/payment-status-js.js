const fs=require('fs'),vm=require('vm'),assert=require('assert/strict');
const source=fs.readFileSync('sscn-commerce/assets/status.js','utf8');
const events={},docEvents={},states=[],timers=new Map(); let seq=0,calls=0,redirects=0,resolve;
let payload={success:true,data:{paid:false,redirect:'https://sockspecs.cn/order'}};
const button={hidden:true,addEventListener:(k,f)=>docEvents['button:'+k]=f},message={};
const panel={querySelector:s=>s==='[data-payment-query]'?button:message,setAttribute:()=>{}};
const document={hidden:false,querySelector:()=>panel,addEventListener:(k,f)=>docEvents[k]=f};
const window={sscnPayment:{url:'/ajax',order_id:227,key:'fixture',expires:Date.now()/1000+3600},
  location:{href:'https://sockspecs.cn/pay',origin:'https://sockspecs.cn',replace:()=>redirects++},
  addEventListener:(k,f)=>events[k]=f,dispatchEvent:e=>states.push(e.detail)};
vm.runInNewContext(source,{window,document,URL,URLSearchParams,AbortController,Promise,Date,
  CustomEvent:class{constructor(type,o){this.detail=o?.detail;}},
  setTimeout:(f,ms)=>{timers.set(++seq,{f,ms});return seq;},clearTimeout:id=>timers.delete(id),
  fetch:()=>{calls++;return new Promise(r=>resolve=()=>r({ok:true,json:async()=>payload}));}});
(async()=>{
  assert.equal(button.hidden,false);
  docEvents['button:click']();
  assert.equal(button.disabled,true);assert.match(message.textContent,/正在查询/);
  const one=window.sscnCheckPayment();events.focus();events.pageshow();
  assert.equal(calls,1);resolve();assert.equal(await one,false);assert.equal(button.disabled,false);assert.match(message.textContent,/无需重复支付/);
  document.hidden=true;docEvents.visibilitychange();assert.equal(timers.size,0);
  document.hidden=false;docEvents.visibilitychange();assert.equal(calls,2);
  payload={success:false};resolve();assert.equal(await window.sscnCheckPayment(),null);
  assert.equal(states.at(-1),'unknown');assert.equal(button.disabled,false);assert.match(message.textContent,/请重试/);assert.equal(redirects,0);
  docEvents['button:click']();
  const three=window.sscnCheckPayment();payload={success:true,data:{paid:true,redirect:'https://sockspecs.cn/order'}};
  resolve();assert.equal(await three,true);assert.equal(redirects,1);assert.equal(button.disabled,true);assert.match(message.textContent,/支付成功/);assert.equal(timers.size,0);
  console.log('PASS: visibility/pageshow/focus refresh, single in-flight query, hidden timer pause, unknown is not unpaid, server-confirmed redirect.');
})().catch(e=>{console.error(e);process.exit(1);});

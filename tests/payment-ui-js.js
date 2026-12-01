const fs=require('fs'), vm=require('vm'), assert=require('assert/strict');
const source=fs.readFileSync('sscn-commerce/assets/payment-ui.js','utf8');
function fixture(mode='form', paid=false) {
  const timers=new Map(), events={}, formEvents={}; let seq=0, submits=0, assignments=0, fails=false;
  const button={disabled:false,href:'https://pay.example.test/same-prepay',addEventListener:(k,f)=>formEvents[k]=f};
  const form={addEventListener:(k,f)=>formEvents[k]=f}, title={},message={};
  const box={dataset:{provider:'支付宝'},querySelector:s=>s==='form'?(mode==='form'?form:null):s==='[data-payment-continue]'?button:s==='[data-payment-title]'?title:message};
  vm.runInNewContext(source,{document:{querySelector:()=>mode==='native'?null:box},window:{sscnCheckPayment:async()=>paid,addEventListener:(k,f)=>events[k]=f,location:{assign:()=>assignments++}},HTMLFormElement:{prototype:{submit(){if(fails)throw Error('offline');submits++;}}},setTimeout:(f,ms)=>{timers.set(++seq,{f,ms});return seq;},clearTimeout:id=>timers.delete(id)});
  return {button,box,title,message,events,formEvents,timers,get submits(){return submits;},get assignments(){return assignments;}, fail(){fails=true;},async run(ms){const entry=[...timers].find(([id,t])=>t.ms===ms);assert(entry);timers.delete(entry[0]);await entry[1].f();}};
}
(async function () {
let f=fixture();assert.equal(f.submits,0);await f.run(150);assert.equal(f.submits,1);assert(f.button.disabled);
await f.formEvents.submit({preventDefault(){}});assert.equal(f.submits,1);await f.run(10000);assert(!f.button.disabled);assert(f.message.textContent.includes('较慢'));
await f.formEvents.submit({preventDefault(){}});assert.equal(f.submits,2);
f.events.pagehide();f.events.pageshow({persisted:true});assert(f.button.disabled);assert.equal(f.submits,2);assert.equal(f.timers.size,0);
f=fixture();f.fail();await f.run(150);assert(f.message.textContent.includes('未能'));assert(!f.button.disabled);
f=fixture('link');await f.run(150);assert.equal(f.assignments,1);await f.run(10000);assert.equal(f.assignments,1);
f=fixture('native');assert.equal(f.timers.size,0);
f=fixture();f.events['sscn-payment-query']();assert.equal(f.timers.size,0);assert.equal(f.submits,0);
f=fixture();const launching=f.run(150);f.events['sscn-payment-query']();await launching;assert.equal(f.submits,0);
await f.formEvents.submit({preventDefault(){}});assert.equal(f.submits,1);
console.log('PASS: delayed automatic handoff, no duplicate submit, 10-second fallback, manual retry, bfcache return, failure recovery, H5 link, QR untouched.');

f=fixture('form',true);await f.run(150);assert.equal(f.submits,0);assert(f.button.disabled);
f=fixture('form',null);await f.run(150);assert.equal(f.submits,0);assert(f.message.textContent.includes('勿重复支付'));
})().catch(error=>{console.error(error);process.exit(1);});

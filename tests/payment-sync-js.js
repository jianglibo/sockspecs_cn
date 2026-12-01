const fs=require('fs'),vm=require('vm'),assert=require('assert/strict');
const source=fs.readFileSync('sscn-commerce/assets/payment-sync.js','utf8');
const A='a'.repeat(48),B='b'.repeat(48);
function fixture({cookie='',receipt=false,displayed=0}={}){
 let jar=cookie,seq=0,reloads=0,clock=Date.now();const timers=new Map(),events={},docs={},requests=[],elements=[];
 function element(){const e={children:[],setAttribute(){},appendChild(c){this.children.push(c);},replaceChildren(){this.children=[];},remove(){this.removed=true;},addEventListener(k,f){this[k]=f;}};elements.push(e);return e;}
 const doc={hidden:false,readyState:'complete',body:element(),createElement:element,addEventListener:(k,f)=>docs[k]=f};
 Object.defineProperty(doc,'cookie',{get:()=>jar,set:v=>{jar=v.includes('Max-Age=0')?'':v;}});
 const local=new Map(),session=new Map();const store=m=>({getItem:k=>m.get(k)||null,setItem:(k,v)=>m.set(k,v),removeItem:k=>m.delete(k)});
 const win={sscnSync:{url:'/ajax',nonce:'nonce',actor:'actor',displayed},location:{reload(){reloads++;}},addEventListener:(k,f)=>events[k]=f};if(receipt)win.sscnPayment={order_id:232};
 vm.runInNewContext(source,{window:win,document:doc,location:{protocol:'https:'},localStorage:store(local),sessionStorage:store(session),URLSearchParams,AbortController,Promise,Number,Date:{now:()=>clock},
 setTimeout:(f,ms)=>{timers.set(++seq,{f,ms});return seq;},clearTimeout:id=>timers.delete(id),fetch:(url,opts)=>new Promise(resolve=>requests.push({body:opts.body,resolve}))});
 return {win,doc,events,docs,requests,elements,timers,session,local,get cookie(){return jar;},set cookie(v){jar=v;},get reloads(){return reloads;},advance(ms){clock+=ms;},
 async answer(state,extra={},http=200){const q=requests.find(x=>!x.done);assert(q,'request expected');q.done=true;q.resolve({status:http,ok:http===200,json:async()=>({success:true,data:{state,order:232,number:'232',expires:clock/1000+900,...extra}})});await drain();},
 async timer(ms){const t=[...timers].find(([,v])=>v.ms===ms);assert(t,'timer expected');timers.delete(t[0]);t[1].f();await drain();}};
}
async function drain(){for(let i=0;i<20;i++)await Promise.resolve();}
(async()=>{
 let f=fixture();assert.equal(f.requests.length,0);f.events.focus();assert.equal(f.requests.length,0);
 f=fixture({cookie:'sscn_payment_sync='+A,receipt:true});assert.equal(f.requests.length,0);
 f=fixture({cookie:'sscn_payment_sync='+A});assert.equal(f.requests.length,1);f.events.focus();f.events.pageshow();assert.equal(f.requests.length,1);
 await f.answer('pending');assert.equal(f.reloads,0);assert(f.cookie);assert([...f.timers.values()].some(t=>t.ms===8000));
 f.doc.hidden=true;f.docs.visibilitychange();assert.equal(f.timers.size,0);f.doc.hidden=false;f.docs.visibilitychange();
 await f.answer('paid');assert.equal(f.requests.at(-1).body.get('ack'),'1');assert(f.cookie,'retain until acknowledged');await f.answer('paid');assert.equal(f.reloads,1);assert.equal(f.cookie,'');assert.equal(f.timers.size,0);
 f.events.focus();assert.equal(f.reloads,1);
 f=fixture({cookie:'sscn_payment_sync='+A});await f.answer('unknown');assert.equal(f.reloads,0);await f.timer(8000);await f.answer('pending');assert.equal(f.reloads,0);
 f=fixture({cookie:'sscn_payment_sync='+A});await f.answer('stop');assert.equal(f.cookie,'');assert.equal(f.timers.size,0);
 f=fixture({cookie:'sscn_payment_sync='+A});await f.answer('stop',{},403);assert(f.cookie,'old page cannot delete another login session marker');assert.equal(f.timers.size,0);
 f=fixture({cookie:'sscn_payment_sync='+A});f.cookie='sscn_payment_sync='+B;await f.answer('paid');assert.equal(f.reloads,0);assert(f.cookie.endsWith(B));
 f=fixture({cookie:'sscn_payment_sync='+A,displayed:232});await f.answer('paid');await f.answer('paid');assert.equal(f.reloads,0);assert.equal(f.cookie,'');
 f=fixture({cookie:'sscn_payment_sync='+A,receipt:true});const receipt=f.win.sscnPaymentSyncResolved(232);await f.answer('paid');await f.answer('paid');await receipt;assert.equal(f.reloads,0);assert.equal(f.cookie,'');
 console.log('PASS: no attempt no polling; receipt owns normal flow; delayed callback on cart acknowledged then refreshed once; hidden pause, retry, session switch, supersession, paid result and receipt acknowledgement.');
})().catch(e=>{console.error(e);process.exit(1);});

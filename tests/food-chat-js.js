'use strict';
const vm=require('node:vm'),fs=require('node:fs'),assert=require('node:assert/strict');
const source=fs.readFileSync('sscn-commerce/assets/food-chat.js','utf8');
const tick=()=>new Promise(r=>setImmediate(r));
async function run({action='confirm',complete=false,hidden=false,logged=true,error='',date='2026-11-04'}={}){
 const els={'diary-status':{textContent:''},'ai-status':{textContent:''}},listeners={},calls=[],history=[],reviews=[];
 let selected='2026-11-04';const state={status:complete?'complete':'ready',revision:0,date,result:{items:[{id:'d_'+'a'.repeat(32),name:'鸡蛋',kcal:140,protein:12}]}};
 const document={visibilityState:hidden?'hidden':'visible',getElementById:k=>els[k],addEventListener:(k,f)=>listeners[k]=f,removeEventListener:k=>delete listeners[k]};
 const D={config:{loggedIn:logged,chatApi:'https://local.test/api',nonce:'test'},initialized:Promise.resolve(),ready:()=>true,date:()=>selected,revision:()=>0,selectDate:async d=>selected=d,perform:async()=>true};
 const sandbox={window:{FoodDiary:D,FoodAI:{reviewChat:(...args)=>reviews.push(args)}},document,location:{href:'https://local.test/cal?food_chat='+'a'.repeat(64)+'&chat_action='+action},history:{replaceState:(_a,_b,u)=>history.push(String(u))},URL,Date,AbortController,setTimeout,clearTimeout,console,
 fetch:async(url,options)=>{calls.push({url:String(url),...options});return {ok:!error,json:async()=>error?{message:error}:options.method==='POST'?{...state,status:'complete'}:state};}};
 vm.runInNewContext(source,sandbox);await tick();await tick();return {els,listeners,calls,history,reviews,document,state,D};
}
(async()=>{
 let r=await run();assert.deepEqual(r.calls.map(c=>c.method),['GET','POST']);assert.equal(JSON.parse(r.calls[1].body).action,'confirm');assert.equal(r.els['diary-status'].textContent,'已记入 2026-11-04。');assert.equal(r.history[0],'https://local.test/cal');
 r=await run({complete:true});assert.equal(r.calls.length,1);assert.match(r.els['diary-status'].textContent,/没有重复/);
 r=await run({hidden:true});assert.equal(r.calls.length,1);r.document.visibilityState='visible';r.listeners.visibilitychange();await tick();assert.equal(r.calls.length,2);
 r=await run({action:'edit'});assert.equal(r.calls.length,1);assert.equal(r.reviews.length,1);await r.reviews[0][2]([{id:'d_'+'a'.repeat(32),kcal:150}]);assert.equal(JSON.parse(r.calls[1].body).entries[0].kcal,150);
 r=await run({logged:false});assert.equal(r.calls.length,0);assert.match(r.els['diary-status'].textContent,/登录/);
 r=await run({error:'链接已过期'});assert.equal(r.calls.length,1);assert.equal(r.els['diary-status'].textContent,'链接已过期');
 r=await run({date:'2026-11-03'});assert.equal(r.D.date(),'2026-11-03');assert.match(r.els['diary-status'].textContent,/2026-11-03/);
 console.log('PASS food chat: confirm/edit, replay, hidden-page preview, account/error and date handling');
})().catch(e=>{console.error(e);process.exitCode=1;});

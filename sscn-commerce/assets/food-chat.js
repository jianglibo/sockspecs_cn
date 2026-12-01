(function(){
'use strict';
const D=window.FoodDiary,C=D.config,query=new URL(location.href).searchParams,key=query.get('food_chat');
if(!key)return;
const status=document.getElementById('diary-status'),action=query.get('chat_action')==='confirm'?'confirm':'edit';
let state;
function message(s){status.textContent=s;}
async function request(body){
 const url=new URL(C.chatApi,location.href);url.searchParams.set('key',key);url.searchParams.set('offset',new Date().getTimezoneOffset());
 const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),20000);
 try{const r=await fetch(url,{method:body?'POST':'GET',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':C.nonce},body:body?JSON.stringify({...body,key,offset:new Date().getTimezoneOffset()}):undefined,signal:controller.signal});const v=await r.json();if(!r.ok)throw new Error(v.message||'暂时无法读取记录。');return v;}finally{clearTimeout(timer);}
}
async function visible(){if(document.visibilityState==='visible')return;await new Promise(resolve=>{const f=()=>{if(document.visibilityState==='visible'){document.removeEventListener('visibilitychange',f);resolve();}};document.addEventListener('visibilitychange',f);});}
async function save(entries){
 try{state=await request({action:entries?'edit':'confirm',revision:state.revision,diaryRevision:D.revision(),...(entries?{entries}:{})});await D.perform(null);message('已记入 '+state.date+'。');const u=new URL(location.href);u.searchParams.delete('food_chat');u.searchParams.delete('chat_action');history.replaceState(null,'',u);return true;}
 catch(e){const text=e.name==='AbortError'?'保存结果尚未确认，请刷新页面查看，不要重新发送食物。':e.message;message(text);document.getElementById('ai-status').textContent=text;return false;}
}
async function run(){
 await D.initialized;
 if(!C.loggedIn){message('请在微信中打开此链接，并使用发送消息的微信账户登录。');return;}
 try{
 if(!D.ready())throw new Error('饮食记录尚未读取，请刷新页面重试。');
 state=await request();if(D.date()!==state.date)await D.selectDate(state.date);
 if(!D.ready()||D.date()!==state.date)throw new Error('无法读取记录日期，请刷新重试。');
 if(action==='confirm'){
   if(state.status==='complete'){message(state.result.items.length?'这条饮食已经记录，没有重复添加。':'这条饮食已处理，记录已被删除，不会再次添加。');return;}
   await visible();message('正在记录…');await save();
 }else{
   if(!state.result.items.length){message('这条饮食已被删除，请重新输入。');return;}
   window.FoodAI.reviewChat(state.result,state.date,save);
 }
 }catch(e){message(e.message||'暂时无法打开识别结果，请刷新重试。');}
}
run();
})();

/* WeChat native recording/transcription. Browser microphone APIs are never used here. */
(function(root){
'use strict';
root.FoodWechatVoice=function(config){
 if(!/MicroMessenger/i.test(navigator.userAgent))return null;
 const pageUrl=location.href.split('#')[0],apis=['startRecord','stopRecord','onVoiceRecordEnd','translateVoice'];
 let ready=false,preparing=null,current=null,poisoned=false;
 function sdk(){
  if(root.wx?.config)return Promise.resolve();
  return new Promise((resolve,reject)=>{let done=false;const s=document.createElement('script'),timer=setTimeout(()=>end(false),12000);
   function end(ok){if(done)return;done=true;clearTimeout(timer);if(!ok)s.remove();ok?resolve():reject(new Error('微信组件加载失败，请刷新页面或使用键盘语音输入。'));}
   s.src='https://res.wx.qq.com/open/js/jweixin-1.6.0.js';s.async=true;s.onload=()=>end(!!root.wx?.config);s.onerror=()=>end(false);document.head.append(s);
  });
 }
 async function initialize(){
  await sdk();const ctrl=new AbortController(),timer=setTimeout(()=>ctrl.abort(),18000);let signed;
  try{const r=await fetch(config.wechatVoiceApi,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':config.nonce},body:JSON.stringify({url:pageUrl}),signal:ctrl.signal});signed=await r.json();if(!r.ok)throw new Error(r.status===401||r.status===403?'登录已过期，请刷新页面后重试。':signed.message||'微信录音准备失败，请刷新页面。');}finally{clearTimeout(timer);}
  await new Promise((resolve,reject)=>{let done=false;const timer=setTimeout(()=>end(new Error('微信录音初始化超时，请刷新页面或使用键盘语音输入。')),12000);
   function end(error){if(done)return;done=true;clearTimeout(timer);error?reject(error):resolve();}
   root.wx.error(()=>end(new Error('微信录音验证失败，请刷新页面或使用键盘语音输入。')));
   root.wx.ready(()=>{if(done)return;root.wx.checkJsApi({jsApiList:['startRecord','stopRecord','translateVoice'],success:r=>{
    let result=r.checkResult;try{if(typeof result==='string')result=JSON.parse(result);}catch(_){}
    if(!['startRecord','stopRecord','translateVoice'].every(k=>result?.[k]===true||result?.[k]==='true')){end(new Error('当前微信版本不支持语音输入，请更新微信或使用键盘语音输入。'));return;}
    root.wx.onVoiceRecordEnd({complete:r=>{current?.ended(r.localId);}});ready=true;end();
   },fail:()=>end(new Error('无法确认微信录音权限，请刷新页面重试。'))});});
   root.wx.config({debug:false,appId:signed.appId,timestamp:signed.timestamp,nonceStr:signed.nonceStr,signature:signed.signature,jsApiList:apis});
  });
 }
 function prepare(){if(poisoned)return Promise.reject(new Error('请刷新页面后重新录音。'));if(ready)return Promise.resolve();if(!preparing)preparing=initialize().catch(e=>{preparing=null;throw e;});return preparing;}
 class Recorder{
  constructor(){this.state='inactive';this.localId='';this.error=null;this.closed=false;this.stopping=false;this.timer=null;}
  start(){
   if(!ready||poisoned||current)throw new Error('请刷新页面后重新录音。');
   current=this;this.state='starting';this.timer=setTimeout(()=>{poisoned=true;this.fail('微信录音未响应，请刷新页面后重试。');},20000);
   try{root.wx.startRecord({success:()=>{
    if(this.closed){root.wx.stopRecord({});return;}clearTimeout(this.timer);this.state='recording';
    if(this.stopping){this.stop();return;}this.onstart?.();
   },cancel:()=>this.fail('未开启录音，请允许微信使用麦克风。'),fail:()=>this.fail('微信录音未开启，请检查麦克风权限或使用键盘语音输入。')});}catch(_){poisoned=true;this.fail('微信录音未响应，请刷新页面后重试。');}
  }
  stop(){
   if(this.closed||this.state==='stopping')return;
   this.stopping=true;if(this.state==='starting')return;
   this.state='stopping';clearTimeout(this.timer);
   this.timer=setTimeout(()=>{poisoned=true;this.fail('微信未确认录音已结束，请刷新页面后重试。');},8000);
   root.wx.stopRecord({success:r=>this.ended(r.localId),fail:()=>{poisoned=true;this.fail('微信录音结束失败，请刷新页面后重试。');}});
  }
  ended(id){if(this.closed)return;this.localId=typeof id==='string'?id:'';this.finish();}
  fail(message){if(this.closed)return;this.error=message;this.finish();}
  finish(){if(this.closed)return;this.closed=true;this.state='inactive';clearTimeout(this.timer);if(current===this)current=null;this.onstop?.();}
 }
 async function translate(localId){
  if(!localId)throw new Error('没有获取到录音，请重新按住说话。');
  return new Promise((resolve,reject)=>{let done=false;const timer=setTimeout(()=>end(null,new Error('语音识别超时，请重新录音或使用键盘语音输入。')),25000);
   function end(text,error){if(done)return;done=true;clearTimeout(timer);if(error)reject(error);else if(typeof text!=='string'||!text.trim())reject(new Error('没有听清，请重新按住说话。'));else if(text.length>1000)reject(new Error('语音内容过长，请分段输入。'));else resolve(text.trim());}
   root.wx.translateVoice({localId,isShowProgressTips:0,success:r=>end(r.translateResult),cancel:()=>end(null,new Error('已取消语音识别。')),fail:()=>end(null,new Error('微信语音识别失败，请重试或使用键盘语音输入。'))});
  });
 }
 return {prepare,ready:()=>ready&&!poisoned,create:()=>new Recorder(),translate};
};
})(window);

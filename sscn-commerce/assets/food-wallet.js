(function(){
'use strict';
const C=window.FoodDiary.config,$=id=>document.getElementById(id);let data=null,busy=false,requestKey=null,requestPayload='',lastRefresh=0;
const node=(tag,text)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=text;return n;};
const uuid=()=>crypto.randomUUID?crypto.randomUUID():[8,4,4,4,12].map(n=>Array.from(crypto.getRandomValues(new Uint8Array(n/2)),v=>v.toString(16).padStart(2,'0')).join('')).join('-');
const money=(v,digits=4)=>Number(v).toLocaleString('zh-CN',{minimumFractionDigits:2,maximumFractionDigits:digits,useGrouping:false});
const savedKey='sscn-ai-topup-pending';let pending=null;
try{pending=JSON.parse(sessionStorage.getItem(savedKey)||'null');if(!pending||Date.now()-pending.at>900000)pending=null;}catch(_){}
function remember(v){pending=v;try{v?sessionStorage.setItem(savedKey,JSON.stringify(v)):sessionStorage.removeItem(savedKey);}catch(_){} }
function status(t){$('wallet-status').textContent=t;}
async function call(body){const u=new URL(C.walletApi);if(!body&&pending)u.searchParams.set('order',pending.id);const ctrl=new AbortController(),timer=setTimeout(()=>ctrl.abort(),55000);try{const r=await fetch(u,{method:body?'POST':'GET',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':C.nonce},body:body?JSON.stringify(body):undefined,signal:ctrl.signal});const d=await r.json();if(!r.ok)throw new Error(r.status===401||r.status===403?'请刷新页面并重新登录。':d.message||'暂时无法读取余额。');return d;}finally{clearTimeout(timer);}}
function render(){if(!data)return;
 $('wallet-available').textContent='¥'+money(data.available);$('wallet-compact').textContent='AI 可用 ¥'+money(data.available)+' · 充值';
 $('wallet-held').textContent=Number(data.held)>0?'另有 ¥'+money(data.held)+' 正在预留或等待核对，未计入可用额度。':'';
 $('wallet-estimate').textContent=data.forecast?'最近 '+data.days+' 天使用 ¥'+data.spent+'，按近期频率估算每月约 ¥'+data.forecast+'。':'已使用 ¥'+money(data.spent)+'；使用满一周后显示月费用估算。';
 const prev=$('wallet-method').value;$('wallet-method').replaceChildren();for(const g of data.gateways){const o=node('option',g.name);o.value=g.id;$('wallet-method').append(o);}if(data.gateways.some(g=>g.id===prev))$('wallet-method').value=prev;if(!data.gateways.length){const o=node('option','当前没有可用支付方式');o.value='';$('wallet-method').append(o);} $('wallet-pay').disabled=busy||!data.gateways.length;
 $('wallet-pending').replaceChildren();for(const p of data.pending){const row=node('p','待付款充值 #'+p.id+' · ¥'+p.amount+' '),a=node('a','继续付款');a.href=p.url;a.addEventListener('click',()=>remember({id:p.id,at:Date.now()}));row.append(a);const view=node('a',' 查看订单');view.href=p.view;row.append(view);$('wallet-pending').append(row);}
 $('wallet-history').replaceChildren();const names={welcome:'免费额度',topup:'充值',refund:'充值退款',usage:'AI 使用'};
 for(const e of data.entries){const row=node('p'),amount=Number(e.amount);row.append(node('strong',(amount>0?'+':'')+money(e.amount,8)+' 元'),node('small',' · '+(names[e.kind]||e.kind)+' · '+e.time));if(e.note&&e.kind!=='usage')row.append(node('span',' '+e.note));$('wallet-history').append(row);}
}
async function refresh(){if(!C.loggedIn){$('wallet-available').textContent='登录后领取 ¥2 免费额度';$('wallet-form').hidden=true;status('');const a=node('a','登录后使用');a.href=document.getElementById('account-link').href;$('wallet-status').append(a);return;}if(!C.walletEnabled){status('充值暂未开放。');$('wallet-form').hidden=true;return;}if(busy)return;busy=true;$('wallet-pay').disabled=true;try{data=await call();lastRefresh=Date.now();if(data.paid){remember(null);status('充值已到账。');}render();}catch(e){status(e.name==='AbortError'?'查询超时，可稍后刷新。':e.message);}finally{busy=false;if(data)$('wallet-pay').disabled=!data.gateways.length;}}
$('wallet-refresh').addEventListener('click',refresh);
for(const b of document.querySelectorAll('[data-wallet-amount]'))b.addEventListener('click',()=>{$('wallet-amount').value=b.dataset.walletAmount;});
$('wallet-form').addEventListener('submit',async e=>{
 e.preventDefault();if(busy||!C.loggedIn||!data)return;const amount=$('wallet-amount').value.trim(),method=$('wallet-method').value;
 if(!/^(?:[1-9]|[1-9][0-9])(?:\.[0-9]{1,2})?$/.test(amount)){status('请输入 ¥1–¥99.99，最多两位小数。');return;}
 const payload=amount+':'+method;if(payload!==requestPayload||!requestKey){requestKey=uuid();requestPayload=payload;}
 busy=true;$('wallet-pay').disabled=true;status('正在创建充值订单…');
 try{const d=await call({amount,method,requestId:requestKey});if(!d.redirect)throw new Error('没有获得支付链接。');const u=new URL(d.redirect,location.href);if(u.origin!==location.origin)throw new Error('支付链接无效。');if(d.order)remember({id:d.order,at:Date.now()});location.assign(u.href);}
 catch(err){status(err.name==='AbortError'?'请求超时。请先刷新充值记录，避免重复付款。':err.message);busy=false;$('wallet-pay').disabled=false;}
});
document.addEventListener('click',e=>{if(e.target.closest('[data-open-panel="wallet"]'))refresh();});
window.addEventListener('pageshow',()=>{if(pending||Date.now()-lastRefresh>30000)refresh();});
document.addEventListener('visibilitychange',()=>{if(!document.hidden&&(pending||Date.now()-lastRefresh>30000))refresh();});
window.addEventListener('focus',()=>{if(pending&&Date.now()-lastRefresh>5000)refresh();});
// Bounded polling only after the user has initiated a top-up, never ordinary unpaid orders.
setInterval(()=>{if(pending&&Date.now()-pending.at>900000)remember(null);if(pending&&!document.hidden)refresh();},8000);
window.FoodWallet={refresh};refresh();
})();

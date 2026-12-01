/* Lightweight sheets: no native-dialog dependency in embedded mobile browsers. */
(function(){
'use strict';
const panels=new Map(),menu=document.getElementById('tool-menu');let current=null,returnFocus=null,scrollY=0,background=[];
const overlay=document.createElement('div');overlay.className='tool-overlay';overlay.hidden=true;
const sheet=document.createElement('section');sheet.className='tool-sheet';sheet.setAttribute('role','dialog');sheet.setAttribute('aria-modal','true');sheet.setAttribute('aria-labelledby','tool-sheet-title');
const header=document.createElement('div');header.className='tool-sheet-header';const title=document.createElement('h2');title.id='tool-sheet-title';title.tabIndex=-1;
const closeButton=document.createElement('button');closeButton.type='button';closeButton.className='text-button';closeButton.textContent='关闭';closeButton.setAttribute('aria-label','关闭面板');header.append(title,closeButton);
const body=document.createElement('div');body.className='tool-sheet-body';sheet.append(header,body);overlay.append(sheet);document.body.append(overlay);
for(const el of document.querySelectorAll('[data-tool-panel]')){panels.set(el.dataset.toolPanel,el);el.hidden=true;if(el.tagName==='DETAILS')el.open=true;body.append(el);}
function viewport(){sheet.style.setProperty('--sheet-height',(window.visualViewport?.height||innerHeight)+'px');overlay.style.top=(window.visualViewport?.offsetTop||0)+'px';}
function open(name){const el=panels.get(name);if(!el)return;if(current&&current!==name&&!close())return;
 if(!current){returnFocus=document.activeElement;scrollY=window.scrollY;background=[...document.body.children].filter(e=>e!==overlay).map(e=>({e,inert:e.inert,aria:e.getAttribute('aria-hidden')}));for(const b of background){b.e.inert=true;b.e.setAttribute('aria-hidden','true');}document.body.style.position='fixed';document.body.style.top=-scrollY+'px';document.body.style.width='100%';}
 current=name;menu.open=false;el.hidden=false;title.textContent=el.dataset.panelTitle;overlay.hidden=false;body.scrollTop=0;viewport();title.focus({preventScroll:true});window.dispatchEvent(new Event('resize'));}
function close(force=false){if(!current)return true;const event=new CustomEvent('food-panel-beforeclose',{cancelable:true,detail:{name:current}});if(!force&&!document.dispatchEvent(event))return false;
 panels.get(current).hidden=true;current=null;overlay.hidden=true;for(const b of background){b.e.inert=b.inert;if(b.aria===null)b.e.removeAttribute('aria-hidden');else b.e.setAttribute('aria-hidden',b.aria);}background=[];
 document.body.style.position='';document.body.style.top='';document.body.style.width='';window.scrollTo(0,scrollY);if(returnFocus?.isConnected)returnFocus.focus({preventScroll:true});return true;}
function reveal(id,endId=null){const el=document.getElementById(id),panel=el?.closest('[data-tool-panel]');if(!panel)return;if(current!==panel.dataset.toolPanel)open(panel.dataset.toolPanel);if(current!==panel.dataset.toolPanel)return;
 requestAnimationFrame(()=>{const base=body.getBoundingClientRect().top,top=el.getBoundingClientRect().top-base+body.scrollTop;let target=top-12;
  const end=endId?document.getElementById(endId):null;if(end&&end.closest('[data-tool-panel]')===panel)target=Math.max(target,end.getBoundingClientRect().bottom-base+body.scrollTop-body.clientHeight+16);
  body.scrollTop=Math.max(0,target);});}
closeButton.addEventListener('click',()=>close());overlay.addEventListener('click',e=>{if(e.target===overlay)close();});
document.addEventListener('click',e=>{const b=e.target.closest('[data-open-panel]');if(b){e.preventDefault();open(b.dataset.openPanel);}else if(!menu.contains(e.target))menu.open=false;});
document.addEventListener('keydown',e=>{if(e.key==='Escape'){if(current){e.preventDefault();close();}else menu.open=false;}
 if(current&&e.key==='Tab'){const focusable=[...sheet.querySelectorAll('button,a[href],input,select,textarea,summary,[tabindex="0"]')].filter(e=>!e.disabled&&e.getClientRects().length);const first=focusable[0],last=focusable[focusable.length-1];if(!first){e.preventDefault();return;}if(e.shiftKey&&(document.activeElement===first||document.activeElement===title)){e.preventDefault();last.focus();}else if(!e.shiftKey&&(document.activeElement===last||!sheet.contains(document.activeElement))){e.preventDefault();first.focus();}}
});
window.addEventListener('resize',viewport);window.visualViewport?.addEventListener('resize',viewport);window.visualViewport?.addEventListener('scroll',viewport);
function anchor(){const h=location.hash;if(h==='#intake-form')open('intake');else if(h==='#ai-wallet')open('wallet');else if(h==='#weight-form'){open('weight');reveal('weight-form');}}
window.addEventListener('hashchange',anchor);setTimeout(anchor,0);
window.FoodPanels={open,close,reveal,current:()=>current};
})();

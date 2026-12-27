'use strict';
if ('serviceWorker' in navigator) navigator.serviceWorker.register('./sw.js').catch(()=>{});
const join=document.querySelector('[name="invite_token"]');if(join&&location.hash){join.value=location.hash.slice(1);history.replaceState(null,'',location.pathname+location.search);}
for(const el of document.querySelectorAll('[data-copy]'))el.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(new URL(el.dataset.copy,location.href).href);el.textContent=ctT('Lien copié');}catch{el.textContent=ctT('Copie impossible : utilise le lien affiché.');}});
for(const el of document.querySelectorAll('[data-role]'))el.addEventListener('change',()=>{const role=el.selectedOptions[0]?.dataset;if(!role||!role.map)return;for(const k of ['map','admin','chat']){const field=el.form.elements.namedItem(k);if(field)field.checked=role[k]==='1';}});
const feed=document.getElementById('chat-feed');if(feed){let lastSignature=null;const after=async()=>{if(document.hidden)return;try{const r=await fetch('./?message_feed=1',{cache:'no-store',credentials:'same-origin'});if(!r.ok)return;const data=await r.json();const signature=JSON.stringify(data);if(signature===lastSignature)return;lastSignature=signature;const doc=document.scrollingElement;const nearBottom=doc&&doc.scrollHeight-doc.scrollTop-doc.clientHeight<80;feed.replaceChildren();for(const m of data){const box=document.createElement('article');box.className='bubble'+(m.mine?' mine':'');const head=document.createElement('small');head.textContent=m.label+' · '+new Date(m.created*1000).toLocaleString(window.ctLocale);const body=document.createElement('p');body.textContent=m.body;box.append(head,body);feed.append(box);}if(nearBottom)window.scrollTo(0,doc.scrollHeight);}catch{}};setInterval(after,12000);}
const cacheControl=document.getElementById('offline-cache');if(cacheControl){cacheControl.setAttribute('aria-pressed',String(localStorage.getItem('map-offline')==='1'));cacheControl.addEventListener('click',async()=>{if(!('serviceWorker' in navigator))return;try{const r=await navigator.serviceWorker.ready;const next=localStorage.getItem('map-offline')!=='1';r.active.postMessage({type:'map-cache',enabled:next});localStorage.setItem('map-offline',next?'1':'0');cacheControl.setAttribute('aria-pressed',String(next));document.getElementById('status').textContent=next?ctT('Cache activé. Recharge la page puis parcours uniquement les zones utiles.'):ctT('Cache cartographique effacé.');}catch{document.getElementById('status').textContent=ctT('Cache indisponible.');}});}

// The versioned pairing code contains only a canonical HTTPS instance URL.
const androidDialog=document.getElementById('android-dialog'),androidCode=document.getElementById('android-code'),androidStatus=document.getElementById('android-copy-status');
for(const button of document.querySelectorAll('[data-android-connect]'))button.addEventListener('click',()=>{
  const url=new URL('./',window.location.href);url.search='';url.hash='';
  if(url.protocol!=='https:'){androidCode.value='';androidStatus.textContent=ctT('HTTPS est nécessaire pour connecter l’application.');}
  else{const bytes=new TextEncoder().encode(url.href);androidCode.value='CT1.'+btoa(String.fromCharCode(...bytes)).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,'');androidStatus.textContent='';}
  document.getElementById('android-copy').disabled=!androidCode.value;
  if(!androidDialog.open)androidDialog.showModal();
});
document.getElementById('android-copy')?.addEventListener('click',async()=>{if(!androidCode.value)return;try{await navigator.clipboard.writeText(androidCode.value);androidStatus.textContent=ctT('Code copié.');}catch{androidCode.focus();androidCode.select();androidStatus.textContent=ctT('Sélectionne et copie le code.');}});

document.getElementById('map-help-open')?.addEventListener('click', () => {
  document.getElementById('map-help').showModal();
});

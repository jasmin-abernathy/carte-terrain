(() => {
 const ctx=document.getElementById('ct-notify-context');if(!ctx)return;
 const en=document.documentElement.lang==='en',t=(fr,e)=>en?e:fr;
 const key='ct-notify:'+location.pathname+':'+ctx.dataset.account;
 const btn=document.getElementById('ct-notify-enable'),status=document.getElementById('ct-notify-status');let baseline=null,timer;
 function enabled(){try{return localStorage.getItem(key)==='1';}catch{return false;}}
 function say(s){if(status)status.textContent=s;}
 if(btn){btn.addEventListener('click',async()=>{if(enabled()){localStorage.removeItem(key);btn.textContent=t('Activer les notifications','Enable notifications');return;}try{
  if(typeof Notification==='undefined'){say(t('Notifications système non disponibles sur cet appareil.','System notifications unavailable on this device.'));return;}
  if(await Notification.requestPermission()!=='granted'){say(t('Autorisation refusée.','Permission denied.'));return;}
  localStorage.setItem(key,'1');btn.textContent=t('Désactiver les notifications','Disable notifications');
 }catch{say(t('Notifications indisponibles.','Notifications unavailable.'));}});if(enabled())btn.textContent=t('Désactiver les notifications','Disable notifications');}
 async function check(){try{const r=await fetch('./?ct_unread=1',{cache:'no-store',credentials:'same-origin'});if(!r.ok)return;const d=await r.json();if(!Number.isInteger(d.unread))return;
 const badge=document.getElementById('ct-unread-badge');if(badge){badge.hidden=d.unread===0;badge.textContent=String(d.unread);}
 if(baseline!==null&&d.latest>baseline&&d.unread>0&&enabled()&&typeof Notification!=='undefined'&&Notification.permission==='granted'){try{const n=new Notification(t('Nouveau message','New message'),{body:t('Ouvre tes discussions pour le lire.','Open discussions to read it.'),tag:'ct-message'});n.onclick=()=>{window.focus();location.href='./?tools=1&tab=chat';};}catch{}}
 baseline=d.latest;
 }catch{}finally{timer=setTimeout(check,30000);}}
 check();addEventListener('pagehide',()=>clearTimeout(timer));
})();

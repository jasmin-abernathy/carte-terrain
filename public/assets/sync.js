(() => {
 const ctx=document.getElementById('ct-sync-context');if(!ctx)return;
 const en=document.documentElement.lang==='en',t=(fr,enText)=>en?enText:fr;
 const account=ctx.dataset.account,csrf=ctx.dataset.csrf;
 const key='ct-sync:'+location.pathname+':'+account,enabledKey=key+':enabled';
 const active=()=>{try{return localStorage.getItem(enabledKey)==='1';}catch{return false;}};
 const get=()=>{try{return JSON.parse(localStorage.getItem(key)||'[]');}catch{return [];}};
 const persist=q=>localStorage.setItem(key,JSON.stringify(q));
 const status=document.getElementById('ct-sync-status'),list=document.getElementById('ct-sync-list'),setting=document.getElementById('ct-sync-enabled');let busy=false;
 function say(s){if(status)status.textContent=s;}
 function render(){if(!list)return;list.replaceChildren();for(const d of get()){const row=document.createElement('p');row.textContent=d.fields.title+' — '+(d.error||t('En attente','Pending'));const b=document.createElement('button');b.type='button';b.textContent=t('Retirer','Remove');b.onclick=()=>{if(confirm(t('Supprimer ce brouillon ?','Delete this draft?'))){persist(get().filter(x=>x.id!==d.id));render();}};row.append(' ',b);list.append(row);}if(!get().length)list.textContent=t('Aucun envoi en attente.','No pending uploads.');}
 async function flush(force=false){if(busy||!active()||!navigator.onLine)return;busy=true;try{for(const draft of get()){if(draft.error&&!force)continue;
  const body=new URLSearchParams({...draft.fields,action:'sync_note',account,request_id:draft.id,csrf});
  let response;try{response=await fetch('./',{method:'POST',credentials:'same-origin',cache:'no-store',body});}catch{break;}
  let data;try{data=await response.json();}catch{say(t('Reconnecte-toi pour synchroniser.','Sign in again to sync.'));break;}
  if(response.ok&&data.ok&&data.id===draft.id){persist(get().filter(x=>x.id!==draft.id));say(t('Synchronisation terminée.','Sync complete.'));}
  else if(response.status===422||response.status===403){persist(get().map(x=>x.id===draft.id?{...x,error:data.error||t('Envoi refusé','Upload refused')}:x));break;}else break;
 }}finally{busy=false;render();}}
 if(setting){setting.checked=active();setting.onchange=()=>{try{localStorage.setItem(enabledKey,setting.checked?'1':'0');if(setting.checked)flush();}catch{setting.checked=false;say(t('Stockage local indisponible.','Local storage unavailable.'));}};}
 document.getElementById('ct-sync-now')?.addEventListener('click',()=>flush(true));
 document.querySelectorAll('form.ct-form').forEach(form=>{if(form.querySelector('[name=action]')?.value!=='ct_note')return;form.addEventListener('submit',ev=>{
  if(!active())return;const fd=new FormData(form);if(fd.get('photo')?.size){if(!navigator.onLine){ev.preventDefault();say(t('Les photos nécessitent une connexion.','Photos require a connection.'));alert(t('Les photos nécessitent une connexion.','Photos require a connection.'));}return;}
  ev.preventDefault();const fields={};for(const k of ['kind','ref','title','lat','lng','status','tag','note'])fields[k]=String(fd.get(k)||'');
  try{const q=get();if(q.length>=50)throw Error();const id=Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');persist([...q,{id,fields}]);form.reset();const message=t('Note placée dans la file de synchronisation.','Note queued for synchronization.');say(message);alert(message);render();flush();}catch{alert(t('File pleine ou stockage indisponible. La note n’a pas été enregistrée.','Queue full or storage unavailable. Note not saved.'));}
 });});
 addEventListener('online',()=>flush());addEventListener('storage',render);render();flush();
})();

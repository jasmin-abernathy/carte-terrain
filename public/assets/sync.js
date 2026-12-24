(() => {
 const ctx=document.getElementById('ct-sync-context');if(!ctx)return;
 const en=document.documentElement.lang==='en',t=(fr,e)=>en?e:fr,account=ctx.dataset.account,csrf=ctx.dataset.csrf;
 const key='ct-sync:'+location.pathname+':'+account,enabledKey=key+':enabled';
 const active=()=>{try{return localStorage.getItem(enabledKey)==='1';}catch{return false;}};
 const workspace=new Set(['ct_stock_move','ct_favorite','ct_document','ct_message']);
 const allowed=new Set(['panel_save','panel_post','panel_post_municipal','street_run','ct_note',...workspace]);
 const open=new Promise((resolve,reject)=>{const r=indexedDB.open('ct-offline-v2',1);r.onupgradeneeded=()=>r.result.createObjectStore('queue',{keyPath:'id'});r.onsuccess=()=>resolve(r.result);r.onerror=()=>reject(r.error);});
 async function tx(mode,fn){const db=await open;return new Promise((resolve,reject)=>{const tr=db.transaction('queue',mode);const r=fn(tr.objectStore('queue'));tr.oncomplete=()=>resolve(r.result);tr.onerror=()=>reject(tr.error);tr.onabort=()=>reject(tr.error);});}
 const get=async()=>((await tx('readonly',s=>s.getAll())).filter(d=>d.key===key).sort((a,b)=>a.created-b.created));
 const put=d=>tx('readwrite',s=>s.put(d)),remove=id=>tx('readwrite',s=>s.delete(id));
 const status=document.getElementById('ct-sync-status'),list=document.getElementById('ct-sync-list'),setting=document.getElementById('ct-sync-enabled');let busy=false;
 function say(s){if(status)status.textContent=s;}
 async function render(){if(!list)return;try{list.replaceChildren();let rows=await get();for(const d of rows){const row=document.createElement('p');row.textContent=d.title+' — '+(d.error||t('En attente','Pending'));const b=document.createElement('button');b.type='button';b.textContent=t('Retirer','Remove');b.onclick=async()=>{if(confirm(t('Supprimer ce brouillon ?','Delete this draft?'))){await remove(d.id);render();}};row.append(' ',b);list.append(row);}if(!rows.length)list.textContent=t('Aucun envoi en attente.','No pending uploads.');}catch{say(t('Stockage local indisponible.','Local storage unavailable.'));}}
 async function enqueue(body){const rows=await get();if(rows.length>=50)throw Error(t('File pleine.','Queue full.'));
 const entries=[...body.entries()].filter(([k,v])=>!['csrf','ajax','account','request_id'].includes(k)&&(!(v instanceof Blob)||v.size>0));let size=0;for(const [,v] of entries)size+=v instanceof Blob?v.size:String(v).length;if(size>(body.get('action')==='ct_document'?9:4)*1024*1024)throw Error(t('Fichier trop volumineux.','File too large.'));
 const id=Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');const action=String(body.get('action'));const draft={id,key,action,entries,title:String(body.get('title')||body.get('name')||body.get('street')||action),created:Date.now()};await put(draft);return draft;}
 async function send(draft){const body=new FormData();for(const [k,v] of draft.entries)body.append(k,v);body.set('csrf',csrf);body.set('action',draft.action==='ct_note'?'sync_note':workspace.has(draft.action)?'sync_workspace':draft.action);if(workspace.has(draft.action))body.set('original_action',draft.action);body.set('ajax','1');body.set('account',account);body.set('request_id',draft.id);
 let response;try{response=await fetch('./',{method:'POST',credentials:'same-origin',cache:'no-store',body});}catch{return null;}
 let data;try{data=await response.json();}catch{return null;}
 if(response.ok&&data.ok){await remove(draft.id);return data;}
 if([400,403,422].includes(response.status)){draft.error=data.error||t('Envoi refusé','Upload refused');await put(draft);throw Error(draft.error);}return null;}
 async function flush(force=false){if(busy||!active()||!navigator.onLine)return;busy=true;try{for(const d of await get()){if(d.error&&!force)continue;try{if(!await send(d))break;}catch{break;}}}catch{}finally{busy=false;render();}}
 // Migrate old text-only drafts, preserving their request IDs.
 (async()=>{try{const old=JSON.parse(localStorage.getItem(key)||'[]');for(const d of old)if(d.id&&d.fields){await put({id:d.id,key,action:'ct_note',entries:Object.entries(d.fields),title:d.fields.title||'Note',created:Date.now(),error:d.error});}localStorage.removeItem(key);}catch{}render();flush();})();
 window.CTOffline={active,async submit(body){if(!active()||!allowed.has(body.get('action')))return null;
 const draft=await enqueue(body);let data=null;
 if(navigator.onLine){try{data=await send(draft);}catch(e){throw e;}}
 if(data)return data;
 const err=new Error(t('Enregistré sur cet appareil. Envoi au retour du réseau.','Saved on this device. Upload when connected.'));err.ctQueued=true;throw err;
 }};
 if(setting){setting.checked=active();setting.onchange=()=>{try{localStorage.setItem(enabledKey,setting.checked?'1':'0');if(setting.checked)flush();}catch{setting.checked=false;}};}
 document.getElementById('ct-sync-now')?.addEventListener('click',()=>flush(true));
 document.querySelectorAll('form.ct-form').forEach(form=>{const action=form.querySelector('[name=action]')?.value;if(action!=='ct_note'&&!workspace.has(action))return;form.addEventListener('submit',async ev=>{if(!active())return;ev.preventDefault();const button=form.querySelector('button[type=submit]');if(button?.disabled)return;if(button)button.disabled=true;try{await window.CTOffline.submit(new FormData(form));form.reset();location.reload();}catch(err){if(err.ctQueued)form.reset();alert(err.message);}finally{if(button)button.disabled=false;render();}});});
 addEventListener('online',()=>flush());addEventListener('storage',render);setInterval(()=>flush(),30000);
})();

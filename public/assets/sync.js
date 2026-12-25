(() => {
 const ctx=document.getElementById('ct-sync-context'), offlinePage=document.documentElement.hasAttribute('data-ct-offline');
 const basePath=new URL('./',location.href).pathname, markerKey='ct-offline-account:'+basePath;
 const read=(k)=>{try{return localStorage.getItem(k);}catch{return null;}};
 const write=(k,v)=>{try{localStorage.setItem(k,v);return true;}catch{return false;}};
 const forget=()=>{try{localStorage.removeItem(markerKey);}catch{}};
 let marker=null;try{marker=JSON.parse(read(markerKey)||'null');}catch{}
 if(!ctx&&!offlinePage){forget();return;}
 if(!ctx&&(!marker||typeof marker.account!=='string'||typeof marker.key!=='string'))return;
 const en=ctx?document.documentElement.lang==='en':marker?.en===true,t=(fr,e)=>en?e:fr,account=ctx?ctx.dataset.account:marker.account,csrf=ctx?ctx.dataset.csrf:'';
 const key=ctx?'ct-sync:'+location.pathname+':'+account:marker.key,enabledKey=key+':enabled',modeKey=key+':network';
 const active=()=>read(enabledKey)==='1';
 const mode=()=>['any','wifi','manual'].includes(read(modeKey))?read(modeKey):'any';
 const networkType=()=>navigator.connection?.type||'unknown';
 const canAuto=()=>!!ctx&&active()&&navigator.onLine&&mode()!=='manual'&&(mode()==='any'||networkType()==='wifi');
 const fieldAllowed=ctx?ctx.dataset.field==='1':marker.field===true;
 let config=marker?.config||{};if(ctx){try{config=JSON.parse(ctx.dataset.geocode||'{}');}catch{config={};}}
 function remember(){if(ctx&&active())write(markerKey,JSON.stringify({account,key,en,field:fieldAllowed,config}));else if(ctx)forget();}
 if(ctx)remember();
 document.addEventListener('submit',ev=>{if(ev.submitter?.value==='logout'||ev.target.querySelector('[name="action"][value="logout"]'))forget();});
 if(!ctx&&!active())return;
 const workspace=new Set(['ct_stock_move','ct_favorite','ct_document']);
 const allowed=new Set(['panel_save','panel_post','panel_post_municipal','street_run','ct_note',...workspace]);
 const open=new Promise((resolve,reject)=>{const r=indexedDB.open('ct-offline-v2',1);r.onupgradeneeded=()=>r.result.createObjectStore('queue',{keyPath:'id'});r.onsuccess=()=>resolve(r.result);r.onerror=()=>reject(r.error);});
 async function tx(mode,fn){const db=await open;return new Promise((resolve,reject)=>{const tr=db.transaction('queue',mode);const r=fn(tr.objectStore('queue'));tr.oncomplete=()=>resolve(r.result);tr.onerror=()=>reject(tr.error);tr.onabort=()=>reject(tr.error);});}
 const get=async()=>((await tx('readonly',s=>s.getAll())).filter(d=>d.key===key).sort((a,b)=>a.created-b.created));
 const put=d=>tx('readwrite',s=>s.put(d)),remove=id=>tx('readwrite',s=>s.delete(id));
 const status=document.getElementById('ct-sync-status'),list=document.getElementById('ct-sync-list'),setting=document.getElementById('ct-sync-enabled');let busy=false;
 function say(s){if(status)status.textContent=s;}
 async function render(){
   if(!list)return;
   try{
     const rows=await get(),count=document.getElementById('ct-sync-count');list.replaceChildren();
     if(count){count.hidden=false;count.textContent=String(rows.length);}
     for(const d of rows){
       const row=document.createElement('div');row.className='ct-sync-row';
       const copy=document.createElement('div');copy.className='ct-sync-row-copy';
       const title=document.createElement('strong');title.textContent=d.title;
       const info=document.createElement('small');info.textContent=d.action==='ct_message'?t('Ancien brouillon : non envoyé, à copier dans la messagerie sécurisée.','Legacy draft: not uploaded, copy into secure messaging.'):d.error||t('En attente','Pending');copy.append(title,info);if(d.action==='ct_message'){const box=document.createElement('details'),label=document.createElement('summary'),body=document.createElement('textarea');label.textContent=t('Voir le brouillon','View draft');body.readOnly=true;body.rows=3;body.value=String(new Map(d.entries).get('body')||'');box.append(label,body);copy.append(box);}
       const b=document.createElement('button');b.type='button';b.textContent=t('Retirer','Remove');b.setAttribute('aria-label',t('Retirer : ','Remove: ')+d.title);
       b.onclick=async()=>{if(confirm(t('Supprimer ce brouillon ?','Delete this draft?'))){await remove(d.id);render();}};
       row.append(copy,b);list.append(row);
     }
     if(!rows.length){const empty=document.createElement('p');empty.className='ct-sync-empty';empty.textContent=t('Aucun envoi en attente.','No pending uploads.');list.append(empty);}
   }catch{say(t('Stockage local indisponible.','Local storage unavailable.'));}
 }
 async function enqueue(body){const rows=await get();if(rows.length>=50)throw Error(t('File pleine.','Queue full.'));
 const entries=[...body.entries()].filter(([k,v])=>!['csrf','ajax','account','request_id'].includes(k)&&(!(v instanceof Blob)||v.size>0));let size=0;for(const [,v] of entries)size+=v instanceof Blob?v.size:String(v).length;if(size>(body.get('action')==='ct_document'?9:4)*1024*1024)throw Error(t('Fichier trop volumineux.','File too large.'));
 const id=Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');const action=String(body.get('action'));const draft={id,key,action,entries,title:String(body.get('title')||body.get('name')||body.get('street')||action),created:Date.now()};await put(draft);return draft;}
 async function locateDraft(draft){
   if(!['panel_save','street_run'].includes(draft.action))return true;
   const values=new Map(draft.entries),lat=values.get('lat'),lng=values.get('lng');
   if(lat!==''&&lng!==''&&lat!=null&&lng!=null&&Number.isFinite(+lat)&&Number.isFinite(+lng))return true;
   const query=values.get('offline_address');if(!query)return false;
   const endpoint=config.endpoint,bounds=config.bounds;if(!endpoint||!Array.isArray(bounds))return false;
   let response;try{const u=new URL(endpoint);u.searchParams.set('q',query);u.searchParams.set('limit','5');response=await fetch(u,{credentials:'omit',referrerPolicy:'no-referrer'});if(!response.ok)return null;response=await response.json();}catch{return null;}
   const normalize=s=>String(s||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();
   const commune=normalize(values.get('commune')),street=normalize(values.get('street'));
   const hits=(response.features||[]).filter(f=>{const c=f.geometry?.coordinates,p=f.properties||{};if(!Array.isArray(c)||!Number.isFinite(c[0])||!Number.isFinite(c[1])||c[0]<bounds[0][0]||c[0]>bounds[1][0]||c[1]<bounds[0][1]||c[1]>bounds[1][1])return false;if(commune&&normalize(p.city)!==commune)return false;if(street&&normalize(p.street||p.name)!==street)return false;return Number(p.score)>=0.65;});
   // Do not guess if the location is unclear. Keep the local record for review.
   if(!hits.length)return false;
   const best=hits[0];if(hits.length>1&&Math.abs(Number(best.properties.score)-Number(hits[1].properties.score))<0.03&&normalize(best.properties.label)!==normalize(hits[1].properties.label))return false;
   const [x,y]=best.geometry.coordinates;draft.entries=draft.entries.filter(([k])=>!['lat','lng'].includes(k));draft.entries.push(['lat',String(y)],['lng',String(x)]);await put(draft);return true;
 }
 async function send(draft){if(draft.action==='ct_message')return null;const located=await locateDraft(draft);if(located===null)return null;if(!located){draft.error=t('Adresse non localisée. La saisie est conservée sur cet appareil.','Address not located. Entry remains on this device.');await put(draft);throw Error(draft.error);}const body=new FormData();for(const [k,v] of draft.entries)if(k!=='offline_address')body.append(k,v);body.set('csrf',csrf);body.set('action',draft.action==='ct_note'?'sync_note':workspace.has(draft.action)?'sync_workspace':draft.action);if(workspace.has(draft.action))body.set('original_action',draft.action);body.set('ajax','1');body.set('account',account);body.set('request_id',draft.id);
 let response;try{response=await fetch('./',{method:'POST',credentials:'same-origin',cache:'no-store',body});}catch{return null;}
 let data;try{data=await response.json();}catch{return null;}
 if(response.ok&&data.ok){await remove(draft.id);return data;}
 if([400,403,422].includes(response.status)){draft.error=data.error||t('Envoi refusé','Upload refused');await put(draft);throw Error(draft.error);}return null;}
 async function flush(force=false){if(busy||!ctx||!active()||!navigator.onLine||(!force&&!canAuto()))return;busy=true;try{for(const d of await get()){if(!force&&!canAuto())break;if(d.action==='ct_message'||(d.error&&!force))continue;try{if(!await send(d))break;}catch{break;}}}catch{}finally{busy=false;render();}}
 // Migrate old text-only drafts, preserving their request IDs.
 (async()=>{try{const old=JSON.parse(localStorage.getItem(key)||'[]');for(const d of old)if(d.id&&d.fields){await put({id:d.id,key,action:'ct_note',entries:Object.entries(d.fields),title:d.fields.title||'Note',created:Date.now(),error:d.error});}localStorage.removeItem(key);}catch{}render();flush();})();
 window.CTOffline={active,async submit(body){if(!active()||!allowed.has(body.get('action')))return null;
 const draft=await enqueue(body);let data=null;
 if(canAuto()){try{data=await send(draft);}catch(e){throw e;}}
 if(data)return data;
 const err=new Error(t('Enregistré sur cet appareil. Envoi selon tes réglages.','Saved on this device. Upload according to your settings.'));err.ctQueued=true;throw err;
 }};
 const network=document.getElementById('ct-sync-network');
 const choices=network?[...network.querySelectorAll('input[type="radio"]')]:[],enabledState=document.getElementById('ct-sync-enabled-state'),wifiHelp=document.getElementById('ct-sync-wifi-help');
 function refreshControls(){if(setting)setting.checked=active();for(const choice of choices)choice.checked=choice.value===mode();if(enabledState)enabledState.textContent=active()?t('Activé sur cet appareil','Enabled on this device'):t('Désactivé sur cet appareil','Disabled on this device');if(wifiHelp)wifiHelp.hidden=mode()!=='wifi';}
 refreshControls();
 for(const choice of choices)choice.addEventListener('change',()=>{if(choice.checked){if(!write(modeKey,choice.value))say(t('Réglage non enregistré.','Setting not saved.'));refreshControls();remember();flush();}});
 if(setting)setting.onchange=()=>{if(!write(enabledKey,setting.checked?'1':'0')){say(t('Stockage local indisponible.','Local storage unavailable.'));refreshControls();return;}refreshControls();remember();if(setting.checked)flush();};
 document.getElementById('ct-sync-now')?.addEventListener('click',async ev=>{if(!active()){say(t('Active le mode hors connexion pour synchroniser.','Enable offline mode to sync.'));return;}if(!navigator.onLine){say(t('Pas de connexion. Tes saisies restent sur cet appareil.','No connection. Your entries remain on this device.'));return;}if(busy)return;const button=ev.currentTarget;button.disabled=true;say(t('Synchronisation en cours…','Synchronizing…'));try{await flush(true);const pending=await get();say(pending.length?t('Des saisies restent en attente. Vérifie la liste ci-dessous.','Some entries are still pending. Check the list below.'):t('Tout est synchronisé.','All entries synchronized.'));}catch{say(t('Synchronisation indisponible. Réessaie plus tard.','Sync unavailable. Try again later.'));}finally{button.disabled=false;}});
 document.querySelectorAll('form.ct-form').forEach(form=>{const action=form.querySelector('[name=action]')?.value;if(action!=='ct_note'&&!workspace.has(action))return;form.addEventListener('submit',async ev=>{if(!active())return;ev.preventDefault();const button=form.querySelector('button[type=submit]');if(button?.disabled)return;if(button)button.disabled=true;try{await window.CTOffline.submit(new FormData(form));form.reset();location.reload();}catch(err){if(err.ctQueued)form.reset();alert(err.message);}finally{if(button)button.disabled=false;render();}});});
  // A static, cached screen is available even after the map/app is reopened offline.
 const form=document.getElementById('ct-offline-entry');let entryDirty=false,reconnectRequested=false;
 function reconnect(){if(!offlinePage||!active()||!navigator.onLine||mode()==='manual'||(mode()==='wifi'&&networkType()!=='wifi'))return;reconnectRequested=true;if(entryDirty){say(t('Réseau disponible : termine ta saisie avant la reconnexion.','Network available: finish your entry before reconnecting.'));return;}location.replace('./?tools=1&tab=offline');}
 if(form&&fieldAllowed&&active()){
   form.hidden=false;document.getElementById('ct-offline-unavailable')?.setAttribute('hidden','');
   if(en)document.querySelectorAll('[data-offline-en]').forEach(el=>{el.textContent=el.dataset.offlineEn;});
   const kind=form.elements.kind,street=form.querySelector('[data-kind="street"]'),point=form.querySelector('[data-kind="point"]'),gps=form.querySelector('[data-gps]'),entryStatus=document.getElementById('ct-offline-entry-status');
   const today=new Date();form.elements.date.value=today.getFullYear()+'-'+String(today.getMonth()+1).padStart(2,'0')+'-'+String(today.getDate()).padStart(2,'0');
   let current=null;
   function showKind(){const isStreet=kind.value==='street';street.hidden=!isStreet;point.hidden=isStreet;for(const e of street.querySelectorAll('input,textarea'))e.disabled=!isStreet;for(const e of point.querySelectorAll('input,textarea'))e.disabled=isStreet;}
   kind.addEventListener('change',showKind);form.addEventListener('input',()=>{entryDirty=true;});showKind();
   gps.addEventListener('click',()=>{entryDirty=true;entryStatus.textContent=t('Recherche de ta position…','Finding your location…');if(!navigator.geolocation){entryStatus.textContent=t('GPS indisponible. Renseigne l’adresse.','GPS unavailable. Enter the address.');return;}navigator.geolocation.getCurrentPosition(p=>{current=[p.coords.longitude,p.coords.latitude];entryStatus.textContent=t('Position enregistrée pour cette saisie.','Location saved for this entry.');},()=>{entryStatus.textContent=t('GPS indisponible. Renseigne l’adresse.','GPS unavailable. Enter the address.');},{timeout:12000,maximumAge:0,enableHighAccuracy:true});});
   form.addEventListener('submit',async ev=>{ev.preventDefault();const button=form.querySelector('button[type="submit"]');button.disabled=true;try{
     const d=new FormData(form),body=new FormData(),isStreet=kind.value==='street';
     body.set('action',isStreet?'street_run':'panel_save');body.set('lat',current?String(current[1]):'');body.set('lng',current?String(current[0]):'');body.set('note',String(d.get('note')||'').trim());
     if(isStreet){const streetName=String(d.get('street')||'').trim(),commune=String(d.get('commune')||'').trim();body.set('street',streetName);body.set('commune',commune);body.set('run_on',String(d.get('date')));body.set('offline_address',streetName+', '+commune);const misses=String(d.get('misses')||'').split(/\n+/).map(v=>v.trim()).filter(Boolean);if(misses.length>40||misses.some(m=>new TextEncoder().encode(m).length>160))throw Error(t('40 adresses de 160 octets au maximum.','Up to 40 addresses of 160 bytes each.'));for(const m of misses)body.append('miss[]',m);}
     else{const name=String(d.get('name')||'').trim(),address=String(d.get('address')||'').trim();if(!current&&!address)throw Error(t('Renseigne l’adresse ou utilise le GPS.','Enter the address or use GPS.'));body.set('name',name);body.set('address',address);body.set('posted_on',String(d.get('date')));body.set('offline_address',address);}
     await enqueue(body);entryStatus.textContent=t('Saisie conservée sur cet appareil. Elle sera synchronisée selon tes réglages.','Entry saved on this device. It will sync according to your settings.');current=null;form.elements.note.value='';for(const e of form.querySelectorAll('input[type="text"],textarea'))e.value='';entryDirty=false;render();if(reconnectRequested)reconnect();
   }catch(e){entryStatus.textContent=e.message;}finally{button.disabled=false;}});
 }

 addEventListener('online',()=>{if(offlinePage){say(t('Réseau disponible : reconnecte-toi pour synchroniser.','Network available: reconnect to sync.'));reconnect();}else flush();});navigator.connection?.addEventListener?.('change',()=>{if(offlinePage)reconnect();else flush();});addEventListener('storage',()=>{refreshControls();render();});setInterval(()=>flush(),30000);
})();

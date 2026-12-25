(() => {
  const en = document.documentElement.lang === 'en';
  document.querySelectorAll('[data-ct-confirm]').forEach(b=>b.addEventListener('click',e=>{if(!confirm(en?'Confirm deletion?':'Confirmer la suppression ?'))e.preventDefault();}));
  document.querySelectorAll('[data-ct-print]').forEach(b=>b.addEventListener('click',()=>window.print()));
  // An address lookup is sent only on request; no notes or account details are sent.
  const tr=(fr,english)=>en?english:fr;
  document.querySelectorAll('[data-ct-address]').forEach(picker=>{
    const form=picker.closest('form'),query=picker.querySelector('[data-address-query]'),button=picker.querySelector('[data-address-search]'),status=picker.querySelector('[data-address-status]'),results=picker.querySelector('[data-address-results]');
    const lat=form.elements.lat,lng=form.elements.lng,title=form.elements.title;
    let cfg;try{cfg=JSON.parse(picker.dataset.ctAddress);}catch{return;}
    let selected=picker.dataset.selected==='1',revision=0,controller=null,autoTitle=title.value;
    const say=message=>{status.textContent=message;};
    const clearResults=()=>{results.replaceChildren();results.hidden=true;};
    const valid=p=>Array.isArray(p)&&p.length>=2&&Number.isFinite(p[0])&&Number.isFinite(p[1])&&p[0]>=Number(cfg.bounds[0][0])&&p[0]<=Number(cfg.bounds[1][0])&&p[1]>=Number(cfg.bounds[0][1])&&p[1]<=Number(cfg.bounds[1][1]);
    const invalidate=()=>{revision++;controller?.abort();controller=null;button.disabled=false;selected=false;lat.value='';lng.value='';clearResults();say(tr('Choisis une adresse dans les résultats.','Choose an address from the results.'));};
    const select=(point,label)=>{
      revision++;controller?.abort();controller=null;button.disabled=false;
      lng.value=String(point[0]);lat.value=String(point[1]);selected=true;query.value=label;
      if(!title.value.trim()||title.value===autoTitle){let short='';for(const ch of label){if(new TextEncoder().encode(short+ch).length>160)break;short+=ch;}title.value=short;autoTitle=short;}
      if(form.elements.kind)form.elements.kind.value='location';
      if(form.elements.ref)form.elements.ref.value='';
      clearResults();say(tr('Adresse sélectionnée : ','Selected address: ')+label);query.setCustomValidity('');
    };
    async function search(){
      const q=query.value.trim();invalidate();
      if(q.length<3){say(tr('Saisis au moins trois caractères.','Enter at least three characters.'));query.focus();return;}
      const ticket=revision;const request=new AbortController();controller=request;const signal=request.signal;button.disabled=true;say(tr('Recherche en cours…','Searching…'));
      const timeout=setTimeout(()=>request.abort(),12000);
      try{
        const u=new URL(cfg.endpoint);u.searchParams.set('q',q);u.searchParams.set('limit','8');u.searchParams.set('autocomplete','1');u.searchParams.set('index','address');u.searchParams.set('lon',String(cfg.center[0]));u.searchParams.set('lat',String(cfg.center[1]));
        const response=await fetch(u,{credentials:'omit',referrerPolicy:'no-referrer',signal});if(!response.ok)throw Error('Geocoder');
        const data=await response.json();if(ticket!==revision)return;
        const hits=(Array.isArray(data.features)?data.features:[]).filter(f=>valid(f?.geometry?.coordinates)&&typeof f?.properties?.label==='string'&&f.properties.label.trim()).slice(0,8);
        if(!hits.length){say(tr('Aucune adresse dans la zone. Précise la commune ou choisis sur la carte.','No address in this area. Add the town or choose on the map.'));return;}
        for(const hit of hits){const b=document.createElement('button');b.type='button';b.textContent=hit.properties.label;b.addEventListener('click',()=>select(hit.geometry.coordinates,hit.properties.label));results.append(b);}
        results.hidden=false;say(tr('Sélectionne le résultat correspondant.','Select the matching result.'));
      }catch{if(ticket===revision)say(tr('Recherche indisponible. Réessaie ou choisis sur la carte.','Search unavailable. Try again or choose on the map.'));}
      finally{clearTimeout(timeout);if(ticket===revision){button.disabled=false;controller=null;}}
    }
    query.addEventListener('input',()=>{query.setCustomValidity('');invalidate();});
    query.addEventListener('keydown',ev=>{if(ev.key==='Enter'){ev.preventDefault();search();}});
    button.addEventListener('click',search);
    form.addEventListener('submit',ev=>{if(!selected||!lat.value||!lng.value||!valid([Number(lng.value),Number(lat.value)])){ev.preventDefault();say(tr('Sélectionne d’abord une adresse ou un lieu sur la carte.','First select an address or a place on the map.'));query.focus();}});
  });
  const root=document.getElementById('ct-drafts');if(!root)return;
  const text=document.getElementById('ct-draft-text'),status=document.getElementById('ct-draft-status');
  const key='ct-private-draft:'+location.pathname+':'+root.dataset.account;
  try{text.value=localStorage.getItem(key)||'';}catch{}
  document.getElementById('ct-draft-save').addEventListener('click',()=>{try{localStorage.setItem(key,text.value);status.textContent=en?'Draft saved on this device only.':'Brouillon conservé uniquement sur cet appareil.';}catch{status.textContent=en?'Local storage unavailable.':'Stockage local indisponible.';}});
  document.getElementById('ct-draft-clear').addEventListener('click',()=>{try{localStorage.removeItem(key);text.value='';status.textContent='';}catch{}});
})();

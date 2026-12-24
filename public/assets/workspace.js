(() => {
  const en = document.documentElement.lang === 'en';
  document.querySelectorAll('[data-ct-confirm]').forEach(b=>b.addEventListener('click',e=>{if(!confirm(en?'Confirm deletion?':'Confirmer la suppression ?'))e.preventDefault();}));
  document.querySelectorAll('[data-ct-print]').forEach(b=>b.addEventListener('click',()=>window.print()));
  const root=document.getElementById('ct-drafts');if(!root)return;
  const text=document.getElementById('ct-draft-text'),status=document.getElementById('ct-draft-status');
  const key='ct-private-draft:'+location.pathname+':'+root.dataset.account;
  try{text.value=localStorage.getItem(key)||'';}catch{}
  document.getElementById('ct-draft-save').addEventListener('click',()=>{try{localStorage.setItem(key,text.value);status.textContent=en?'Draft saved on this device only.':'Brouillon conservé uniquement sur cet appareil.';}catch{status.textContent=en?'Local storage unavailable.':'Stockage local indisponible.';}});
  document.getElementById('ct-draft-clear').addEventListener('click',()=>{try{localStorage.removeItem(key);text.value='';status.textContent='';}catch{}});
})();

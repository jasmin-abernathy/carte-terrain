'use strict';
// A syntax or loading failure in the primary map must not hide the public inventory.
(() => {
  let failed = false, started = false;
  function showInventory() {
    if (started || !failed || !document.getElementById('map') || document.querySelector('#map .maplibregl-canvas')) return;
    if(document.body.dataset.mapView==='streets')return;
    started = true;
    const legend = document.getElementById('panels-legend');
    if (!legend) return;
    legend.replaceChildren();
    for (const [kind,label] of [['exact',ctT('Coordonnée municipale')],['approx',ctT('Adresse approximative')]]) {
      const row=document.createElement('span'), dot=document.createElement('i');
      dot.className='panel-dot '+kind; dot.style.backgroundColor=kind==='exact'?'#125383':'#72b9e5';
      row.append(dot,document.createTextNode(' '+label)); legend.append(row);
    }
    const count=document.createElement('span');count.id='inventory-count';count.textContent=ctT('Chargement de l’inventaire…');legend.append(count);legend.hidden=false;
    if(document.getElementById('map').dataset.fallbackNotice==='1'){
      const note=document.createElement('p');note.setAttribute('role','status');note.textContent=ctT('Mode de secours : la carte principale n’a pas pu démarrer.');legend.after(note);
    }
    const script=document.createElement('script');script.src='assets/inventaire.js?v=6';document.head.append(script);
  }
  window.addEventListener('error', e => {
    const source=e.filename || (e.target?.tagName==='SCRIPT' ? e.target.src : '');
    if (!source) return;
    try { if (!new URL(source, location.href).pathname.endsWith('/assets/map.js')) return; } catch { return; }
    failed=true;
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',showInventory,{once:true});else showInventory();
  },true);
})();


(() => {
  const en=document.documentElement.lang==='en';
  const t=(fr,english)=>en?english:fr;
  const noteURL=(p)=>'./?'+new URLSearchParams({tools:'1',tab:'field',kind:p.kind||'location',ref:String(p.ref||''),title:String(p.title||''),lat:String(p.lat),lng:String(p.lng)});
  function link(form,p){
    if(!document.getElementById('ct-map-toggle')||!Number.isFinite(Number(p.lat))||!Number.isFinite(Number(p.lng)))return;
    const a=document.createElement('a');a.className='ct-note-link';a.href=noteURL(p);a.textContent=t('Carnet terrain et favoris','Field notebook and favorites');form.append(a);
  }
  function attach(map){
    const focus=new URLSearchParams(location.search).get('ct_focus');
    if(focus){const a=focus.split(',').map(Number);if(a.length===2&&a.every(Number.isFinite)&&Math.abs(a[0])<=90&&Math.abs(a[1])<=180)map.once('load',()=>map.easeTo({center:[a[1],a[0]],zoom:Math.min(15,map.getMaxZoom())}));}
    const toggle=document.getElementById('ct-map-toggle'),add=document.getElementById('ct-map-add');
    if(!toggle)return;
    const zone=document.getElementById('ct-map-zone');let enabled=false,data=null,mode='',first=null;
    const status=document.getElementById('status');
    function say(s){if(status)status.textContent=s;}
    const source='ct-workspace-data';
    const layers=['ct-areas','ct-areas-outline','ct-notes','ct-favorites'];
    function paint(){
      if(!enabled||!data||!map.isStyleLoaded())return;
      const fs=[];
      const point=(r,type)=>({type:'Feature',geometry:{type:'Point',coordinates:[Number(r.lng),Number(r.lat)]},properties:{kind:type,id:r.id,title:r.title,color:r.color||'#257660'}});
      (data.notes||[]).forEach(r=>fs.push(point(r,'note')));
      (data.favorites||[]).forEach(r=>fs.push(point(r,'favorite')));
      (data.zones||[]).forEach(r=>fs.push({type:'Feature',geometry:{type:'Polygon',coordinates:[[[+r.west,+r.south],[+r.east,+r.south],[+r.east,+r.north],[+r.west,+r.north],[+r.west,+r.south]]]},properties:{kind:'zone',id:r.id,title:r.title,color:r.color}}));
      const fc={type:'FeatureCollection',features:fs};
      if(map.getSource(source))map.getSource(source).setData(fc);else map.addSource(source,{type:'geojson',data:fc});
      const addLayer=(id,type,kind,paint)=>{if(!map.getLayer(id))map.addLayer({id,type,source,filter:['==',['get','kind'],kind],paint});};
      addLayer(layers[0],'fill','zone',{'fill-color':['get','color'],'fill-opacity':.10});
      addLayer(layers[1],'line','zone',{'line-color':['get','color'],'line-width':2,'line-opacity':.7});
      addLayer(layers[2],'circle','note',{'circle-color':['get','color'],'circle-radius':6,'circle-stroke-width':2,'circle-stroke-color':'#fff'});
      addLayer(layers[3],'circle','favorite',{'circle-color':'#8062ce','circle-radius':7,'circle-stroke-width':2,'circle-stroke-color':'#fff'});
      layers.forEach(id=>map.setLayoutProperty(id,'visibility','visible'));
    }
    toggle.addEventListener('click',async()=>{
      enabled=!enabled;toggle.setAttribute('aria-pressed',String(enabled));
      if(!enabled){layers.forEach(id=>{if(map.getLayer(id))map.setLayoutProperty(id,'visibility','none');});return;}
      try{const r=await fetch('./?ct_map=1',{credentials:'same-origin',cache:'no-store'});if(!r.ok)throw Error();data=await r.json();paint();}catch{enabled=false;toggle.setAttribute('aria-pressed','false');say(t('Carnet indisponible.','Notebook unavailable.'));}
    });
    map.on('style.load',paint);map.on('idle',()=>{if(enabled&&data&&!map.getSource(source))paint();});
    function setMode(next){mode=mode===next?'':next;first=null;add?.setAttribute('aria-pressed',String(mode==='note'));zone?.setAttribute('aria-pressed',String(mode==='zone'));map.getCanvas().style.cursor=mode?'crosshair':'';if(mode)say(mode==='note'?t('Touche un lieu sur la carte.','Tap a place on the map.'):t('Touche le premier coin de la zone.','Tap the first corner of the area.'));}
    add?.addEventListener('click',()=>setMode('note'));
    if(add&&new URLSearchParams(location.search).get('ct_pick')==='1')map.once('load',()=>setMode('note'));zone?.addEventListener('click',()=>setMode('zone'));
    map.on('click',ev=>{
      if(!mode)return;
      if(mode==='zone'&&!first){first=ev.lngLat;say(t('Touche le coin opposé.','Tap the opposite corner.'));return;}
      if(mode==='zone'){const b=ev.lngLat;location.href='./?'+new URLSearchParams({tools:'1',tab:'field',west:String(Math.min(first.lng,b.lng)),east:String(Math.max(first.lng,b.lng)),south:String(Math.min(first.lat,b.lat)),north:String(Math.max(first.lat,b.lat))});return;}
      location.href=noteURL({lat:ev.lngLat.lat,lng:ev.lngLat.lng});
    });
  }
  window.CTWorkspace={link,attach};
})();

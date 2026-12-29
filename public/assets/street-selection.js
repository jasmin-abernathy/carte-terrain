'use strict';
// Reusable, non-persistent named-road selection; uses the existing vector tiles.
// Select only a stationary, single-pointer tap; navigation must never select a road.
(() => {
  const HIT='terrain-street-select-hit', SOURCE='terrain-street-selection', LINE='terrain-street-selected-line';
  const empty=()=>({type:'FeatureCollection',features:[]});
  const roads=['motorway','trunk','primary','secondary','tertiary','minor','service','track','path'];
  const lineParts=g=>g?.type==='LineString'?[g.coordinates]:g?.type==='MultiLineString'?g.coordinates:[];
  const roadName=f=>String(f?.properties?.name||'').trim();
  const endPoints=line=>[line[0],line[line.length-1]];
  function near(a,b){
    if(!a||!b)return false;
    const dx=(a[0]-b[0])*111320*Math.cos((a[1]+b[1])*Math.PI/360);
    const dy=(a[1]-b[1])*111320;
    return dx*dx+dy*dy<=64;
  }
  function sameLine(a,b){return JSON.stringify(a)===JSON.stringify(b)||JSON.stringify(a)===JSON.stringify([...b].reverse());}
  function connected(seed,features){
    const chosen=lineParts(seed.geometry).filter(l=>l.length>1);
    const others=features.filter(f=>roadName(f)===roadName(seed)).flatMap(f=>lineParts(f.geometry)).filter(l=>l.length>1).slice(0,512);
    for(let i=0;i<chosen.length&&chosen.length<256;i++){
      const ends=endPoints(chosen[i]);
      for(let j=others.length-1;j>=0;j--){
        const l=others[j];
        if(sameLine(chosen[i],l)){others.splice(j,1);continue;}
        if(endPoints(l).some(a=>ends.some(b=>near(a,b)))){
          if(!chosen.some(v=>sameLine(v,l)))chosen.push(l);
          others.splice(j,1);
        }
      }
    }
    return chosen;
  }
  function nearest(map,point,features){
    let best=null,score=Infinity;
    for(const f of features){
      if(!roadName(f))continue;
      for(const line of lineParts(f.geometry))for(let i=1;i<line.length;i++){
        const a=map.project(line[i-1]),b=map.project(line[i]);
        const dx=b.x-a.x,dy=b.y-a.y,len=dx*dx+dy*dy;
        const t=len?Math.max(0,Math.min(1,((point.x-a.x)*dx+(point.y-a.y)*dy)/len)):0;
        const d=(point.x-a.x-t*dx)**2+(point.y-a.y-t*dy)**2;
        if(d<score){score=d;best=f;}
      }
    }
    return best;
  }
  let controller=null;
  function attach(map){
    if(controller)return controller;
    const button=document.getElementById('street-select'),info=document.getElementById('street-selection-info');
    let active=false,selected=null;
    const canvas=map.getCanvas(), surface=map.getCanvasContainer();
    const TAP_SLOP=8, TAP_DELAY=350;
    let candidate=null,pending=null;
    function cancelGesture(){
      candidate=null;
      if(pending!==null){clearTimeout(pending);pending=null;}
    }
    const say=message=>{if(info){info.textContent=message;info.hidden=!message;}};
    function paint(){
      const src=map.getSource(SOURCE);
      if(src)src.setData(selected?{type:'FeatureCollection',features:[{type:'Feature',geometry:selected.geometry,properties:{name:selected.name}}]}:empty());
    }
    function ensure(){
      if(!active)return;
      try{
        const style=map.getStyle();
        const named=style?.layers?.find(l=>l['source-layer']==='transportation_name'&&l.source);
        if(!named)return;
        if(!map.getLayer(HIT))map.addLayer({id:HIT,type:'line',source:named.source,'source-layer':'transportation_name',minzoom:12,filter:['all',['match',['geometry-type'],['LineString','MultiLineString'],true,false],['has','name'],['match',['get','class'],roads,true,false]],paint:{'line-color':'#ffffff','line-opacity':0.01,'line-width':20}});
        if(!map.getSource(SOURCE))map.addSource(SOURCE,{type:'geojson',data:empty()});
        if(!map.getLayer(LINE))map.addLayer({id:LINE,type:'line',source:SOURCE,layout:{'line-cap':'round','line-join':'round'},paint:{'line-color':'#7542b8','line-width':8,'line-opacity':0.9}});
        map.setLayoutProperty(HIT,'visibility','visible');
        map.setLayoutProperty(LINE,'visibility','visible');
        if(selected)paint();
      }catch(e){/* style is not ready yet; idle/style.load will retry */}
    }
    function clear(){
      cancelGesture();selected=null;paint();window.dispatchEvent(new CustomEvent('terrain:street-cleared'));
    }
    function setActive(value){
      if(active===Boolean(value))return;
      if(value&&document.getElementById('panel-add')?.getAttribute('aria-pressed')==='true'){
        document.getElementById('panel-add').click();
      }
      active=Boolean(value);
      button?.setAttribute('aria-pressed',String(active));
      if(active){
        ensure();map.getCanvas().style.cursor='crosshair';say(map.getZoom()<12?ctT('Zoome un peu, puis touche une rue nommée.'):ctT('Touche une rue nommée.'));
      }else{
        clear();if(map.getLayer(HIT))map.setLayoutProperty(HIT,'visibility','none');
        if(map.getLayer(LINE))map.setLayoutProperty(LINE,'visibility','none');
        say('');map.getCanvas().style.cursor='';
      }
    }
    if(button){button.disabled=false;button.addEventListener('click',()=>setActive(!active));}
    map.on('load',ensure);map.on('style.load',ensure);
    map.on('idle',()=>{if(active&&(!map.getLayer(HIT)||!map.getLayer(LINE)))ensure();});
    function handleSelect(ev){
      if(!active)return;
      if(map.getZoom()<12){say(ctT('Zoome encore pour sélectionner une rue.'));return;}
      if(!map.getLayer(HIT)){ensure();say(ctT('Les voies se chargent ; réessaie dans un instant.'));return;}
      const p=ev.point,area=[[p.x-14,p.y-14],[p.x+14,p.y+14]];
      const candidates=map.queryRenderedFeatures(area,{layers:[HIT]});
      const seed=nearest(map,p,candidates);
      if(!seed){say(ctT('Aucune rue nommée ici. Touche plus près de la voie.'));return;}
      const canvas=map.getCanvas();
      const visible=map.queryRenderedFeatures([[0,0],[canvas.clientWidth,canvas.clientHeight]],{layers:[HIT]});
      const lines=connected(seed,visible);
      if(!lines.length)return;
      selected={name:roadName(seed),roadClass:seed.properties?.class||null,featureId:seed.id??null,point:{lng:ev.lngLat.lng,lat:ev.lngLat.lat},geometry:{type:'MultiLineString',coordinates:lines},scope:'visible-connected-segments',source:seed.source||null,sourceLayer:seed.sourceLayer||'transportation_name'};
      paint();say(ctT('Rue sélectionnée : ')+selected.name);
      window.dispatchEvent(new CustomEvent('terrain:street-selected',{detail:structuredClone(selected)}));
    }
    // Pointer events are shared by mouse and touch. Do not also select from
    // click/touchend: browsers can synthesize a click after a touch gesture.
    surface.addEventListener('pointerdown',ev=>{
      cancelGesture();
      if(!active||!ev.isPrimary||ev.button!==0||map.isMoving()||ev.target!==canvas)return;
      candidate={id:ev.pointerId,x:ev.clientX,y:ev.clientY};
    },true);
    function moved(ev){
      return Math.hypot(ev.clientX-candidate.x,ev.clientY-candidate.y)>TAP_SLOP;
    }
    surface.addEventListener('pointermove',ev=>{
      if(candidate&&ev.pointerId===candidate.id&&moved(ev))cancelGesture();
    },true);
    surface.addEventListener('pointerup',ev=>{
      if(!candidate||ev.pointerId!==candidate.id)return;
      const valid=active&&!moved(ev)&&!map.isMoving()&&ev.target===canvas;
      candidate=null;
      if(!valid)return;
      const rect=canvas.getBoundingClientRect();
      const point={x:ev.clientX-rect.left,y:ev.clientY-rect.top};
      // Wait for the second tap of a double-tap zoom or a deferred map gesture.
      pending=setTimeout(()=>{
        pending=null;
        if(active&&!map.isMoving())handleSelect({point,lngLat:map.unproject([point.x,point.y])});
      },TAP_DELAY);
    },true);
    surface.addEventListener('pointercancel',cancelGesture,true);
    surface.addEventListener('pointerleave',()=>{if(candidate)cancelGesture();});
    surface.addEventListener('wheel',cancelGesture,{capture:true,passive:true});
    for(const event of ['movestart','dragstart','zoomstart','rotatestart','pitchstart','dblclick','remove']){
      map.on(event,cancelGesture);
    }
    controller={get active(){return active;},setActive,clear,getSelection:()=>selected?structuredClone(selected):null};
    return controller;
  }
  window.TerrainStreetSelection={attach,getSelection:()=>controller?.getSelection()??null,clear:()=>controller?.clear(),setActive:value=>controller?.setActive(value)};
})();

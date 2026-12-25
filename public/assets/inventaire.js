'use strict';
(async()=>{
  const status=document.getElementById('status');
  const count=document.getElementById('inventory-count');
  const cfg=window.CarteTerrainConfig;
  try{
    if(!cfg)throw Error(ctT('Configuration indisponible'));
    if(!window.maplibregl)throw Error(ctT('Bibliothèque cartographique indisponible'));
    const [sr,dr]=await Promise.all([
      fetch(cfg.styles.light,{credentials:'omit',referrerPolicy:'no-referrer'}),
      fetch('assets/panneaux.geojson',{credentials:'same-origin',cache:'no-cache'})
    ]);
    if(!sr.ok||!dr.ok)throw Error(ctT('Fond ou inventaire indisponible'));
    const style=await sr.json();
    let data=await dr.json();
    if(data.type!=='FeatureCollection'||!Array.isArray(data.features))throw Error(ctT('Inventaire non valide'));
    style.layers=style.layers.filter(l=>!['poi','housenumber','aerodrome_label','mountain_peak'].includes(l['source-layer'])&&!/^(poi|housenumber)/i.test(l.id));

    let municipal={};
    try{
      const fr=await fetch('./?field=1',{credentials:'same-origin',cache:'no-store'});
      if(fr.ok){
        const field=await fr.json();
        municipal=field.municipal||{};
      }
    }catch(e){}

    function daysSince(iso){
      if(!iso)return null;
      const t=Date.parse(String(iso).slice(0,10)+'T12:00:00');
      if(Number.isNaN(t))return null;
      return Math.floor((Date.now()-t)/86400000);
    }
    function ageStatus(postedOn){
      const d=daysSince(postedOn);
      if(d===null)return 0;
      return d>=7?2:1;
    }
    function enrich(fc){
      return {
        type:'FeatureCollection',
        features:(fc.features||[]).map(f=>{
          const id=f.properties&&f.properties.id;
          const st=(id&&municipal[id])?municipal[id]:null;
          const status=ageStatus(st&&st.posted_on);
          return {
            type:'Feature',
            geometry:f.geometry,
            properties:Object.assign({},f.properties,{
              status:status,
              posted_on:(st&&st.posted_on)||'',
              posted_label:(st&&st.posted_label)||'',
              post_note:(st&&st.post_note)||''
            })
          };
        })
      };
    }
    data=enrich(data);
    if(count)count.textContent=data.features.length+ctT(' entrées localisées');

    const map=new maplibregl.Map({
      container:'map',style,center:cfg.center,zoom:cfg.zoom,
      maxBounds:cfg.bounds,minZoom:cfg.min_zoom,maxZoom:cfg.max_zoom,attributionControl:true,cooperativeGestures:true
    });
    map.addControl(new maplibregl.NavigationControl({showCompass:false}),'top-right');

    let once=false,visible=true,selectedInventoryId=null;
    function inventorySelectionValue(selectedValue,normalValue){return selectedInventoryId===null?normalValue:['case',['==',['to-string',['get','id']],String(selectedInventoryId)],selectedValue,normalValue];}
    function selectInventoryPoint(id){selectedInventoryId=id==null?null:String(id);if(!map.getLayer('inventory-points'))return;map.setPaintProperty('inventory-points','circle-stroke-width',inventorySelectionValue(4,1.5));map.setPaintProperty('inventory-points','circle-stroke-color',inventorySelectionValue('#172e2a','#fff'));map.setLayoutProperty('inventory-points','circle-sort-key',inventorySelectionValue(1,0));}
    const add=()=>{
      if(once)return;once=true;
      map.addSource('inventory',{type:'geojson',data:data,attribution:cfg.inventory_attribution==='Inventaire public local'?ctT('Inventaire public local'):cfg.inventory_attribution});
      map.addLayer({
        id:'inventory-points',type:'circle',source:'inventory',layout:{'circle-sort-key':inventorySelectionValue(1,0)},
        paint:{
          'circle-radius':['interpolate',['linear'],['zoom'],9,4,14,7,18,9],
          'circle-color':[
            'case',
            ['==',['to-number',['get','status']],1],'#197969',
            ['==',['to-number',['get','status']],2],'#d4a017',
            ['==',['get','precision'],'municipale'],'#125383',
            '#72b9e5'
          ],
          'circle-stroke-width':inventorySelectionValue(4,1.5),
          'circle-stroke-color':inventorySelectionValue('#172e2a','#fff')
        }
      });
      if(!visible)map.setLayoutProperty('inventory-points','visibility','none');
      if(status)status.textContent='';
    };

    const toggle=document.getElementById('panels');
    if(toggle)toggle.addEventListener('click',()=>{
      visible=!visible;
      toggle.setAttribute('aria-pressed',String(visible));
      if(map.getLayer('inventory-points'))map.setLayoutProperty('inventory-points','visibility',visible?'visible':'none');
    });
    document.getElementById('reset')?.addEventListener('click',()=>map.easeTo({center:cfg.center,zoom:cfg.zoom}));
    map.once('load',add);
    if(map.loaded())add();

    function today(){
      const d=new Date();
      return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');
    }

    async function postCollage(payload){
      const csrf=document.getElementById('field-csrf');
      if(!csrf||!csrf.value)throw new Error(ctT('Connexion requise pour enregistrer un intervention.'));
      const body=new URLSearchParams();
      body.set('csrf',csrf.value);
      body.set('action','panel_post_municipal');
      body.set('ajax','1');
      Object.entries(payload).forEach(([k,v])=>body.set(k,v==null?'':String(v)));
      const r=await fetch('./',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body});
      let data={};
      try{data=await r.json();}catch(e){}
      if(!r.ok||data.error)throw new Error(data.error||ctT('Enregistrement impossible.'));
      return data.field||{};
    }

    let popup;
    map.on('mouseenter','inventory-points',()=>{map.getCanvas().style.cursor='pointer';});
    map.on('mouseleave','inventory-points',()=>{map.getCanvas().style.cursor='';});
    map.on('click','inventory-points',ev=>{
      if(!ev.features||!ev.features.length)return;
      popup?.remove();
      const body=document.createElement('div');
      body.className='panel-popup';
      const f=ev.features[0];
      const p=f.properties;
      selectInventoryPoint(p.id);
      const c=f.geometry.coordinates;

      const title=document.createElement('b');
      title.textContent=(p.address||ctT('Panneau'))+(p.city?' · '+p.city:'');
      body.append(title);
      if(p.detail){
        const d=document.createElement('p');d.textContent=p.detail;body.append(d);
      }
      const accuracy=document.createElement('small');
      accuracy.textContent=p.precision==='municipale'
        ?ctT('Coordonnée issue de la carte municipale.')
        :ctT('Position indicative : géocodage de l’adresse, pas du panneau lui-même.');
      body.append(accuracy);

      if(p.source){
        try{
          const url=new URL(p.source);
          if(url.protocol==='https:'){
            const a=document.createElement('a');
            a.textContent=ctT('Source municipale');a.href=url.href;a.target='_blank';a.rel='noopener noreferrer';
            body.append(a);
          }
        }catch(e){}
      }

      const state=document.createElement('p');
      if(p.posted_on){
        const age=daysSince(p.posted_on);
        state.textContent=ctT('Dernier intervention : ')+p.posted_on+(p.posted_label?' · '+p.posted_label:'')+(age!==null?' ('+age+ctT(' j)'):'');
      }else{
        state.textContent=ctT('Aucune intervention.');
      }
      body.append(state);

      const canPost=!!document.getElementById('field-csrf');
      if(canPost){
        const form=document.createElement('form');
        form.style.marginTop='8px';
        form.style.display='grid';
        form.style.gap='6px';
        const dateLab=document.createElement('label');
        dateLab.textContent=ctT('Intervention le ');
        const date=document.createElement('input');
        date.type='date';date.required=true;date.value=today();
        dateLab.append(date);
        const note=document.createElement('input');
        note.type='text';note.maxLength=500;note.placeholder=ctT('Note facultative');
        const save=document.createElement('button');
        save.type='submit';save.textContent=ctT('Enregistrer le intervention');
        form.append(dateLab,note,save);
        form.addEventListener('submit',async e=>{
          e.preventDefault();
          save.disabled=true;
          try{
            const field=await postCollage({
              municipal_id:p.id,
              name:(p.address||ctT('Panneau'))+(p.city?' · '+p.city:''),
              address:[p.address,p.detail].filter(Boolean).join(' — '),
              lat:c[1],lng:c[0],
              posted_on:date.value,
              note:note.value.trim()
            });
            municipal=field.municipal||municipal;
            if(map.getSource('inventory')){
              const base=await fetch('assets/panneaux.geojson',{credentials:'same-origin',cache:'no-cache'}).then(r=>r.json());
              map.getSource('inventory').setData(enrich(base));
            }
            popup?.remove();
            if(status)status.textContent=ctT('Intervention enregistré.');
          }catch(err){
            if(status)status.textContent=err.message;
            save.disabled=false;
          }
        });
        body.append(form);
      }

      const nextPopup=new maplibregl.Popup({maxWidth:'320px'}).setLngLat(ev.lngLat).setDOMContent(body).addTo(map);
      popup=nextPopup;
      nextPopup.on('close',()=>{if(popup===nextPopup){popup=null;selectInventoryPoint(null);}});
    });

    map.on('error',()=>{if(!once&&status)status.textContent=ctT('Le fond de carte est momentanément indisponible.');});
  }catch(err){
    if(status)status.textContent=ctT('Impossible de charger l’inventaire. Réessaie après avoir vérifié ta connexion.');
    if(count)count.textContent=ctT('Inventaire indisponible.');
  }
})();

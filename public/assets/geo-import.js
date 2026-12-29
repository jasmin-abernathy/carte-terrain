'use strict';
window.CTGeoImport = {
  attach(map, refreshPoints) {
    const box = document.getElementById('geo-import-tools');
    if (!box) return;
    const en = document.documentElement.lang === 'en';
    const tr = (fr, enText) => en ? enText : fr;
    const toggle = box.querySelector('[data-geo-toggle]');
    const status = box.querySelector('[data-geo-status]');
    const form = box.querySelector('form');
    const empty = () => ({type:'FeatureCollection',features:[]});
    let saved = empty(), preview = empty(), token = '', popup, loading = false;
    const layers = ['fill','line','point'];
    function paint(id, data, color, visible) {
      if (!map.getStyle()) return;
      if (!map.getSource(id)) {
        map.addSource(id, {type:'geojson',data});
        map.addLayer({id:id+'-fill',source:id,type:'fill',filter:['==','$type','Polygon'],paint:{'fill-color':color,'fill-opacity':0.22}});
        map.addLayer({id:id+'-line',source:id,type:'line',filter:['in','$type','LineString','Polygon'],paint:{'line-color':color,'line-width':3}});
        map.addLayer({id:id+'-point',source:id,type:'circle',filter:['==','$type','Point'],paint:{'circle-color':color,'circle-radius':7,'circle-stroke-color':'#fff','circle-stroke-width':2}});
      } else map.getSource(id).setData(data);
      for (const layer of layers) map.setLayoutProperty(id+'-'+layer,'visibility',visible?'visible':'none');
    }
    function repaint() {
      if (!map.isStyleLoaded() && !map.getSource('ctgeo-saved')) return;
      paint('ctgeo-saved',saved,'#087e8b',toggle.checked);
      paint('ctgeo-preview',preview,'#cf6500',preview.features.length>0);
    }
    map.on('load',repaint);
    map.on('style.load',repaint);
    map.on('idle',()=>{if(!map.getSource('ctgeo-saved') && map.isStyleLoaded())repaint();});
    toggle.addEventListener('change',()=>{popup?.remove();repaint();});
    for (const layer of layers) {
      map.on('click','ctgeo-saved-'+layer,event=>{
        if(!toggle.checked || !event.features?.length || document.querySelector('[aria-pressed="true"]#panel-add, [aria-pressed="true"]#street-select, [aria-pressed="true"]#ct-map-add, [aria-pressed="true"]#ct-map-zone'))return;
        const p=event.features[0].properties;
        const content=document.createElement('div'), title=document.createElement('strong'), desc=document.createElement('p');
        title.textContent=p.title||tr('Objet importé','Imported feature');desc.textContent=p.description||'';
        content.append(title,desc);
        popup?.remove();popup=new maplibregl.Popup().setLngLat(event.lngLat).setDOMContent(content).addTo(map);
      });
    }
    async function request(url,options={}) {
      const res=await fetch(url,{credentials:'same-origin',cache:'no-store',...options});
      let body;try{body=await res.json();}catch{throw new Error(tr('Réponse serveur invalide','Invalid server response'));}
      if(!res.ok)throw new Error(body.error||tr('Import impossible','Import failed'));
      return body;
    }
    async function refresh() {
      saved=await request('./?geo_imported=1');repaint();
    }
    refresh().catch(error=>{status.textContent=error.message;});
    if(!form)return;
    const fields=form.querySelector('[data-geo-fields]'), file=form.querySelector('input[type=file]');
    const title=form.querySelector('[name=name_key]'), desc=form.querySelector('[name=desc_key]');
    const submit=form.querySelector('[data-geo-preview]'), confirm=form.querySelector('[data-geo-confirm]'), cancel=form.querySelector('[data-geo-cancel]');
    const clear=()=>{token='';preview=empty();fields.hidden=true;confirm.disabled=true;repaint();};
    function selectOptions(select,keys,preferred) {
      const none=new Option(tr('Aucun','None'),'');select.replaceChildren(none);
      for(const key of keys)select.add(new Option(key,key));
      const match=preferred.map(p=>keys.find(k=>k.toLowerCase()===p)).find(Boolean);
      select.value=match||'';
    }
    function zoom() {
      const points=[];
      function walk(c){if(Array.isArray(c)&&typeof c[0]==='number')points.push(c);else if(Array.isArray(c))c.forEach(walk);}
      preview.features.forEach(f=>walk(f.geometry.coordinates));
      if(!points.length)return;
      const bounds=new maplibregl.LngLatBounds(points[0],points[0]);points.forEach(p=>bounds.extend(p));
      map.fitBounds(bounds,{padding:50,maxZoom:16,duration:0});
    }
    function busy(value){loading=value;submit.disabled=value;confirm.disabled=value||!token||!preview.features.length;file.disabled=value;cancel.disabled=value;}
    form.addEventListener('submit',async e=>{
      e.preventDefault();if(loading||!file.files.length)return;
      clear();const data=new FormData(form);data.set('action','geo_preview');busy(true);
      status.textContent=tr('Analyse du fichier…','Analyzing file…');
      try{
        const result=await request('./',{method:'POST',body:data});
        token=result.token;preview={type:'FeatureCollection',features:result.features};
        const keys=[...new Set(result.features.flatMap(f=>Object.keys(f.properties)))].sort();
        selectOptions(title,keys,['name','nom','title','titre','label']);
        selectOptions(desc,keys,['description','desc','note','commentaire','address','adresse']);
        fields.hidden=!preview.features.length;
        status.textContent=tr('À importer : ','To import: ')+preview.features.length+' · '+tr('doublons : ','duplicates: ')+result.duplicates+' · '+tr('invalides ou hors zone : ','invalid or outside area: ')+result.invalid;
        repaint();zoom();
      }catch(error){status.textContent=error.message;clear();}
      finally{busy(false);}
    });
    confirm.addEventListener('click',async ()=>{
      if(loading||!token)return;
      const data=new FormData(form);
      data.delete('geo_file');data.set('action','geo_commit');data.set('token',token);busy(true);
      try{
        const result=await request('./',{method:'POST',body:data});
        clear();file.value='';toggle.checked=true;
        status.textContent=tr('Points ajoutés : ','Points added: ')+(result.points??0)+' · '+tr('lignes/zones : ','lines/areas: ')+(result.layers??0)+' · '+tr('doublons ignorés : ','duplicates skipped: ')+result.duplicates;
        try{await Promise.all([refresh(),refreshPoints?.()]);}catch{status.textContent+=' · '+tr('Recharge la page pour voir les ajouts.','Reload to see the additions.');}
      }catch(error){status.textContent=error.message;}
      finally{busy(false);}
    });
    cancel.addEventListener('click',()=>{clear();file.value='';status.textContent=tr('Import annulé','Import canceled');});
    file.addEventListener('change',()=>{clear();status.textContent='';});
  }
};

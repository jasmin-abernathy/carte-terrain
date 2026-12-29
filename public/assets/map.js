'use strict';
(async () => {
  const status = document.getElementById('status');
  const cfg=window.CarteTerrainConfig;
  if(!cfg){if(status)status.textContent=ctT('Configuration de carte indisponible.');return;}
  const center=cfg.center,bounds=cfg.bounds;
  const within = p => Array.isArray(p) && Number.isFinite(p[0]) && Number.isFinite(p[1]) && p[0]>=bounds[0][0] && p[0]<=bounds[1][0] && p[1]>=bounds[0][1] && p[1]<=bounds[1][1];
  let theme = localStorage.getItem('map-theme') === 'dark' ? 'dark' : 'positron';
  let economy = localStorage.getItem('map-economy') === '1';
  const mapStyle = async () => {
    const response = await fetch(cfg.styles[theme==='dark'?'dark':'light'], {credentials:'omit', referrerPolicy:'no-referrer'});
    if (!response.ok) throw new Error(ctT('Fond indisponible'));
    const style=await response.json();
    style.layers=style.layers.filter(layer=>!['poi','housenumber','aerodrome_label','mountain_peak'].includes(layer['source-layer'])&&!/^(poi|housenumber)/i.test(layer.id));
    return style;
  };
  let borders;
  try {
    if (!window.maplibregl) throw new Error(ctT('Bibliothèque indisponible'));
    const map = new maplibregl.Map({container:'map',style:await mapStyle(),center,zoom:cfg.zoom,maxBounds:bounds,minZoom:cfg.min_zoom,maxZoom:economy?cfg.economy_max_zoom:cfg.max_zoom,fadeDuration:economy?0:300,attributionControl:true,cooperativeGestures:true});
    window.CTWorkspace?.attach(map);
    window.CTGeoImport?.attach(map, loadField);
    map.addControl(new maplibregl.NavigationControl({showCompass:false}),'top-right');
    const routeTools = document.getElementById('route-tools');
    const routeToggle = document.getElementById('route-toggle');
    const routeActive = () => !routeTools.hidden;
    const routeControl = name => document.getElementById('route-' + name);
    const routePoints = new Map();
    const routeMarkers = [];
    let routeOrigin = null, locating = false, savingRoute = false;
    const routeCoordinates = () => [
      ...(routeOrigin ? [routeOrigin] : []),
      ...Array.from(routePoints.values())
    ];
    let roadRoute = null, routeTimer, routeRequest = null;
    function drawRoute() {
      const data = {type:'FeatureCollection', features:roadRoute ? [{
        type:'Feature', properties:{}, geometry:roadRoute.geometry
      }] : []};
      const source = map.getSource('manual-route');
      if (source) source.setData(data);
      else if (map.isStyleLoaded()) {
        map.addSource('manual-route', {type:'geojson', data});
        map.addLayer({id:'manual-route', type:'line', source:'manual-route',
          paint:{'line-color':'#803eb4','line-width':5,'line-opacity':0.9}});
      }
    }
    function updateRoute() {
      drawRoute();
      routeMarkers.splice(0).forEach(marker => marker.remove());
      routeCoordinates().forEach((point, index) => {
        const element = document.createElement('span');
        element.className = 'route-marker';
        element.textContent = routeOrigin ? String(index) : String(index + 1);
        routeMarkers.push(new maplibregl.Marker({element}).setLngLat(point).addTo(map));
      });
      const count = routePoints.size;
      routeControl('count').textContent = count ? count + (count === 1 ? ctT(' point sélectionné') : ctT(' points sélectionnés')) : '';
      routeControl('undo').disabled = savingRoute || !count;
      routeControl('clear').disabled = savingRoute || !(count || routeOrigin);
      routeControl('view').disabled = routeCoordinates().length < 2;
      routeControl('optimize').hidden = !roadRoute || count < (routeOrigin ? 2 : 3);
      routeControl('optimize').disabled = Boolean(routeRequest || savingRoute || locating);
      routeControl('locate').disabled = savingRoute || locating;
      routeControl('locate').setAttribute('aria-pressed', String(Boolean(routeOrigin)));
      routeControl('locate').textContent = routeOrigin ? ctT('Repartir du premier point') : ctT('Partir de ma position');
      routeControl('save').hidden = field.record !== true;
      routeControl('save').disabled = savingRoute || Boolean(routeRequest && roadRoute) || !count;
      routeControl('save').textContent = savingRoute ? ctT('Enregistrement…') : ctT('Marquer les points comme traités');
    }
    async function fetchRoadRoute(points, signal) {
      const coordinates = [];
      let distance = 0;
      // Share the last stop with the next request to keep every stop in order.
      const legsPerRequest = 10;
      for (let offset = 0; offset < points.length - 1; offset += legsPerRequest) {
        const stops = points.slice(offset, offset + legsPerRequest + 1).map(point => point.join(','));
        const url = new URL('https://data.geopf.fr/navigation/itineraire');
        url.search = new URLSearchParams({
          resource:'bdtopo-osrm', profile:'car', optimization:'fastest', geometryFormat:'geojson',
          start:stops.shift(), end:stops.pop()
        });
        if (stops.length) url.searchParams.set('intermediates', stops.join('|'));
        const response = await fetch(url, {signal, credentials:'omit', referrerPolicy:'no-referrer'});
        if (!response.ok) throw new Error(ctT('Itinéraire indisponible'));
        const leg = await response.json();
        if (leg.geometry?.type !== 'LineString' || leg.geometry.coordinates.length < 2 ||
            !Number.isFinite(leg.distance)) throw new Error(ctT('Tracé manquant'));
        // Keep chunks separate so any discontinuities cannot render as straight shortcuts.
        coordinates.push(leg.geometry.coordinates);
        distance += leg.distance;
      }
      return {geometry:{type:'MultiLineString', coordinates}, distance};
    }
    function routeOptimizationCandidate() {
      const remaining = Array.from(routePoints.entries());
      const ordered = routeOrigin ? [] : [remaining.shift()];
      let previous = routeOrigin || ordered[0][1];
      const distance = (a,b) => Math.hypot((a[0]-b[0])*Math.cos(a[1]*Math.PI/180),a[1]-b[1]);
      while (remaining.length) {
        const index = remaining.reduce((best,entry,i) =>
          distance(previous,entry[1]) < distance(previous,remaining[best][1]) ? i : best, 0);
        const [entry] = remaining.splice(index,1);
        ordered.push(entry);
        previous = entry[1];
      }
      return ordered;
    }
    function scheduleRoute() {
      clearTimeout(routeTimer);
      routeRequest?.abort();
      routeRequest = null;
      roadRoute = null;
      updateRoute();
      const points = routeCoordinates();
      const output = routeControl('geometry');
      routeControl('retry').hidden = true;
      if (points.length < 2) {
        output.textContent = '';
        return;
      }
      output.textContent = ctT('Calcul de l’itinéraire…');
      routeTimer = setTimeout(() => calculateRoute(points), 350);
    }
    async function calculateRoute(points, candidate = null) {
      const request = new AbortController();
      routeRequest = request;
      const timeout = setTimeout(() => request.abort(), 25000);
      const output = routeControl('geometry');
      updateRoute();
      try {
        const result = await fetchRoadRoute(points, request.signal);
        if (routeRequest !== request) return;
        if (!candidate) {
          roadRoute = result;
          output.textContent = '';
        } else if (result.distance < roadRoute.distance - 1) {
          const saved = new Intl.NumberFormat(document.documentElement.lang,{style:'unit',unit:'meter', maximumFractionDigits:0})
            .format(roadRoute.distance - result.distance);
          routePoints.clear();
          candidate.forEach(([key,point]) => routePoints.set(key,point));
          roadRoute = result;
          output.textContent = ctT('Trajet réorganisé. {distance} économisés.').replace('{distance}',saved);
        } else {
          output.textContent = ctT('L’ordre proposé ne raccourcit pas le trajet.');
        }
      } catch {
        if (routeRequest !== request) return;
        output.textContent = candidate
          ? ctT('Optimisation indisponible. Le trajet actuel est conservé.')
          : ctT('Itinéraire indisponible. Vérifie ta connexion et l’accès aux points sélectionnés.');
        routeControl('retry').hidden = Boolean(candidate);
      } finally {
        clearTimeout(timeout);
        if (routeRequest === request) {
          routeRequest = null;
          updateRoute();
        }
      }
    }
    routeControl('retry').addEventListener('click', scheduleRoute);
    routeControl('optimize').addEventListener('click', () => {
      if (!roadRoute || routeRequest || savingRoute || locating) return;
      const candidate = routeOptimizationCandidate();
      const output = routeControl('geometry');
      const original = Array.from(routePoints.keys());
      if (candidate.every(([key],i) => key === original[i])) {
        output.textContent = ctT('Les points sont déjà dans l’ordre proposé.');
        return;
      }
      output.textContent = ctT('Comparaison des itinéraires…');
      calculateRoute([...(routeOrigin ? [routeOrigin] : []), ...candidate.map(([,point]) => point)], candidate);
    });
    let switchingToRoute = false;
    function setRouteOpen(open) {
      routeTools.hidden = !open;
      routeToggle.setAttribute('aria-expanded', String(open));
      if (!open) return;
      closeSheet();
      placing = false;
      document.getElementById('panel-add')?.setAttribute('aria-pressed','false');
      streetSelection?.setActive(false);
      switchingToRoute = true;
      for (const id of ['ct-map-add','ct-map-zone']) {
        const button = document.getElementById(id);
        if (button?.getAttribute('aria-pressed') === 'true') button.click();
      }
      switchingToRoute = false;
      status.textContent = '';
    }
    routeToggle.addEventListener('click', () => setRouteOpen(!routeActive()));
    map.on('click', event => {
      if (!routeActive() || savingRoute) return;
      const layers = ['municipal-panels-points','panels-circle'].filter(id => map.getLayer(id));
      if (!layers.length) return;
      const [x,y] = [event.point.x,event.point.y];
      const hit = map.queryRenderedFeatures([[x-5,y-5],[x+5,y+5]], {layers})[0];
      if (!hit) return;
      const prefix = hit.layer.id === 'panels-circle' ? 'point:' : 'municipal:';
      const key = prefix + hit.properties.id;
      if (routePoints.has(key)) routePoints.delete(key);
      else if (routePoints.size < 200) routePoints.set(key, hit.geometry.coordinates.slice(0,2));
      else {
        routeControl('message').textContent = ctT('Le trajet peut contenir jusqu’à 200 points.');
        return;
      }
      routeControl('message').textContent = '';
      scheduleRoute();
    });
    routeControl('locate').addEventListener('click', () => {
      const message = routeControl('message');
      message.textContent = '';
      if (routeOrigin) {
        routeOrigin = null;
        scheduleRoute();
        return;
      }
      if (!navigator.geolocation) {
        message.textContent = ctT('Géolocalisation indisponible.');
        return;
      }
      locating = true;
      updateRoute();
      navigator.geolocation.getCurrentPosition(({coords}) => {
        locating = false;
        const point = [coords.longitude,coords.latitude];
        if (within(point) && routeActive() && !savingRoute) {
          routeOrigin = point;
          map.easeTo({center:point});
        } else if (!within(point)) message.textContent = ctT('Ta position est en dehors de la carte.');
        scheduleRoute();
      }, () => {
        locating = false;
        message.textContent = ctT('Position indisponible ou autorisation refusée.');
        updateRoute();
      }, {timeout:12000, maximumAge:60000});
    });
    routeControl('undo').addEventListener('click', () => {
      routePoints.delete(Array.from(routePoints.keys()).pop());
      scheduleRoute();
    });
    routeControl('clear').addEventListener('click', () => {
      routePoints.clear();
      routeOrigin = null;
      routeControl('message').textContent = '';
      scheduleRoute();
    });
    routeControl('view').addEventListener('click', () => {
      const extent = new maplibregl.LngLatBounds();
      routeCoordinates().forEach(point => extent.extend(point));
      roadRoute?.geometry.coordinates.forEach(line => line.forEach(point => extent.extend(point)));
      pauseGpsCentering();
      map.fitBounds(extent, {padding:40, maxZoom:17});
    });
    routeControl('save').addEventListener('click', async () => {
      const points = Array.from(routePoints.keys());
      const date = today();
      if (savingRoute || !points.length || field.record !== true ||
          !confirm(ctT('Enregistrer les interventions du jour pour les points sélectionnés ({count}) ?').replace('{count}',points.length))) return;
      savingRoute = true;
      const message = routeControl('message');
      message.textContent = '';
      updateRoute();
      try {
        applyField(await fieldPost('panel_post_batch', {'points[]':points, posted_on:date}));
        message.textContent = ctT('Interventions enregistrées pour la sélection.');
      } catch (error) {
        message.textContent = error.message;
      } finally {
        savingRoute = false;
        updateRoute();
      }
    });
    map.on('style.load', drawRoute);
    map.on('idle', () => {if (routeCoordinates().length && !map.getSource('manual-route')) drawRoute();});
    map.on('load', () => {routeToggle.hidden = mapView === 'streets';});
    const streetSelection=window.TerrainStreetSelection?.attach(map);
    map.on('load', () => {status.textContent='';});
    map.on('error', () => {if (!map.isStyleLoaded()) status.textContent=ctT('Le fond de carte est momentanément indisponible.');});
    const on=(id,fn)=>document.getElementById(id)?.addEventListener('click',fn);

    // Inventaire municipal (lecture + marquage intervention). Couleurs : bleu à traiter, vert <7j, jaune ≥7j.
    let mapView=['overview','points','streets'].includes(document.body.dataset.mapView)?document.body.dataset.mapView:'overview';
    let panelsData=null, panelsEnabled=mapView!=='streets', panelsLoading=null, municipalBound=false;
    let selectedPanel=null;
    function selectedPanelValue(layer, selectedValue, normalValue){
      return selectedPanel?.layer===layer?['case',['==',['to-string',['get','id']],String(selectedPanel.id)],selectedValue,normalValue]:normalValue;
    }
    function refreshPanelSelection(){
      for(const layer of ['municipal-panels-points','panels-circle']){
        if(!map.getLayer(layer))continue;
        map.setPaintProperty(layer,'circle-stroke-width',selectedPanelValue(layer,4,2));
        map.setPaintProperty(layer,'circle-stroke-color',selectedPanelValue(layer,theme==='dark'?'#ffffff':'#172e2a','#ffffff'));
        map.setLayoutProperty(layer,'circle-sort-key',selectedPanelValue(layer,1,0));
      }
    }
    function selectPanel(layer,id){
      selectedPanel=layer&&id!=null?{layer,id}:null;
      refreshPanelSelection();
    }
    // Style readiness is independent of outstanding tile/GeoJSON source requests.
    let municipalStyleReady=Boolean(map.isStyleLoaded());
    const panelButton=document.getElementById('panels'), panelLegend=document.getElementById('panels-legend');
    function daysSince(iso){if(!iso)return null;const t=Date.parse(String(iso).slice(0,10)+'T00:00:00Z');if(Number.isNaN(t))return null;const now=new Date();return Math.floor((Date.UTC(now.getFullYear(),now.getMonth(),now.getDate())-t)/86400000);}
    function ageStatus(postedOn){const d=daysSince(postedOn);if(d===null)return 0;return d>=7?2:1;}
    const panelFilters=document.getElementById('panel-filters');
    const panelStatusInputs=[...(panelFilters?.querySelectorAll('input[name="panel-status"]')||[])];
    function applyPanelStatusFilter(){
      if(!panelStatusInputs.length)return;
      const selected=panelStatusInputs.filter(input=>input.checked).map(input=>Number(input.value));
      const filter=selected.length===3?null:selected.length?['in',['get','status'],['literal',selected]]:['==',['get','status'],-1];
      for(const id of ['municipal-panels-points','panels-circle']){
        if(map.getLayer(id))map.setFilter(id,filter);
      }
    }
    for(const input of panelStatusInputs)input.addEventListener('change',applyPanelStatusFilter);
    function enrichMunicipal(data){
      const municipal=(typeof field!=='undefined'&&field&&field.municipal)?field.municipal:{};
      const feats=(data.features||[]).map(f=>{
        const id=f.properties&&f.properties.id;
        const st=(id&&municipal[id])?municipal[id]:null;
        const status=ageStatus(st&&st.posted_on);
        const props=Object.assign({},f.properties,{status:status,posted_on:(st&&st.posted_on)||'',posted_label:(st&&st.posted_label)||'',post_note:(st&&st.post_note)||''});
        return {type:'Feature',geometry:f.geometry,properties:props};
      });
      return {type:'FeatureCollection',features:feats};
    }
    function ensureMunicipalLayer(data){
      if(!municipalStyleReady&&!map.isStyleLoaded())return false;
      if(!map.getSource('municipal-panels')){
        map.addSource('municipal-panels',{type:'geojson',data:data,attribution:cfg.inventory_attribution==='Inventaire public local'?ctT('Inventaire public local'):cfg.inventory_attribution});
      } else {
        map.getSource('municipal-panels').setData(data);
      }
      if(!map.getLayer('municipal-panels-points')){
        map.addLayer({id:'municipal-panels-points',type:'circle',source:'municipal-panels',layout:{'circle-sort-key':selectedPanelValue('municipal-panels-points',1,0)},paint:{
          'circle-radius':['interpolate',['linear'],['zoom'],9,5,14,9,18,12],
          'circle-color':['case',['==',['to-number',['get','status']],1],'#197969',['==',['to-number',['get','status']],2],'#d4a017',['==',['get','precision'],'municipale'],'#125383','#72b9e5'],
          'circle-stroke-width':selectedPanelValue('municipal-panels-points',4,2),'circle-stroke-color':selectedPanelValue('municipal-panels-points',theme==='dark'?'#ffffff':'#172e2a','#ffffff'),'circle-opacity':0.95
        }});
      }
      if(map.getLayer('municipal-panels-points')){
        map.setLayoutProperty('municipal-panels-points','visibility',panelsEnabled?'visible':'none');
        applyPanelStatusFilter();
        try{map.moveLayer('municipal-panels-points');}catch(e){}
      }
      if(!municipalBound){
        municipalBound=true;
        map.on('mouseenter','municipal-panels-points',()=>{map.getCanvas().style.cursor='pointer';});
        map.on('mouseleave','municipal-panels-points',()=>{map.getCanvas().style.cursor='';});
        map.on('click','municipal-panels-points',ev=>{
          if(routeActive()||streetSelection?.active||placing)return;
          if(!ev.features||!ev.features.length)return;
          const f=ev.features[0];const p=f.properties;const c=f.geometry.coordinates;
          openMunicipal({id:p.id,address:p.address,detail:p.detail||'',city:p.city||'',precision:p.precision||'',source:p.source||'',lng:c[0],lat:c[1],posted_on:p.posted_on||'',posted_label:p.posted_label||'',post_note:p.post_note||''});
        });
      }
      return true;
    }
    function displayPanels(){
      if(!panelsData)return;
      ensureMunicipalLayer(enrichMunicipal(panelsData));
    }
    function hidePanels(){
      if(map.getLayer('municipal-panels-points'))map.setLayoutProperty('municipal-panels-points','visibility','none');
    }
    async function updatePanels(){
      panelButton&&panelButton.setAttribute('aria-pressed',String(panelsEnabled));
      if(panelLegend)panelLegend.hidden=!panelsEnabled;
      if(!panelsEnabled){hidePanels();return;}
      try{
        if(!panelsData){
          if(!panelsLoading){
            panelsLoading=fetch(new URL('assets/panneaux.geojson',window.location.href).href,{credentials:'same-origin',cache:'no-cache'})
              .then(function(r){if(!r.ok)throw new Error('HTTP '+r.status);return r.json();})
              .finally(function(){panelsLoading=null;});
          }
          panelsData=await panelsLoading;
          if(!panelsData||!Array.isArray(panelsData.features))throw new Error(ctT('GeoJSON invalide'));
        }
        // If the style is changing, the style.load/idle listeners will retry.
        if(panelsEnabled)displayPanels();
      }catch(err){
        console.error('panneaux',err);
        status.textContent=ctT('Le calque des panneaux est indisponible.');
      }
    }
    map.on('load',function(){municipalStyleReady=true;updatePanels();});
    map.on('idle',function(){if(panelsEnabled&&panelsData&&!map.getLayer('municipal-panels-points')){municipalStyleReady=true;displayPanels();}});
    // Secours si l'événement load a déjà eu lieu
    if(map.loaded())updatePanels();

    const followButton = document.getElementById('gps-follow');
    const resumeButton = document.getElementById('gps-resume');
    const gpsStatus = document.getElementById('gps-status');
    let gpsEnabled = false, gpsFollowing = false, gpsWatch = null;
    let gpsPoint = null, gpsMarker = null;

    function clearGpsWatch() {
      if (gpsWatch === null) return;
      navigator.geolocation.clearWatch(gpsWatch);
      gpsWatch = null;
    }

    function stopGps(message) {
      clearGpsWatch();
      gpsEnabled = gpsFollowing = false;
      gpsPoint = null;
      gpsMarker?.remove();
      gpsMarker = null;
      followButton.setAttribute('aria-pressed','false');
      followButton.textContent = ctT('Suivre ma position');
      resumeButton.hidden = true;
      gpsStatus.textContent = message;
    }

    function pauseGpsCentering() {
      if (!gpsEnabled || !gpsFollowing) return;
      gpsFollowing = false;
      resumeButton.hidden = false;
      gpsStatus.textContent = ctT('Centrage en pause. Le repère GPS reste actualisé.');
    }

    function resumeGpsCentering() {
      gpsFollowing = true;
      resumeButton.hidden = true;
      if (gpsPoint) map.easeTo({center:gpsPoint});
      gpsStatus.textContent = gpsPoint ? ctT('Suivi GPS actif.') : ctT('Recherche de ta position…');
    }

    function startGpsWatch() {
      if (!gpsEnabled || document.hidden || gpsWatch !== null) return;
      gpsStatus.textContent = ctT('Recherche de ta position…');
      const watch = navigator.geolocation.watchPosition(({coords}) => {
        if (gpsWatch !== watch) return;
        const point = [coords.longitude,coords.latitude];
        if (!within(point)) {
          gpsPoint = null;
          gpsMarker?.remove();
          gpsMarker = null;
          gpsStatus.textContent = ctT('Ta position est en dehors de la carte.');
          return;
        }
        const firstFix = !gpsPoint;
        gpsPoint = point;
        if (gpsMarker) gpsMarker.setLngLat(point);
        else {
          const dot = document.createElement('span');
          dot.className = 'gps-position';
          dot.setAttribute('role','img');
          dot.setAttribute('aria-label',ctT('Ma position GPS'));
          gpsMarker = new maplibregl.Marker({element:dot}).setLngLat(point).addTo(map);
        }
        if (gpsFollowing) {
          const zoom = firstFix ? Math.min(Math.max(15,map.getZoom()),map.getMaxZoom()) : map.getZoom();
          map.easeTo({center:point, zoom, duration:300});
        }
        gpsStatus.textContent = gpsFollowing ? ctT('Suivi GPS actif.') : ctT('Centrage en pause. Le repère GPS reste actualisé.');
      }, error => {
        if (gpsWatch !== watch) return;
        if (error.code === 1) {
          stopGps(ctT('Autorisation de localisation refusée.'));
          return;
        }
        gpsPoint = null;
        gpsMarker?.remove();
        gpsMarker = null;
        gpsStatus.textContent = ctT('Signal GPS indisponible. Recherche en cours…');
      }, {enableHighAccuracy:true, timeout:15000, maximumAge:0});
      gpsWatch = watch;
    }

    followButton.addEventListener('click', () => {
      if (gpsEnabled) {
        stopGps(ctT('Suivi GPS arrêté.'));
        return;
      }
      if (!navigator.geolocation?.watchPosition) {
        gpsStatus.textContent = ctT('Géolocalisation indisponible.');
        return;
      }
      gpsEnabled = gpsFollowing = true;
      followButton.setAttribute('aria-pressed','true');
      followButton.textContent = ctT('Arrêter le suivi GPS');
      startGpsWatch();
    });
    resumeButton.addEventListener('click', resumeGpsCentering);
    map.on('dragstart', pauseGpsCentering);
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) clearGpsWatch();
      else startGpsWatch();
    });
    window.addEventListener('pagehide', () => {if (gpsEnabled) stopGps('');});
    document.getElementById('gps-controls').hidden = false;

    on('reset',()=>{pauseGpsCentering();map.easeTo({center,zoom:cfg.zoom});});
    on('theme',async()=>{theme=theme==='dark'?'positron':'dark';localStorage.setItem('map-theme',theme);try{const nextStyle=await mapStyle();municipalStyleReady=false;map.setStyle(nextStyle);}catch{municipalStyleReady=Boolean(map.isStyleLoaded());status.textContent=ctT('Thème indisponible.');}});
    on('economy',()=>{economy=!economy;localStorage.setItem('map-economy',economy?'1':'0');map.setMaxZoom(economy?cfg.economy_max_zoom:cfg.max_zoom);document.getElementById('economy').setAttribute('aria-pressed',String(economy));});
    document.getElementById('economy')?.setAttribute('aria-pressed',String(economy));
    let marker;
    function place(p,label){if(!within(p)){status.textContent=ctT('Ce lieu est en dehors de la zone.');return;}pauseGpsCentering();marker?.remove();const info=document.createElement('span');info.textContent=label;marker=new maplibregl.Marker({color:'#197969'}).setLngLat(p).setPopup(new maplibregl.Popup().setDOMContent(info)).addTo(map);map.easeTo({center:p,zoom:Math.min(16,map.getMaxZoom())});marker.togglePopup();status.textContent='';}
    on('locate',()=>{if(gpsEnabled){resumeGpsCentering();return;}if(!navigator.geolocation){status.textContent=ctT('Géolocalisation indisponible.');return;}navigator.geolocation.getCurrentPosition(p=>place([p.coords.longitude,p.coords.latitude],ctT('Ma position (locale)')),()=>{status.textContent=ctT('Position indisponible ou autorisation refusée.');},{enableHighAccuracy:false,timeout:12000,maximumAge:60000});});
    function displayBorders(){if(!borders||(!municipalStyleReady&&!map.isStyleLoaded())||map.getSource('communes'))return;map.addSource('communes',{type:'geojson',data:borders,attribution:ctT('Découpage administratif · geo.api.gouv.fr')});map.addLayer({id:'communes-fill',type:'fill',source:'communes',paint:{'fill-color':'#159980','fill-opacity':0.055}});map.addLayer({id:'communes-line',type:'line',source:'communes',paint:{'line-color':'#14927f','line-width':2,'line-dasharray':[2,2]}});}
    map.on('style.load',()=>{municipalStyleReady=true;displayBorders();if(panelsData&&panelsEnabled)displayPanels();if(typeof field!=='undefined'&&field){paintField();paintBoitedStreets();}});
    on('boundaries',async()=>{if(!cfg.epci){status.textContent=ctT('Aucun périmètre administratif configuré.');return;}try{if(borders){borders=null;if(map.getLayer('communes-line'))map.removeLayer('communes-line');if(map.getLayer('communes-fill'))map.removeLayer('communes-fill');if(map.getSource('communes'))map.removeSource('communes');document.getElementById('boundaries').setAttribute('aria-pressed','false');return;}const r=await fetch(cfg.communes_url+'?'+new URLSearchParams({codeEpci:cfg.epci,format:'geojson',geometry:'contour',fields:'nom,code'}));if(!r.ok)throw Error();borders=await r.json();displayBorders();document.getElementById('boundaries').setAttribute('aria-pressed','true');}catch{status.textContent=ctT('Limites administratives momentanément indisponibles.');}});
    const today=()=>{const d=new Date();return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');};
    const sheet=document.getElementById('sheet');
    let field={panels:[],runs:[],municipal:{},admin:false,record:false,me:''}, showPanels=mapView!=='streets', showRuns=mapView!=='points', placing=false, fieldBound=false, mapReadyForPlacement=false;
    const panelById=new Map(), runById=new Map();
    function closeSheet(){selectPanel(null,null);if(!sheet)return;sheet.hidden=true;sheet.replaceChildren();}
    function openSheet(node,selection=null){if(!sheet)return;selectPanel(selection?.layer,selection?.id);sheet.replaceChildren(node);sheet.hidden=false;sheet.scrollIntoView({block:'nearest'});}
    function label(text,control){const l=document.createElement('label');l.append(document.createTextNode(text),control);return l;}
    async function fieldPost(action,fields){const body=new URLSearchParams();body.set('csrf',document.getElementById('field-csrf').value);body.set('action',action);body.set('ajax','1');for(const [k,v] of Object.entries(fields)){if(Array.isArray(v))v.forEach(item=>body.append(k,item));else body.set(k,v==null?'':String(v));}if(window.CTOffline?.active()&&['panel_save','panel_post','panel_post_municipal','street_run'].includes(action)){const data=await window.CTOffline.submit(body);return data.field;}const r=await fetch('./',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body});let data={};try{data=await r.json();}catch{data={};}if(!r.ok||data.error)throw new Error(data.error||ctT('Enregistrement impossible.'));return data.field;}
    function paintField(){if(!municipalStyleReady&&!map.isStyleLoaded())return;const panels={type:'FeatureCollection',features:field.panels.filter(p=>!p.municipal_id).map(p=>({type:'Feature',geometry:{type:'Point',coordinates:[p.lng,p.lat]},properties:{id:p.id,status:ageStatus(p.posted_on)}}))};const runs={type:'FeatureCollection',features:field.runs.map(r=>({type:'Feature',geometry:{type:'Point',coordinates:[r.lng,r.lat]},properties:{id:r.id}}))};if(!map.getSource('panels')){map.addSource('panels',{type:'geojson',data:panels});map.addLayer({id:'panels-circle',type:'circle',source:'panels',layout:{'circle-sort-key':selectedPanelValue('panels-circle',1,0)},paint:{'circle-radius':8,'circle-color':['match',['to-number',['get','status']],1,'#7c3aed',2,'#5b21b6','#c4b5fd'],'circle-stroke-width':selectedPanelValue('panels-circle',4,2),'circle-stroke-color':selectedPanelValue('panels-circle',theme==='dark'?'#ffffff':'#172e2a','#ffffff')}});map.addSource('runs',{type:'geojson',data:runs});map.addLayer({id:'runs-circle',type:'circle',source:'runs',paint:{'circle-radius':7,'circle-color':'#c47b16','circle-stroke-width':2,'circle-stroke-color':'#ffffff'}});}else{map.getSource('panels').setData(panels);map.getSource('runs').setData(runs);}if(map.getLayer('panels-circle'))map.setLayoutProperty('panels-circle','visibility',showPanels?'visible':'none');applyPanelStatusFilter();if(map.getLayer('runs-circle'))map.setLayoutProperty('runs-circle','visibility',showRuns&&mapView==='overview'?'visible':'none');if(!fieldBound){fieldBound=true;map.on('click','panels-circle',ev=>{if(routeActive()||streetSelection?.active||placing)return;const p=panelById.get(Number(ev.features?.[0]?.properties?.id));if(p)openPanel(p);});map.on('click','runs-circle',ev=>{if(routeActive()||streetSelection?.active||placing)return;const r=runById.get(Number(ev.features?.[0]?.properties?.id));if(r)openRun(r);});for(const id of ['panels-circle','runs-circle']){map.on('mouseenter',id,()=>{map.getCanvas().style.cursor='pointer';});map.on('mouseleave',id,()=>{map.getCanvas().style.cursor='';});}}}
    let boitedMoveBound = false;
    function paintBoitedStreets(){
      if(!municipalStyleReady && !map.isStyleLoaded()) return;
      if(!boitedMoveBound){
        boitedMoveBound = true;
        map.on('moveend', () => paintBoitedStreets());
      }
      const color = '#7ee2ad';
      const summary = field.streets_summary || [];
      const points = summary.filter(s => Number.isFinite(+s.lng) && Number.isFinite(+s.lat)).map(s => ({
        type: 'Feature',
        properties: {street: s.street, commune: s.commune},
        geometry: {type: 'Point', coordinates: [+s.lng, +s.lat]}
      }));
      const pointFc = {type: 'FeatureCollection', features: points};
      const lineKey = value => String(value || '').toLocaleLowerCase('fr').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
      const nearNamed = (name, lng, lat, max) => {
        const key = lineKey(name);
        const max2 = max * max;
        return summary.some(s => {
          if(lineKey(s.street) !== key) return false;
          const dx = (lng - s.lng) * 111320 * Math.cos(((lat + s.lat) / 2) * Math.PI / 180);
          const dy = (lat - s.lat) * 111320;
          return dx * dx + dy * dy <= max2;
        });
      };
      const lines = [];
      const named = map.getStyle()?.layers?.find(l => l['source-layer'] === 'transportation_name' && l.source);
      if(named && summary.length && map.isStyleLoaded()){
        try {
        const wanted = new Set(summary.map(s => lineKey(s.street)));
        const raw = map.querySourceFeatures(named.source, {sourceLayer: 'transportation_name'});
        const seen = new Set();
        for(const feature of raw){
          const name = String(feature.properties?.name || '').trim();
          if(!wanted.has(lineKey(name))) continue;
          const geometry = feature.geometry;
          const parts = geometry?.type === 'LineString' ? [geometry.coordinates] : geometry?.type === 'MultiLineString' ? geometry.coordinates : [];
          for(const part of parts){
            if(!part || part.length < 2) continue;
            if(!part.some(c => nearNamed(name, c[0], c[1], 1200))) continue;
            const id = lineKey(name) + '|' + part[0][0].toFixed(5) + ',' + part[0][1].toFixed(5) + '>' + part[part.length - 1][0].toFixed(5);
            if(seen.has(id)) continue;
            seen.add(id);
            lines.push({type: 'Feature', properties: {street: name}, geometry: {type: 'LineString', coordinates: part}});
            if(lines.length > 400) break;
          }
          if(lines.length > 400) break;
        }
        } catch {}
      }
      const lineFc = {type: 'FeatureCollection', features: lines};
      const visibility = showRuns ? 'visible' : 'none';
      if(!map.getSource('boited-streets')){
        map.addSource('boited-streets', {type: 'geojson', data: pointFc});
        map.addSource('boited-streets-lines', {type: 'geojson', data: lineFc});
        const before = map.getLayer('panels-circle') ? 'panels-circle' : undefined;
        map.addLayer({
          id: 'boited-streets-line',
          type: 'line',
          source: 'boited-streets-lines',
          layout: {'line-cap': 'round', 'line-join': 'round', visibility},
          paint: {'line-color': color, 'line-width': 6, 'line-opacity': 0.92}
        }, before);
        map.addLayer({
          id: 'boited-streets-mark',
          type: 'circle',
          source: 'boited-streets',
          layout: {visibility: mapView==='overview'?'visible':'none'},
          paint: {'circle-radius': 5, 'circle-color': color, 'circle-opacity': 0.95, 'circle-stroke-width': 2, 'circle-stroke-color': '#ffffff'}
        });
      } else {
        map.getSource('boited-streets').setData(pointFc);
        map.getSource('boited-streets-lines').setData(lineFc);
        map.setLayoutProperty('boited-streets-line', 'visibility', visibility);
        map.setLayoutProperty('boited-streets-mark', 'visibility', mapView==='overview'?'visible':'none');
        map.setPaintProperty('boited-streets-line', 'line-color', color);
        map.setPaintProperty('boited-streets-mark', 'circle-color', color);
      }
    }
    function renderRuns(){const box=document.getElementById('runs-list');if(!box)return;box.replaceChildren();if(!field.runs.length){box.textContent=ctT('Aucun passage pour l’instant.');return;}for(const r of field.runs){const b=document.createElement('button');b.type='button';const extra=r.misses.length?' · '+r.misses.length+(document.documentElement.lang==='en'?' inaccessible':(' inaccessible'+(r.misses.length>1?'s':''))):'';b.textContent=r.run_on+' · '+r.street+' ('+r.commune+') — '+r.user_label+extra;b.addEventListener('click',()=>{openRun(r);map.easeTo({center:[r.lng,r.lat],zoom:Math.min(15,map.getMaxZoom())});});box.append(b);}}
    const TERRITORY_COMMUNES=cfg.communes||[];
    function renderStreetsSummary(){
      const box = document.getElementById('streets-list');
      const sel = document.getElementById('streets-commune');
      const qEl = document.getElementById('streets-query');
      if (!box) return;
      const summary = field.streets_summary || [];
      const communes = [...new Set([...TERRITORY_COMMUNES, ...summary.map(s => s.commune).filter(Boolean)])].sort((a, b) => a.localeCompare(b, 'fr', {sensitivity:'base'}));
      if (sel && document.activeElement !== sel) {
        const keep = sel.value;
        sel.replaceChildren(new Option(ctT('Toutes'), ''));
        for (const c of communes) sel.append(new Option(c, c));
        if (communes.includes(keep)) sel.value = keep;
      }
      const q = (qEl?.value || '').trim().toLowerCase();
      const commune = sel?.value || '';
      const rows = summary.filter(s => {
        if (commune && s.commune !== commune) return false;
        if (q && !s.street.toLowerCase().includes(q)) return false;
        return true;
      });
      box.replaceChildren();
      if (!rows.length) {
        box.textContent = summary.length ? ctT('Aucune rue pour ce filtre.') : ctT('Aucune rue parcourue pour l’instant.');
        return;
      }
      for (const s of rows) {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = s.street + ' · ' + s.commune + ctT(' — dernier : ') + s.last_on;
        b.addEventListener('click', () => {
          map.easeTo({center: [s.lng, s.lat], zoom: Math.min(15, map.getMaxZoom())});
          const run = field.runs.find(r => r.street === s.street && r.commune === s.commune && r.run_on === s.last_on);
          if (run) openRun(run);
        });
        box.append(b);
      }
    }
    let fieldLoaded=false;
    function applyField(data){const first=field.record===undefined||!fieldLoaded;field=data;fieldLoaded=true;routeControl('save').hidden=data.record!==true;if(first)activateStreetMode();const addBtn=document.getElementById('panel-add');if(addBtn){addBtn.hidden=data.record===false;addBtn.disabled=data.record===false||!mapReadyForPlacement;}if(data.record===false)setPlacing(false);if(panelFilters)panelFilters.hidden=false;if(!field.municipal)field.municipal={};panelById.clear();runById.clear();for(const p of data.panels)panelById.set(p.id,p);for(const r of data.runs)runById.set(r.id,r);paintField();paintBoitedStreets();renderRuns();renderStreetsSummary();if(panelsEnabled)displayPanels();}

    function openMunicipal(p){
      const form=document.createElement('form');form.className='sheet-form';
      const title=document.createElement('strong');title.textContent=(p.address||ctT('Panneau'))+(p.city?' · '+p.city:'');form.append(title);
      if(p.detail){const d=document.createElement('p');d.textContent=p.detail;form.append(d);}
      const prec=document.createElement('p');prec.textContent=p.precision==='municipale'?ctT('Coordonnée issue de la carte municipale.'):ctT('Position indicative (géocodage de l’adresse).');form.append(prec);
      if(p.source&&/^https:\/\//i.test(p.source)){const a=document.createElement('a');a.href=p.source;a.target='_blank';a.rel='noopener noreferrer';a.textContent=ctT('Source municipale');form.append(a);}
      const state=document.createElement('p');
      if(p.posted_on){const age=daysSince(p.posted_on);state.textContent=ctT('Dernier intervention : ')+p.posted_on+' · '+(p.posted_label||'')+(p.post_note?' — '+p.post_note:'')+(age!==null?' ('+age+ctT(' j)'):'');}
      else state.textContent=ctT('Aucune intervention.');
      form.append(state);
      const date=document.createElement('input');date.type='date';date.required=true;date.value=today();
      const note=document.createElement('input');note.type='text';note.maxLength=500;note.placeholder=ctT('Note facultative');
      form.append(label(ctT('Intervention le'),date),label('Note',note));
      const row=document.createElement('div');row.className='sheet-actions';
      const save=document.createElement('button');save.type='submit';save.textContent=ctT('Enregistrer le intervention');
      const cancel=document.createElement('button');cancel.type='button';cancel.textContent=ctT('Fermer');cancel.addEventListener('click',closeSheet);
      row.append(save,cancel);form.append(row);
      form.addEventListener('submit',async ev=>{
        ev.preventDefault();save.disabled=true;
        try{
          applyField(await fieldPost('panel_post_municipal',{
            municipal_id:p.id,name:(p.address||ctT('Panneau'))+(p.city?' · '+p.city:''),address:[p.address,p.detail].filter(Boolean).join(' — '),
            lat:p.lat,lng:p.lng,posted_on:date.value,note:note.value.trim()
          }));
          closeSheet();status.textContent=ctT('Intervention enregistré.');
        }catch(err){if(err.ctQueued)closeSheet();else save.disabled=false;status.textContent=err.message;}
      });
      window.CTWorkspace?.link(form,{kind:"municipal",ref:p.id,title:[p.address,p.city].filter(Boolean).join(" · "),lat:p.lat,lng:p.lng});openSheet(form,{layer:'municipal-panels-points',id:p.id});
    }

    function openPanel(p){const form=document.createElement('form');form.className='sheet-form';const title=document.createElement('strong');title.textContent=p.name;form.append(title);if(p.address){const a=document.createElement('p');a.textContent=p.address;form.append(a);}if(p.import_description&&p.import_description!==p.address){const desc=document.createElement('p');desc.textContent=p.import_description;form.append(desc);}const state=document.createElement('p');state.textContent=p.posted_on?(ctT('Dernier intervention : ')+p.posted_on+' · '+(p.posted_label||p.posted_by)+(p.post_note?' — '+p.post_note:'')):ctT('Aucune intervention.');form.append(state);const date=document.createElement('input');date.type='date';date.required=true;date.value=today();const note=document.createElement('input');note.type='text';note.maxLength=500;note.placeholder=ctT('Note facultative');form.append(label(ctT('Intervention le'),date),label('Note',note));const row=document.createElement('div');row.className='sheet-actions';const save=document.createElement('button');save.type='submit';save.textContent=ctT('Enregistrer le intervention');const cancel=document.createElement('button');cancel.type='button';cancel.textContent=ctT('Fermer');cancel.addEventListener('click',closeSheet);row.append(save,cancel);if(field.admin||p.mine){const del=document.createElement('button');del.type='button';del.textContent=ctT('Supprimer le panneau');del.addEventListener('click',async()=>{if(!confirm(ctT('Supprimer ce point et ses interventions ?')))return;try{applyField(await fieldPost('panel_delete',{id:p.id}));closeSheet();status.textContent=ctT('Panneau supprimé.');}catch(err){status.textContent=err.message;}});row.append(del);}form.append(row);form.addEventListener('submit',async ev=>{ev.preventDefault();save.disabled=true;try{applyField(await fieldPost('panel_post',{id:p.id,posted_on:date.value,note:note.value.trim()}));closeSheet();status.textContent=ctT('Intervention enregistré.');}catch(err){if(err.ctQueued)closeSheet();else save.disabled=false;status.textContent=err.message;}});window.CTWorkspace?.link(form,{kind:"point",ref:p.id,title:p.name,lat:p.lat,lng:p.lng});openSheet(form,{layer:'panels-circle',id:p.id});}
    function openNewPanel(lngLat,seed={}){if(field.record!==true)return;if(!within([lngLat.lng,lngLat.lat])){status.textContent=ctT('Ce lieu est en dehors de la zone.');return;}const form=document.createElement('form');form.className='sheet-form';const title=document.createElement('strong');title.textContent=ctT('Nouveau point d’intervention');form.append(title);const name=document.createElement('input');name.required=true;name.maxLength=120;name.placeholder=ctT('Nom du lieu');name.value=String(seed.name||'').slice(0,120);const address=document.createElement('input');address.maxLength=200;address.placeholder=ctT('Adresse, facultatif');address.value=String(seed.address||'').slice(0,200);const date=document.createElement('input');date.type='date';date.value=seed.posted_on||'';const note=document.createElement('input');note.type='text';note.maxLength=500;note.placeholder=ctT('Note facultative');form.append(label(ctT('Nom'),name),label(ctT('Adresse'),address),label(ctT('Intervention le (vide si pas encore)'),date),label('Note',note));const row=document.createElement('div');row.className='sheet-actions';const save=document.createElement('button');save.type='submit';save.textContent=ctT('Enregistrer');const cancel=document.createElement('button');cancel.type='button';cancel.textContent=ctT('Annuler');cancel.addEventListener('click',()=>{setPlacing(false);closeSheet();});row.append(save,cancel);form.append(row);form.addEventListener('submit',async ev=>{ev.preventDefault();save.disabled=true;try{applyField(await fieldPost('panel_save',{name:name.value.trim(),address:address.value.trim(),lat:lngLat.lat,lng:lngLat.lng,posted_on:date.value,note:note.value.trim()}));setPlacing(false);closeSheet();status.textContent=ctT('Point d’intervention enregistré.');}catch(err){if(err.ctQueued){setPlacing(false);closeSheet();}else save.disabled=false;status.textContent=err.message;}});setPlacing(false);openSheet(form);map.easeTo({center:[lngLat.lng,lngLat.lat],zoom:Math.min(16,map.getMaxZoom())});}
    function openRun(r){const form=document.createElement('form');form.className='sheet-form';const title=document.createElement('strong');title.textContent=r.street+' · '+r.commune;form.append(title);const state=document.createElement('p');state.textContent=ctT('Passage le ')+r.run_on+' · '+r.user_label+(r.note?' — '+r.note:'');form.append(state);if(r.misses.length){const ul=document.createElement('ul');for(const m of r.misses){const li=document.createElement('li');li.textContent=m;ul.append(li);}form.append(ul);}else{const ok=document.createElement('p');ok.textContent=ctT('Aucune adresse inaccessible signalée.');form.append(ok);}const row=document.createElement('div');row.className='sheet-actions';const cancel=document.createElement('button');cancel.type='button';cancel.textContent=ctT('Fermer');cancel.addEventListener('click',closeSheet);row.append(cancel);if(field.admin||r.mine){const del=document.createElement('button');del.type='button';del.textContent=ctT('Supprimer ce passage');del.addEventListener('click',async()=>{if(!confirm(ctT('Supprimer ce passage ?')))return;try{applyField(await fieldPost('street_run_delete',{id:r.id}));closeSheet();status.textContent=ctT('Passage supprimé.');}catch(err){status.textContent=err.message;}});row.append(del);}form.append(row);window.CTWorkspace?.link(form,{kind:"street",ref:r.id,title:r.street+" · "+r.commune,lat:r.lat,lng:r.lng});openSheet(form);}
    function openRunForm(seed){const form=document.createElement('form');form.className='sheet-form';const title=document.createElement('strong');title.textContent=ctT('Enregistrer un passage');form.append(title);const street=document.createElement('input');street.required=true;street.maxLength=160;street.value=seed.street||'';const commune=document.createElement('input');commune.required=true;commune.maxLength=120;commune.value=seed.commune||'';if(!commune.value&&Number.isFinite(+seed.lat)&&Number.isFinite(+seed.lng)){commune.placeholder=ctT('Commune…');const u=new URL(cfg.communes_url);u.search=new URLSearchParams({lat:String(seed.lat),lon:String(seed.lng),fields:'nom',format:'json',geometry:'centre'});fetch(u,{credentials:'omit',referrerPolicy:'no-referrer'}).then(r=>r.ok?r.json():[]).then(a=>{const nom=a&&a[0]&&a[0].nom;if(nom&&document.activeElement!==commune&&!commune.value)commune.value=nom;}).catch(()=>{});}const date=document.createElement('input');date.type='date';date.required=true;date.value=today();const note=document.createElement('input');note.type='text';note.maxLength=500;note.placeholder=ctT('Note facultative');const misses=document.createElement('div');misses.className='miss-list';function addMiss(value){const line=document.createElement('div');line.className='miss-line';const input=document.createElement('input');input.type='text';input.maxLength=160;input.placeholder=ctT('Adresse inaccessible');input.value=value||'';const rm=document.createElement('button');rm.type='button';rm.textContent=ctT('Retirer');rm.addEventListener('click',()=>line.remove());line.append(input,rm);misses.append(line);}addMiss('');form.append(label(ctT('Rue'),street),label(ctT('Commune'),commune),label(ctT('Passage le'),date),label('Note',note),misses);const add=document.createElement('button');add.type='button';add.textContent=ctT('Ajouter une adresse inaccessible');add.addEventListener('click',()=>addMiss(''));const row=document.createElement('div');row.className='sheet-actions';const save=document.createElement('button');save.type='submit';save.textContent=ctT('Enregistrer le passage');const cancel=document.createElement('button');cancel.type='button';cancel.textContent=ctT('Annuler');cancel.addEventListener('click',closeSheet);row.append(save,cancel);form.append(add,row);form.addEventListener('submit',async ev=>{ev.preventDefault();const miss=[...misses.querySelectorAll('input')].map(i=>i.value.trim()).filter(Boolean);save.disabled=true;try{applyField(await fieldPost('street_run',{street:street.value.trim(),commune:commune.value.trim(),lat:seed.lat,lng:seed.lng,run_on:date.value,note:note.value.trim(),'miss[]':miss}));closeSheet();document.getElementById('results')?.replaceChildren();status.textContent=ctT('Passage enregistré.');}catch(err){if(err.ctQueued)closeSheet();else save.disabled=false;status.textContent=err.message;}});window.CTWorkspace?.link(form,{kind:"street",ref:seed.street,title:seed.street,lat:seed.lat,lng:seed.lng});openSheet(form);if(within([seed.lng,seed.lat]))map.easeTo({center:[seed.lng,seed.lat],zoom:Math.min(15,map.getMaxZoom())});}
    let placeStamp=0, touchCandidate=null;
    function setPlacing(active){
      placing=!!active;touchCandidate=null;
      document.getElementById('panel-add')?.setAttribute('aria-pressed',String(placing));
    }
    function placeFromMap(ev){
      if(!placing||field.record!==true||!ev?.lngLat)return;
      const now=Date.now();if(now-placeStamp<700)return;
      const layers=['panels-circle','runs-circle','municipal-panels-points'].filter(id=>map.getLayer(id));
      if(layers.length&&ev.point&&map.queryRenderedFeatures(ev.point,{layers}).length)return;
      placeStamp=now;openNewPanel(ev.lngLat);
    }
    for (const id of ['panel-add','street-select','ct-map-add','ct-map-zone']) {
      document.getElementById(id)?.addEventListener('click', () => {if (!switchingToRoute) setRouteOpen(false);}, true);
    }
    on('panel-add',()=>{
      if(field.record!==true||!mapReadyForPlacement)return;
      streetSelection?.setActive(false);
      const next=!placing;
      if(next){
        for(const id of ['ct-map-add','ct-map-zone']){
          const button=document.getElementById(id);
          if(button?.getAttribute('aria-pressed')==='true')button.click();
        }
      }
      setPlacing(next);
      status.textContent=placing?ctT('Touche la carte pour placer le point.'):'';if(!placing)closeSheet();
    });
    // MapLibre emits click for taps; the touch fallback also handles WebViews that
    // omit click, but explicitly rejects multi-touch, swipes and map gestures.
    map.on('click',placeFromMap);
    map.on('touchstart',ev=>{touchCandidate=placing&&ev.originalEvent?.touches?.length===1?{x:ev.point.x,y:ev.point.y}:null;});
    map.on('touchmove',ev=>{if(touchCandidate&&(ev.originalEvent?.touches?.length!==1||Math.hypot(ev.point.x-touchCandidate.x,ev.point.y-touchCandidate.y)>8))touchCandidate=null;});
    map.on('dragstart',()=>{touchCandidate=null;});map.on('zoomstart',()=>{touchCandidate=null;});
    map.on('touchcancel',()=>{touchCandidate=null;});
    map.on('touchend',ev=>{const candidate=touchCandidate;touchCandidate=null;if(!candidate||ev.originalEvent?.touches?.length||Math.hypot(ev.point.x-candidate.x,ev.point.y-candidate.y)>8)return;placeFromMap(ev);});
    for(const id of ['ct-map-add','ct-map-zone','street-select'])document.getElementById(id)?.addEventListener('click',()=>{if(placing)setPlacing(false);},true);
    map.on('load',()=>{mapReadyForPlacement=true;loadField();if(cfg.epci)setTimeout(()=>loadCommuneAreas(),8000);});
    async function loadField(){try{const r=await fetch('./?field=1',{cache:'no-store',credentials:'same-origin'});if(!r.ok)throw Error();applyField(await r.json());}catch{status.textContent=ctT('Panneaux et passages momentanément indisponibles.');}}
    function activateStreetMode(){
      const button=document.getElementById('street-select');
      if(button)button.disabled=!streetSelection||field.record!==true;
      if(mapView==='streets'&&field.record===true){
        streetSelection?.setActive(true);
        if(map.getZoom()<13)map.easeTo({zoom:Math.min(13,map.getMaxZoom())});
      }
    }
    function selectMode(next){
      if(!['overview','points','streets'].includes(next)||next===mapView)return;
      closeSheet();
      setPlacing(false);
      for(const id of ['ct-map-add','ct-map-zone','ct-map-toggle']){const b=document.getElementById(id);if(b?.getAttribute('aria-pressed')==='true')b.click();}
      streetSelection?.setActive(false);
      mapView=next;document.body.dataset.mapView=next;
      routeToggle.hidden = next === 'streets';
      if (routeToggle.hidden) setRouteOpen(false);
      panelsEnabled=showPanels=next!=='streets';showRuns=next!=='points';
      document.querySelectorAll('[data-map-mode]').forEach(a=>{if(a.dataset.mapMode===next)a.setAttribute('aria-current','page');else a.removeAttribute('aria-current');});
      const url=new URL(location.href);url.searchParams.set('view',next);url.searchParams.delete('ct_focus');history.replaceState(null,'',url);
      document.getElementById('results')?.replaceChildren();
      updatePanels();paintField();paintBoitedStreets();activateStreetMode();map.resize();
    }
    for(const a of document.querySelectorAll('[data-map-mode]'))a.addEventListener('click',ev=>{
      if(!fieldLoaded||ev.ctrlKey||ev.metaKey||ev.shiftKey||ev.altKey)return;
      ev.preventDefault();selectMode(a.dataset.mapMode);
    });
    const searchCache=new Map();
    let liveSearch=null, searchTimer=0;
    function searchKey(q){return String(q||'').toLocaleLowerCase('fr').normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/\s+/g,' ').trim();}
    function fetchStreets(q){
      const key=searchKey(q);
      if(searchCache.has(key)) return Promise.resolve(searchCache.get(key));
      if(liveSearch&&liveSearch.key===key) return liveSearch.promise;
      if(liveSearch) liveSearch.abort.abort();
      const abort=new AbortController();
      const promise=(async()=>{
        const u=new URL(cfg.geocode_search);
        u.search=new URLSearchParams({q,limit:'6',autocomplete:'1',index:'address',lon:String(center[0]),lat:String(center[1])});
        const res=await fetch(u,{credentials:'omit',referrerPolicy:'no-referrer',signal:abort.signal});
        if(!res.ok) throw Error();
        const features=((await res.json()).features||[]).filter(f=>within(f.geometry?.coordinates));
        if(searchCache.size>=100) searchCache.delete(searchCache.keys().next().value);
        searchCache.set(key, features);
        return features;
      })();
      liveSearch={key,promise,abort};
      promise.catch(()=>{}).finally(()=>{if(liveSearch&&liveSearch.promise===promise) liveSearch=null;});
      return promise;
    }
    function searchPending(text, busy){
      const p=document.createElement('p');
      p.className='pending';
      p.setAttribute('role','status');
      if(busy){const i=document.createElement('i');i.setAttribute('aria-hidden','true');p.append(i);}
      p.append(document.createTextNode(text));
      return p;
    }
    function renderSearchResults(results, features){
      results.replaceChildren();
      for(const f of features){
        const row=document.createElement('div');
        row.className='result-row';
        const b=document.createElement('button');
        b.type='button';
        b.textContent=f.properties.label;
        b.addEventListener('click',()=>{place(f.geometry.coordinates,f.properties.label);results.replaceChildren();});
        row.append(b);
        if(field.record===true&&mapView!=='streets'){
          const add=document.createElement('button');add.type='button';add.className='manual-point-action';add.textContent=ctT('Ajouter un point');
          add.addEventListener('click',()=>{
            selectMode('points');streetSelection?.setActive(false);
            for(const id of ['ct-map-add','ct-map-zone']){const button=document.getElementById(id);if(button?.getAttribute('aria-pressed')==='true')button.click();}
            const [lng,lat]=f.geometry.coordinates;
            const address=String(f.properties.label||'');
            const name=String(f.properties.name||address.split(',')[0]||ctT('Point d’intervention')).slice(0,120);
            openNewPanel({lng,lat},{name,address:address.slice(0,200)});
            results.replaceChildren();
          });row.append(add);
        }
        const street=f.properties.type==='street'&&f.properties.name?f.properties.name:(f.properties.street||'');
        if(street&&field.record===true&&mapView!=='points'){
          const s=document.createElement('button');
          s.type='button';
          s.textContent=ctT('Enregistrer un passage');
          s.addEventListener('click',()=>{
            selectMode('streets');
            const lng=f.geometry.coordinates[0], lat=f.geometry.coordinates[1], city=f.properties.city||'';
            if(!openBoitageAdd({street,commune:city,lng,lat})) openRunForm({street,commune:city,lng,lat});
          });
          row.append(s);
        }
        results.append(row);
      }
      if(!features.length) results.append(searchPending(ctT('Aucun résultat dans la zone.'), false));
    }
    document.getElementById('query')?.addEventListener('input',()=>{
      const q=document.getElementById('query').value.trim();
      clearTimeout(searchTimer);
      if(q.length<3) return;
      searchTimer=setTimeout(()=>{fetchStreets(q).catch(()=>{});},250);
    });
    document.getElementById('search-form')?.addEventListener('submit',async ev=>{
      ev.preventDefault();
      clearTimeout(searchTimer);
      const q=document.getElementById('query').value.trim(), results=document.getElementById('results');
      const button=ev.currentTarget.querySelector('button');
      if(button?.disabled) return;
      const label=button?button.textContent:ctT('Rechercher');
      results.replaceChildren();
      if(q.length<3) return;
      const known=searchCache.has(searchKey(q));
      if(!known){
        results.append(searchPending(ctT('Recherche de la rue…'), true));
        if(button){button.disabled=true;button.setAttribute('aria-busy','true');button.textContent=ctT('Recherche…');}
      }
      status.textContent=known?'':ctT('Recherche…');
      try{
        const features=await fetchStreets(q);
        renderSearchResults(results, features);
        status.textContent=features.length?'':ctT('Aucun résultat dans la zone.');
      }catch(err){
        if(err&&err.name==='AbortError'){results.replaceChildren();status.textContent='';return;}
        results.replaceChildren(searchPending(ctT('Recherche indisponible.'), false));
        status.textContent=ctT('Recherche indisponible.');
      }finally{
        if(button){button.disabled=false;button.removeAttribute('aria-busy');button.textContent=label;}
      }
    });
    function nameKey(value){return String(value||'').toLocaleLowerCase('fr').normalize('NFD').replace(/[\u0300-\u036f]/g,'');}
    let communeAreas=null;
    function loadCommuneAreas(){
      if(!cfg.epci)return Promise.resolve(null);
      if(communeAreas) return Promise.resolve(communeAreas);
      if(loadCommuneAreas.pending) return loadCommuneAreas.pending;
      const u=new URL(cfg.communes_url);
      u.search=new URLSearchParams({codeEpci:cfg.epci,format:'geojson',geometry:'contour',fields:'nom'});
      loadCommuneAreas.pending=fetch(u,{credentials:'omit',referrerPolicy:'no-referrer'}).then(r=>r.ok?r.json():null).then(data=>{if(data&&data.features)communeAreas=data;return communeAreas;}).catch(()=>null);
      return loadCommuneAreas.pending;
    }
    function ringHas(ring,lng,lat){
      let inside=false;
      for(let i=0,j=ring.length-1;i<ring.length;j=i++){
        const yi=ring[i][1], yj=ring[j][1];
        if((yi>lat)!==(yj>lat)){
          const x=ring[j][0]+(ring[i][0]-ring[j][0])*(lat-yj)/(yi-yj);
          if(lng<x) inside=!inside;
        }
      }
      return inside;
    }
    function communeFromAreas(lng,lat){
      const features=communeAreas&&communeAreas.features||[];
      for(const feature of features){
        const geometry=feature.geometry;
        const polygons=geometry&&geometry.type==='Polygon'?[geometry.coordinates]:geometry&&geometry.type==='MultiPolygon'?geometry.coordinates:[];
        for(const polygon of polygons){
          if(!polygon||!polygon[0]||!ringHas(polygon[0],lng,lat)) continue;
          let hole=false;
          for(let h=1;h<polygon.length;h++) if(ringHas(polygon[h],lng,lat)) hole=true;
          if(!hole) return feature.properties&&feature.properties.nom||'';
        }
      }
      return '';
    }
    function setCommuneSelect(select, name){
      if(!select||!name) return false;
      const key=nameKey(name);
      let option=[...select.options].find(o=>o.value&&(nameKey(o.value)===key||nameKey(o.textContent)===key));
      if(!option){ option=new Option(name,name); select.append(option); }
      option.selected=true;
      select.value=option.value;
      select.selectedIndex=option.index;
      return select.value===option.value;
    }
    let communeToken=0, lastStreetPick='';
    function openBoitageAdd(seed){
      const streetInput=document.getElementById('boitage-add-street');
      const communeInput=document.getElementById('boitage-add-commune');
      const latInput=document.getElementById('boitage-add-lat');
      const lngInput=document.getElementById('boitage-add-lng');
      if(!streetInput||!communeInput||!latInput||!lngInput) return false;
      const box=document.getElementById('boitage');
      if(box) box.open=true;
      document.getElementById('tab-add')?.click();
      for(const panel of document.querySelectorAll('#boitage [data-panel]')) panel.hidden=panel.dataset.panel!=='add';
      for(const tab of document.querySelectorAll('#boitage [data-tab]')) tab.setAttribute('aria-selected', String(tab.dataset.tab==='add'));
      const lat=+seed.lat, lng=+seed.lng;
      const pick=nameKey(seed.street)+'@'+(Number.isFinite(lng)?lng.toFixed(4):'')+','+(Number.isFinite(lat)?lat.toFixed(4):'');
      const repeat=pick===lastStreetPick;
      lastStreetPick=pick;
      streetInput.value=seed.street||'';
      latInput.value=Number.isFinite(lat)?String(lat):'';
      lngInput.value=Number.isFinite(lng)?String(lng):'';
      const info=document.getElementById('street-selection-info');
      const token=++communeToken;
      const showInfo=(text,busy)=>{
        if(!info) return;
        info.hidden=false;
        info.classList.toggle('pending', Boolean(busy));
        info.replaceChildren();
        if(busy){const mark=document.createElement('i');mark.setAttribute('aria-hidden','true');info.append(mark);}
        info.append(document.createTextNode(text));
      };
      const prefix=ctT('Rue sélectionnée : ')+(seed.street||'');
      showInfo(prefix+ctT(' · recherche de la commune…'), !seed.commune);
      const applyCommune=name=>{
        if(!name||token!==communeToken||streetInput.value!==(seed.street||'')) return false;
        const ok=setCommuneSelect(communeInput, name);
        const filter=document.getElementById('streets-commune');
        if(filter&&setCommuneSelect(filter, name)&&typeof renderStreetsSummary==='function') renderStreetsSummary();
        const last=(field.streets_summary||[]).find(x=>nameKey(x.street)===nameKey(seed.street)&&nameKey(x.commune)===nameKey(name));
        showInfo(prefix+' · '+name+(last?ctT(' · dernier passage ')+last.last_on:ctT(' · pas encore parcourue')), false);
        return ok;
      };
      const finishUnknown=()=>{if(token===communeToken)showInfo(prefix+ctT(' · choisis la commune.'),false);};
      if(seed.commune) applyCommune(seed.commune);
      else {
        if(!repeat) communeInput.value='';
        if(Number.isFinite(lat)&&Number.isFinite(lng)){
          const local=communeFromAreas(lng,lat);
          if(local) applyCommune(local);
          else {
            const rev=new URL(cfg.geocode_reverse);
            rev.search=new URLSearchParams({lon:String(lng),lat:String(lat),limit:'1'});
            const api=new URL(cfg.communes_url);
            api.search=new URLSearchParams({lat:String(lat),lon:String(lng),fields:'nom'});
            const fromRev=fetch(rev,{credentials:'omit',referrerPolicy:'no-referrer'}).then(r=>r.ok?r.json():null).then(data=>data?.features?.[0]?.properties?.city||'').catch(()=>'');
            const fromApi=fetch(api,{credentials:'omit',referrerPolicy:'no-referrer'}).then(r=>r.ok?r.json():[]).then(rows=>rows?.[0]?.nom||'').catch(()=>'');
            Promise.all([fromRev,fromApi]).then(async ([city,nom])=>{
              if(token!==communeToken) return;
              if(!applyCommune(city||nom)){
                await loadCommuneAreas();
                if(!applyCommune(communeFromAreas(lng,lat)))finishUnknown();
              }
            }).catch(finishUnknown);
          }
        }else finishUnknown();
      }
      box?.scrollIntoView({block:'start',behavior:'smooth'});
      return true;
    }
    window.addEventListener('terrain:street-selected', (ev) => {
      const s = ev.detail;
      if (mapView!=='streets'||field.record!==true||!s?.name || !s.point) return;
      if (!openBoitageAdd({street:s.name, commune:'', lng:s.point.lng, lat:s.point.lat})) {
        openRunForm({street:s.name, commune:'', lng:s.point.lng, lat:s.point.lat});
      }
    });
    document.getElementById('streets-commune')?.addEventListener('change', renderStreetsSummary);
    document.getElementById('streets-query')?.addEventListener('input', renderStreetsSummary);
  } catch {status.textContent=ctT('Impossible de charger la carte. Vérifie ta connexion puis actualise la page.');}
})();





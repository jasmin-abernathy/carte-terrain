'use strict';
(() => {
  const root = document.getElementById('boitage');
  if (!root) return;
  const cfg=window.CarteTerrainConfig;
  if(!cfg)return;
  const METRO=cfg.communes||[];
  const addCommune = document.getElementById('boitage-add-commune');
  if (addCommune && addCommune.options.length < 2) {
    for (const name of METRO) addCommune.append(new Option(name, name));
  }
  const tabs = [...root.querySelectorAll('[data-tab]')];
  const panels = [...root.querySelectorAll('[data-panel]')];
  function show(name) {
    for (const tab of tabs) tab.setAttribute('aria-selected', String(tab.dataset.tab === name));
    for (const panel of panels) panel.hidden = panel.dataset.panel !== name;
  }
  for (const tab of tabs) tab.addEventListener('click', () => show(tab.dataset.tab));

  const today = () => {
    const d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  };
  const dateInput = document.getElementById('boitage-add-date');
  if (dateInput && !dateInput.value) dateInput.value = today();

  function norm(value) {
    return String(value || '').toLocaleLowerCase('fr').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  }
  async function fieldData() {
    const response = await fetch('./?field=1', {credentials: 'same-origin', cache: 'no-store'});
    if (!response.ok) throw new Error(ctT('Liste indisponible'));
    return response.json();
  }
  function lastRun(summary, street, commune) {
    const streetKey = norm(street);
    const communeKey = norm(commune);
    return (summary || []).find(item => norm(item.street) === streetKey && (!communeKey || norm(item.commune) === communeKey))
      || (summary || []).find(item => norm(item.street) === streetKey);
  }
  const geoCache = new Map(), geoPending = new Map();
  let findTimer = 0;
  const geoKey = value => norm(value).replace(/\s+/g, ' ').trim();
  function geocode(query) {
    const key = geoKey(query);
    if (geoCache.has(key)) return Promise.resolve(geoCache.get(key));
    if (geoPending.has(key)) return geoPending.get(key);
    const promise = (async () => {
      const url = new URL(cfg.geocode_search);
      url.search = new URLSearchParams({q: query, limit: '6', autocomplete: '1', index: 'address', lon: String(cfg.center[0]), lat: String(cfg.center[1])});
      const response = await fetch(url, {credentials: 'omit', referrerPolicy: 'no-referrer'});
      if (!response.ok) throw new Error(ctT('Recherche indisponible'));
      const data = await response.json();
      const features = (data.features || []).filter(feature => {
        const coords = feature.geometry?.coordinates;
        return Array.isArray(coords) && Number.isFinite(coords[0]) && Number.isFinite(coords[1]) && coords[0]>=cfg.bounds[0][0]&&coords[0]<=cfg.bounds[1][0]&&coords[1]>=cfg.bounds[0][1]&&coords[1]<=cfg.bounds[1][1];
      });
      if (geoCache.size >= 100) geoCache.delete(geoCache.keys().next().value);
      geoCache.set(key, features);
      return features;
    })().finally(() => geoPending.delete(key));
    geoPending.set(key, promise);
    return promise;
  }

  function setSelect(select, name) {
    if (!select || !name) return;
    const key = norm(name);
    const option = [...select.options].find(o => norm(o.value) === key);
    if (option) select.value = option.value;
    else {
      select.append(new Option(name, name));
      select.value = name;
    }
  }
  const addForm = document.getElementById('boitage-add-form');
  const addStatus = document.getElementById('boitage-add-status');
  addForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const street = document.getElementById('boitage-add-street').value.trim();
    const commune = document.getElementById('boitage-add-commune').value.trim();
    const note = document.getElementById('boitage-add-note').value.trim();
    const runOn = document.getElementById('boitage-add-date').value;
    let lat = document.getElementById('boitage-add-lat').value;
    let lng = document.getElementById('boitage-add-lng').value;
    const button = addForm.querySelector('button[type=submit]');
    button.disabled = true;
    addStatus.textContent = ctT('Enregistrement…');
    try {
      if ((!lat || !lng) && !(window.CTOffline?.active()&&!navigator.onLine)) {
        const hits = await geocode(street + (commune ? ', ' + commune : ''));
        const hit = hits.find(feature => feature.properties && (feature.properties.type === 'street' || feature.properties.name)) || hits[0];
        if (!hit) throw new Error(ctT('Rue introuvable dans la zone. Sélectionne-la sur la carte.'));
        lng = String(hit.geometry.coordinates[0]);
        lat = String(hit.geometry.coordinates[1]);
        if (!commune && hit.properties.city) setSelect(document.getElementById('boitage-add-commune'), hit.properties.city);
      }
      const body = new URLSearchParams();
      body.set('csrf', document.getElementById('field-csrf').value);
      body.set('action', 'street_run');
      body.set('ajax', '1');
      body.set('street', street);
      body.set('commune', document.getElementById('boitage-add-commune').value.trim());
      body.set('lat', lat);
      body.set('lng', lng);
      if(!lat||!lng)body.set('offline_address',street+', '+commune);
      body.set('run_on', runOn);
      body.set('note', note);
      let misses = 0;
      for (const line of (document.getElementById('boitage-add-misses')?.value || '').split(/\n+/)) {
        const miss = line.trim();
        if (!miss || misses >= 40) continue;
        body.append('miss[]', miss.slice(0, 160));
        misses += 1;
      }
      if(window.CTOffline?.active()){await window.CTOffline.submit(body);location.reload();return;}
      const response = await fetch('./', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body});
      const data = await response.json().catch(() => ({}));
      if (!response.ok || data.error) throw new Error(data.error || ctT('Enregistrement impossible.'));
      addStatus.textContent = ctT('Passage enregistré.');
      location.reload();
    } catch (error) {
      if(error.ctQueued)document.getElementById("boitage-add-form")?.reset();
      addStatus.textContent = error.message;
      button.disabled = false;
    }
  });

  document.getElementById('boitage-find-q')?.addEventListener('input', () => {
    const value = document.getElementById('boitage-find-q').value.trim();
    clearTimeout(findTimer);
    if (value.length < 3) return;
    findTimer = setTimeout(() => { geocode(value).catch(() => {}); }, 250);
  });
  document.getElementById('boitage-find')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    clearTimeout(findTimer);
    const query = document.getElementById('boitage-find-q').value.trim();
    const box = document.getElementById('boitage-find-results');
    const button = event.currentTarget.querySelector('button');
    if (query.length < 3 || button?.disabled) return;
    const label = button ? button.textContent : ctT('Voir si elle a été parcourue');
    box.replaceChildren();
    {
      const pending = document.createElement('p');
      pending.className = 'pending';
      pending.setAttribute('role', 'status');
      const spin = document.createElement('i');
      spin.setAttribute('aria-hidden', 'true');
      pending.append(spin, document.createTextNode(ctT('Recherche de la rue…')));
      box.append(pending);
      if (button) {
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.textContent = ctT('Recherche…');
      }
    }
    try {
      const [field, hits] = await Promise.all([
        fieldData(),
        geocode(query).catch(() => [])
      ]);
      const summary = field.streets_summary || [];
      const queryKey = norm(query);
      const known = summary.filter(item => norm(item.street).includes(queryKey) || norm(item.commune + ' ' + item.street).includes(queryKey));
      box.replaceChildren();
      const seen = new Set();
      function addHit(street, commune, lng, lat, forced) {
        const key = norm(street) + '|' + norm(commune);
        if (seen.has(key)) return;
        seen.add(key);
        const found = forced || lastRun(summary, street, commune);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = found ? 'hit-yes' : 'hit-no';
        button.textContent = street + (commune ? ' · ' + commune : '') + (found ? ctT(' — parcourue le ') + found.last_on : ctT(' — pas encore parcourue'));
        button.addEventListener('click', () => {
          document.getElementById('boitage-add-street').value = street;
          if (commune) setSelect(document.getElementById('boitage-add-commune'), commune);
          if (Number.isFinite(lat) && Number.isFinite(lng)) {
            document.getElementById('boitage-add-lat').value = String(lat);
            document.getElementById('boitage-add-lng').value = String(lng);
          }
          root.open = true;
          show('add');
        });
        box.append(button);
      }
      for (const item of known) addHit(item.street, item.commune, item.lng, item.lat, item);
      for (const feature of hits) {
        const props = feature.properties || {};
        const street = props.type === 'street' && props.name ? props.name : (props.street || '');
        if (!street || !norm(props.label || street).includes(queryKey) && !norm(street).includes(queryKey)) continue;
        const coords = feature.geometry.coordinates;
        addHit(street, props.city || '', coords[0], coords[1]);
      }
      if (!box.childElementCount) box.textContent = ctT('Aucune rue correspondante dans la zone.');
    } catch (error) {
      box.textContent = error.message;
    } finally {
      if (button) {
        button.disabled = false;
        button.removeAttribute('aria-busy');
        button.textContent = label;
      }
    }
  });
})();


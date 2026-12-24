'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs');
const config=JSON.parse(fs.readFileSync('public/assets/map-config.json','utf8'));
const d=JSON.parse(fs.readFileSync('public/assets/panneaux.geojson','utf8'));
assert.equal(d.type,'FeatureCollection');assert(Array.isArray(d.features));
const ids=new Set();
for(const f of d.features){assert.equal(f.geometry.type,'Point');const [x,y]=f.geometry.coordinates;
assert(Number.isFinite(x)&&Number.isFinite(y)&&x>=config.bounds[0][0]&&x<=config.bounds[1][0]&&y>=config.bounds[0][1]&&y<=config.bounds[1][1]);
assert(f.properties.id&&!ids.has(f.properties.id));ids.add(f.properties.id);
assert(['municipale','adresse approximative'].includes(f.properties.precision));
if(f.properties.source)assert.equal(new URL(f.properties.source).protocol,'https:');}
console.log('Inventaire local : structure et bornes validées');

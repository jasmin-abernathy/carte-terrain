'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const script=fs.readFileSync('public/assets/street-selection.js','utf8');
const mapHandlers={},pointerHandlers={},timers=new Map(),events=[];
let clock=0,id=0,moving=false,queries=0;
const canvas={style:{},clientWidth:300,clientHeight:300,getBoundingClientRect:()=>({left:10,top:20})};
const surface={addEventListener:(name,fn)=>{pointerHandlers[name]=fn;}};
const sources=new Map(),layers=new Set();
const feature={properties:{name:'Rue du test',class:'minor'},geometry:{type:'LineString',coordinates:[[0,0],[100,100]]}};
const map={
  getCanvas:()=>canvas,getCanvasContainer:()=>surface,isMoving:()=>moving,
  getZoom:()=>15,getStyle:()=>({layers:[{'source-layer':'transportation_name',source:'vector'}]}),
  getLayer:key=>layers.has(key),addLayer:layer=>layers.add(layer.id),setLayoutProperty:()=>{},
  getSource:key=>sources.get(key),addSource:key=>sources.set(key,{setData:()=>{}}),
  project:([x,y])=>({x,y}),unproject:([x,y])=>({lng:x,lat:y}),
  queryRenderedFeatures:()=>{queries++;return [feature];},on:(name,fn)=>{(mapHandlers[name]??=[]).push(fn);}
};
const window={dispatchEvent:event=>events.push(event)};
vm.runInNewContext(script,{window,document:{getElementById:()=>null},ctT:s=>s,structuredClone,
  CustomEvent:class{constructor(type,options){this.type=type;this.detail=options?.detail;}},
  setTimeout:(fn,delay)=>{timers.set(++id,{fn,at:clock+delay});return id;},clearTimeout:key=>timers.delete(key)});
const controller=(window.TerrainStreetSelection||window.MetzStreetSelection).attach(map);
controller.setActive(true);
const pointer=(name,opts={})=>pointerHandlers[name]({target:canvas,pointerId:1,isPrimary:true,button:0,clientX:40,clientY:50,...opts});
const emit=name=>{for(const fn of mapHandlers[name]||[])fn({});};
function advance(ms=500){clock+=ms;for(const [key,t] of timers){if(t.at<=clock){timers.delete(key);t.fn();}}}
const count=()=>events.filter(e=>e.type.endsWith(':street-selected')).length;
const tap=opts=>{pointer('pointerdown',opts);pointer('pointerup',opts);};
function rejects(action){const old=count(),q=queries;action();advance();assert.equal(count(),old);assert.equal(queries,q);}
rejects(()=>{pointer('pointerdown');pointer('pointermove',{clientX:65});pointer('pointerup',{clientX:40});});
rejects(()=>{pointer('pointerdown');pointer('pointerup',{clientY:70});});
rejects(()=>{pointer('pointerdown');pointer('pointerdown',{pointerId:2,isPrimary:false});pointer('pointerup',{pointerId:2});pointer('pointerup');});
rejects(()=>{pointer('pointerdown');pointer('pointercancel');pointer('pointerup');});
rejects(()=>{pointer('pointerdown');emit('dragstart');pointer('pointerup');});
rejects(()=>{tap();emit('zoomstart');});
rejects(()=>{tap();pointer('wheel');});
rejects(()=>{tap();advance(100);tap();emit('dblclick');});
rejects(()=>{moving=true;tap();moving=false;});
rejects(()=>{tap();controller.setActive(false);controller.setActive(true);});
rejects(()=>{pointer('pointerdown',{button:2});pointer('pointerup');});
rejects(()=>{pointer('pointerdown',{target:{}});pointer('pointerup');});
tap({pointerType:'touch'});advance(100);assert.equal(count(),0);emit('click');emit('touchend');advance();assert.equal(count(),1);
assert.equal(controller.getSelection().name,'Rue du test');
assert.equal(controller.getSelection().point.lng,30);
assert.equal(controller.getSelection().point.lat,30);
rejects(()=>{pointer('pointerdown');pointer('pointermove',{clientY:70});pointer('pointerup');});
assert.equal(controller.getSelection().name,'Rue du test');
tap({pointerType:'mouse'});advance();assert.equal(count(),2);
pointer('pointerdown',{pointerType:'touch'});pointer('pointermove',{clientX:45});pointer('pointerup',{clientX:45});advance();assert.equal(count(),3);
const index=fs.readFileSync('public/index.php','utf8'),sw=fs.readFileSync('public/sw.js','utf8');
const asset=index.match(/assets\/street-selection\.js\?v=\d+/)[0];assert(sw.includes(asset));
console.log('Street selection: stationary taps, navigation rejection, single dispatch and cache version OK');

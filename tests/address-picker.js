
'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const make=(value='')=>({value,events:{},children:[],dataset:{},hidden:false,disabled:false,textContent:'',addEventListener(n,f){this.events[n]=f},replaceChildren(){this.children=[]},append(x){this.children.push(x)},focus(){},setCustomValidity(){}});
const form=make(),query=make(),btn=make(),status=make(),results=make(),picker=make();
form.elements={lat:make(),lng:make(),title:make(),kind:make('municipal'),ref:make('12')};
picker.dataset={ctAddress:JSON.stringify({endpoint:'https://example.test/search',center:[6,49],bounds:[[5,48],[7,50]]}),selected:'0'};
picker.closest=()=>form;picker.querySelector=s=>({'[data-address-query]':query,'[data-address-search]':btn,'[data-address-status]':status,'[data-address-results]':results}[s]);
const document={documentElement:{lang:'fr'},querySelectorAll:s=>s==='[data-ct-address]'?[picker]:[],getElementById:()=>null,createElement:()=>make()};
const response={features:[{geometry:{coordinates:[6.1,49.1]},properties:{label:'10 rue Exemple, Metz'}},{geometry:{coordinates:[10,49]},properties:{label:'Outside'}}]};
let requested;
const fetch=async(u,opts)=>{requested=u;assert.equal(opts.credentials,'omit');return {ok:true,json:async()=>response};};
vm.runInNewContext(fs.readFileSync('public/assets/workspace.js','utf8'),{document,URL,AbortController,TextEncoder,fetch,setTimeout,clearTimeout});
(async()=>{
 let prevented=false;
 form.events.submit({preventDefault(){prevented=true}});assert(prevented);
 query.value='10 rue Exemple';await btn.events.click();
 assert.equal(requested.searchParams.get('q'),'10 rue Exemple');assert.equal(results.children.length,1);
 results.children[0].events.click();
 assert.equal(form.elements.lat.value,'49.1');assert.equal(form.elements.lng.value,'6.1');assert.equal(form.elements.title.value,'10 rue Exemple, Metz');assert.equal(form.elements.kind.value,'location');assert.equal(form.elements.ref.value,'');
 prevented=false;form.events.submit({preventDefault(){prevented=true}});assert(!prevented);
 query.value='Other';query.events.input();assert.equal(form.elements.lat.value,'');assert.equal(form.elements.lng.value,'');
 prevented=false;form.events.submit({preventDefault(){prevented=true}});assert(prevented);
 console.log('Address lookup: bounds, selection, stale coordinates and submit guard passed');
})().catch(err=>{console.error(err);process.exitCode=1;});

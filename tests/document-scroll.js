'use strict';
const fs=require('node:fs');const assert=require('node:assert/strict');
const app=fs.readFileSync('public/assets/app.css','utf8'),boitage=fs.readFileSync('public/assets/boitage.css','utf8');
assert(app.includes('html{height:auto;min-height:100%;overflow-x:hidden;overflow-y:auto}'));
assert(app.includes('body{height:auto;min-height:100vh;min-height:100dvh;overflow:visible}'));
assert(app.includes('body>.admin,body>.chat,body>.ct-workspace{flex:0 0 auto;min-height:0;max-height:none;overflow:visible}'));
assert(app.includes('.chat-feed{flex:none;max-height:none;overflow:visible}'));
assert(boitage.includes('#streets-list,#runs-list,#boitage-find-results{max-height:none;overflow:visible}'));
console.log('Full-document scroll rules are in place');


for(const p of ['public/assets/map.js','public/assets/inventaire.js'])assert(fs.readFileSync(p,'utf8').includes('cooperativeGestures:true'),p+' should not capture page scrolling');

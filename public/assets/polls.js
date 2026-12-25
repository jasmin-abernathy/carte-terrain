(() => {
 const box=document.getElementById('ctp-slots'),add=document.getElementById('ctp-add-slot');
 if(!box||!add)return;
 const en=document.documentElement.lang==='en';
 add.addEventListener('click',()=>{if(box.children.length>=12)return;const label=document.createElement('label'),input=document.createElement('input');label.textContent=en?'Proposed date and time':'Date et heure proposées';input.type='datetime-local';input.name='slots[]';label.append(input);box.append(label);input.focus();add.disabled=box.children.length>=12;});
 const tz=document.getElementById('ctp-timezone');if(tz&&document.documentElement.dataset.generic==='1'){try{tz.value=Intl.DateTimeFormat().resolvedOptions().timeZone||tz.value;}catch{}}
})();

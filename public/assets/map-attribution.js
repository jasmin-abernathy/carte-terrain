'use strict';
// Keep native controls and popups, but dock informational content outside the map.
(() => {
  const map=document.getElementById('map');
  const credits=document.getElementById('map-attribution');
  const details=document.getElementById('map-details');
  if(!map)return;
  const move=()=>{
    const control=map.querySelector('.maplibregl-ctrl-attrib');
    if(control&&credits)credits.replaceChildren(control);
    if(details){
      for(const popup of map.querySelectorAll('.maplibregl-popup')){
        details.append(popup);
        requestAnimationFrame(()=>{
          if(!popup.isConnected)return;
          const rect=popup.getBoundingClientRect();
          if(rect.top>=window.innerHeight-64)popup.scrollIntoView({block:'start',behavior:'auto'});
        });
      }
    }
  };
  new MutationObserver(move).observe(map,{childList:true,subtree:true});
  move();
  if(typeof ResizeObserver==='function'){
    let lastSize='',frame=0;
    new ResizeObserver(()=>{
      const size=map.clientWidth+'x'+map.clientHeight;
      if(size===lastSize)return;
      lastSize=size;
      cancelAnimationFrame(frame);
      frame=requestAnimationFrame(()=>window.dispatchEvent(new Event('resize')));
    }).observe(map);
  }
})();

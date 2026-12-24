<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/private/i18n.php';
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');
echo 'window.ctTranslations='.json_encode(ct_dictionary(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).";\n";
?>
(function(){
  'use strict';
  const root=document.documentElement;
  let lang=root.lang==='en'?'en':'fr';
  if(root.hasAttribute('data-ct-offline')){
    let saved;try{saved=localStorage.getItem('ct-language');}catch{}
    lang=saved==='en'||saved==='fr'?saved:((navigator.languages||[navigator.language]).map(s=>s.split('-')[0].toLowerCase()).find(s=>s==='fr'||s==='en')||'fr');
    root.lang=lang;
  }else{try{localStorage.setItem('ct-language',lang);}catch{}}
  window.ctLocale=lang==='en'?'en-GB':'fr-FR';
  window.ctT=value=>lang==='en'?(window.ctTranslations[value]??value):value;
  for(const node of document.querySelectorAll('[data-ct-i18n]'))node.textContent=window.ctT(node.getAttribute('data-ct-i18n'));
  for(const node of document.querySelectorAll('[data-ct-i18n-aria-label]'))node.setAttribute('aria-label',window.ctT(node.getAttribute('data-ct-i18n-aria-label')));
  for(const link of document.querySelectorAll('[data-ct-language]')){
    link.addEventListener('click',()=>{
      const code=document.querySelector('[name="invite_token"]')?.value;
      if(code&&/^[a-f0-9]{64}$/i.test(code))link.hash=code;
    });
  }
})();

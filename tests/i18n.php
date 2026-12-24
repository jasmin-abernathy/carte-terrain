<?php
declare(strict_types=1);
require __DIR__.'/../private/i18n.php';
function check(bool $valid,string $label): void {if(!$valid)throw new RuntimeException($label);}
check(ct_negotiate_language('en-US,en;q=0.9,fr;q=0.8')==='en','English negotiation');
check(ct_negotiate_language('en;q=0.2,fr-FR;q=0.9')==='fr','Quality negotiation');
check(ct_negotiate_language('en;q=0,fr;q=0.5')==='fr','Disabled locale');
check(ct_negotiate_language('de-DE')==='fr','Fallback');
$_SERVER['HTTP_ACCEPT_LANGUAGE']='en-GB'; $_GET=[]; $_COOKIE=[];
check(ct_lang()==='en','English detection');
check(ct_t('Se connecter')==='Sign in','Login translation');
check(ct_t('Compte créé. Connecte-toi avec ton identifiant : example')==='Account created. Sign in with your username: example','Dynamic text');
$_COOKIE['CT_LANGUAGE']='fr';
check(ct_lang()==='fr'&&ct_t('Se connecter')==='Se connecter','Saved language');
$_GET=['lang'=>'en','admin'=>'1'];
check(ct_lang()==='en','Manual preference');
check(str_contains(ct_language_links(),'admin=1&amp;lang=en'),'Keep page');
check(ct_t('Untranslated custom label')==='Untranslated custom label','Preserve custom label');
$_GET=['lang'=>['en']];
check(ct_lang()==='fr','Invalid language ignored');
echo "Language negotiation and translations: OK\n";

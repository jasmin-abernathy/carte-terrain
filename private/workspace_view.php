<?php
declare(strict_types=1);
function ctw_h($v): string {return e((string)$v);}
function ctw_label(string $fr,string $en): string {return e(ctw($fr,$en));}
function ctw_form(string $action,string $tab,bool $file=false): void {echo '<form method="post" class="ct-form"'.($file?' enctype="multipart/form-data"':'').'>'.csrf_field().'<input type="hidden" name="action" value="'.e($action).'"><input type="hidden" name="tab" value="'.e($tab).'">';}
function ctw_hidden(string $name,$value): void {echo '<input type="hidden" name="'.e($name).'" value="'.ctw_h($value).'">';}
function ctw_input(string $name,string $label,string $value='',string $type='text',bool $required=true,string $attrs=''): void {echo '<label>'.e($label).'<input name="'.e($name).'" type="'.e($type).'" value="'.e($value).'" '.($required?'required ':'').$attrs.'></label>';}
function ctw_select(string $name,string $label,array $values,string $current=''): void {echo '<label>'.e($label).'<select name="'.e($name).'">';foreach($values as $k=>$v)echo '<option value="'.ctw_h($k).'"'.((string)$k===$current?' selected':'').'>'.ctw_h($v).'</option>';echo '</select></label>';}
function ctw_end(string $fr='Enregistrer',string $en='Save'): void {echo '<button type="submit">'.ctw_label($fr,$en).'</button></form>';}
function ctw_delete(string $action,string $tab,int $id): void {ctw_form($action,$tab);ctw_hidden('id',$id);echo '<button class="ct-delete" type="submit" data-ct-confirm>'.ctw_label('Supprimer','Delete').'</button></form>';}
function ctw_address(string $lat,string $lng,string $title): void {
    $cfg=function_exists('terrain_config')?terrain_config():['center'=>[6.175,49.119],'bounds'=>[[5.78,48.85],[6.58,49.40]],'geocode_search'=>'https://data.geopf.fr/geocodage/search'];
    try{ctw_point($lat,$lng);$selected=true;}catch(RuntimeException $ex){$lat=$lng='';$selected=false;}
    $data=['center'=>$cfg['center'],'bounds'=>$cfg['bounds'],'endpoint'=>$cfg['geocode_search']];
    echo '<div class="ct-address-picker" data-ct-address="'.e(json_encode($data,JSON_THROW_ON_ERROR)).'" data-selected="'.($selected?'1':'0').'">';
    static $serial=0;$id='ct-address-query-'.(++$serial);
    echo '<label for="'.$id.'">'.ctw_label('Rechercher une adresse','Find an address').'</label><div class="ct-address-search"><input id="'.$id.'" type="search" data-address-query maxlength="160" autocomplete="off" placeholder="'.ctw_label('Rue, numéro, commune','Street, number, town').'" value="'.e($selected?$title:'').'"><button type="button" data-address-search>'.ctw_label('Rechercher','Search').'</button></div>';
    echo '<p class="ct-address-status" data-address-status role="status">'.($selected?ctw_label('Lieu sélectionné sur la carte.','Place selected on the map.'):ctw_label('Choisis une adresse dans les résultats.','Choose an address from the results.')).'</p><div class="ct-address-results" data-address-results hidden></div>';
    ctw_hidden('lat',$lat);ctw_hidden('lng',$lng);
    echo '<a class="ct-address-map-link" href="./?ct_pick=1">'.ctw_label('Choisir un lieu sur la carte','Choose a place on the map').'</a></div>';
}
function ctw_focus($lat,$lng): string {return './?ct_focus='.rawurlencode((string)$lat.','.(string)$lng);}
function ctw_date($time): string {return date(ctw('d/m/Y H:i','Y-m-d H:i'),(int)$time);}
function ctw_get(string $k): string {return is_string($_GET[$k]??null)?trim($_GET[$k]):'';}
$tabs=[];foreach(ctw_modules() as $key=>$name)if($key!=='polls'&&ctw_allowed($db,$me,$key))$tabs[$key]=$name;
$tabs['security']=ctw('Sécurité','Security');
$tabs['settings']=ctw('Réglages','Settings');
$tab=ctw_get('tab');if(!isset($tabs[$tab]))$tab=array_key_first($tabs);
?><main class="ct-workspace"><h1><?=ctw_label('Espace outils','Tools workspace')?></h1>
<nav class="ct-tabs" aria-label="<?=ctw_label('Fonctions','Features')?>"><?php foreach($tabs as $k=>$label):?><a href="<?=e($k==='chat'&&$isAndroidApp&&!$nativeMessaging?CT_APP_PAGE:'./?tools=1&tab='.$k)?>" <?=$tab===$k?'aria-current="page"':''?>><?=e($label)?></a><?php endforeach;?></nav>
<?php if(isset($_SESSION['ct_notice'])):?><p class="ct-notice" role="status"><?=e($_SESSION['ct_notice'])?></p><?php unset($_SESSION['ct_notice']);endif;?>
<?php if(isset($_SESSION['ct_error'])):?><p class="error" role="alert"><?=e($_SESSION['ct_error'])?></p><?php unset($_SESSION['ct_error']);endif;?>
<?php if(!$tab):?><p><?=ctw_label('Aucune fonction disponible.','No features available.')?></p>
<?php elseif($tab==='field'):
$tags=['0'=>ctw('Sans étiquette','No tag')];foreach($db->query('SELECT id,name FROM ct_tags ORDER BY name') as $tag)$tags[$tag['id']]=$tag['name'];
$lat=ctw_get('lat');$lng=ctw_get('lng');$title=substr(ctw_get('title'),0,160);
?>
<section class="ct-card"><h2><?=ctw_label('Carnet terrain','Field notebook')?></h2><p><?=ctw_label('Notes sur les lieux et équipements, sans information sur les habitants.','Notes about places and equipment, without information about residents.')?></p>
<?php if(ctw_record($me)):ctw_form('ct_note','field',true);ctw_hidden('kind',ctw_get('kind')?:'location');ctw_hidden('ref',ctw_get('ref'));ctw_input('title',ctw('Lieu','Place'),$title,'text',true,'maxlength="160"');ctw_address($lat,$lng,$title);ctw_select('status',ctw('État','Status'),ctw_statuses());ctw_select('tag',ctw('Étiquette','Tag'),$tags);?>
<label><?=ctw_label('Observation','Observation')?><textarea name="note" maxlength="2000" rows="3"></textarea></label><label><?=ctw_label('Photo du lieu (facultative, 3 Mo max.)','Photo of the place (optional, 3 MB max.)')?><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label><?php ctw_end();endif;?>
</section>
<section class="ct-card"><h2><?=ctw_label('Historique des observations','Observation history')?></h2><form method="get" class="ct-form"><input type="hidden" name="tools" value="1"><input type="hidden" name="tab" value="field"><?php ctw_select('status',ctw('État','Status'),[''=>ctw('Tous','All')]+ctw_statuses(),ctw_get('status'));ctw_input('q',ctw('Rechercher un lieu','Search places'),ctw_get('q'),'search',false,'maxlength="100"');?><button><?=ctw_label('Filtrer','Filter')?></button></form>
<?php $where=[];$args=[];if(isset(ctw_statuses()[ctw_get('status')])){$where[]='n.status=?';$args[]=ctw_get('status');}if(ctw_get('q')!==''){$where[]='n.title LIKE ?';$args[]='%'.substr(ctw_get('q'),0,100).'%';}if(ctw_get('ref')!==''&&ctw_get('kind')!==''){$where[]='n.kind=? AND n.ref=?';$args[]=ctw_get('kind');$args[]=ctw_get('ref');}$q=$db->prepare('SELECT n.id,n.title,n.lat,n.lng,n.status,n.note,n.author,n.created,n.photo IS NOT NULL AS has_photo,t.name AS tag FROM ct_notes n LEFT JOIN ct_tags t ON n.tag=t.id'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY n.id DESC LIMIT 100');$q->execute($args);$rows=$q->fetchAll();if(!$rows)echo '<p>'.ctw_label('Aucune observation.','No observations.').'</p>';foreach($rows as $r):?>
<article class="ct-item"><h3><?=ctw_h($r['title'])?></h3><small><?=ctw_h(ctw_statuses()[$r['status']]??$r['status'])?> · <?=ctw_h(ctw_date($r['created']))?> · <?=ctw_h($r['tag']??'')?></small><p><?=ctw_h($r['note'])?></p><div class="ct-links"><a href="<?=e(ctw_focus($r['lat'],$r['lng']))?>"><?=ctw_label('Carte','Map')?></a><?php if($r['has_photo']):?><a href="./?ct_download=photo&amp;id=<?=(int)$r['id']?>"><?=ctw_label('Photo','Photo')?></a><?php endif;?></div><?php if(ctw_record($me)&&($me['admin']||$r['author']===$me['login']))ctw_delete('ct_note_delete','field',(int)$r['id']);?></article><?php endforeach;?></section>
<section class="ct-card"><h2><?=ctw_label('Mes favoris','My favorites')?></h2><?php ctw_form('ct_favorite','field');ctw_input('title',ctw('Nom','Name'),$title,'text',true,'maxlength="160"');ctw_address($lat,$lng,$title);ctw_end('Ajouter un favori','Add bookmark');$q=$db->prepare('SELECT * FROM ct_favorites WHERE login=? ORDER BY title');$q->execute([$me['login']]);foreach($q as $r):?><article class="ct-item"><a href="<?=e(ctw_focus($r['lat'],$r['lng']))?>"><?=ctw_h($r['title'])?></a><?php ctw_delete('ct_favorite_delete','field',(int)$r['id']);?></article><?php endforeach;?></section>
<?php if($me['admin']):?><section class="ct-card"><h2><?=ctw_label('Étiquettes personnalisées','Custom tags')?></h2><?php ctw_form('ct_tag','field');ctw_input('name',ctw('Nom','Name'),'','text',true,'maxlength="80"');ctw_input('color',ctw('Couleur','Color'),'#257660','color');ctw_end();?></section><?php endif;?>
<section class="ct-card"><h2><?=ctw_label('Zones','Areas')?></h2><?php if($me['admin']):ctw_form('ct_zone','field');ctw_input('title',ctw('Nom de la zone','Area name'),'','text',true,'maxlength="100"');echo '<div class="ct-grid">';foreach(['west'=>ctw('Ouest','West'),'south'=>ctw('Sud','South'),'east'=>ctw('Est','East'),'north'=>ctw('Nord','North')] as $key=>$name)ctw_input($key,$name,ctw_get($key),'number',true,'step="any"');echo '</div>';ctw_input('color',ctw('Couleur','Color'),'#257660','color');ctw_end();endif;foreach($db->query('SELECT * FROM ct_zones ORDER BY title') as $r):?><article class="ct-item"><a href="<?=e(ctw_focus(($r['south']+$r['north'])/2,($r['west']+$r['east'])/2))?>"><?=ctw_h($r['title'])?></a><?php if($me['admin'])ctw_delete('ct_zone_delete','field',(int)$r['id']);?></article><?php endforeach;?></section>
<?php elseif($tab==='stock'):
$items=$db->query('SELECT s.*,st.state,st.note AS state_note FROM ct_stock s LEFT JOIN ct_stock_state st ON st.item_id=s.id ORDER BY s.name,s.id')->fetchAll();
$choices=[''=>ctw('Choisir un article','Choose an item')];
foreach($items as &$item){$item['counts']=ctw_stock_counts($db,(int)$item['id']);$item['summary']=ctw_stock_summary($item['counts']);$choices[(string)$item['id']]=$item['name'];}unset($item);
$eligible=array_filter($items,fn($item)=>$item['summary']['eligible']);
?>
<?php if($eligible):?><section class="ct-card ct-stock-summary"><h2><?=ctw_label('Stocks totaux','Total stocks')?></h2><?php foreach($eligible as $r):$sum=$r['summary'];?><article class="ct-stock-summary-item"><div class="ct-stock-heading"><strong><?=ctw_h($r['name'])?></strong><span class="ct-stock-state" data-state="<?=e($r['state']??'')?>"><?=ctw_h(ctw_stock_states()[$r['state']??'']??ctw_stock_states()[''])?></span></div><div class="ct-stock-heading"><p class="ct-quantity"><?=ctw_h(ctw_stock_number($sum['total']))?></p><span class="ct-stock-caption"><?=$sum['people']?> <?=ctw_label('contributeurs','contributors')?> · <?=$sum['places']?> <?=ctw_label('lieux','locations')?></span></div><?php if($sum['missing']):?><small><?=ctw_label('Les relevés sans emplacement ne sont pas inclus.','Counts without a location are excluded.')?></small><?php endif;?><?php if($r['state_note']):?><p><?=ctw_h($r['state_note'])?></p><?php endif;?><?php if(ctw_record($me)):?><details><summary><?=ctw_label('Modifier l’état','Change status')?></summary><?php ctw_form('ct_stock_state','stock');ctw_hidden('id',$r['id']);ctw_select('state',ctw('État du stock','Stock status'),ctw_stock_states(),$r['state']??'');ctw_input('note',ctw('Précision (facultative)','Details (optional)'),$r['state_note']??'','text',false,'maxlength="300"');ctw_end('Enregistrer l’état','Save status');?></details><?php endif;?></article><?php endforeach;?></section><?php endif;?>
<section class="ct-card"><h2><?=ctw_label('Déclarer mon stock','Report my stock')?></h2><?php if(ctw_record($me)&&$items):ctw_form('ct_stock_count','stock');ctw_select('id',ctw('Article existant','Existing item'),$choices);ctw_input('amount',ctw('Ma quantité actuelle','My current quantity'),'','number',true,'min="0" max="100000000" step="0.001"');ctw_input('location',ctw('Lieu de stockage','Storage location'),'','text',true,'maxlength="120"');ctw_end('Enregistrer mon stock','Save my stock');endif;?>
<?php if(ctw_record($me)):?><details class="ct-stock-create" <?=!$items?'open':''?>><summary><?=ctw_label('Créer un nouvel article','Create a new item')?></summary><?php ctw_form('ct_stock_item','stock');ctw_input('name',ctw('Nom du document ou du matériel','Document or item name'),'','text',true,'maxlength="100"');ctw_input('amount',ctw('Ma quantité actuelle','My current quantity'),'','number',true,'min="0" max="100000000" step="0.001"');ctw_input('location',ctw('Lieu de stockage','Storage location'),'','text',true,'maxlength="120"');ctw_end('Créer et enregistrer','Create and save');?></details><?php endif;?></section>
<section class="ct-card"><h2><?=ctw_label('Inventaire','Inventory')?></h2>
<?php if(!$items):?><p><?=ctw_label('Aucun article enregistré.','No items recorded.')?></p><?php endif;?>
<?php foreach($items as $r):$counts=$r['counts'];$mine=null;foreach($counts as $c)if($c['login']===$me['login'])$mine=$c;?>
<article class="ct-item ct-stock-item"><h3><?=ctw_h($r['name'])?></h3>
<?php if($counts):?><div class="ct-stock-people"><?php foreach($counts as $c):?><div class="ct-stock-person"><span><strong><?=ctw_h($c['label'])?></strong><small><?=ctw_h($c['location']!==''?$c['location']:ctw('Lieu à préciser','Location needed'))?></small></span><strong><?=ctw_h(ctw_stock_number($c['quantity']))?></strong></div><?php endforeach;?></div><?php endif;?>
<?php if((float)$r['quantity']>0):?><small class="ct-stock-legacy"><?=ctw_label('Ancien relevé (hors total déclaré) : ','Previous count (excluded from total): ')?><?=ctw_h(ctw_stock_number($r['quantity']))?><?=($r['location']!==''?' · '.ctw_h($r['location']):'')?></small><?php endif;?>
<?php if(ctw_record($me)):?><details <?=($mine&&$mine['location']==='')?'open':''?>><summary><?=ctw_label($mine?'Modifier mon stock':'Déclarer mon stock',$mine?'Edit my stock':'Report my stock')?></summary><?php ctw_form('ct_stock_count','stock');ctw_hidden('id',$r['id']);ctw_input('amount',ctw('Ma quantité actuelle','My current quantity'),$mine===null?'':ctw_stock_number($mine['quantity']),'number',true,'min="0" max="100000000" step="0.001"');ctw_input('location',ctw('Mon lieu de stockage','My storage location'),$mine['location']??'','text',true,'maxlength="120"');ctw_end('Enregistrer mon stock','Save my stock');?></details><?php endif;?></article><?php endforeach;?></section>
<section class="ct-card"><details><summary><?=ctw_label('Historique des mouvements et relevés','Movement and count history')?></summary><?php foreach($db->query('SELECT m.*,s.name,s.unit,COALESCE(u.label,m.author) AS label FROM ct_stock_moves m JOIN ct_stock s ON s.id=m.item_id LEFT JOIN users u ON u.login=m.author ORDER BY m.id DESC LIMIT 100') as $r):?><article class="ct-item"><strong><?=ctw_h($r['name'])?> · <?=($r['amount']>0?'+':'').ctw_h(ctw_stock_number($r['amount']))?></strong><small><?=ctw_h(ctw_date($r['created']))?> · <?=ctw_h($r['label'])?> · <?=ctw_h($r['reason'])?></small></article><?php endforeach;?></details></section>
<?php elseif($tab==='reports'):[$a,$b]=ctw_period();$r=ctw_report($db,$a,$b);?>
<section class="ct-card"><h2><?=ctw_label('Bilans d’activité','Activity reports')?></h2><form method="get" class="ct-form"><input type="hidden" name="tools" value="1"><input type="hidden" name="tab" value="reports"><div class="ct-grid"><?php ctw_input('from',ctw('Du','From'),$a,'date');ctw_input('to',ctw('Au','To'),$b,'date');?></div><button><?=ctw_label('Actualiser','Update')?></button></form>
<div class="ct-grid"><article class="ct-item"><h3><?=ctw_label('Interventions','Interventions')?></h3><p class="ct-quantity"><?=array_sum(array_column($r['points'],'count'))?></p></article><article class="ct-item"><h3><?=ctw_label('Passages','Visits')?></h3><p class="ct-quantity"><?=array_sum(array_column($r['runs'],'count'))?></p></article></div><div class="ct-links"><a class="button" href="./?ct_csv=1&amp;from=<?=e($a)?>&amp;to=<?=e($b)?>">CSV</a><button type="button" data-ct-print><?=ctw_label('Imprimer / PDF','Print / PDF')?></button></div>
<h3><?=ctw_label('Par commune','By municipality')?></h3><div class="ct-table"><table><thead><tr><th><?=ctw_label('Commune','Municipality')?></th><th><?=ctw_label('Passages','Visits')?></th><th><?=ctw_label('Rues distinctes','Distinct streets')?></th></tr></thead><tbody><?php foreach($r['communes'] as $x):?><tr><td><?=ctw_h($x['commune'])?></td><td><?=ctw_h($x['count'])?></td><td><?=ctw_h($x['streets'])?></td></tr><?php endforeach;?></tbody></table></div>
<?php foreach(['points'=>ctw('Interventions par jour','Interventions by day'),'runs'=>ctw('Passages par jour','Visits by day')] as $key=>$name):?><h3><?=e($name)?></h3><div class="ct-table"><table><tbody><?php foreach($r[$key] as $x):?><tr><td><?=ctw_h($x['day'])?></td><td><?=ctw_h($x['count'])?></td></tr><?php endforeach;?></tbody></table></div><?php endforeach;?></section>
<?php elseif($tab==='docs'):?>
<section class="ct-card"><h2><?=ctw_label('Bibliothèque de documents','Document library')?></h2><?php if($me['admin']):ctw_form('ct_document','docs',true);ctw_input('title',ctw('Titre','Title'),'','text',true,'maxlength="160"');?><label><?=ctw_label('Document (8 Mo max.)','Document (8 MB max.)')?><input type="file" name="file" required></label><?php ctw_end('Ajouter','Add');endif;foreach($db->query('SELECT id,title,filename,size,created FROM ct_documents ORDER BY id DESC') as $r):?><article class="ct-item"><a href="./?ct_download=doc&amp;id=<?=(int)$r['id']?>"><?=ctw_h($r['title'])?></a><small><?=ctw_h($r['filename'])?> · <?=ceil($r['size']/1024)?> Ko</small><?php if($me['admin'])ctw_delete('ct_document_delete','docs',(int)$r['id']);?></article><?php endforeach;?></section>
<?php elseif($tab==='chat'):ct_secure_view($db,$me);?>
<?php elseif($tab==='offline'):?>
<?php if(ctw_record($me)):?>
<section class="ct-card ct-sync-card" aria-labelledby="ct-sync-title">
  <header class="ct-sync-header">
    <h2 id="ct-sync-title"><?=ctw_label('Saisies hors connexion','Offline entries')?></h2>
    <p><?=ctw_label('Continue à renseigner tes activités, même sans réseau.','Keep recording your activities even without a connection.')?></p>
  </header>
  <label class="ct-sync-toggle" for="ct-sync-enabled">
    <span class="ct-sync-toggle-copy"><strong><?=ctw_label('Mode hors connexion','Offline mode')?></strong><small id="ct-sync-enabled-state"><?=ctw_label('Désactivé sur cet appareil','Disabled on this device')?></small></span>
    <input type="checkbox" id="ct-sync-enabled" role="switch" aria-label="<?=ctw_label('Activer le mode hors connexion sur cet appareil','Enable offline mode on this device')?>">
  </label>
  <fieldset class="ct-sync-network" id="ct-sync-network">
    <legend><?=ctw_label('Quand synchroniser ?','When to sync?')?></legend>
    <label class="ct-sync-choice">
      <input type="radio" name="ct-sync-network" value="wifi">
      <span class="ct-sync-choice-copy"><strong><?=ctw_label('Wi-Fi uniquement','Wi-Fi only')?></strong><small><?=ctw_label('Préserve les données mobiles.','Save mobile data.')?></small></span>
    </label>
    <label class="ct-sync-choice">
      <input type="radio" name="ct-sync-network" value="any" checked>
      <span class="ct-sync-choice-copy"><strong><?=ctw_label('Wi-Fi ou 4G/5G','Wi-Fi or 4G/5G')?></strong><small><?=ctw_label('Envoi automatique dès que le réseau revient.','Sync automatically when connected.')?></small></span>
    </label>
    <label class="ct-sync-choice">
      <input type="radio" name="ct-sync-network" value="manual">
      <span class="ct-sync-choice-copy"><strong><?=ctw_label('Manuellement','Manually')?></strong><small><?=ctw_label('Tu choisis quand envoyer tes saisies.','Choose when to upload your entries.')?></small></span>
    </label>
  </fieldset>
  <p class="ct-sync-wifi-help" id="ct-sync-wifi-help" hidden><?=ctw_label('Si le Wi-Fi n’est pas identifiable, utilise le bouton de synchronisation manuelle.','If Wi-Fi cannot be identified, use the manual sync button.')?></p>
  <div class="ct-sync-actions">
    <a class="button ct-sync-primary" href="./offline.html"><?=ctw_label('Saisir hors connexion','Enter offline')?></a>
    <button type="button" class="ct-sync-secondary" id="ct-sync-now"><?=ctw_label('Synchroniser maintenant','Sync now')?></button>
  </div>
  <p id="ct-sync-status" class="ct-sync-status" role="status"></p>
  <div class="ct-sync-queue">
    <div class="ct-sync-queue-head"><h3><?=ctw_label('Saisies en attente','Pending entries')?></h3><span class="ct-sync-count" id="ct-sync-count" aria-live="polite" hidden></span></div>
    <div id="ct-sync-list"></div>
  </div>
  <details class="ct-sync-help"><summary><?=ctw_label('À savoir avant de partir','Before going offline')?></summary><p><?=ctw_label('Active le mode avant de perdre le réseau. Rouvre l’application avec le même compte pour synchroniser. Les brouillons restent sur cet appareil, sans chiffrement, jusqu’à confirmation de l’envoi. Ne vide pas les données de l’application avant la synchronisation.','Enable offline mode before losing the connection. Reopen the app with the same account to sync. Drafts remain on this device, unencrypted, until upload is confirmed. Do not clear the app data before syncing.')?></p></details>
</section>
<?php endif;?>
<section class="ct-card ct-offline-note"><h2><?=ctw_label('Brouillon de note','Note draft')?></h2><p><?=ctw_label('Conserve une note sur cet appareil. Pour l’ajouter à ton carnet terrain, copie son texte et enregistre-la dans le carnet.','Keep a note on this device. To add it to your field notebook, copy the text and save it there.')?></p><a class="ct-offline-map-link" href="./"><?=ctw_label('Ouvrir la carte','Open map')?></a><div id="ct-drafts" data-account="<?=e($me['login'])?>"><label><?=ctw_label('Brouillon de note','Note draft')?><textarea id="ct-draft-text" maxlength="2000" rows="5"></textarea></label><div class="ct-links"><button type="button" id="ct-draft-save"><?=ctw_label('Conserver sur cet appareil','Keep on this device')?></button><button type="button" id="ct-draft-clear" data-ct-confirm><?=ctw_label('Effacer','Clear')?></button></div><p id="ct-draft-status" role="status"></p></div></section>
<?php elseif($tab==='security'): require __DIR__.'/mfa_view.php'; ?>
<?php elseif($tab==='settings'): require __DIR__.'/backup_view.php'; if($me['admin']): ?>
<section class="ct-card"><h2><?=ctw_label('Fonctions de l’instance','Instance features')?></h2><?php ctw_form('ct_settings','settings');foreach(ctw_modules() as $key=>$name):?><label class="ct-check"><input type="checkbox" name="module[<?=e($key)?>]" <?=ctw_setting($db,'module_'.$key,'1')==='1'?'checked':''?>> <?=e($name)?></label><?php endforeach;ctw_hidden('retention_days',ctw_setting($db,'retention_days','0'));ctw_end();?></section>
<section class="ct-card"><h2><?=ctw_label('Droits par compte','Permissions by account')?></h2><p><?=ctw_label('Les droits de carte et de messagerie existants restent prioritaires.','Existing map and messaging permissions take precedence.')?></p><?php foreach($db->query('SELECT login,label FROM users ORDER BY label') as $u):?><details class="ct-item"><summary><?=ctw_h($u['label'])?></summary><?php ctw_form('ct_permissions','settings');ctw_hidden('login',$u['login']);$q=$db->prepare('SELECT module,allowed FROM ct_access WHERE login=?');$q->execute([$u['login']]);$access=array_column($q->fetchAll(),'allowed','module');foreach(ctw_modules() as $key=>$name)ctw_select('access['.$key.']',$name,['default'=>ctw('Par défaut','Default'),'1'=>ctw('Autoriser','Allow'),'0'=>ctw('Refuser','Deny')],(string)($access[$key]??'default'));ctw_end();?></details><?php endforeach;?></section>
<?php endif; endif;?></main>



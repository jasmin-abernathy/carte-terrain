<?php
// The same interface is used from the main menu and Tools > Discussions.
function ct_secure_view(PDO $db,array $me,array $config): void {
 if(!ctw_allowed($db,$me,'chat')){echo '<p>'.e(ctw('Fonction non autorisée.','Feature not authorized.')).'</p>';return;}
 $link=ct_secure_group_link(ctw_setting($db,'secure_group_link',''));
 $native=ct_secure_native_app($_SERVER['HTTP_USER_AGENT']??'');
 $archive=is_string($_GET['archive']??null)?$_GET['archive']:'';
 $id=max(0,(int)($_GET['thread']??0));
 $thread=$archive==='thread'&&$id?ctw_thread($db,$me,$id):null;
 ?>
 <section class="ct-card ct-secure-chat" aria-labelledby="secure-chat-heading">
 <div class="ct-secure-intro"><span class="ct-secure-icon" aria-hidden="true">🔒</span><div><h2 id="secure-chat-heading"><?=e(ctw('Messagerie sécurisée','Secure messaging'))?></h2><p><?=e(ctw('Les nouveaux échanges sont chiffrés de bout en bout. Le serveur Carte Terrain ne reçoit ni les messages ni les clés privées.','New conversations are end-to-end encrypted. The Carte Terrain server receives neither messages nor private keys.'))?></p></div></div>
 <?php foreach(['secure_notice'=>'status','secure_error'=>'alert'] as $key=>$role):if(isset($_SESSION[$key])):?><p role="<?=e($role)?>"><?=e((string)$_SESSION[$key])?></p><?php unset($_SESSION[$key]);endif;endforeach;?>
 <?php if($native):?>
 <?php if($link):?><a class="button ct-secure-launch" href="./?ct_native_chat=1"><?=e(ctw('Ouvrir la messagerie','Open messaging'))?></a>
 <?php else:?><p class="ct-secure-empty"><?=e(ctw('L’espace de messagerie doit être créé par un administrateur.','An administrator must create the messaging space.'))?></p><?php endif;?>
 <?php if(!empty($me['admin'])):?><a class="button ct-secure-launch" href="./?ct_native_chat=<?= $link?'1':'create' ?>"><?=e($link?ctw('Ouvrir l’espace de messagerie','Open messaging space'):ctw('Créer l’espace messagerie','Create messaging space'))?></a><?php endif;?>
 <?php else:?>
 <?php if(!empty($me['admin'])):?><a class="button ct-secure-launch" href="./?ct_native_chat=<?= $link?'1':'create' ?>"><?=e($link?ctw('Ouvrir l’espace de messagerie','Open messaging space'):ctw('Créer l’espace messagerie','Create messaging space'))?></a><?php endif;?>
 <p class="ct-secure-empty"><?=e(ctw('Le moteur de messagerie est dans l’application Android 1.3 ou ultérieure. Ce site ne lance pas un client séparé et ne reçoit ni les messages ni les clés.','The messaging engine is in the Android app 1.3 or later. This site does not launch a separate client and receives neither messages nor keys.'))?></p>
 <?php if($link):?>
 <details open><summary><?=e(ctw('Lien d’invitation','Invitation link'))?></summary><label><?=e(ctw('Dans l’application, ouvre Messages. Si l’espace ne s’ouvre pas seul, copie ce lien.','In the app, open Messages. If the space does not open by itself, copy this link.'))?><textarea readonly rows="3"><?=e($link)?></textarea></label></details>
 <?php else:?><p class="ct-secure-empty"><?=e(ctw('L’espace n’est pas encore créé. Un administrateur le crée avec le bouton ci-dessus, dans l’application Android.','The space has not been created yet. An administrator creates it with the button above, in the Android app.'))?></p><?php endif;?>
 <?php endif;?>
 </section>
 <?php
 $hasGeneral=(bool)$db->query('SELECT 1 FROM messages LIMIT 1')->fetchColumn();
 $q=$db->prepare("SELECT t.* FROM ct_threads t WHERE (t.kind='room' OR t.first_login=? OR t.second_login=?) AND EXISTS(SELECT 1 FROM ct_thread_messages m WHERE m.thread_id=t.id) ORDER BY t.kind,t.name,t.id");$q->execute([$me['login'],$me['login']]);$threads=$q->fetchAll();
 if($hasGeneral||$threads):?>
 <section class="ct-card"><h2><?=e(ctw('Historique antérieur','Previous history'))?></h2><p><?=e(ctw('Lecture seule. Ces anciens échanges sont chiffrés au repos par le serveur, pas de bout en bout.','Read-only. These older conversations are encrypted at rest by the server, not end-to-end.'))?></p>
 <div class="ct-links"><?php if($hasGeneral):?><a class="button" href="./?chat=1&amp;archive=general"><?=e(ctw('Salon général','General chat'))?></a><?php endif;foreach($threads as $t):$other=$t['first_login']===$me['login']?$t['second_login']:$t['first_login'];?><a class="button" href="./?chat=1&amp;archive=thread&amp;thread=<?=(int)$t['id']?>"><?=e($t['kind']==='dm'?$other:$t['name'])?></a><?php endforeach;?></div>
 <?php if(($archive==='general'&&$hasGeneral)||$thread):
 $table=$thread?'ct_thread_messages':'messages';
 if($thread){$q=$db->prepare('SELECT * FROM ct_thread_messages WHERE thread_id=? ORDER BY id DESC LIMIT 100');$q->execute([$id]);}
 else $q=$db->query('SELECT * FROM messages ORDER BY id DESC LIMIT 100');
 foreach(array_reverse($q->fetchAll()) as $row):try{$payload=ct_secure_payload($row,$table,$config);}catch(Throwable $err){$payload=['body'=>ctw('Message impossible à déchiffrer.','Message could not be decrypted.'),'document_id'=>null,'point_lat'=>null,'point_lng'=>null];}?>
 <article class="ct-item"><small><?=e((string)$row['label'])?> · <?=e(date('Y-m-d H:i',(int)$row['created']))?></small><p class="ct-archive-body"><?=e($payload['body'])?></p><?php if($payload['document_id']&&ctw_allowed($db,$me,'docs')):?><a href="./?ct_download=doc&amp;id=<?=(int)$payload['document_id']?>"><?=e(ctw('Document','Document'))?></a><?php endif;if($payload['point_lat']!==null&&$payload['point_lng']!==null&&!empty($me['map'])):?><a href="./?ct_focus=<?=e(rawurlencode($payload['point_lat'].','.$payload['point_lng']))?>"><?=e(ctw('Point sur la carte','Map point'))?></a><?php endif;?></article>
 <?php endforeach;endif;?>
 </section><?php endif;
}

// Visible in Admin even if the messaging module is disabled.
function ct_secure_admin_view(PDO $db,array $me): void {
 if(empty($me['admin']))return;
 $native=ct_secure_native_app($_SERVER['HTTP_USER_AGENT']??'');
 $enabled=ctw_allowed($db,$me,'chat');
 $link=ct_secure_group_link(ctw_setting($db,'secure_group_link',''));
 ?>
 <section class="panel ct-secure-chat" id="secure-messaging-admin" aria-labelledby="secure-admin-heading">
 <div class="ct-secure-intro"><span class="ct-secure-icon" aria-hidden="true">🔒</span><div><h2 id="secure-admin-heading"><?=e(ctw('Messagerie sécurisée','Secure messaging'))?></h2><p><?=e(ctw('Configure le groupe de discussion accessible aux membres autorisés.','Configure the discussion group available to authorized members.'))?></p></div></div>
 <?php foreach(['secure_notice'=>'status','secure_error'=>'alert'] as $key=>$role):if(isset($_SESSION[$key])):?><p role="<?=e($role)?>"><?=e((string)$_SESSION[$key])?></p><?php unset($_SESSION[$key]);endif;endforeach;?>
 <?php if(!$enabled):?><p class="ct-secure-empty"><?=e(ctw('La messagerie est désactivée. Active le module Discussions dans les réglages.','Messaging is disabled. Enable the Discussions module in Settings.'))?></p><a class="button" href="./?tools=1&amp;tab=settings"><?=e(ctw('Ouvrir les réglages','Open settings'))?></a><?php else:?>
 <p class="ct-secure-empty"><?=e($link?ctw('Espace de messagerie prêt.','Messaging space ready.'):ctw('Aucun espace. Le bouton ci-dessous le crée dans l’application. Le formulaire sert seulement à rétablir un lien déjà créé.','No space yet. The button below creates it in the app. The form is only for restoring a link that already exists.'))?></p>
 <a class="button ct-secure-launch" href="./?ct_native_chat=<?= $link?'1':'create' ?>"><?=e($link?ctw('Ouvrir l’espace de messagerie','Open messaging space'):ctw('Créer l’espace messagerie','Create messaging space'))?></a>
 <p><small><?=e($native?ctw('Les participants autorisés pourront rejoindre le groupe. L’adhésion et les exclusions sont gérées dans la messagerie.','Authorized participants can join the group. Membership and removal are managed in messaging.'):ctw('Dans l’application Android, ce bouton ouvre la messagerie. Depuis un navigateur, il ne peut pas créer l’espace.','In the Android app, this button opens messaging. A browser cannot create the space.'))?></small></p>
 <form method="post" class="account-form"><?=csrf_field()?><input type="hidden" name="action" value="secure_group_set"><input type="hidden" name="return_to" value="admin"><label><?=e(ctw('Lien d’invitation du groupe','Group invitation link'))?><textarea name="group_link" rows="4" maxlength="8192" autocomplete="off" spellcheck="false"><?=e($link??'')?></textarea></label><p><small><?=e(ctw('Laisser vide pour retirer le lien (cela ne supprime pas le groupe).','Leave blank to remove the link (this does not delete the group).'))?></small></p><button type="submit"><?=e(ctw('Enregistrer le groupe','Save group'))?></button></form>
 <p><small><?=e(ctw('Le lien n’est pas une page à ouvrir dans le navigateur. Il est lu par l’application. Pour exclure un membre, retire son accès dans l’application : ce site ne peut pas révoquer une adhésion déjà acceptée.','The link is not a page to open in the browser. The app reads it. To exclude a member, revoke access in the app: this site cannot revoke a membership that was already accepted.'))?></small></p>
 <?php endif;?>
 </section>
 <?php
}

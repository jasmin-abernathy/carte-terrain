<?php
// The same interface is used from the main menu and Tools > Discussions.
function ct_secure_view(PDO $db,array $me,array $config): void {
 if(!ctw_allowed($db,$me,'chat')){echo '<p>'.e(ctw('Fonction non autorisée.','Feature not authorized.')).'</p>';return;}
 $link=ct_secure_group_link(ctw_setting($db,'secure_group_link',''));
 $native=str_contains($_SERVER['HTTP_USER_AGENT']??'','CarteTerrainAndroid/1.3.0');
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
 <?php if(!empty($me['admin'])):?><a class="button" href="./?admin=1#secure-messaging-admin"><?=e(ctw('Gérer l’espace de messagerie','Manage messaging space'))?></a><?php endif;?>
 <?php else:?>
 <?php if(!empty($me['admin'])):?><a class="button ct-secure-launch" href="./?admin=1#secure-messaging-admin"><?=e(ctw('Configurer le groupe dans Admin','Configure group in Admin'))?></a><?php endif;?>
 <?php if($link):?><a class="button ct-secure-launch" href="<?=e($link)?>" rel="noreferrer"><?=e(ctw('Ouvrir ou rejoindre le groupe','Open or join the group'))?> <span aria-hidden="true">↗</span></a>
 <details><summary><?=e(ctw('Lien d’invitation','Invitation link'))?></summary><label><?=e(ctw('Copie ce lien dans ton client de messagerie si l’ouverture automatique ne fonctionne pas.','Copy this link into your messaging client if it does not open automatically.'))?><textarea readonly rows="3"><?=e($link)?></textarea></label></details>
 <?php else:?><p class="ct-secure-empty"><?=e(ctw('Le groupe n’est pas encore configuré. L’administrateur doit ajouter son lien d’invitation.','The group is not configured yet. An administrator must add its invitation link.'))?></p><?php endif;?>
 <details><summary><?=e(ctw('Première connexion','Getting started'))?></summary><ol><li><?=e(ctw('Installe un client de messagerie compatible.','Install a compatible messaging client.'))?> <a href="https://verger.lepotager.org/verger-download.php" rel="noreferrer"><?=e(ctw('Client Android — Verger Associations','Android client — Verger Associations'))?></a> · <a href="https://simplex.chat/" rel="noreferrer"><?=e(ctw('Autres appareils','Other devices'))?></a>.</li><li><?=e(ctw('Ouvre le lien de groupe et accepte l’invitation. Vérifie l’identité de tes contacts dans le client.','Open the group link and accept the invitation. Verify your contacts’ identities in the client.'))?></li><li><?=e(ctw('Les discussions privées, pièces jointes, notifications et sauvegardes se gèrent dans le client de messagerie.','Private chats, attachments, notifications and backups are managed in the messaging client.'))?></li></ol></details>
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
 $native=str_contains($_SERVER['HTTP_USER_AGENT']??'','CarteTerrainAndroid/1.3.0');
 $enabled=ctw_allowed($db,$me,'chat');
 $link=ct_secure_group_link(ctw_setting($db,'secure_group_link',''));
 ?>
 <section class="panel ct-secure-chat" id="secure-messaging-admin" aria-labelledby="secure-admin-heading">
 <div class="ct-secure-intro"><span class="ct-secure-icon" aria-hidden="true">🔒</span><div><h2 id="secure-admin-heading"><?=e(ctw('Messagerie sécurisée','Secure messaging'))?></h2><p><?=e(ctw('Configure le groupe de discussion accessible aux membres autorisés.','Configure the discussion group available to authorized members.'))?></p></div></div>
 <?php foreach(['secure_notice'=>'status','secure_error'=>'alert'] as $key=>$role):if(isset($_SESSION[$key])):?><p role="<?=e($role)?>"><?=e((string)$_SESSION[$key])?></p><?php unset($_SESSION[$key]);endif;endforeach;?>
 <?php if(!$enabled):?><p class="ct-secure-empty"><?=e(ctw('La messagerie est désactivée. Active le module Discussions dans les réglages.','Messaging is disabled. Enable the Discussions module in Settings.'))?></p><a class="button" href="./?tools=1&amp;tab=settings"><?=e(ctw('Ouvrir les réglages','Open settings'))?></a><?php else:?>
 <?php if($native):?>
 <p class="ct-secure-empty"><?=e($link?ctw('Espace de messagerie prêt.','Messaging space ready.'):ctw('Crée un espace de messagerie chiffré, directement dans l’application.','Create an encrypted messaging space directly in the app.'))?></p>
 <a class="button ct-secure-launch" href="./?ct_native_chat=<?= $link?'1':'create' ?>"><?=e($link?ctw('Ouvrir l’espace de messagerie','Open messaging space'):ctw('Créer l’espace messagerie','Create messaging space'))?></a>
 <p><small><?=e(ctw('Les participants autorisés pourront rejoindre le groupe. L’adhésion et les exclusions sont gérées dans la messagerie.','Authorized participants can join the group. Membership and removal are managed in messaging.'))?></small></p>
 <?php else:?>
 <p class="ct-secure-empty"><?=e($link?ctw('Groupe configuré. Les membres autorisés peuvent le rejoindre depuis Messages.','Group configured. Authorized members can join from Messages.'):ctw('Aucun groupe configuré. Crée ton groupe dans le client de messagerie, puis ajoute son lien ici.','No group configured. Create your group in the messaging client, then add its link here.'))?></p>
 <ol><li><?=e(ctw('Ouvre le client de messagerie et crée un groupe privé, pas un canal public.','Open the messaging client and create a private group, not a public channel.'))?> <a href="https://verger.lepotager.org/verger-download.php" rel="noreferrer"><?=e(ctw('Client Android','Android client'))?></a> · <a href="https://simplex.chat/" rel="noreferrer"><?=e(ctw('Autres appareils','Other devices'))?></a>.</li><li><?=e(ctw('Active l’approbation des nouveaux membres, puis copie le lien d’invitation du groupe.','Require approval for new members, then copy the group invitation link.'))?></li><li><?=e(ctw('Colle le lien ci-dessous. Il sera accessible uniquement aux comptes autorisés à utiliser la messagerie.','Paste the link below. It will be available only to accounts authorized to use messaging.'))?></li></ol>
 <form method="post" class="account-form"><?=csrf_field()?><input type="hidden" name="action" value="secure_group_set"><input type="hidden" name="return_to" value="admin"><label><?=e(ctw('Lien d’invitation du groupe','Group invitation link'))?><textarea name="group_link" rows="4" maxlength="8192" autocomplete="off" spellcheck="false"><?=e($link??'')?></textarea></label><p><small><?=e(ctw('Laisser vide pour retirer le lien (cela ne supprime pas le groupe).','Leave blank to remove the link (this does not delete the group).'))?></small></p><button type="submit"><?=e(ctw('Enregistrer le groupe','Save group'))?></button></form>
 <?php if($link):?><a class="button ct-secure-launch" href="<?=e($link)?>" rel="noreferrer"><?=e(ctw('Ouvrir le groupe','Open group'))?> <span aria-hidden="true">↗</span></a><?php endif;?>
 <p><small><?=e(ctw('Pour exclure un membre, retire également son accès dans le client de messagerie. Carte Terrain ne peut pas révoquer une adhésion existante.','To exclude a member, also revoke access in the messaging client. Carte Terrain cannot revoke an existing membership.'))?></small></p>
 <?php endif;endif;?>
 </section>
 <?php
}

<?php
// The same interface is used from the main menu and Tools > Discussions.
function ct_secure_view(PDO $db,array $me,array $config): void {
 if(!ctw_allowed($db,$me,'chat')){echo '<p>'.e(ctw('Fonction non autorisée.','Feature not authorized.')).'</p>';return;}
 $link=ct_secure_group_link(ctw_setting($db,'secure_group_link',''));
 $archive=is_string($_GET['archive']??null)?$_GET['archive']:'';
 $id=max(0,(int)($_GET['thread']??0));
 $thread=$archive==='thread'&&$id?ctw_thread($db,$me,$id):null;
 ?>
 <section class="ct-card ct-secure-chat" aria-labelledby="secure-chat-heading">
 <div class="ct-secure-intro"><span class="ct-secure-icon" aria-hidden="true">🔒</span><div><h2 id="secure-chat-heading"><?=e(ctw('Messagerie sécurisée','Secure messaging'))?></h2><p><?=e(ctw('Les nouveaux échanges ont lieu dans le client de messagerie compatible, qui chiffre les conversations privées et de groupe de bout en bout. Carte Terrain ne reçoit ni les messages ni les clés privées.','New conversations take place in the compatible messaging client, which end-to-end encrypts private and group chats. Carte Terrain receives neither messages nor private keys.'))?></p></div></div>
 <?php foreach(['secure_notice'=>'status','secure_error'=>'alert'] as $key=>$role):if(isset($_SESSION[$key])):?><p role="<?=e($role)?>"><?=e((string)$_SESSION[$key])?></p><?php unset($_SESSION[$key]);endif;endforeach;?>
 <?php if($link):?><a class="button ct-secure-launch" href="<?=e($link)?>" rel="noreferrer"><?=e(ctw('Ouvrir ou rejoindre le groupe','Open or join the group'))?> <span aria-hidden="true">↗</span></a>
 <details><summary><?=e(ctw('Lien d’invitation','Invitation link'))?></summary><label><?=e(ctw('Copie ce lien dans ton client de messagerie si l’ouverture automatique ne fonctionne pas.','Copy this link into your messaging client if it does not open automatically.'))?><textarea readonly rows="3"><?=e($link)?></textarea></label></details>
 <?php else:?><p class="ct-secure-empty"><?=e(ctw('Le groupe n’est pas encore configuré. L’administrateur doit ajouter son lien d’invitation.','The group is not configured yet. An administrator must add its invitation link.'))?></p><?php endif;?>
 <details><summary><?=e(ctw('Première connexion','Getting started'))?></summary><ol><li><?=e(ctw('Installe un client de messagerie compatible.','Install a compatible messaging client.'))?> <a href="https://verger.lepotager.org/verger-download.php" rel="noreferrer"><?=e(ctw('Client Android — Verger Associations','Android client — Verger Associations'))?></a> · <a href="https://simplex.chat/" rel="noreferrer"><?=e(ctw('Autres appareils','Other devices'))?></a>.</li><li><?=e(ctw('Ouvre le lien de groupe et accepte l’invitation. Vérifie l’identité de tes contacts dans le client.','Open the group link and accept the invitation. Verify your contacts’ identities in the client.'))?></li><li><?=e(ctw('Les discussions privées, pièces jointes, notifications et sauvegardes se gèrent dans le client de messagerie.','Private chats, attachments, notifications and backups are managed in the messaging client.'))?></li></ol></details>
 <?php if(!empty($me['admin'])):?><details><summary><?=e(ctw('Configurer l’accès au groupe','Configure group access'))?></summary><p><?=e(ctw('Crée un groupe privé dans le client, active l’approbation des nouveaux membres et copie son lien d’invitation. Avant de retirer un membre, révoque aussi son accès dans le client ; les droits Carte Terrain ne révoquent pas une adhésion existante. N’utilise pas un canal public.','Create a private group in the client, require approval of new members and copy its invitation link. Revoke a departing member in the client as well; Carte Terrain permissions do not revoke existing group membership. Do not use a public channel.'))?></p><form method="post" class="ct-form"><?=csrf_field()?><input type="hidden" name="action" value="secure_group_set"><label><?=e(ctw('Lien du groupe','Group link'))?><textarea name="group_link" rows="3" maxlength="8192"><?=e($link??'')?></textarea></label><button type="submit"><?=e(ctw('Enregistrer le lien','Save link'))?></button></form></details><?php endif;?>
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

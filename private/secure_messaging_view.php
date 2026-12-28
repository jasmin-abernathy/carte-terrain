<?php
// The same interface is used from the main menu and Tools > Discussions.
function ct_secure_view(PDO $db,array $me): void {
 if(!ctw_allowed($db,$me,'chat')){echo '<p>'.e(ctw('Fonction non autorisée.','Feature not authorized.')).'</p>';return;}
 $link=ct_secure_group_link(ctw_setting($db,'secure_group_link',''));
 $native=ct_secure_native_app($_SERVER['HTTP_USER_AGENT']??'');
 ?>
 <section class="ct-card ct-secure-chat" aria-labelledby="secure-chat-heading">
 <div class="ct-secure-intro"><span class="ct-secure-icon" aria-hidden="true">🔒</span><div><h2 id="secure-chat-heading"><?=e(ctw('Messagerie sécurisée','Secure messaging'))?></h2><p><?=e(ctw('Les échanges sont chiffrés de bout en bout. Le serveur Carte Terrain ne reçoit ni les messages ni les clés privées.','Conversations are end-to-end encrypted. The Carte Terrain server receives neither messages nor private keys.'))?></p></div></div>
 <?php foreach(['secure_notice'=>'status','secure_error'=>'alert'] as $key=>$role):if(isset($_SESSION[$key])):?><p role="<?=e($role)?>"><?=e((string)$_SESSION[$key])?></p><?php unset($_SESSION[$key]);endif;endforeach;?>
 <?php if(!$native):?>
 <p class="ct-secure-empty"><?=e(ctw('La messagerie est disponible uniquement dans l’application Android Carte Terrain.','Messaging is only available in the Carte Terrain Android app.'))?></p>
 <?php if(strpos($_SERVER['HTTP_USER_AGENT']??'','CarteTerrainAndroid/')===false):?>
 <button type="button" class="button ct-secure-launch" data-android-connect aria-haspopup="dialog" aria-controls="android-dialog"><?=e(ctw('Installer ou connecter l’application','Install or connect the app'))?></button>
 <?php else:?>
 <a class="button ct-secure-launch" href="<?=e(CT_APP_PAGE)?>"><?=e(ctw('Voir la page de l’application','View the app page'))?></a>
 <?php endif;?>
 <?php elseif($link):?>
 <a class="button ct-secure-launch" href="./?ct_native_chat=1"><?=e(ctw('Rejoindre / ouvrir la messagerie','Join / open messaging'))?></a>
 <?php elseif(!empty($me['admin'])):?>
 <a class="button ct-secure-launch" href="./?ct_native_chat=create"><?=e(ctw('Créer l’espace messagerie','Create messaging space'))?></a>
 <?php else:?><p class="ct-secure-empty"><?=e(ctw('L’espace de messagerie doit être créé par un administrateur.','An administrator must create the messaging space.'))?></p><?php endif;?>
 </section>
 <?php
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
 <?php if($native):?>
 <p class="ct-secure-empty"><?=e($link?ctw('Espace de messagerie prêt.','Messaging space ready.'):ctw('Aucun espace. Le bouton ci-dessous le crée dans l’application. Le formulaire sert seulement à rétablir un lien déjà créé.','No space yet. The button below creates it in the app. The form is only for restoring a link that already exists.'))?></p>
 <a class="button ct-secure-launch" href="./?ct_native_chat=<?= $link?'1':'create' ?>"><?=e($link?ctw('Ouvrir l’espace de messagerie','Open messaging space'):ctw('Créer l’espace messagerie','Create messaging space'))?></a>
 <p><small><?=e(ctw('Les participants autorisés pourront rejoindre le groupe. L’adhésion et les exclusions sont gérées dans la messagerie.','Authorized participants can join the group. Membership and removal are managed in messaging.'))?></small></p>
 <?php else:?>
 <p class="ct-secure-empty"><?=e(ctw('Ouvre Carte Terrain sur Android pour créer ou ouvrir l’espace de messagerie.','Open Carte Terrain on Android to create or open the messaging space.'))?></p>
 <a class="button" href="<?=e(CT_APP_PAGE)?>"><?=e(ctw('Voir la page de l’application','View the app page'))?></a>
 <?php endif;?>
 <form method="post" class="account-form"><?=csrf_field()?><input type="hidden" name="action" value="secure_group_set"><input type="hidden" name="return_to" value="admin"><label><?=e(ctw('Lien d’invitation du groupe','Group invitation link'))?><textarea name="group_link" rows="4" maxlength="8192" autocomplete="off" spellcheck="false"><?=e($link??'')?></textarea></label><p><small><?=e(ctw('Laisser vide pour retirer le lien (cela ne supprime pas le groupe).','Leave blank to remove the link (this does not delete the group).'))?></small></p><button type="submit"><?=e(ctw('Enregistrer le groupe','Save group'))?></button></form>
 <p><small><?=e(ctw('Le lien n’est pas une page à ouvrir dans le navigateur. Il est lu par l’application. Pour exclure un membre, retire son accès dans l’application : ce site ne peut pas révoquer une adhésion déjà acceptée.','The link is not a page to open in the browser. The app reads it. To exclude a member, revoke access in the app: this site cannot revoke a membership that was already accepted.'))?></small></p>
 <?php endif;?>
 </section>
 <?php
}

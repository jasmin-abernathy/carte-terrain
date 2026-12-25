<?php
// This section is shown only in administrator Settings.
if(empty($me['admin']))return;
?>
<section class="ct-card ct-backup-guide" id="local-backups">
  <h2><?=ctw_label('Sauvegardes locales','Local backups')?></h2>
  <?php if(!ctb_owner($me)):?>
    <p><?=ctw_label('Seul le compte administrateur initial peut télécharger une sauvegarde complète, car elle contient les données privées de tous les comptes.','Only the original administrator account can download a complete backup because it contains private data from all accounts.')?></p>
  <?php else:?>
    <p><?=ctw_label('Garde une copie des données de ton espace directement sur ton téléphone ou ton ordinateur. Aucun accès technique n’est nécessaire pour la télécharger.','Keep a copy of your workspace data directly on your phone or computer. No technical access is needed to download it.')?></p>
    <?php if(ctb_authorized($me,$_SESSION,time())):?>
      <div class="ct-backup-info"><strong><?=ctw_label('Téléchargement prêt','Ready to download')?></strong><p><?=ctw_label('Choisis où enregistrer le fichier. Sur un téléphone, utilise l’application Fichiers pour le retrouver.','Choose where to save the file. On a phone, use the Files app to find it.')?></p></div>
      <a class="button ct-backup-download" href="./?backup_download=1<?=!empty($isAndroidApp)?'&amp;mobile=1':''?>"><?=ctw_label('Télécharger ma sauvegarde','Download my backup')?></a>
      <p><small><?=ctw_label('Cette autorisation expire après cinq minutes.','This authorization expires after five minutes.')?></small></p>
    <?php else:?>
      <p><?=ctw_label('Confirme ton mot de passe pour autoriser le téléchargement.','Confirm your password to authorize the download.')?></p>
      <?php ctw_form('backup_prepare','settings');ctw_input('password',ctw('Mot de passe','Password'),'','password',true,'autocomplete="current-password" maxlength="256"');ctw_end('Préparer ma sauvegarde','Prepare my backup');?>
    <?php endif;?>
    <h3><?=ctw_label('Où retrouver ma sauvegarde ?','Where do I find my backup?')?></h3>
    <p><?=ctw_label('Le fichier porte la date et l’heure de création et se termine par .sqlite. Retrouve-le dans le dossier Téléchargements ou à l’emplacement que tu as choisi. Sur Android, utilise le navigateur web si le fichier dépasse 16 Mo.','The filename contains the date and time and ends in .sqlite. Find it in Downloads or at the location you selected. On Android, use the web browser if the file exceeds 16 MB.')?></p>
    <h3><?=ctw_label('Que contient-elle ?','What does it include?')?></h3>
    <p><?=ctw_label('Les données enregistrées dans ton espace : comptes, droits, observations, documents, stocks, discussions, sondages et informations de la carte. Les brouillons non synchronisés, le fond de carte et la configuration de l’installation ne sont pas inclus.','Data saved in your workspace: accounts, permissions, observations, documents, stock, discussions, polls and map information. Unsynced drafts, base map and installation configuration are not included.')?></p>
    <div class="ct-backup-info"><strong><?=ctw_label('À garder en lieu sûr','Keep it safe')?></strong><p><?=ctw_label('La sauvegarde contient des informations privées et n’est pas chiffrée. Conserve-la sur un support protégé et ne la partage pas. Pense à en faire une régulièrement.','The backup contains private information and is not encrypted. Keep it on protected storage and do not share it. Make a new backup regularly.')?></p></div>
    <details><summary><?=ctw_label('Comment utiliser une sauvegarde ?','How do I use a backup?')?></summary>
      <p><?=ctw_label('Conserve le fichier tel quel. Si tu dois récupérer tes données, transmets-le de manière sécurisée à la personne qui gère ton installation. La restauration remplace les données actuelles et doit être effectuée en maintenance : elle n’est pas disponible depuis cette interface.','Keep the file unchanged. If you need to recover data, securely provide it to the person managing your installation. Restoration replaces current data and must be performed during maintenance; it is not available from this interface.')?></p>
      <p><?=ctw_label('Pour la personne chargée de l’installation : la procédure technique de restauration figure dans le README. Il faut également conserver séparément la configuration d’origine, notamment pour la double authentification.','For the installation manager: the technical restore procedure is in the README. Keep the original configuration separately, particularly for two-factor authentication.')?></p>
    </details>
  <?php endif;?>
  <?php if(ctw_allowed($db,$me,'offline')):?><p><a href="./?tools=1&amp;tab=offline"><?=ctw_label('Les brouillons hors connexion sont conservés séparément sur cet appareil.','Offline drafts are stored separately on this device.')?></a></p><?php endif;?>
</section>

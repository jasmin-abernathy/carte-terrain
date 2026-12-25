<?php
// Personal backups are available to every signed-in account.
if(!$me)return;
?>
<section class="ct-card ct-backup-guide" id="local-backups">
  <h2><?=ctw_label('Sauvegardes locales','Local backups')?></h2>
  <p><?=ctw_label('Enregistre une copie de tes données sur ton téléphone ou ton ordinateur.','Save a copy of your data on your phone or computer.')?></p>
  <?php if(ctb_authorized($me,$_SESSION,time(),'personal')):?>
    <a class="button ct-backup-download" href="./?backup_download=personal<?=!empty($isAndroidApp)?'&amp;mobile=1':''?>"><?=ctw_label('Télécharger ma sauvegarde','Download my backup')?></a>
    <p><small><?=ctw_label('Le téléchargement est autorisé pendant cinq minutes.','Downloads are authorized for five minutes.')?></small></p>
  <?php else:?>
    <p><?=ctw_label('Confirme ton mot de passe habituel pour télécharger ta sauvegarde.','Confirm your usual password to download your backup.')?></p>
    <?php ctw_form('backup_prepare','settings');ctw_input('password',ctw('Mot de passe','Password'),'','password',true,'autocomplete="current-password" maxlength="256"');ctw_end('Préparer ma sauvegarde','Prepare my backup');?>
  <?php endif;?>
  <h3><?=ctw_label('Que contient ma sauvegarde ?','What does my backup include?')?></h3>
  <p><?=ctw_label('Tes contributions personnelles dans les fonctions auxquelles tu as accès : observations, favoris, documents, stocks, messages envoyés, sondages et réponses, points et passages. Les données privées des autres comptes, les mots de passe et les brouillons non synchronisés ne sont pas inclus.','Your own contributions in features you have access to: notes, favorites, documents, stock, sent messages, polls and responses, points and visits. Other accounts’ private data, passwords and unsynced drafts are not included.')?></p>
  <h3><?=ctw_label('Où retrouver le fichier ?','Where do I find the file?')?></h3>
  <p><?=ctw_label('Dans le dossier Téléchargements ou à l’emplacement que tu as choisi. Le nom se termine par .sqlite et indique la date et l’heure. Sur Android, utilise le navigateur web si le fichier dépasse 16 Mo.','In Downloads or at the location you selected. The filename ends in .sqlite and includes the date and time. On Android, use the web browser if the file exceeds 16 MB.')?></p>
  <div class="ct-backup-info"><strong><?=ctw_label('À garder en lieu sûr','Keep it safe')?></strong><p><?=ctw_label('Le fichier contient des informations privées et n’est pas chiffré. Conserve-le dans un emplacement protégé.','The file contains private information and is not encrypted. Keep it in a protected location.')?></p></div>
  <details><summary><?=ctw_label('Comment utiliser ma sauvegarde ?','How do I use my backup?')?></summary><p><?=ctw_label('Tu peux consulter ce fichier avec un lecteur SQLite. Une sauvegarde personnelle n’est pas une copie complète de l’instance ; elle ne peut pas remplacer la base collective. La réimportation individuelle n’est pas encore proposée dans l’interface.','You can read this file with a SQLite viewer. A personal backup is not a full instance copy and cannot replace the shared database. Individual reimport is not yet available in the interface.')?></p></details>
  <?php if(ctb_owner($me)):?>
    <details><summary><?=ctw_label('Sauvegarde complète de l’instance','Full instance backup')?></summary>
      <p><?=ctw_label('Réservée au compte administrateur initial. Elle contient les données de tous les comptes : conserve-la séparément et en lieu sûr.','Reserved for the original administrator account. It contains all accounts’ data: keep it separately and securely.')?></p>
      <?php if(ctb_authorized($me,$_SESSION,time(),'full')):?><a class="button" href="./?backup_download=full<?=!empty($isAndroidApp)?'&amp;mobile=1':''?>"><?=ctw_label('Télécharger la sauvegarde complète','Download full backup')?></a><?php else:?><p><?=ctw_label('Confirme ton mot de passe ci-dessus pour activer le téléchargement.','Confirm your password above to enable the download.')?></p><?php endif;?>
      <p><?=ctw_label('La restauration complète est une opération de maintenance documentée dans le README. Conserve aussi la configuration d’origine séparément.','Full restoration is a maintenance operation documented in the README. Keep the original configuration separately too.')?></p>
    </details>
  <?php endif;?>
  <?php if(ctw_allowed($db,$me,'offline')):?><p><a href="./?tools=1&amp;tab=offline"><?=ctw_label('Voir les brouillons hors connexion','View offline drafts')?></a></p><?php endif;?>
</section>

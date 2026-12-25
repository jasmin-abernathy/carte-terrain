<?php
// This guide is shown only in the administrator's Settings tab.
if(empty($me['admin']))return;
?>
<section class="ct-card ct-backup-guide" id="local-backups">
  <h2><?=ctw_label('Sauvegardes locales','Local backups')?></h2>
  <p><?=ctw_label('Télécharge une copie de la base sur ton ordinateur pour pouvoir récupérer les données de l’instance en cas de panne ou de perte du serveur. La sauvegarde ne se fait pas automatiquement depuis cette page.','Download a copy of the database to your computer so you can recover your instance data if the server fails or is lost. This page does not create backups automatically.')?></p>
  <div class="ct-backup-info">
    <strong><?=ctw_label('Ce qui est sauvegardé','What is backed up')?></strong>
    <p><?=ctw_label('Les données déjà enregistrées sur le serveur : comptes, droits, carte, carnet, stocks, documents, discussions et sondages. Les brouillons non synchronisés sur un téléphone, le cache des cartes et les fichiers de configuration ne sont pas inclus.','Data already saved on the server: accounts, permissions, map, notebook, stock, documents, discussions and polls. Unsynced drafts on a phone, map caches and configuration files are not included.')?></p>
  </div>
  <h3><?=ctw_label('1. Créer une sauvegarde sur le serveur','1. Create a backup on the server')?></h3>
  <p><?=ctw_label('Dans le terminal de ton hébergement (SSH ou terminal du panneau d’administration), place-toi dans le dossier d’installation de l’outil, celui qui contient public/ et private/. Exécute les commandes suivantes :','In your hosting terminal (SSH or hosting control panel), go to the application installation folder, the one containing public/ and private/. Run the following commands:')?></p>
  <pre><code>umask 077
mkdir -p "$HOME/sauvegardes"
chmod 700 "$HOME/sauvegardes"
php private/backup.php backup "$HOME/sauvegardes/carte-terrain-$(date +%Y%m%d-%H%M%S).sqlite"</code></pre>
  <p><?=ctw_label('Le script crée un fichier SQLite horodaté dans le dossier sauvegardes de ton compte d’hébergement et vérifie son intégrité. Attends le message de confirmation avant de continuer.','The script creates a timestamped SQLite file in the sauvegardes folder of your hosting account and checks its integrity. Wait for the confirmation message before continuing.')?></p>
  <h3><?=ctw_label('2. Conserver une copie sur ton ordinateur','2. Keep a copy on your computer')?></h3>
  <p><?=ctw_label('Avec le gestionnaire de fichiers de l’hébergeur ou une connexion SFTP, ouvre le dossier sauvegardes (dans ton espace personnel, pas dans public/). Télécharge le fichier .sqlite créé à l’étape précédente. Conserve aussi, séparément et de manière sécurisée, une copie de private/config.php : elle contient le secret nécessaire notamment à la double authentification.','Using your hosting file manager or an SFTP connection, open the sauvegardes folder (in your home directory, not in public/). Download the .sqlite file created in the previous step. Also keep a separate, secure copy of private/config.php: it contains the secret required for features such as two-factor authentication.')?></p>
  <p class="ct-backup-info"><?=ctw_label('Ces fichiers contiennent des données privées. Conserve-les sur un support chiffré, ne les publie pas sur GitHub et ne les place jamais dans un dossier accessible depuis le Web. Fais une sauvegarde avant chaque mise à jour et régulièrement.','These files contain private data. Keep them on encrypted storage, never publish them on GitHub, and never place them in a web-accessible folder. Back up regularly and before each update.')?></p>
  <details>
    <summary><?=ctw_label('3. Restaurer une sauvegarde','3. Restore a backup')?></summary>
    <ol class="ct-backup-steps">
      <li><?=ctw_label('Remets le fichier .sqlite choisi dans le dossier privé sauvegardes de ton hébergement. Si tu changes de serveur, récupère aussi la configuration d’origine et installe une version compatible de l’outil.','Upload the chosen .sqlite file back to your private sauvegardes folder. If moving to a new server, also recover the original configuration and install a compatible version of the tool.')?></li>
      <li><?=ctw_label('Mets le site en maintenance, arrête les connexions PHP et sauvegarde la base actuelle. La restauration remplace les données par celles de la date de la sauvegarde.','Put the site into maintenance mode, stop PHP connections and back up the current database. Restoring replaces the current data with data from the backup date.')?></li>
      <li><?=ctw_label('Depuis le dossier d’installation, exécute la commande ci-dessous en remplaçant NOM_DU_FICHIER.sqlite par le nom exact du fichier à restaurer. Le paramètre --maintenance ne met pas le site en maintenance à lui seul.','From the installation folder, run the command below, replacing NOM_DU_FICHIER.sqlite with the exact backup filename. The --maintenance flag does not put the site into maintenance mode by itself.')?>
        <pre><code>php private/backup.php restore "$HOME/sauvegardes/NOM_DU_FICHIER.sqlite" --maintenance</code></pre>
      </li>
      <li><?=ctw_label('Le script conserve l’ancienne base. Pendant que le site est encore arrêté, révoque les sessions actives (vide le dossier private/sessions si celui-ci est utilisé). Remets ensuite le site en ligne et vérifie les données et la connexion.','The script preserves the previous database. While the site is still offline, revoke active sessions (clear private/sessions if that folder is used). Then bring the site back online and verify the data and sign-in.')?></li>
    </ol>
  </details>
  <p><?=ctw_label('Le stockage hors connexion de l’application est différent : il conserve temporairement des brouillons sur l’appareil, pas une sauvegarde complète.','The app’s offline storage is different: it temporarily keeps drafts on the device, not a complete backup.')?></p>
  <?php if(ctw_allowed($db,$me,'offline')):?><a class="button" href="./?tools=1&amp;tab=offline"><?=ctw_label('Voir les brouillons hors connexion','View offline drafts')?></a><?php endif;?>
</section>

<?php
declare(strict_types=1);
// Only the instance owner can export the complete private database.
function ctb_owner(?array $me): bool {
    return $me !== null && !empty($me['admin']) && ($me['login'] ?? '') === 'admin';
}
function ctb_authorized(?array $me, array $session, int $now): bool {
    return ctb_owner($me) && (int)($session['backup_until'] ?? 0) > $now;
}
// VACUUM INTO creates a consistent SQLite snapshot, including committed WAL data.
// The temporary file is private, not in the web document root.
function ctb_snapshot(PDO $db): string {
    $file = tempnam(sys_get_temp_dir(), 'ct-backup-');
    if ($file === false) throw new RuntimeException('Backup temporary file unavailable');
    try {
        if (!chmod($file, 0600)) throw new RuntimeException('Backup file permissions failed');
        $db->exec('VACUUM INTO ' . $db->quote($file));
        $check = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        if ($check->query('PRAGMA quick_check')->fetchColumn() !== 'ok') throw new RuntimeException('Backup integrity check failed');
        $check = null;
        return $file;
    } catch (Throwable $e) {
        @unlink($file);
        throw $e;
    }
}
function ctb_download(PDO $db, ?array $me, bool $android): never {
    if (!ctb_authorized($me, $_SESSION, time())) { http_response_code(403); exit(ctw('Confirme d’abord ton mot de passe dans Réglages.','Confirm your password in Settings first.')); }
    session_write_close();
    try {
        $file = ctb_snapshot($db);
        register_shutdown_function(static function() use ($file) { @unlink($file); });
        $bytes = filesize($file);
        if ($bytes === false || $bytes <= 0) throw new RuntimeException('Backup size unavailable');
        // Existing Android clients use a 16 MiB download limit; offer browser fallback.
        if ($android && $bytes > 16 * 1024 * 1024) {
            http_response_code(413);
            header('Content-Type: text/plain; charset=utf-8');
            exit(ctw('Cette sauvegarde est trop volumineuse pour l’application Android. Connecte-toi au site dans ton navigateur pour la télécharger.','This backup is too large for the Android app. Sign in to the website in your browser to download it.'));
        }
        header('Cache-Control: no-store, private, max-age=0');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="carte-terrain-' . gmdate('Y-m-d_H-i-s') . '.sqlite"');
        header('Content-Length: ' . $bytes);
        readfile($file);
    } catch (Throwable $e) {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo ctw('Impossible de créer la sauvegarde. Réessaie plus tard.','Unable to create the backup. Try again later.');
        }
    }
    exit;
}

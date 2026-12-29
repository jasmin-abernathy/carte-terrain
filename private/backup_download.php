<?php
declare(strict_types=1);
// Only the instance owner can export the complete private database.
function ctb_owner(?array $me): bool {
    return $me !== null && !empty($me['admin']) && ($me['login'] ?? '') === 'admin';
}
function ctb_authorized(?array $me, array $session, int $now, string $scope='personal'): bool {
    return $me !== null && in_array($scope,['personal','full'],true) && ($scope!=='full'||ctb_owner($me)) && ($session['backup_login']??null)===$me['login'] && (int)($session['backup_until']??0)>$now;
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

// Build a new database from explicit, account-filtered queries, never a copy
// of the full instance with rows subsequently deleted.
function ctb_personal_snapshot(PDO $db, array $me): string {
    $file = tempnam(sys_get_temp_dir(), 'ct-personal-');
    if ($file === false) throw new RuntimeException('Backup temporary file unavailable');
    $attached=false;
    try {
        if (!chmod($file,0600)) throw new RuntimeException('Backup permissions failed');
        $db->exec('ATTACH DATABASE '.$db->quote($file).' AS ct_personal_export');
        $attached=true;
        $db->beginTransaction();
        $q=$db->prepare('CREATE TABLE ct_personal_export.backup_info AS SELECT :login AS login, :label AS label, :created AS created_utc, 1 AS format_version, \'personal\' AS backup_type');
        $q->execute(['login'=>$me['login'],'label'=>$me['label'],'created'=>gmdate('c')]);
        // Only authored records, with the minimal context needed to read them.
        // No users table, password hashes, recovery codes, tokens or access lists.
        $queries=[];
        if(!empty($me['map'])){
            $queries['panels']='SELECT id,name,address,import_description,lat,lng,municipal_id,created FROM main.panels WHERE created_by=:login';
            $queries['panel_postings']='SELECT x.id,x.panel_id,p.name,p.address,p.import_description,p.lat,p.lng,p.municipal_id,x.posted_on,x.note,x.created FROM main.panel_postings x LEFT JOIN main.panels p ON p.id=x.panel_id WHERE x.user_login=:login';
            $queries['street_runs']='SELECT id,street,commune,lat,lng,run_on,note,created FROM main.street_runs WHERE user_login=:login';
            $queries['street_misses']='SELECT m.id,m.run_id,m.address FROM main.street_misses m JOIN main.street_runs r ON r.id=m.run_id WHERE r.user_login=:login';
        }
        if(ctw_allowed($db,$me,'field')){
            $queries['notes']='SELECT n.id,n.kind,n.ref,n.title,n.lat,n.lng,n.status,t.name AS tag,n.note,n.created,n.photo,n.photo_type FROM main.ct_notes n LEFT JOIN main.ct_tags t ON t.id=n.tag WHERE n.author=:login';
            $queries['favorites']='SELECT id,title,lat,lng FROM main.ct_favorites WHERE login=:login';
        }
        if(ctw_allowed($db,$me,'stock')){
            $queries['stock_counts']='SELECT c.item_id,s.name,c.quantity,c.location,c.updated FROM main.ct_stock_counts c JOIN main.ct_stock s ON s.id=c.item_id WHERE c.login=:login';
            $queries['stock_moves']='SELECT m.id,m.item_id,s.name,m.amount,m.reason,m.created FROM main.ct_stock_moves m JOIN main.ct_stock s ON s.id=m.item_id WHERE m.author=:login';
            $queries['stock_states']='SELECT a.item_id,s.name,a.state,a.note,a.updated FROM main.ct_stock_state a JOIN main.ct_stock s ON s.id=a.item_id WHERE a.author=:login';
        }
        if(ctw_allowed($db,$me,'docs')){
            $queries['documents']='SELECT id,title,filename,mime,size,content,created FROM main.ct_documents WHERE author=:login';
        }
        if(!empty($me['chat'])){
            $queries['messages']='SELECT id,body,created FROM main.messages WHERE author=:login';
        }
        if(ctw_allowed($db,$me,'chat')){
            $queries['thread_messages']="SELECT m.id,m.thread_id,t.name AS thread_name,t.kind,m.body,m.document_id,m.point_lat,m.point_lng,m.created FROM main.ct_thread_messages m JOIN main.ct_threads t ON t.id=m.thread_id WHERE m.author=:login AND (t.kind='room' OR t.first_login=:login OR t.second_login=:login)";
        }
        if(ctw_allowed($db,$me,'polls')){
            $queries['polls']='SELECT id,title,kind,description,timezone,duration,created,closed,chosen_slot FROM main.ct_polls WHERE author=:login';
            $queries['poll_slots']='SELECT s.id,s.poll_id,s.start_at FROM main.ct_poll_slots s JOIN main.ct_polls p ON p.id=s.poll_id WHERE p.author=:login';
            $queries['poll_votes']='SELECT v.poll_id,p.title,p.timezone,v.slot_id,s.start_at,v.choice FROM main.ct_poll_votes v JOIN main.ct_polls p ON p.id=v.poll_id JOIN main.ct_poll_slots s ON s.id=v.slot_id AND s.poll_id=v.poll_id WHERE v.login=:login';
        }
        foreach($queries as $table=>$sql){
            $q=$db->prepare('CREATE TABLE ct_personal_export.'.$table.' AS '.$sql);
            $q->execute(['login'=>$me['login']]);$q=null;
        }
        $db->commit();
        $db->exec('DETACH DATABASE ct_personal_export');$attached=false;
        $check=new PDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        if($check->query('PRAGMA quick_check')->fetchColumn()!=='ok')throw new RuntimeException('Backup integrity check failed');
        $check=null;return $file;
    } catch(Throwable $e){
        if($db->inTransaction())$db->rollBack();
        if($attached){try{$db->exec('DETACH DATABASE ct_personal_export');}catch(Throwable $ignored){}}
        @unlink($file);throw $e;
    }
}

function ctb_download(PDO $db, ?array $me, bool $android, string $scope): never {
    if (!ctb_authorized($me, $_SESSION, time(), $scope)) { http_response_code(403); exit(ctw('Confirme d’abord ton mot de passe dans Réglages.','Confirm your password in Settings first.')); }
    session_write_close();
    try {
        $file = $scope==='full'?ctb_snapshot($db):ctb_personal_snapshot($db,$me);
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
        header('Content-Disposition: attachment; filename="carte-terrain-' . $scope . '-' . gmdate('Y-m-d_H-i-s') . '.sqlite"');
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

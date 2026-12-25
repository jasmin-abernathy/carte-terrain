<?php
declare(strict_types=1);
require __DIR__.'/../private/backup_download.php';
function ensureBackup(bool $ok): void {if(!$ok)throw new RuntimeException('Backup test failed');}
$owner=['login'=>'admin','admin'=>1];$delegate=['login'=>'delegate','admin'=>1];
ensureBackup(ctb_owner($owner));ensureBackup(!ctb_owner($delegate));ensureBackup(!ctb_owner(null));
$delegateSession=['backup_login'=>'delegate','backup_until'=>101];
$ownerSession=['backup_login'=>'admin','backup_until'=>101];
ensureBackup(!ctb_authorized($owner,[],100));
ensureBackup(ctb_authorized($delegate,$delegateSession,100));
ensureBackup(!ctb_authorized($delegate,$delegateSession,100,'full'));
ensureBackup(!ctb_authorized($owner,$delegateSession,100));
ensureBackup(ctb_authorized($owner,$ownerSession,100,'full'));
ensureBackup(!ctb_authorized($owner,$ownerSession,101));
ensureBackup(!ctb_authorized(null,$ownerSession,100));
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE example (value TEXT NOT NULL); INSERT INTO example VALUES ('synthetic-test-data')");
$file=ctb_snapshot($db);
try {
  ensureBackup(is_file($file));ensureBackup((fileperms($file)&0777)===0600);
  $snapshot=new PDO('sqlite:'.$file);
  ensureBackup($snapshot->query('SELECT value FROM example')->fetchColumn()==='synthetic-test-data');
  $snapshot=null;
} finally {unlink($file);}
echo "Backup snapshot, permissions and authorization: OK\n";

require_once __DIR__.'/../private/features.php';
require_once __DIR__.'/../private/workspace.php';
require_once __DIR__.'/../private/polls.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec("CREATE TABLE users(login TEXT PRIMARY KEY,label TEXT NOT NULL,password TEXT NOT NULL,map INTEGER NOT NULL DEFAULT 1,admin INTEGER NOT NULL DEFAULT 0,enabled INTEGER NOT NULL DEFAULT 1); INSERT INTO users(login,label,password) VALUES ('alice','Alice','secret-hash'),('bob','Bob','other-hash')");
migrate_features($db);ctw_migrate($db);ctp_migrate($db);
$db->exec("INSERT INTO ct_favorites(login,title,lat,lng) VALUES ('alice','mine',49,6),('bob','other-private',49,6)");
$db->exec("INSERT INTO messages(author,label,body,created) VALUES ('alice','Alice','own message',1),('bob','Bob','other message',1)");
$db->exec("INSERT INTO street_runs(id,street,commune,lat,lng,user_login,run_on,note,created) VALUES(1,'own street','Town',49,6,'alice','2026-01-01','',1),(2,'other street','Town',49,6,'bob','2026-01-01','',1)");
$db->exec("INSERT INTO street_misses(run_id,address) VALUES(1,'own address'),(2,'other address')");
$alice=['login'=>'alice','label'=>'Alice','admin'=>0,'map'=>1,'chat'=>1,'record'=>1];
$file=ctb_personal_snapshot($db,$alice);
try {
  $snapshot=new PDO('sqlite:'.$file);
  ensureBackup($snapshot->query('SELECT login FROM backup_info')->fetchColumn()==='alice');
  ensureBackup($snapshot->query('SELECT title FROM favorites')->fetchAll(PDO::FETCH_COLUMN)===['mine']);
  ensureBackup($snapshot->query('SELECT body FROM messages')->fetchAll(PDO::FETCH_COLUMN)===['own message']);
  ensureBackup($snapshot->query('SELECT address FROM street_misses')->fetchAll(PDO::FETCH_COLUMN)===['own address']);
  ensureBackup($snapshot->query("SELECT count(*) FROM sqlite_master WHERE name IN ('users','ct_mfa','invitations','ct_notify_tokens')")->fetchColumn()==0);
  $snapshot=null;
}finally{unlink($file);}
$alice['map']=0;$alice['chat']=0;
$file=ctb_personal_snapshot($db,$alice);
try{$snapshot=new PDO('sqlite:'.$file);ensureBackup((int)$snapshot->query("SELECT count(*) FROM sqlite_master WHERE name IN ('favorites','messages','street_runs')")->fetchColumn()===0);$snapshot=null;}finally{unlink($file);}
echo "Personal export isolation and permissions: OK\n";

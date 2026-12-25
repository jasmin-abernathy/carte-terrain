<?php
declare(strict_types=1);
require __DIR__.'/../private/backup_download.php';
function ensureBackup(bool $ok): void {if(!$ok)throw new RuntimeException('Backup test failed');}
$owner=['login'=>'admin','admin'=>1];$delegate=['login'=>'delegate','admin'=>1];
ensureBackup(ctb_owner($owner));ensureBackup(!ctb_owner($delegate));ensureBackup(!ctb_owner(null));
ensureBackup(!ctb_authorized($owner,[],100));
ensureBackup(!ctb_authorized($delegate,['backup_until'=>101],100));
ensureBackup(ctb_authorized($owner,['backup_until'=>101],100));
ensureBackup(!ctb_authorized($owner,['backup_until'=>100],100));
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

<?php
declare(strict_types=1);
// CLI only. Keep backups outside the document root; never publish them.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$mode=$argv[1]??'';$path=$argv[2]??'';$dbFile=__DIR__.'/auth.sqlite';
if(!in_array($mode,['backup','restore'],true)||$path===''||$path[0]!=='/'||str_contains($path,"\0")){fwrite(STDERR,"Usage: php private/backup.php backup|restore /chemin/prive/sauvegarde.sqlite\n");exit(2);}
if(!is_file($dbFile)){fwrite(STDERR,"Base absente. Initialise l’application.\n");exit(2);}
function verify(string $path): void {$db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);if($db->query('PRAGMA quick_check')->fetchColumn()!=='ok')throw new RuntimeException('Intégrité SQLite invalide.');$q=$db->query("SELECT count(*) FROM sqlite_master WHERE type='table' AND name IN ('users','attempts')");if((int)$q->fetchColumn()!==2)throw new RuntimeException('Schéma incompatible.');}
umask(0077);
try{
 if($mode==='backup'){
  if(str_starts_with((string)realpath(dirname($path)),(string)realpath(__DIR__.'/../public'))||file_exists($path)||!is_dir(dirname($path)))throw new RuntimeException('Chemin existant ou répertoire absent.');
  $db=new PDO('sqlite:'.$dbFile,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$db->exec('PRAGMA busy_timeout=10000');$db->exec('VACUUM INTO '.$db->quote($path));chmod($path,0600);verify($path);echo "Sauvegarde créée et contrôlée.\n";
 }else{
  if(($argv[3]??'')!=='--maintenance')throw new RuntimeException('Arrête d’abord le site et relance avec --maintenance.');
  if(!is_file($path)||realpath($path)===realpath($dbFile))throw new RuntimeException('Fichier de sauvegarde invalide.');verify($path);
  if(file_exists($dbFile.'-wal')||file_exists($dbFile.'-journal'))throw new RuntimeException('Journal SQLite présent : arrêter PHP et fermer les connexions.');
  $temporary=$dbFile.'.restore-'.bin2hex(random_bytes(6));if(!copy($path,$temporary))throw new RuntimeException('Copie impossible.');chmod($temporary,0600);verify($temporary);
  $old=$dbFile.'.before-restore-'.time();if(!copy($dbFile,$old)){unlink($temporary);throw new RuntimeException('Impossible de conserver la base précédente.');}chmod($old,0600);
  if(!rename($temporary,$dbFile))throw new RuntimeException('Restauration impossible ; la base précédente a été conservée.');echo "Base restaurée. Ancienne base : $old\n";
 }
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}

<?php
declare(strict_types=1);
require __DIR__.'/../private/features.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('CREATE TABLE users(login TEXT PRIMARY KEY,label TEXT NOT NULL,password TEXT NOT NULL,map INTEGER NOT NULL,admin INTEGER NOT NULL,enabled INTEGER NOT NULL)');
$db->exec("INSERT INTO users VALUES ('participant','Test','hash',1,0,1)");
migrate_features($db);migrate_features($db);
if((int)$db->query('SELECT chat FROM users')->fetchColumn()!==1)throw new RuntimeException('Migration perdue');
audit($db,'admin','Compte créé','participant');
if((int)$db->query('SELECT count(*) FROM audit')->fetchColumn()!==1)throw new RuntimeException('Journal absent');
$db->exec("INSERT INTO messages(author,label,body,created) VALUES('participant','Test','<b>texte</b>',123)");
$m=messages($db,['login'=>'participant']);if(count($m)!==1||!$m[0]['mine']||$m[0]['body']!=='<b>texte</b>')throw new RuntimeException('Message invalide');
echo "SQLite et messagerie : OK\n";

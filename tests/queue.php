<?php
declare(strict_types=1);
require __DIR__.'/../private/features.php';
require __DIR__.'/../private/workspace.php';
require __DIR__.'/../private/sync.php';
require __DIR__.'/../private/extra_sync.php';
require __DIR__.'/../private/native_notify.php';
function post(string $k): string{return is_string($_POST[$k]??null)?trim($_POST[$k]):'';}
function verify(bool $b):void {if(!$b)throw new RuntimeException('Offline / notifications test failed');}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('CREATE TABLE users(login TEXT PRIMARY KEY,label TEXT NOT NULL,password TEXT NOT NULL,map INTEGER NOT NULL,admin INTEGER NOT NULL,enabled INTEGER NOT NULL)');
migrate_features($db);ctw_migrate($db);cts_migrate($db);ctn_migrate($db);ctn_migrate($db);
$me=['login'=>'admin','map'=>1,'chat'=>1,'admin'=>1,'record'=>1];
$_POST=['request_id'=>str_repeat('a',32),'account'=>'admin'];
cts_field_begin($db,$me);
verify((int)$db->query('SELECT count(*) FROM ct_sync_receipts')->fetchColumn()===1);
$db->exec('ROLLBACK');
verify((int)$db->query('SELECT count(*) FROM ct_sync_receipts')->fetchColumn()===0);
cts_field_begin($db,$me);$db->exec('COMMIT');
verify((int)$db->query('SELECT count(*) FROM ct_sync_receipts')->fetchColumn()===1);
$db->exec("INSERT INTO ct_threads(name,kind,created) VALUES('open','room',1); INSERT INTO ct_threads(name,kind,first_login,second_login,created) VALUES('','dm','other','another',1)");
$db->exec("INSERT INTO ct_thread_messages(thread_id,author,label,body,created) VALUES(1,'other','Other','public',1),(2,'other','Other','private',1)");
verify(ctn_unread($db,$me)===['unread'=>1,'latest'=>1]);
echo "Atomic receipts and private unread counts: OK\n";

<?php
declare(strict_types=1);
require __DIR__.'/../private/features.php';
require __DIR__.'/../private/workspace.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('CREATE TABLE users(login TEXT PRIMARY KEY,label TEXT NOT NULL,password TEXT NOT NULL,map INTEGER NOT NULL,admin INTEGER NOT NULL,enabled INTEGER NOT NULL)');
migrate_features($db);ctw_migrate($db);ctw_migrate($db);
$admin=['admin'=>1,'map'=>1,'chat'=>1,'login'=>'admin'];
$user=['admin'=>0,'map'=>1,'chat'=>0,'login'=>'participant','record'=>0];
function verify(bool $ok): void {if(!$ok)throw new RuntimeException('Workspace permission / migration test failed');}
verify(ctw_allowed($db,$admin,'reports'));
verify(!ctw_allowed($db,$user,'reports'));
verify(!ctw_allowed($db,$user,'chat'));
$db->prepare("INSERT INTO ct_access VALUES(?,?,?)")->execute(['participant','reports',1]);
verify(ctw_allowed($db,$user,'reports'));
ctw_set($db,'module_reports','0');verify(!ctw_allowed($db,$admin,'reports'));
ctw_set($db,'module_reports','1');
$db->exec("INSERT INTO ct_favorites(login,title,lat,lng) VALUES('participant','Mine',49,6),('other','Private',49,6)");
verify(count(ctw_map_data($db,$user)['favorites'])===1);
$db->exec("INSERT INTO ct_threads(name,kind,first_login,second_login,created) VALUES('','dm','admin','other',1)");
verify(ctw_thread($db,$user,1)===null);
verify(ctw_thread($db,$admin,1)!==null);
verify(ctw_report($db,'2026-01-01','2026-12-31')===['points'=>[],'runs'=>[],'communes'=>[]]);
$db->exec("DELETE FROM ct_settings WHERE key='stock_counts_v1';INSERT INTO ct_stock(name,unit,location) VALUES('Example','100','');");
ctw_migrate($db);ctw_migrate($db);
$row=$db->query("SELECT * FROM ct_stock WHERE name='Example'")->fetch();
$id=(int)$row['id'];verify((float)$row['quantity']===100.0&&$row['unit']==='');verify(ctw_stock_number(0)==='0'&&ctw_stock_number(100)==='100');
ctw_stock_set_count($db,$id,'admin',60);verify(count(ctw_stock_counts($db,$id))===1);
try{ctw_stock_set_state($db,$id,'admin','low','');throw new LogicException('State without two contributors');}catch(RuntimeException $e){}
ctw_stock_set_count($db,$id,'participant',40);ctw_stock_set_state($db,$id,'admin','low','Check');
ctw_stock_set_count($db,$id,'admin',50);$counts=ctw_stock_counts($db,$id);verify(count($counts)===2&&(float)array_sum(array_column($counts,'quantity'))===90.0);
verify($db->query("SELECT state FROM ct_stock_state WHERE item_id=".$id)->fetchColumn()==='low');
verify((float)$db->query("SELECT quantity FROM ct_stock WHERE id=".$id)->fetchColumn()===100.0);
echo "Workspace migration, access, stock declarations and isolation: OK\n";

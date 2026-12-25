<?php
declare(strict_types=1);
require __DIR__.'/../private/workspace.php';
require __DIR__.'/../private/polls.php';
function check($ok){if(!$ok)throw new RuntimeException('Poll assertion failed');}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
ctw_migrate($db);ctp_migrate($db);ctp_migrate($db);
check(ctp_slots(['2027-01-02T10:00','2027-01-01T10:00','2027-01-02T10:00'],'Europe/Paris')===['2027-01-01T10:00','2027-01-02T10:00']);
try{ctp_slots(['2027-02-30T10:00','2027-01-01T10:00'],'Europe/Paris');throw new LogicException('Invalid date accepted');}catch(RuntimeException $e){}
$db->exec("INSERT INTO ct_polls(id,title,kind,description,timezone,author,created) VALUES(1,'Test','other','','UTC','alice',0);INSERT INTO ct_poll_slots(id,poll_id,start_at) VALUES(1,1,'2027-01-01T10:00'),(2,1,'2027-01-02T10:00');INSERT INTO ct_poll_votes VALUES(1,1,'alice','yes'),(1,1,'bob','maybe')");
$rows=ctp_counts($db,1,'alice');check(count($rows)===2&&(int)$rows[0]['yes_count']===1&&(int)$rows[0]['maybe_count']===1&&$rows[0]['own']==='yes'&&(int)$rows[1]['yes_count']===0);
$me=['login'=>'alice','map'=>1,'admin'=>0];check(ctp_allowed($db,$me)&&ctp_manage($me,ctp_get($db,1)));ctw_set($db,'module_polls','0');check(!ctp_allowed($db,$me));
echo "Poll checks passed\n";

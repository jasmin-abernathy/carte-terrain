<?php
declare(strict_types=1);
require __DIR__.'/../private/mfa.php';
require __DIR__.'/../private/sync.php';
function ensure(bool $v): void {if(!$v)throw new RuntimeException('Security test failed');}
$secret=ctm_b32('12345678901234567890');
ensure(ctm_decode($secret)==='12345678901234567890');
ensure(ctm_code($secret,1)==='287082');
ensure(ctm_step($secret,'287082',59)===1);
$key=str_repeat('a',64);
ensure(ctm_decrypt(ctm_encrypt($secret,$key,'admin'),$key,'admin')===$secret);
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
ctm_migrate($db);ctm_migrate($db);cts_migrate($db);cts_migrate($db);
ensure(ctm_offer($db,'admin'));ensure(ctm_verify($db,'admin','',$key));
$recovery='AABB-CCDD-EEFF-0011';
$db->prepare('INSERT INTO ct_mfa VALUES(?,?,?,?,?)')->execute(['admin',ctm_encrypt($secret,$key,'admin'),-1,json_encode([ctm_recovery_hash($recovery,$key,'admin')]),'epoch']);
ensure(!ctm_offer($db,'admin'));ensure(!ctm_verify($db,'admin','invalid',$key));ensure(ctm_verify($db,'admin',$recovery,$key));ensure(!ctm_verify($db,'admin',$recovery,$key));
$code=ctm_code($secret,intdiv(time(),30));ensure(ctm_verify($db,'admin',$code,$key));ensure(!ctm_verify($db,'admin',$code,$key));
echo "TOTP, encryption, recovery, anti-replay, migration: OK\n";

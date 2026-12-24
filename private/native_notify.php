<?php
declare(strict_types=1);
// Only an opaque, expiring read-only token; no message content or password.
function ctn_migrate(PDO $db): void {
 $db->exec('CREATE TABLE IF NOT EXISTS ct_notify_tokens (token_hash TEXT PRIMARY KEY,login TEXT NOT NULL,credential TEXT NOT NULL,expires INTEGER NOT NULL); CREATE INDEX IF NOT EXISTS ct_notify_login ON ct_notify_tokens(login)');
}
function ctn_create(PDO $db,array $me,array $config): never {
 if(!ctw_allowed($db,$me,'chat'))cts_json(['error'=>'Forbidden'],403);
 $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$expiry=time()+2592000;
 $db->prepare('DELETE FROM ct_notify_tokens WHERE expires<?')->execute([time()]);
 $db->prepare('INSERT INTO ct_notify_tokens VALUES(?,?,?,?)')->execute([$hash,$me['login'],hash_hmac('sha256',$me['password'],$config['secret']),$expiry]);
 cts_json(['token'=>$token,'expires'=>$expiry]);
}
function ctn_revoke(PDO $db,array $me): never {
 $token=post('token');if(preg_match('/^[a-f0-9]{64}$/D',$token))$db->prepare('DELETE FROM ct_notify_tokens WHERE login=? AND token_hash=?')->execute([$me['login'],hash('sha256',$token)]);
 cts_json(['ok'=>true]);
}
function ctn_unread(PDO $db,array $me): array {
 $q=$db->prepare("SELECT count(*) AS unread,COALESCE(max(m.id),0) AS latest FROM ct_thread_messages m JOIN ct_threads t ON t.id=m.thread_id WHERE (t.kind='room' OR t.first_login=? OR t.second_login=?) AND m.author<>? AND m.id>COALESCE((SELECT last_id FROM ct_thread_reads r WHERE r.thread_id=t.id AND r.login=?),0)");
 $q->execute(array_fill(0,4,$me['login']));$row=$q->fetch();return ['unread'=>(int)$row['unread'],'latest'=>(int)$row['latest']];
}
function ctn_poll(PDO $db,array $config): never {
 $auth=$_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'';
 if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$auth,$m))cts_json(['error'=>'Unauthorized'],401);
 $q=$db->prepare('SELECT * FROM ct_notify_tokens WHERE token_hash=? AND expires>?');$q->execute([hash('sha256',$m[1]),time()]);$r=$q->fetch();if(!$r)cts_json(['error'=>'Unauthorized'],401);
 if($r['login']==='admin')$me=['login'=>'admin','admin'=>1,'map'=>1,'chat'=>1,'password'=>$config['password_hash']];
 else{$q=$db->prepare('SELECT login,admin,map,chat,password FROM users WHERE login=? AND enabled=1');$q->execute([$r['login']]);$me=$q->fetch();}
 if(!$me||!hash_equals($r['credential'],hash_hmac('sha256',$me['password'],$config['secret']))||!ctw_allowed($db,$me,'chat'))cts_json(['error'=>'Forbidden'],403);
 cts_json(ctn_unread($db,$me));
}

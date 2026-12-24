<?php
declare(strict_types=1);
// Optional TOTP; no third-party service or external QR generator.
function ctm_migrate(PDO $db): void {
 $db->exec('CREATE TABLE IF NOT EXISTS ct_mfa (login TEXT PRIMARY KEY, encrypted TEXT NOT NULL, last_step INTEGER NOT NULL, recovery TEXT NOT NULL, epoch TEXT NOT NULL); CREATE TABLE IF NOT EXISTS ct_mfa_offer (login TEXT PRIMARY KEY)');
}
function ctm_row(PDO $db,string $login): ?array {$q=$db->prepare('SELECT * FROM ct_mfa WHERE login=?');$q->execute([$login]);return $q->fetch()?:null;}
function ctm_b32(string $bytes): string {
 $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits=0;$value=0;$out='';
 foreach(str_split($bytes) as $ch){$value=($value<<8)|ord($ch);$bits+=8;while($bits>=5){$bits-=5;$out.=$alphabet[($value>>$bits)&31];}$value&=(1<<$bits)-1;}
 if($bits)$out.=$alphabet[($value<<(5-$bits))&31];return $out;
}
function ctm_decode(string $s): string {
 $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits=0;$value=0;$out='';
 foreach(str_split($s) as $ch){$n=strpos($alphabet,$ch);if($n===false)throw new RuntimeException('Invalid secret');$value=($value<<5)|$n;$bits+=5;if($bits>=8){$bits-=8;$out.=chr(($value>>$bits)&255);$value&=(1<<$bits)-1;}}return $out;
}
function ctm_code(string $secret,int $step): string {
 $hash=hash_hmac('sha1',pack('N2',intdiv($step,4294967296),$step%4294967296),ctm_decode($secret),true);$o=ord($hash[19])&15;
 return str_pad((string)((unpack('N',substr($hash,$o,4))[1]&0x7fffffff)%1000000),6,'0',STR_PAD_LEFT);
}
function ctm_step(string $secret,string $code,int $now): ?int {
 if(!preg_match('/^[0-9]{6}$/D',$code))return null;$step=intdiv($now,30);
 foreach([$step,$step-1,$step+1] as $n)if(hash_equals(ctm_code($secret,$n),$code))return $n;return null;
}
function ctm_encrypt(string $secret,string $key,string $login): string {
 $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($secret,'aes-256-gcm',hash('sha256','ct-mfa/'.$key,true),OPENSSL_RAW_DATA,$iv,$tag,$login);
 if($cipher===false)throw new RuntimeException('Encryption failed');return base64_encode($iv.$tag.$cipher);
}
function ctm_decrypt(string $blob,string $key,string $login): string {
 $raw=base64_decode($blob,true);if($raw===false||strlen($raw)<29)throw new RuntimeException('Invalid ciphertext');
 $secret=openssl_decrypt(substr($raw,28),'aes-256-gcm',hash('sha256','ct-mfa/'.$key,true),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),$login);
 if($secret===false)throw new RuntimeException('Decryption failed');return $secret;
}
function ctm_recovery_hash(string $value,string $key,string $login): string {return hash_hmac('sha256',strtoupper(str_replace(['-',' '],'',$value)),$key.'|'.$login);}
function ctm_verify(PDO $db,string $login,string $code,string $key): bool {
 $db->exec('BEGIN IMMEDIATE');
 try{
  $r=ctm_row($db,$login);if(!$r){$db->exec('COMMIT');return true;}
  $step=ctm_step(ctm_decrypt($r['encrypted'],$key,$login),trim($code),time());$ok=false;
  if($step!==null&&$step>(int)$r['last_step']){$db->prepare('UPDATE ct_mfa SET last_step=? WHERE login=?')->execute([$step,$login]);$ok=true;}
  elseif(preg_match('/^[A-Fa-f0-9 -]{16,24}$/D',$code)){$hash=ctm_recovery_hash($code,$key,$login);$list=json_decode($r['recovery'],true)?:[];foreach($list as $i=>$h)if(hash_equals($h,$hash)){unset($list[$i]);$db->prepare('UPDATE ct_mfa SET recovery=? WHERE login=?')->execute([json_encode(array_values($list)),$login]);$ok=true;break;}}
  $db->exec('COMMIT');return $ok;
 }catch(Throwable $e){$db->exec('ROLLBACK');error_log('Carte Terrain MFA verification failed');return false;}
}
function ctm_action(PDO $db,array $me,array $config,string $action): never {
 $login=$me['login'];$key=$config['secret'];
 try{
  if($action==='mfa_later'){$db->prepare('INSERT OR IGNORE INTO ct_mfa_offer VALUES(?)')->execute([$login]);unset($_SESSION['ctm_pending']);redirect();}
  if(!password_verify(post('password'),$me['password']))throw new RuntimeException(ctw('Mot de passe incorrect.','Incorrect password.'));
  if($action==='mfa_start'){
   if(ctm_row($db,$login))throw new RuntimeException(ctw('Double authentification déjà active.','Two-factor authentication already enabled.'));
   $_SESSION['ctm_pending']=['secret'=>ctm_b32(random_bytes(20)),'expires'=>time()+600];
  }elseif($action==='mfa_enable'){
   $pending=$_SESSION['ctm_pending']??[];
   if(ctm_row($db,$login)||($pending['expires']??0)<time())throw new RuntimeException(ctw('Configuration expirée.','Setup expired.'));
   $step=ctm_step($pending['secret'],post('otp'),time());if($step===null)throw new RuntimeException(ctw('Code invalide.','Invalid code.'));
   $codes=[];$hashes=[];for($i=0;$i<8;$i++){$c=strtoupper(bin2hex(random_bytes(8)));$codes[]=implode('-',str_split($c,4));$hashes[]=ctm_recovery_hash($c,$key,$login);}
   $epoch=bin2hex(random_bytes(16));$db->prepare('INSERT INTO ct_mfa VALUES(?,?,?,?,?)')->execute([$login,ctm_encrypt($pending['secret'],$key,$login),$step,json_encode($hashes),$epoch]);
   $db->prepare('DELETE FROM ct_notify_tokens WHERE login=?')->execute([$login]);unset($_SESSION['ctm_pending']);$_SESSION['ctm_epoch']=$epoch;$_SESSION['ctm_codes']=$codes;
  }elseif($action==='mfa_disable'){
   if(!ctm_row($db,$login)||!ctm_verify($db,$login,post('otp'),$key))throw new RuntimeException(ctw('Code invalide.','Invalid code.'));
   $db->prepare('DELETE FROM ct_mfa WHERE login=?')->execute([$login]);unset($_SESSION['ctm_epoch'],$_SESSION['ctm_codes'],$_SESSION['ctm_pending']);
  }else throw new RuntimeException('Invalid action');
  $_SESSION['ct_notice']=ctw('Réglage enregistré.','Setting saved.');
 }catch(Throwable $e){$_SESSION['ct_error']=$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():ctw('Action impossible.','Unable to save.');}
 redirect('./?tools=1&tab=security');
}

function ctm_offer(PDO $db,string $login): bool {$q=$db->prepare('SELECT 1 FROM ct_mfa_offer WHERE login=?');$q->execute([$login]);return !ctm_row($db,$login)&&!$q->fetchColumn();}

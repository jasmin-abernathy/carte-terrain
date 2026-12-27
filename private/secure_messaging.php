<?php
declare(strict_types=1);
// Legacy archive only. New conversations use the encrypted messaging engine.
// The server-side archive key is NOT an end-to-end encryption key.
function ct_secure_key(array $config): string {
 if(!is_string($config['secret']??null)||strlen($config['secret'])<32)throw new RuntimeException('Archive key unavailable');
 return hash_hmac('sha256','carte-terrain/legacy-message-archive/v1',$config['secret'],true);
}
function ct_secure_seal(string $plain,string $key,string $context): string {
 $iv=random_bytes(12);$tag='';
 $cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,$context,16);
 if($cipher===false||strlen($tag)!==16)throw new RuntimeException('Archive encryption failed');
 return 'CT-ARCHIVE-1:'.base64_encode($iv.$tag.$cipher);
}
function ct_secure_open(string $sealed,string $key,string $context): string {
 if(!str_starts_with($sealed,'CT-ARCHIVE-1:'))throw new RuntimeException('Invalid archive format');
 $raw=base64_decode(substr($sealed,13),true);
 if($raw===false||strlen($raw)<28)throw new RuntimeException('Invalid archive message');
 $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),$context);
 if($plain===false)throw new RuntimeException('Archive authentication failed');
 return $plain;
}
function ct_secure_migrate(PDO $db,array $config): void {
 if(ctw_setting($db,'legacy_archive_v1','0')==='1')return;
 $key=ct_secure_key($config);
 $db->exec('PRAGMA secure_delete=ON');
 $db->exec('BEGIN IMMEDIATE');
 try{
  if(ctw_setting($db,'legacy_archive_v1','0')==='1'){$db->exec('COMMIT');return;}
  foreach(['messages','ct_thread_messages'] as $table){
   $last=0;
   $select=$db->prepare('SELECT * FROM '.$table.' WHERE id>? ORDER BY id LIMIT 200');
   $update=$db->prepare($table==='messages'?'UPDATE messages SET body=? WHERE id=?':'UPDATE ct_thread_messages SET body=?,document_id=NULL,point_lat=NULL,point_lng=NULL WHERE id=?');
   do{
    $select->execute([$last]);$rows=$select->fetchAll();$select->closeCursor();
    foreach($rows as $row){
     $last=(int)$row['id'];
     $payload=['body'=>base64_encode((string)$row['body'])];
     if($table==='ct_thread_messages')$payload+=['document_id'=>$row['document_id'],'point_lat'=>$row['point_lat'],'point_lng'=>$row['point_lng']];
     $sealed=ct_secure_seal(json_encode($payload,JSON_THROW_ON_ERROR),$key,$table.':'.$last);
     $update->execute([$sealed,$last]);
    }
   }while(count($rows)===200);
   // Defense in depth: no old API, cached client or sync replay can write to the archive.
   $db->exec("CREATE TRIGGER IF NOT EXISTS ct_archive_".$table."_insert BEFORE INSERT ON ".$table." BEGIN SELECT RAISE(ABORT,'Legacy archive is read-only'); END");
   $db->exec("CREATE TRIGGER IF NOT EXISTS ct_archive_".$table."_update BEFORE UPDATE ON ".$table." BEGIN SELECT RAISE(ABORT,'Legacy archive is read-only'); END");
  }
  $db->exec('DELETE FROM ct_notify_tokens');
  ctw_set($db,'legacy_archive_v1','1');
  $db->exec('COMMIT');
 }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
function ct_secure_payload(array $row,string $table,array $config): array {
 $data=json_decode(ct_secure_open((string)$row['body'],ct_secure_key($config),$table.':'.(int)$row['id']),true,512,JSON_THROW_ON_ERROR);
 $body=base64_decode((string)($data['body']??''),true);
 if($body===false)throw new RuntimeException('Invalid archive payload');
 return ['body'=>$body,'document_id'=>$data['document_id']??null,'point_lat'=>$data['point_lat']??null,'point_lng'=>$data['point_lng']??null];
}
// Only group invitation links to the compatible client are accepted.
// The URL fragment is never fetched by this server.
function ct_secure_group_link(string $url): ?string {
 $url=trim($url);
 if($url===''||strlen($url)>8192||preg_match('/[\x00-\x20\x7f]/',$url))return null;
 if(str_starts_with($url,'simplex:/g#'))$url='https://simplex.chat/g#'.substr($url,strlen('simplex:/g#'));
 if(str_starts_with($url,'simplex:/contact#'))$url='https://simplex.chat/contact#'.substr($url,strlen('simplex:/contact#'));
 $p=parse_url($url);
 if(!$p||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['query']))return null;
 $host=$p['host']??'';$path=$p['path']??'';
 if($host!=='simplex.chat'&&!preg_match('/^smp[0-9]+\.(?:simplex\.im|simplexonflux\.com)$/D',$host))return null;
 if(in_array($path,['/g','/g/'],true))return !empty($p['fragment'])?$url:null;
 if(!in_array($path,['/contact','/contact/'],true))return null;
 $fragment=$p['fragment']??'';
 if(!str_starts_with($fragment,'/?'))return null;
 parse_str(substr($fragment,2),$query);
 if(!is_string($query['smp']??null)||!str_starts_with($query['smp'],'smp://')||!is_string($query['data']??null))return null;
 $data=json_decode($query['data'],true);
 if(!is_array($data)||(isset($data['type'])&&$data['type']!=='group')||!is_string($data['groupLinkId']??null)||!preg_match('/^[A-Za-z0-9_=-]{8,256}$/D',$data['groupLinkId']))return null;
 return $url;
}
const CT_APP_PAGE = 'https://app.lepotager.org/projets/carte-terrain/';

function ct_secure_native_app(string $agent): bool {
 if(!preg_match('/(?:^|\s)CarteTerrainAndroid\/(\d+)\.(\d+)\.(\d+)(?:\s|$)/',$agent,$m))return false;
 return ((int)$m[1])*1000000+((int)$m[2])*1000+(int)$m[3]>=1003000;
}
function ct_secure_reservation_owner(string $stored,int $now): string {
 if(!preg_match('/^([a-f0-9]{64}):([1-9][0-9]{0,11})$/D',$stored,$m))return '';
 return (int)$m[2]>$now?$m[1]:'';
}
function ct_secure_group_action(PDO $db,array $me): never {
 if(empty($me['admin'])||!ctw_allowed($db,$me,'chat')){http_response_code(403);exit;}
 $back=post('return_to')==='admin'?'./?admin=1#secure-messaging-admin':'./?chat=1';
 $url=post('group_link');
 if($url===''){$value='';}
 else{$value=ct_secure_group_link($url);if($value===null){$_SESSION['secure_error']=ctw('Lien de groupe invalide. Copie le lien d’invitation HTTPS depuis le client de messagerie.','Invalid group link. Copy the HTTPS invitation link from the messaging client.');redirect($back);}}
 $db->exec('BEGIN IMMEDIATE');
 try {
  ctw_set($db,'secure_group_link',$value);
  ctw_set($db,'secure_native_reservation','');
  $db->exec('COMMIT');
 }catch(Throwable $err){$db->exec('ROLLBACK');throw $err;}
 $_SESSION['secure_notice']=ctw('Accès au groupe mis à jour.','Group access updated.');
 redirect($back);
}
function ct_secure_legacy_error(): string {return ctw('Les anciens envois sont désactivés. Utilise la messagerie sécurisée.','Legacy sending is disabled. Use secure messaging.');}

// Registry for the native client. The server sees a group invitation, never message bodies or private keys.
function ct_secure_native_registry(PDO $db,?array $me,array $config): never {
 if(!$me||!ctw_allowed($db,$me,'chat'))cts_json(['error'=>'Forbidden'],403);
 $method=$_SERVER['REQUEST_METHOD']??'GET';
 if(!in_array($method,['GET','POST'],true))cts_json(['error'=>'Method not allowed'],405);
 $device=$method==='POST'?post('device'):'';
 $operation=$method==='POST'?post('operation'):'read';
 if($method==='POST'&&(!is_string($_SESSION['csrf']??null)||!hash_equals($_SESSION['csrf'],post('csrf'))||!preg_match('/^[a-f0-9-]{36}$/D',$device)))cts_json(['error'=>'Forbidden'],403);
 if(!in_array($operation,['read','reserve','publish','report'],true))cts_json(['error'=>'Unknown operation'],400);
 $admin=!empty($me['admin']);
 if($operation!=='read'&&!$admin)cts_json(['error'=>'Forbidden'],403);
 $owner=hash_hmac('sha256',$me['login'].'|'.$device,$config['secret']);
 $db->exec('BEGIN IMMEDIATE');
 try {
  $now=time();
  $link=ct_secure_group_link(ctw_setting($db,'secure_group_link',''));
  $reservation=ct_secure_reservation_owner(ctw_setting($db,'secure_native_reservation',''),$now);
  if($operation==='reserve'&&$link===null){
   if($reservation!==''&&!hash_equals($reservation,$owner)){$db->exec('ROLLBACK');cts_json(['error'=>'Creation already reserved'],409);}
   ctw_set($db,'secure_native_reservation',$owner.':'.($now+900));$reservation=$owner;
  }
  if($operation==='publish'){
   $candidate=ct_secure_group_link(post('link'));
   if($candidate===null){$db->exec('ROLLBACK');cts_json(['error'=>'Invalid invitation'],400);}
   if(($link===null&&($reservation===''||!hash_equals($reservation,$owner)))||($link!==null&&!hash_equals($link,$candidate))){$db->exec('ROLLBACK');cts_json(['error'=>'Creation not authorized'],409);}
   ctw_set($db,'secure_group_link',$candidate);$link=$candidate;
   ctw_set($db,'secure_native_reservation','');$reservation='';
  }
  $db->exec('COMMIT');
 }catch(Throwable $err){$db->exec('ROLLBACK');throw $err;}
 $organization=hash_hmac('sha256','ct-native-chat-instance-v1',$config['secret']);
 cts_json(['state'=>$link!==null?'ready':($reservation!==''?'reserved':'missing'),'link'=>$link,
  'canCreate'=>$admin&&$link===null&&$reservation!==''&&hash_equals($reservation,$owner),
  'admin'=>$admin,'organizationId'=>$organization,'accountId'=>hash_hmac('sha256','ct-native-account|'.$me['login'],$config['secret']),
  'csrf'=>$_SESSION['csrf']]);
}

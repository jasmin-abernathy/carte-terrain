<?php
declare(strict_types=1);
function cts_migrate(PDO $db): void {
 $db->exec('CREATE TABLE IF NOT EXISTS ct_sync_receipts (login TEXT NOT NULL,request_id TEXT NOT NULL,created INTEGER NOT NULL,PRIMARY KEY(login,request_id))');
}
function cts_json(array $body,int $status=200): never {http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($body,JSON_INVALID_UTF8_SUBSTITUTE);exit;}
function cts_note(PDO $db,array $me): never {
 if(!ctw_allowed($db,$me,'offline')||!ctw_allowed($db,$me,'field')||!ctw_record($me))cts_json(['error'=>ctw('Droits insuffisants.','Insufficient permissions.')],403);
 if(post('account')!==$me['login'])cts_json(['error'=>ctw('Compte différent.','Account mismatch.')],403);
 $id=post('request_id');if(!preg_match('/^[a-f0-9]{32}$/D',$id))cts_json(['error'=>'Invalid request ID'],422);
 try {
  $db->exec('BEGIN IMMEDIATE');
  $q=$db->prepare('SELECT 1 FROM ct_sync_receipts WHERE login=? AND request_id=?');$q->execute([$me['login'],$id]);if($q->fetchColumn()){$db->exec('COMMIT');cts_json(['ok'=>true,'id'=>$id]);}
  $kind=post('kind');if(!in_array($kind,['point','municipal','street','location'],true))$kind='location';
  [$lat,$lng]=ctw_point(post('lat'),post('lng'));$ref=ctw_text('ref',128,false);$title=ctw_text('title',160);$note=ctw_text('note',2000,false);$status=post('status');if(!isset(ctw_statuses()[$status]))throw new RuntimeException(ctw('État invalide.','Invalid status.'));
  $tag=ctw_id('tag');if($tag){$q=$db->prepare('SELECT id FROM ct_tags WHERE id=?');$q->execute([$tag]);if(!$q->fetchColumn())throw new RuntimeException(ctw('Étiquette inconnue.','Unknown tag.'));}
  $db->prepare('INSERT INTO ct_notes(kind,ref,title,lat,lng,status,tag,note,author,created) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$kind,$ref,$title,$lat,$lng,$status,$tag?:null,$note,$me['login'],time()]);
  $db->prepare('INSERT INTO ct_sync_receipts VALUES(?,?,?)')->execute([$me['login'],$id,time()]);
  $db->exec('COMMIT');cts_json(['ok'=>true,'id'=>$id]);
 }catch(Throwable $e){try{$db->exec('ROLLBACK');}catch(Throwable $ignored){}cts_json(['error'=>$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():ctw('Erreur de synchronisation.','Synchronization error.')],$e instanceof PDOException?503:422);}
}

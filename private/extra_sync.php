<?php
declare(strict_types=1);
// Only additive operations are replayable; security/admin changes are never queued.
function cts_workspace(PDO $db,array $me): never {
 if(!ctw_allowed($db,$me,'offline')||post('account')!==$me['login'])cts_json(['error'=>ctw('Synchronisation non autorisée.','Synchronization not allowed.')],403);
 $id=post('request_id');$action=post('original_action');
 if(!preg_match('/^[a-f0-9]{32}$/D',$id))cts_json(['error'=>'Invalid request ID'],422);
 try {
  $db->exec('BEGIN IMMEDIATE');
  $q=$db->prepare('SELECT 1 FROM ct_sync_receipts WHERE login=? AND request_id=?');$q->execute([$me['login'],$id]);if($q->fetchColumn()){$db->exec('COMMIT');cts_json(['ok'=>true,'id'=>$id]);}
  switch($action){
   case 'ct_stock_move':
    ctw_require($db,$me,'stock');ctw_write($me);$item=ctw_id();$amount=ctw_numeric('amount',0.001,100000000);
    if(post('direction')==='out')$amount=-$amount;elseif(post('direction')!=='in')throw new RuntimeException(ctw('Mouvement invalide.','Invalid movement.'));
    $reason=ctw_text('reason',300,false);
    $q=$db->prepare('UPDATE ct_stock SET quantity=round(quantity+?,3) WHERE id=? AND quantity+?>=-0.0000001 AND quantity+?<=100000000');$q->execute([$amount,$item,$amount,$amount]);
    if(!$q->rowCount())throw new RuntimeException(ctw('Article introuvable ou stock insuffisant.','Item not found or insufficient stock.'));
    $db->prepare('INSERT INTO ct_stock_moves(item_id,amount,reason,author,created) VALUES(?,?,?,?,?)')->execute([$item,$amount,$reason,$me['login'],time()]);break;
   case 'ct_favorite':
    ctw_require($db,$me,'field');[$lat,$lng]=ctw_point(post('lat'),post('lng'));
    $db->prepare('INSERT OR IGNORE INTO ct_favorites(login,title,lat,lng) VALUES(?,?,?,?)')->execute([$me['login'],ctw_text('title',160),$lat,$lng]);break;
   case 'ct_document':
    ctw_require($db,$me,'docs');ctw_admin($me);$f=ctw_upload('file');if(!$f)throw new RuntimeException(ctw('Choisis un fichier.','Choose a file.'));
    $q=$db->prepare('INSERT INTO ct_documents(title,filename,mime,size,content,author,created) VALUES(?,?,?,?,?,?,?)');
    foreach([ctw_text('title',160),$f['name'],$f['mime'],$f['size'],$f['content'],$me['login'],time()] as $i=>$v)$q->bindValue($i+1,$v,$i===4?PDO::PARAM_LOB:PDO::PARAM_STR);$q->execute();break;
   case 'ct_message':
    ctw_require($db,$me,'chat');$thread=ctw_id('thread');if(!ctw_thread($db,$me,$thread))throw new RuntimeException(ctw('Discussion indisponible.','Discussion unavailable.'));
    $body=ctw_text('body',4000,false);$doc=ctw_id('document');$lat=$lng=null;
    if($doc){ctw_require($db,$me,'docs');$q=$db->prepare('SELECT id FROM ct_documents WHERE id=?');$q->execute([$doc]);if(!$q->fetchColumn())throw new RuntimeException(ctw('Document introuvable.','Document not found.'));}
    if(post('lat')!==''||post('lng')!=='')[$lat,$lng]=ctw_point(post('lat'),post('lng'));
    if($body===''&&!$doc&&$lat===null)throw new RuntimeException(ctw('Message vide.','Empty message.'));
    $q=$db->prepare('INSERT INTO ct_thread_messages(thread_id,author,label,body,document_id,point_lat,point_lng,created) SELECT ?,?,?,?,?,?,?,? WHERE (SELECT count(*) FROM ct_thread_messages WHERE author=? AND created>?)<12');$q->execute([$thread,$me['login'],$me['label'],$body,$doc?:null,$lat,$lng,time(),$me['login'],time()-60]);
    if(!$q->rowCount()){$db->exec('ROLLBACK');cts_json(['error'=>ctw('Attends avant d’envoyer un nouveau message.','Wait before sending another message.')],429);}break;
   default:throw new RuntimeException(ctw('Action non synchronisable.','Action cannot be synchronized.'));
  }
  $db->prepare('INSERT INTO ct_sync_receipts VALUES(?,?,?)')->execute([$me['login'],$id,time()]);
  $db->exec('COMMIT');cts_json(['ok'=>true,'id'=>$id]);
 }catch(Throwable $e){try{$db->exec('ROLLBACK');}catch(Throwable $ignored){}cts_json(['error'=>$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():ctw('Erreur de synchronisation.','Synchronization error.')],$e instanceof PDOException?503:422);}
}

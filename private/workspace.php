<?php
declare(strict_types=1);
// Optional field tools. All new data lives in the existing private SQLite database.
function ctw(string $fr,string $en): string {return function_exists('ct_lang')&&ct_lang()==='en'?$en:$fr;}
function ctw_modules(): array {return [
 'polls'=>ctw('Sondages','Polls'),
 'field'=>ctw('Carnet terrain','Field notebook'),
 'stock'=>ctw('Matériel','Supplies'),
 'reports'=>ctw('Bilans','Reports'),
 'docs'=>ctw('Documents','Documents'),
 'chat'=>ctw('Discussions','Discussions'),
 'offline'=>ctw('Hors connexion','Offline')
];}
function ctw_migrate(PDO $db): void {
 $db->exec("CREATE TABLE IF NOT EXISTS ct_settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS ct_access (login TEXT NOT NULL,module TEXT NOT NULL,allowed INTEGER NOT NULL,PRIMARY KEY(login,module));
 CREATE TABLE IF NOT EXISTS ct_tags (id INTEGER PRIMARY KEY,name TEXT NOT NULL UNIQUE,color TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS ct_notes (id INTEGER PRIMARY KEY,kind TEXT NOT NULL,ref TEXT NOT NULL,title TEXT NOT NULL,lat REAL NOT NULL,lng REAL NOT NULL,status TEXT NOT NULL,tag INTEGER,note TEXT NOT NULL,author TEXT NOT NULL,created INTEGER NOT NULL,photo BLOB,photo_type TEXT,FOREIGN KEY(tag) REFERENCES ct_tags(id));
 CREATE INDEX IF NOT EXISTS ct_notes_ref ON ct_notes(kind,ref,created);
 CREATE TABLE IF NOT EXISTS ct_favorites (id INTEGER PRIMARY KEY,login TEXT NOT NULL,title TEXT NOT NULL,lat REAL NOT NULL,lng REAL NOT NULL,UNIQUE(login,title,lat,lng));
 CREATE TABLE IF NOT EXISTS ct_zones (id INTEGER PRIMARY KEY,title TEXT NOT NULL,west REAL NOT NULL,south REAL NOT NULL,east REAL NOT NULL,north REAL NOT NULL,color TEXT NOT NULL);
 CREATE TABLE IF NOT EXISTS ct_stock (id INTEGER PRIMARY KEY,name TEXT NOT NULL,unit TEXT NOT NULL,location TEXT NOT NULL,threshold REAL NOT NULL DEFAULT 0,quantity REAL NOT NULL DEFAULT 0,UNIQUE(name,location));
 CREATE TABLE IF NOT EXISTS ct_stock_moves (id INTEGER PRIMARY KEY,item_id INTEGER NOT NULL,amount REAL NOT NULL,reason TEXT NOT NULL,author TEXT NOT NULL,created INTEGER NOT NULL);
 CREATE INDEX IF NOT EXISTS ct_moves_item ON ct_stock_moves(item_id,created);
 CREATE TABLE IF NOT EXISTS ct_stock_counts (item_id INTEGER NOT NULL,login TEXT NOT NULL,quantity REAL NOT NULL CHECK(quantity>=0 AND quantity<=100000000),updated INTEGER NOT NULL,location TEXT NOT NULL DEFAULT '',PRIMARY KEY(item_id,login));
 CREATE TABLE IF NOT EXISTS ct_stock_state (item_id INTEGER PRIMARY KEY,state TEXT NOT NULL,note TEXT NOT NULL,author TEXT NOT NULL,updated INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS ct_documents (id INTEGER PRIMARY KEY,title TEXT NOT NULL,filename TEXT NOT NULL,mime TEXT NOT NULL,size INTEGER NOT NULL,content BLOB NOT NULL,author TEXT NOT NULL,created INTEGER NOT NULL);
 CREATE TABLE IF NOT EXISTS ct_threads (id INTEGER PRIMARY KEY,name TEXT NOT NULL,kind TEXT NOT NULL,first_login TEXT,second_login TEXT,created INTEGER NOT NULL);
 CREATE UNIQUE INDEX IF NOT EXISTS ct_thread_dm ON ct_threads(first_login,second_login) WHERE kind='dm';
 CREATE TABLE IF NOT EXISTS ct_thread_messages (id INTEGER PRIMARY KEY,thread_id INTEGER NOT NULL,author TEXT NOT NULL,label TEXT NOT NULL,body TEXT NOT NULL,document_id INTEGER,point_lat REAL,point_lng REAL,pinned INTEGER NOT NULL DEFAULT 0,created INTEGER NOT NULL);
 CREATE INDEX IF NOT EXISTS ct_thread_messages_thread ON ct_thread_messages(thread_id,id);
 CREATE TABLE IF NOT EXISTS ct_thread_reads (thread_id INTEGER NOT NULL,login TEXT NOT NULL,last_id INTEGER NOT NULL,PRIMARY KEY(thread_id,login));

 ");
 ctw_stock_legacy_migrate($db);
 ctw_stock_migrate_locations($db);
}

// A declaration belongs to one account and replaces that account's previous count.
function ctw_stock_states(): array {return [''=>ctw('Non renseigné','Not set'),'ok'=>ctw('Stock suffisant','Sufficient stock'),'low'=>ctw('Stock bas','Low stock'),'empty'=>ctw('Épuisé','Out of stock'),'check'=>ctw('À vérifier','Needs checking'),'other'=>ctw('Autre','Other')];}
function ctw_stock_number($n): string {return rtrim(rtrim(number_format((float)$n,3,'.',''),'0'),'.');}
function ctw_stock_legacy_migrate(PDO $db): void {
 if(ctw_setting($db,'stock_counts_v1')==='1')return;
 $db->exec('BEGIN IMMEDIATE');
 try {
  if(ctw_setting($db,'stock_counts_v1')!=='1'){
   // An older form accepted a quantity in the unit field. Recover only unambiguous rows with no movements.
   $rows=$db->query('SELECT s.id,s.unit FROM ct_stock s WHERE s.quantity=0 AND NOT EXISTS(SELECT 1 FROM ct_stock_moves m WHERE m.item_id=s.id)')->fetchAll();
   $q=$db->prepare("UPDATE ct_stock SET quantity=?,unit='' WHERE id=?");
   foreach($rows as $r){$n=trim($r['unit']);if(preg_match('/^[0-9]+(?:[.,][0-9]{1,3})?$/D',$n)&&($value=(float)str_replace(',','.',$n))<=100000000)$q->execute([$value,$r['id']]);}
   ctw_set($db,'stock_counts_v1','1');
  }
  $db->exec('COMMIT');
 }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
function ctw_stock_migrate_locations(PDO $db): void {
 $columns=$db->query('PRAGMA table_info(ct_stock_counts)')->fetchAll(PDO::FETCH_ASSOC);
 if(in_array('location',array_column($columns,'name'),true))return;
 $db->exec('BEGIN IMMEDIATE');
 try{$columns=$db->query('PRAGMA table_info(ct_stock_counts)')->fetchAll(PDO::FETCH_ASSOC);
 if(!in_array('location',array_column($columns,'name'),true))$db->exec("ALTER TABLE ct_stock_counts ADD COLUMN location TEXT NOT NULL DEFAULT ''");
 $db->exec('COMMIT');}catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
function ctw_stock_location_key(string $location): string {
 $clean=preg_replace('/\s+/u',' ',trim($location))??trim($location);
 return function_exists('mb_strtolower')?mb_strtolower($clean,'UTF-8'):strtolower($clean);
}
function ctw_stock_summary(array $counts): array {
 $places=[];$people=[];$total=0;$missing=0;
 foreach($counts as $c){$place=ctw_stock_location_key($c['location']??'');if($place===''){$missing++;continue;}$places[$place]=true;$people[$c['login']]=true;$total+=(float)$c['quantity'];}
 return ['eligible'=>count($people)>=2&&count($places)>=2,'total'=>round($total,3),'people'=>count($people),'places'=>count($places),'missing'=>$missing];
}
function ctw_stock_counts(PDO $db,int $id): array {
 $q=$db->prepare("SELECT c.login,c.quantity,c.updated,c.location,COALESCE(u.label,CASE WHEN c.login='admin' THEN ? ELSE c.login END) AS label FROM ct_stock_counts c LEFT JOIN users u ON u.login=c.login WHERE c.item_id=? ORDER BY label,c.login");
 $q->execute([ctw('Administrateur','Administrator'),$id]);return $q->fetchAll();
}
function ctw_stock_set_count(PDO $db,int $id,string $login,float $quantity,string $location): void {
 $location=trim($location);if(ctw_stock_location_key($location)===''||strlen($location)>120)throw new RuntimeException(ctw('Précise le lieu de stockage.','Enter a storage location.'));
 if(!is_finite($quantity)||$quantity<0||$quantity>100000000)throw new RuntimeException(ctw('Quantité invalide.','Invalid quantity.'));
 $q=$db->prepare('SELECT 1 FROM ct_stock WHERE id=?');$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException(ctw('Article introuvable.','Item not found.'));
 $q=$db->prepare('SELECT quantity FROM ct_stock_counts WHERE item_id=? AND login=?');$q->execute([$id,$login]);$old=$q->fetchColumn();
 $quantity=round($quantity,3);
 $db->prepare('INSERT INTO ct_stock_counts(item_id,login,quantity,updated,location) VALUES(?,?,?,?,?) ON CONFLICT(item_id,login) DO UPDATE SET quantity=excluded.quantity,updated=excluded.updated,location=excluded.location')->execute([$id,$login,$quantity,time(),$location]);
 $delta=round($quantity-(float)$old,3);
 if($old===false||$delta!=0)$db->prepare('INSERT INTO ct_stock_moves(item_id,amount,reason,author,created) VALUES(?,?,?,?,?)')->execute([$id,$delta,ctw('Relevé individuel','Individual count'),$login,time()]);
}
function ctw_stock_set_state(PDO $db,int $id,string $login,string $state,string $note): void {
 if(!array_key_exists($state,ctw_stock_states())||strlen($note)>300)throw new RuntimeException(ctw('État invalide.','Invalid status.'));
 if(!ctw_stock_summary(ctw_stock_counts($db,$id))['eligible'])throw new RuntimeException(ctw('Deux contributeurs dans deux lieux distincts sont nécessaires.','Two contributors in two different locations are required.'));
 $db->prepare('INSERT INTO ct_stock_state(item_id,state,note,author,updated) VALUES(?,?,?,?,?) ON CONFLICT(item_id) DO UPDATE SET state=excluded.state,note=excluded.note,author=excluded.author,updated=excluded.updated')->execute([$id,$state,$note,$login,time()]);
}
function ctw_setting(PDO $db,string $key,string $default=''): string {
 $q=$db->prepare('SELECT value FROM ct_settings WHERE key=?');$q->execute([$key]);$v=$q->fetchColumn();return $v===false?$default:(string)$v;
}
function ctw_set(PDO $db,string $key,string $value): void {$db->prepare('INSERT INTO ct_settings(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value')->execute([$key,$value]);}
function ctw_record(array $me): bool {return !empty($me['admin'])||(function_exists('can_record')?can_record($me):!empty($me['map']));}
function ctw_allowed(PDO $db,array $me,string $module): bool {
 if(!array_key_exists($module,ctw_modules()))return false;
 if(ctw_setting($db,'module_'.$module,'1')!=='1')return false;
 if(!empty($me['admin']))return true;
 // Existing access restrictions cannot be bypassed by granting a new module.
 $base=$module==='chat'?!empty($me['chat']):!empty($me['map']);
 if(!$base)return false;
 $q=$db->prepare('SELECT allowed FROM ct_access WHERE login=? AND module=?');$q->execute([$me['login'],$module]);$v=$q->fetchColumn();
 if($v!==false)return (int)$v===1;
 return $module!=='reports';
}
function ctw_admin(array $me): void {if(empty($me['admin']))throw new RuntimeException(ctw('Action réservée à l’administration.','Administrator access required.'));}
function ctw_write(array $me): void {if(!ctw_record($me))throw new RuntimeException(ctw('Ce compte est en lecture seule.','This account is read-only.'));}
function ctw_require(PDO $db,array $me,string $module): void {if(!ctw_allowed($db,$me,$module))throw new RuntimeException(ctw('Fonction non autorisée.','Feature not authorized.'));}
function ctw_text(string $key,int $max,bool $required=true): string {
 $v=post($key);if(strlen($v)>$max||($required&&$v===''))throw new RuntimeException(ctw('Vérifie les champs du formulaire.','Check the form fields.'));return $v;
}
function ctw_id(string $key='id'): int {return max(0,(int)post($key));}
function ctw_point($lat,$lng): array {
 if(!is_numeric($lat)||!is_numeric($lng)||!field_point((float)$lat,(float)$lng))throw new RuntimeException(ctw('Coordonnées hors de la zone.','Coordinates are outside the area.'));
 return [(float)$lat,(float)$lng];
}
function ctw_numeric(string $key,float $min,float $max): float {
 $s=post($key);if(!is_numeric($s)||!is_finite((float)$s)||(float)$s<$min||(float)$s>$max)throw new RuntimeException(ctw('Quantité invalide.','Invalid quantity.'));return round((float)$s,3);
}
function ctw_color(string $s): string {return preg_match('/^#[a-fA-F0-9]{6}$/D',$s)?$s:'#257660';}
function ctw_upload(string $key,bool $photo=false): ?array {
 $f=$_FILES[$key]??null;if(!$f||$f['error']===UPLOAD_ERR_NO_FILE)return null;
 $limit=$photo?3*1024*1024:8*1024*1024;
 if($f['error']!==UPLOAD_ERR_OK||$f['size']<1||$f['size']>$limit||!is_uploaded_file($f['tmp_name']))throw new RuntimeException(ctw('Fichier trop volumineux ou illisible.','File is too large or unreadable.'));
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
 $allowed=$photo?['image/jpeg','image/png','image/webp']:['application/pdf','text/plain','image/jpeg','image/png','image/webp','application/zip','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/vnd.oasis.opendocument.text','application/vnd.oasis.opendocument.spreadsheet'];
 if(!in_array($mime,$allowed,true))throw new RuntimeException(ctw('Format de fichier non autorisé.','File type not allowed.'));
 $content=file_get_contents($f['tmp_name']);if($content===false)throw new RuntimeException(ctw('Lecture impossible.','Cannot read the file.'));
 if($photo){
  $info=@getimagesizefromstring($content);
  if(!$info||$info[0]*$info[1]>16000000)throw new RuntimeException(ctw('Image invalide ou trop grande.','Invalid or oversized image.'));
  // Re-encode on the server to remove EXIF/GPS metadata; never accept originals when GD is unavailable.
  if(!function_exists('imagecreatefromstring'))throw new RuntimeException(ctw('Le serveur doit activer PHP GD pour les photos.','Enable PHP GD on the server to upload photos.'));
  $image=@imagecreatefromstring($content);if(!$image)throw new RuntimeException(ctw('Image illisible.','Unreadable image.'));
  ob_start();imagejpeg($image,null,85);$content=ob_get_clean();imagedestroy($image);$mime='image/jpeg';
  if(!is_string($content)||strlen($content)>$limit)throw new RuntimeException(ctw('Image trop volumineuse.','Image is too large.'));
 }
 $name=substr(str_replace(["\r","\n","\0"],'',basename(str_replace('\\','/',$f['name']))),0,180);
 return ['name'=>$name?:'document','mime'=>$mime,'content'=>$content,'size'=>strlen($content)];
}
function ctw_statuses(): array {return ['note'=>ctw('Note','Note'),'check'=>ctw('À vérifier','Needs checking'),'damaged'=>ctw('Détérioré','Damaged'),'missing'=>ctw('Disparu','Missing'),'inaccessible'=>ctw('Inaccessible','Inaccessible'),'ok'=>ctw('En bon état','In good condition')];}
function ctw_statuses_safe(): array {return ctw_statuses();}
function ctw_thread(PDO $db,array $me,int $id): ?array {
 $q=$db->prepare('SELECT * FROM ct_threads WHERE id=?');$q->execute([$id]);$t=$q->fetch();if(!$t)return null;
 if($t['kind']==='dm'&&!in_array($me['login'],[$t['first_login'],$t['second_login']],true))return null;
 return $t;
}
function ctw_threads(PDO $db,array $me): array {
 $q=$db->prepare("SELECT t.*,COALESCE((SELECT count(*) FROM ct_thread_messages m WHERE m.thread_id=t.id AND m.id>COALESCE((SELECT last_id FROM ct_thread_reads r WHERE r.thread_id=t.id AND r.login=?),0) AND m.author<>?),0) AS unread FROM ct_threads t WHERE t.kind='room' OR t.first_login=? OR t.second_login=? ORDER BY t.kind,t.name,t.id");
 $q->execute(array_fill(0,4,$me['login']));return $q->fetchAll();
}
function ctw_action(PDO $db,array $me,string $action): string {
 $tab=post('tab');$back=in_array($tab,array_merge(array_keys(ctw_modules()),['settings','security']),true)?$tab:'field';
 try{
  switch($action){
   case 'ct_settings':
    ctw_admin($me);
    foreach(ctw_modules() as $key=>$name)ctw_set($db,'module_'.$key,isset($_POST['module'][$key])?'1':'0');
    $days=ctw_numeric('retention_days',0,3650);ctw_set($db,'retention_days',(string)(int)$days);
    break;
   case 'ct_permissions':
    ctw_admin($me);$login=ctw_text('login',32);
    $q=$db->prepare('SELECT login FROM users WHERE login=?');$q->execute([$login]);if(!$q->fetchColumn())throw new RuntimeException(ctw('Compte introuvable.','Account not found.'));
    foreach(ctw_modules() as $key=>$name){$v=$_POST['access'][$key]??'default';if(!in_array($v,['0','1','default'],true))continue;if($v==='default')$db->prepare('DELETE FROM ct_access WHERE login=? AND module=?')->execute([$login,$key]);else $db->prepare('INSERT INTO ct_access(login,module,allowed) VALUES(?,?,?) ON CONFLICT(login,module) DO UPDATE SET allowed=excluded.allowed')->execute([$login,$key,(int)$v]);}
    break;
   case 'ct_tag':
    ctw_require($db,$me,'field');ctw_admin($me);
    $db->prepare('INSERT INTO ct_tags(name,color) VALUES(?,?) ON CONFLICT(name) DO UPDATE SET color=excluded.color')->execute([ctw_text('name',80),ctw_color(post('color'))]);break;
   case 'ct_note':
    ctw_require($db,$me,'field');ctw_write($me);
    $kind=post('kind');if(!in_array($kind,['point','municipal','street','location'],true))$kind='location';
    $ref=ctw_text('ref',128,false);[$lat,$lng]=ctw_point(post('lat'),post('lng'));
    $status=post('status');if(!isset(ctw_statuses_safe()[$status]))throw new RuntimeException(ctw('État invalide.','Invalid status.'));
    $tag=ctw_id('tag');if($tag){$q=$db->prepare('SELECT id FROM ct_tags WHERE id=?');$q->execute([$tag]);if(!$q->fetchColumn())throw new RuntimeException(ctw('Étiquette inconnue.','Unknown tag.'));}
    $photo=ctw_upload('photo',true);
    $q=$db->prepare('INSERT INTO ct_notes(kind,ref,title,lat,lng,status,tag,note,author,created,photo,photo_type) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
    $vals=[$kind,$ref,ctw_text('title',160),$lat,$lng,$status,$tag?:null,ctw_text('note',2000,false),$me['login'],time(),$photo['content']??null,$photo['mime']??null];
    foreach($vals as $i=>$v)$q->bindValue($i+1,$v,$i===10?PDO::PARAM_LOB:($v===null?PDO::PARAM_NULL:PDO::PARAM_STR));$q->execute();break;
   case 'ct_note_delete':
    ctw_require($db,$me,'field');ctw_write($me);
    if(!empty($me['admin']))$db->prepare('DELETE FROM ct_notes WHERE id=?')->execute([ctw_id()]);
    else $db->prepare('DELETE FROM ct_notes WHERE id=? AND author=?')->execute([ctw_id(),$me['login']]);break;
   case 'ct_favorite':
    ctw_require($db,$me,'field');[$lat,$lng]=ctw_point(post('lat'),post('lng'));
    $db->prepare('INSERT OR IGNORE INTO ct_favorites(login,title,lat,lng) VALUES(?,?,?,?)')->execute([$me['login'],ctw_text('title',160),$lat,$lng]);break;
   case 'ct_favorite_delete':
    ctw_require($db,$me,'field');$db->prepare('DELETE FROM ct_favorites WHERE id=? AND login=?')->execute([ctw_id(),$me['login']]);break;
   case 'ct_zone':
    ctw_require($db,$me,'field');ctw_admin($me);
    [$south,$west]=ctw_point(post('south'),post('west'));[$north,$east]=ctw_point(post('north'),post('east'));
    if($west>=$east||$south>=$north)throw new RuntimeException(ctw('Les deux coins doivent délimiter une zone.','The two corners must define an area.'));
    $db->prepare('INSERT INTO ct_zones(title,west,south,east,north,color) VALUES(?,?,?,?,?,?)')->execute([ctw_text('title',100),$west,$south,$east,$north,ctw_color(post('color'))]);break;
   case 'ct_zone_delete':
    ctw_require($db,$me,'field');ctw_admin($me);$db->prepare('DELETE FROM ct_zones WHERE id=?')->execute([ctw_id()]);break;
   case 'ct_stock_item':
    ctw_require($db,$me,'stock');ctw_write($me);
    $name=ctw_text('name',100);$loc=ctw_text('location',120);$quantity=ctw_numeric('amount',0,100000000);
    $db->exec('BEGIN IMMEDIATE');
    try{
     $q=$db->prepare('SELECT id FROM ct_stock WHERE name=? COLLATE NOCASE ORDER BY id');$q->execute([$name]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
     if(count($ids)>1)throw new RuntimeException(ctw('Plusieurs articles portent ce nom. Choisis la fiche correspondante.','Several items have this name. Select the matching entry.'));
     if($ids)$item=(int)$ids[0];else{$db->prepare("INSERT INTO ct_stock(name,unit,location) VALUES(?,'','')")->execute([$name]);$item=(int)$db->lastInsertId();}
     ctw_stock_set_count($db,$item,$me['login'],$quantity,$loc);$db->exec('COMMIT');
    }catch(Throwable $x){$db->exec('ROLLBACK');throw $x;}break;
   case 'ct_stock_count':
    ctw_require($db,$me,'stock');ctw_write($me);
    $db->exec('BEGIN IMMEDIATE');
    try{ctw_stock_set_count($db,ctw_id(),$me['login'],ctw_numeric('amount',0,100000000),ctw_text('location',120));$db->exec('COMMIT');}catch(Throwable $x){$db->exec('ROLLBACK');throw $x;}break;
   case 'ct_stock_state':
    ctw_require($db,$me,'stock');ctw_write($me);
    $db->exec('BEGIN IMMEDIATE');
    try{ctw_stock_set_state($db,ctw_id(),$me['login'],post('state'),ctw_text('note',300,false));$db->exec('COMMIT');}catch(Throwable $x){$db->exec('ROLLBACK');throw $x;}break;
   case 'ct_document':
    ctw_require($db,$me,'docs');ctw_admin($me);$f=ctw_upload('file');if(!$f)throw new RuntimeException(ctw('Choisis un fichier.','Choose a file.'));
    $q=$db->prepare('INSERT INTO ct_documents(title,filename,mime,size,content,author,created) VALUES(?,?,?,?,?,?,?)');
    foreach([ctw_text('title',160),$f['name'],$f['mime'],$f['size'],$f['content'],$me['login'],time()] as $i=>$v)$q->bindValue($i+1,$v,$i===4?PDO::PARAM_LOB:PDO::PARAM_STR);$q->execute();break;
   case 'ct_document_delete':
    ctw_require($db,$me,'docs');ctw_admin($me);$db->prepare('DELETE FROM ct_documents WHERE id=?')->execute([ctw_id()]);break;
   case 'ct_room':
    ctw_require($db,$me,'chat');ctw_admin($me);$db->prepare("INSERT INTO ct_threads(name,kind,created) VALUES(?,'room',?)")->execute([ctw_text('name',100),time()]);break;
   case 'ct_dm':
    ctw_require($db,$me,'chat');$other=ctw_text('other',32);
    if($other===$me['login'])throw new RuntimeException(ctw('Choisis un autre compte.','Choose another account.'));
    if($other!=='admin'){$q=$db->prepare('SELECT login FROM users WHERE login=? AND enabled=1 AND chat=1');$q->execute([$other]);if(!$q->fetchColumn())throw new RuntimeException(ctw('Compte indisponible.','Account unavailable.'));}
    $pair=[$me['login'],$other];sort($pair,SORT_STRING);$db->prepare("INSERT OR IGNORE INTO ct_threads(name,kind,first_login,second_login,created) VALUES('','dm',?,?,?)")->execute([$pair[0],$pair[1],time()]);
    $q=$db->prepare("SELECT id FROM ct_threads WHERE first_login=? AND second_login=? AND kind='dm'");$q->execute($pair);redirect('./?tools=1&tab=chat&thread='.(int)$q->fetchColumn());
   case 'ct_message':
    ctw_require($db,$me,'chat');$id=ctw_id('thread');if(!ctw_thread($db,$me,$id))throw new RuntimeException(ctw('Discussion indisponible.','Discussion unavailable.'));
    $body=ctw_text('body',4000,false);$doc=ctw_id('document');$lat=$lng=null;
    if($doc){ctw_require($db,$me,'docs');$q=$db->prepare('SELECT id FROM ct_documents WHERE id=?');$q->execute([$doc]);if(!$q->fetchColumn())throw new RuntimeException(ctw('Document introuvable.','Document not found.'));}
    if(post('lat')!==''||post('lng')!=='')[$lat,$lng]=ctw_point(post('lat'),post('lng'));
    if($body===''&&!$doc&&$lat===null)throw new RuntimeException(ctw('Message vide.','Empty message.'));
    $q=$db->prepare('INSERT INTO ct_thread_messages(thread_id,author,label,body,document_id,point_lat,point_lng,created) SELECT ?,?,?,?,?,?,?,? WHERE (SELECT count(*) FROM ct_thread_messages WHERE author=? AND created>?)<12');$q->execute([$id,$me['login'],$me['label'],$body,$doc?:null,$lat,$lng,time(),$me['login'],time()-60]);if(!$q->rowCount())throw new RuntimeException(ctw('Attends avant d’envoyer un nouveau message.','Wait before sending another message.'));
    redirect('./?tools=1&tab=chat&thread='.$id);
   case 'ct_pin':
    ctw_require($db,$me,'chat');$id=ctw_id('thread');$thread=ctw_thread($db,$me,$id);if(!$thread||($thread['kind']==='room'&&empty($me['admin'])))throw new RuntimeException(ctw('Action non autorisée.','Action not authorized.'));
    $db->prepare('UPDATE ct_thread_messages SET pinned=1-pinned WHERE id=? AND thread_id=?')->execute([ctw_id(),$id]);redirect('./?tools=1&tab=chat&thread='.$id);
   default: throw new RuntimeException(ctw('Action inconnue.','Unknown action.'));
  }
  $_SESSION['ct_notice']=ctw('Modification enregistrée.','Changes saved.');
 }catch(Throwable $ex){$_SESSION['ct_error']=$ex instanceof RuntimeException&&!($ex instanceof PDOException)?$ex->getMessage():ctw('Impossible d’enregistrer cette modification.','Unable to save this change.');}
 redirect('./?tools=1&tab='.$back);
}
function ctw_download(PDO $db,array $me,string $type,int $id): never {
 $module=$type==='photo'?'field':'docs';if(!ctw_allowed($db,$me,$module)){http_response_code(403);exit;}
 if($type==='photo'){$q=$db->prepare('SELECT photo AS content,photo_type AS mime FROM ct_notes WHERE id=? AND photo IS NOT NULL');$q->execute([$id]);$r=$q->fetch();if($r)$r['filename']='photo.jpg';}
 else{$q=$db->prepare('SELECT content,mime,filename FROM ct_documents WHERE id=?');$q->execute([$id]);$r=$q->fetch();}
 if(!$r||!isset($r['content'])){http_response_code(404);exit;}
 header('Content-Type: '.($type==='photo'?'image/jpeg':'application/octet-stream'));
 header('Content-Disposition: '.($type==='photo'?'inline':'attachment')."; filename*=UTF-8''".rawurlencode($r['filename']));
 header('Content-Length: '.strlen($r['content']));echo $r['content'];exit;
}
function ctw_map_data(PDO $db,array $me): array {
 if(!ctw_allowed($db,$me,'field'))return ['notes'=>[],'zones'=>[],'favorites'=>[]];
 $notes=$db->query("SELECT n.id,n.title,n.lat,n.lng,n.status,t.name AS tag,t.color FROM ct_notes n LEFT JOIN ct_tags t ON t.id=n.tag ORDER BY n.id DESC LIMIT 1000")->fetchAll();
 $q=$db->prepare('SELECT id,title,lat,lng FROM ct_favorites WHERE login=? ORDER BY id DESC LIMIT 250');$q->execute([$me['login']]);
 return ['notes'=>$notes,'zones'=>$db->query('SELECT * FROM ct_zones ORDER BY id LIMIT 250')->fetchAll(),'favorites'=>$q->fetchAll()];
}
function ctw_period(): array {
 $start=is_string($_GET['from']??null)?$_GET['from']:date('Y-m-01');$end=is_string($_GET['to']??null)?$_GET['to']:date('Y-m-d');
 if(!field_date($start)||!field_date($end)||$start>$end)return [date('Y-m-01'),date('Y-m-d')];return [$start,$end];
}
function ctw_report(PDO $db,string $start,string $end): array {
 $q=$db->prepare('SELECT posted_on AS day,count(*) AS count FROM panel_postings WHERE posted_on BETWEEN ? AND ? GROUP BY posted_on ORDER BY posted_on');$q->execute([$start,$end]);$points=$q->fetchAll();
 $q=$db->prepare('SELECT run_on AS day,count(*) AS count FROM street_runs WHERE run_on BETWEEN ? AND ? GROUP BY run_on ORDER BY run_on');$q->execute([$start,$end]);$runs=$q->fetchAll();
 $q=$db->prepare('SELECT commune,count(*) AS count,count(DISTINCT lower(trim(street))) AS streets FROM street_runs WHERE run_on BETWEEN ? AND ? GROUP BY commune ORDER BY commune');$q->execute([$start,$end]);$communes=$q->fetchAll();
 return ['points'=>$points,'runs'=>$runs,'communes'=>$communes];
}
function ctw_csv(PDO $db,array $me): never {
 if(!ctw_allowed($db,$me,'reports')){http_response_code(403);exit;}[$a,$b]=ctw_period();$r=ctw_report($db,$a,$b);
 header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="terrain-report.csv"');
 $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,[ctw('Commune','Municipality'),ctw('Passages','Visits'),ctw('Rues distinctes','Distinct streets')],';','"','');
 foreach($r['communes'] as $x){$v=(string)$x['commune'];if(preg_match('/^[\s]*[=+@-]/',$v))$v="'".$v;fputcsv($out,[$v,$x['count'],$x['streets']],';','"','');}fclose($out);exit;
}


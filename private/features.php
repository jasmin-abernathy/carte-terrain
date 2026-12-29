<?php
declare(strict_types=1);
require_once __DIR__.'/map_config.php';
require_once __DIR__.'/i18n.php';
function migrate_features(PDO $db): void {
    $db->exec('BEGIN IMMEDIATE');
    try {
        $cols=array_column($db->query('PRAGMA table_info(users)')->fetchAll(),'name');
        if(!in_array('chat',$cols,true)) $db->exec('ALTER TABLE users ADD COLUMN chat INTEGER NOT NULL DEFAULT 1');
        $db->exec('CREATE TABLE IF NOT EXISTS roles (name TEXT PRIMARY KEY,map INTEGER NOT NULL,admin INTEGER NOT NULL,chat INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS invitations (token TEXT PRIMARY KEY, login TEXT NOT NULL, label TEXT NOT NULL,map INTEGER NOT NULL,admin INTEGER NOT NULL,chat INTEGER NOT NULL,expires INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS audit (id INTEGER PRIMARY KEY, actor TEXT NOT NULL,event TEXT NOT NULL,target TEXT NOT NULL,created INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS messages (id INTEGER PRIMARY KEY,author TEXT NOT NULL,label TEXT NOT NULL,body TEXT NOT NULL,created INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS panels (id INTEGER PRIMARY KEY, name TEXT NOT NULL, address TEXT NOT NULL DEFAULT \'\', lat REAL NOT NULL, lng REAL NOT NULL, created_by TEXT NOT NULL, created INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS panel_postings (id INTEGER PRIMARY KEY, panel_id INTEGER NOT NULL, user_login TEXT NOT NULL, posted_on TEXT NOT NULL, note TEXT NOT NULL DEFAULT \'\', created INTEGER NOT NULL);
        CREATE INDEX IF NOT EXISTS panel_postings_panel ON panel_postings(panel_id, posted_on);
        CREATE TABLE IF NOT EXISTS street_runs (id INTEGER PRIMARY KEY, street TEXT NOT NULL, commune TEXT NOT NULL, lat REAL NOT NULL, lng REAL NOT NULL, user_login TEXT NOT NULL, run_on TEXT NOT NULL, note TEXT NOT NULL DEFAULT \'\', created INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS street_misses (id INTEGER PRIMARY KEY, run_id INTEGER NOT NULL, address TEXT NOT NULL);
        CREATE INDEX IF NOT EXISTS street_misses_run ON street_misses(run_id);');
        $pcols=array_column($db->query('PRAGMA table_info(panels)')->fetchAll(),'name');
        if($pcols && !in_array('municipal_id',$pcols,true)) $db->exec('ALTER TABLE panels ADD COLUMN municipal_id TEXT');
        if(!in_array('import_description',$pcols,true)) $db->exec("ALTER TABLE panels ADD COLUMN import_description TEXT NOT NULL DEFAULT ''");
        $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS panels_municipal ON panels(municipal_id) WHERE municipal_id IS NOT NULL AND municipal_id != ''");
        $db->exec('COMMIT');
    } catch(Throwable $ex){$db->exec('ROLLBACK');throw $ex;}
}
function audit(PDO $db,string $actor,string $event,string $target): void {
    $q=$db->prepare('INSERT INTO audit(actor,event,target,created) VALUES(?,?,?,?)');$q->execute([$actor,$event,$target,time()]);
}
function csrf_field(): string {return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';}
function rights_fields(array $u=[]): string {
    $out='';foreach(['map'=>'Consulter la carte','chat'=>'Utiliser la messagerie','admin'=>'Administrer les comptes'] as $k=>$label){$checked=(int)($u[$k]??($k==='admin'?0:1))===1?' checked':'';$out.='<label><input type="checkbox" name="'.$k.'"'.$checked.'> '.e(ct_t($label)).'</label>';}
    return $out;
}
function roles_select(PDO $db): string {
    $out='<label>'.e(ct_t('Préréglage de rôle')).'<select data-role><option value="">'.e(ct_t('Droits individuels')).'</option>';
    foreach($db->query('SELECT * FROM roles ORDER BY name') as $r){$out.='<option data-map="'.(int)$r['map'].'" data-chat="'.(int)$r['chat'].'" data-admin="'.(int)$r['admin'].'">'.e($r['name']).'</option>';}
    return $out.'</select></label>';
}
function messages(PDO $db,array $me): array {
    $rows=array_reverse($db->query('SELECT author,label,body,created FROM messages ORDER BY id DESC LIMIT 100')->fetchAll());
    return array_map(fn($m)=>['label'=>$m['author']==='admin'?ct_t('Administrateur'):$m['label'],'body'=>$m['body'],'created'=>(int)$m['created'],'mine'=>$m['author']===$me['login']],$rows);
}
function field_date(string $d): bool {
    $dt=DateTime::createFromFormat('!Y-m-d',$d);
    return $dt instanceof DateTime && $dt->format('Y-m-d')===$d;
}
function field_point(float $lat,float $lng): bool {
    $b=terrain_config()['bounds'];
    return is_finite($lng)&&is_finite($lat)&&$lng>=$b[0][0]&&$lng<=$b[1][0]&&$lat>=$b[0][1]&&$lat<=$b[1][1];
}
function field_data(PDO $db,array $me): array {
    $panels=[];$municipal=[];
    $sql='SELECT p.id,p.name,p.address,p.import_description,p.lat,p.lng,p.created_by,p.municipal_id,x.posted_on,x.note AS post_note,x.user_login AS posted_by,COALESCE(u.label,x.user_login) AS posted_label
        FROM panels p
        LEFT JOIN panel_postings x ON x.id=(SELECT id FROM panel_postings WHERE panel_id=p.id ORDER BY posted_on DESC,id DESC LIMIT 1)
        LEFT JOIN users u ON u.login=x.user_login
        ORDER BY p.name,p.id';
    foreach($db->query($sql) as $p){
        $row=['id'=>(int)$p['id'],'name'=>$p['name'],'address'=>$p['address'],'import_description'=>$p['import_description'],'lat'=>(float)$p['lat'],'lng'=>(float)$p['lng'],'created_by'=>$p['created_by'],'municipal_id'=>$p['municipal_id']?:null,'mine'=>$p['created_by']===$me['login'],'posted_on'=>$p['posted_on'],'post_note'=>$p['post_note']??'','posted_by'=>$p['posted_by'],'posted_label'=>$p['posted_label']];
        if(!empty($p['municipal_id'])) $municipal[$p['municipal_id']]=$row;
        $panels[]=$row;
    }
    $miss=[];
    foreach($db->query('SELECT run_id,address FROM street_misses ORDER BY id') as $row) $miss[(int)$row['run_id']][]=$row['address'];
    $runs=[];
    foreach($db->query('SELECT r.id,r.street,r.commune,r.lat,r.lng,r.user_login,r.run_on,r.note,COALESCE(u.label,r.user_login) AS user_label FROM street_runs r LEFT JOIN users u ON u.login=r.user_login ORDER BY r.run_on DESC,r.id DESC') as $r){
        $id=(int)$r['id'];
        $runs[]=['id'=>$id,'street'=>$r['street'],'commune'=>$r['commune'],'lat'=>(float)$r['lat'],'lng'=>(float)$r['lng'],'user_login'=>$r['user_login'],'user_label'=>$r['user_label'],'run_on'=>$r['run_on'],'note'=>$r['note'],'misses'=>$miss[$id]??[],'mine'=>$r['user_login']===$me['login']];
    }
    $byStreet = [];
    foreach ($runs as $r) {
        $key = mb_strtolower($r['street']) . '|' . mb_strtolower($r['commune']);
        if (!isset($byStreet[$key])) {
            $byStreet[$key] = [
                'street' => $r['street'],
                'commune' => $r['commune'],
                'last_on' => $r['run_on'],
                'lat' => $r['lat'],
                'lng' => $r['lng'],
            ];
        }
    }
    return ['me'=>$me['login'],'admin'=>(int)$me['admin']===1,'record'=>!empty($me['map']),'panels'=>$panels,'municipal'=>$municipal,'runs'=>$runs,'streets_summary'=>array_values($byStreet)];
}
function field_json(array $payload,int $code=200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function field_fail(string $msg): string {
    if(post('ajax')==='1') field_json(['error'=>ct_t($msg)],400);
    return $msg;
}
function field_ok(PDO $db,array $me,string $flash): never {
    if(post('ajax')==='1') field_json(['ok'=>true,'field'=>field_data($db,$me)]);
    $_SESSION['flash']=$flash;
    redirect('./?admin=1');
}
function field_action(PDO $db,?array $me,string $action): string {
    if(!$me){http_response_code(403);exit(ct_t('Accès interdit.'));}
    $isAdmin=!empty($me['admin']);
    if(in_array($action,['panel_save','panel_post','panel_post_municipal','panel_post_batch','street_run'],true) && empty($me['map'])){http_response_code(403);exit(ct_t('Accès interdit.'));}
    if($action==='panel_save'){
        $name=post('name');$address=post('address');$note=post('note');$date=post('posted_on');
        $lat=is_numeric($_POST['lat']??null)?(float)$_POST['lat']:999.0;
        $lng=is_numeric($_POST['lng']??null)?(float)$_POST['lng']:999.0;
        if($name===''||strlen($name)>120||strlen($address)>200) return field_fail('Nom ou adresse invalide.');
        if(!field_point($lat,$lng)) return field_fail('Ce lieu est en dehors de la zone.');
        if($date!=='' && (!field_date($date)||strlen($note)>500)) return field_fail('Date ou note invalide.');
        if($date==='' && $note!=='') return field_fail('Indique la date du intervention, ou retire la note.');
        cts_field_begin($db,$me);
        try{
            $q=$db->prepare('INSERT INTO panels(name,address,lat,lng,created_by,created) VALUES(?,?,?,?,?,?)');
            $q->execute([$name,$address,$lat,$lng,$me['login'],time()]);
            $id=(int)$db->lastInsertId();
            if($date!==''){$q=$db->prepare('INSERT INTO panel_postings(panel_id,user_login,posted_on,note,created) VALUES(?,?,?,?,?)');$q->execute([$id,$me['login'],$date,$note,time()]);}
            audit($db,$me['login'],'Panneau ajouté',$name);
            $db->exec('COMMIT');
        }catch(Throwable $ex){$db->exec('ROLLBACK');return field_fail('Panneau non enregistré.');}
        field_ok($db,$me,'Panneau enregistré.');
    }
    if($action==='panel_post'){
        $id=(int)post('id');$date=post('posted_on');$note=post('note');
        if(!field_date($date)||strlen($note)>500) return field_fail('Date ou note invalide.');
        $q=$db->prepare('SELECT id FROM panels WHERE id=?');$q->execute([$id]);
        if(!$q->fetch()) return field_fail('Panneau introuvable.');
        cts_field_begin($db,$me);
        try{
        $q=$db->prepare('INSERT INTO panel_postings(panel_id,user_login,posted_on,note,created) VALUES(?,?,?,?,?)');
        $q->execute([$id,$me['login'],$date,$note,time()]);
        audit($db,$me['login'],'Point traité',(string)$id);
            $db->exec('COMMIT');
        }catch(Throwable $ex){$db->exec('ROLLBACK');return field_fail('Enregistrement impossible.');}
        field_ok($db,$me,'Intervention enregistré.');
    }
    
    if($action==='panel_post_municipal'){
        $mid=post('municipal_id');$date=post('posted_on');$note=post('note');
        $name=post('name');$address=post('address');
        $lat=is_numeric($_POST['lat']??null)?(float)$_POST['lat']:999.0;
        $lng=is_numeric($_POST['lng']??null)?(float)$_POST['lng']:999.0;
        if($mid===''||strlen($mid)>64) return field_fail('Panneau municipal invalide.');
        if(!field_date($date)||strlen($note)>500) return field_fail('Date ou note invalide.');
        if($name===''||strlen($name)>120||strlen($address)>200) return field_fail('Adresse invalide.');
        if(!field_point($lat,$lng)) return field_fail('Ce lieu est en dehors de la zone.');
        cts_field_begin($db,$me);
        try{
            $q=$db->prepare('SELECT id FROM panels WHERE municipal_id=?');$q->execute([$mid]);$row=$q->fetch();
            if($row){$id=(int)$row['id'];}
            else{
                $q=$db->prepare('INSERT INTO panels(name,address,lat,lng,created_by,created,municipal_id) VALUES(?,?,?,?,?,?,?)');
                $q->execute([$name,$address,$lat,$lng,$me['login'],time(),$mid]);
                $id=(int)$db->lastInsertId();
            }
            $q=$db->prepare('INSERT INTO panel_postings(panel_id,user_login,posted_on,note,created) VALUES(?,?,?,?,?)');
            $q->execute([$id,$me['login'],$date,$note,time()]);
            audit($db,$me['login'],'Point d’inventaire traité',$mid);
            $db->exec('COMMIT');
        }catch(Throwable $ex){$db->exec('ROLLBACK');return field_fail('Intervention non enregistré.');}
        field_ok($db,$me,'Intervention enregistré.');
    }

    if($action==='panel_post_batch'){
        $points=$_POST['points']??null;
        $date=post('posted_on');
        if(!is_array($points)||!array_is_list($points)||!$points||count($points)>200||!field_date($date)){
            return field_fail('Sélection ou date invalide.');
        }
        foreach($points as $key){
            if(!is_string($key)||!preg_match('/\A(?:point:[1-9][0-9]{0,18}|municipal:[A-Za-z0-9._-]{1,64})\z/',$key)){
                return field_fail('Point de carte invalide.');
            }
        }
        $inventory=[];
        $geojson=file_get_contents(__DIR__.'/../public/assets/panneaux.geojson');
        foreach((json_decode($geojson?:'',true)['features']??[]) as $feature){
            $inventory[$feature['properties']['id']]=$feature;
        }
        cts_field_begin($db,$me);
        try{
            $manual=$db->prepare("SELECT id FROM panels WHERE id=? AND (municipal_id IS NULL OR municipal_id='')");
            $municipal=$db->prepare('SELECT id FROM panels WHERE municipal_id=?');
            $create=$db->prepare('INSERT INTO panels(name,address,lat,lng,created_by,created,municipal_id) VALUES(?,?,?,?,?,?,?)');
            $save=$db->prepare("INSERT INTO panel_postings(panel_id,user_login,posted_on,note,created)
                SELECT ?,?,?,'',? WHERE NOT EXISTS (
                    SELECT 1 FROM panel_postings WHERE panel_id=? AND user_login=? AND posted_on=? AND note=''
                )");
            $now=time();
            foreach(array_unique($points) as $key){
                [$kind,$ref]=explode(':',$key,2);
                if($kind==='point'){
                    $manual->execute([$ref]);
                    $id=$manual->fetchColumn();
                    if(!$id) throw new DomainException('Un point a été supprimé. Recharge la carte.');
                }else{
                    $feature=$inventory[$ref]??null;
                    if(!$feature) throw new DomainException('Un point de l’inventaire est introuvable. Recharge la carte.');
                    $municipal->execute([$ref]);
                    $id=$municipal->fetchColumn();
                    if(!$id){
                        [$lng,$lat]=$feature['geometry']['coordinates'];
                        $place=$feature['properties'];
                        $name=implode(' · ',array_filter([$place['address']?:'Panneau',$place['city']??'']));
                        $address=implode(' — ',array_filter([$place['address'],$place['detail']??'']));
                        $create->execute([$name,$address,$lat,$lng,$me['login'],$now,$ref]);
                        $id=$db->lastInsertId();
                    }
                }
                $save->execute([$id,$me['login'],$date,$now,$id,$me['login'],$date]);
                if($save->rowCount()) audit($db,$me['login'],'Intervention enregistrée via le trajet',$key);
            }
            $db->exec('COMMIT');
        }catch(Throwable $ex){
            $db->exec('ROLLBACK');
            return field_fail($ex instanceof DomainException?$ex->getMessage():'Aucune intervention du trajet n’a été enregistrée.');
        }
        field_ok($db,$me,'Interventions du trajet enregistrées.');
    }

    if($action==='panel_delete'){
        $id=(int)post('id');
        $q=$db->prepare('SELECT created_by,name FROM panels WHERE id=?');$q->execute([$id]);$row=$q->fetch();
        if(!$row) return field_fail('Panneau introuvable.');
        if(!$isAdmin && $row['created_by']!==$me['login']){http_response_code(403);exit(ct_t('Accès interdit.'));}
        $db->prepare('DELETE FROM panel_postings WHERE panel_id=?')->execute([$id]);
        $db->prepare('DELETE FROM panels WHERE id=?')->execute([$id]);
        audit($db,$me['login'],'Panneau supprimé',$row['name']);
        field_ok($db,$me,'Panneau supprimé.');
    }
    if($action==='street_run'){
        $street=post('street');$commune=post('commune');$date=post('run_on');$note=post('note');
        $lat=is_numeric($_POST['lat']??null)?(float)$_POST['lat']:999.0;
        $lng=is_numeric($_POST['lng']??null)?(float)$_POST['lng']:999.0;
        if($street===''||strlen($street)>160||$commune===''||strlen($commune)>120||strlen($note)>500||!field_date($date)) return field_fail('Rue, commune ou date invalide.');
        if(!field_point($lat,$lng)) return field_fail('Ce lieu est en dehors de la zone.');
        $raw=$_POST['miss']??[];
        if(!is_array($raw)) return field_fail('Adresses invalides.');
        $misses=[];
        foreach($raw as $item){
            if(!is_string($item)) return field_fail('Adresses invalides.');
            $item=trim($item);
            if($item==='') continue;
            if(strlen($item)>160) return field_fail('Une adresse inaccessible est trop longue.');
            $misses[]=$item;
            if(count($misses)>40) return field_fail('Trop d’adresses inaccessibles.');
        }
        cts_field_begin($db,$me);
        try{
            $q=$db->prepare('INSERT INTO street_runs(street,commune,lat,lng,user_login,run_on,note,created) VALUES(?,?,?,?,?,?,?,?)');
            $q->execute([$street,$commune,$lat,$lng,$me['login'],$date,$note,time()]);
            $rid=(int)$db->lastInsertId();
            $q=$db->prepare('INSERT INTO street_misses(run_id,address) VALUES(?,?)');
            foreach($misses as $item) $q->execute([$rid,$item]);
            audit($db,$me['login'],'Passage enregistré',$street);
            $db->exec('COMMIT');
        }catch(Throwable $ex){$db->exec('ROLLBACK');return field_fail('Passage non enregistré.');}
        field_ok($db,$me,'Passage enregistré.');
    }
    if($action==='street_run_delete'){
        $id=(int)post('id');
        $q=$db->prepare('SELECT user_login,street FROM street_runs WHERE id=?');$q->execute([$id]);$row=$q->fetch();
        if(!$row) return field_fail('Sortie introuvable.');
        if(!$isAdmin && $row['user_login']!==$me['login']){http_response_code(403);exit(ct_t('Accès interdit.'));}
        $db->prepare('DELETE FROM street_misses WHERE run_id=?')->execute([$id]);
        $db->prepare('DELETE FROM street_runs WHERE id=?')->execute([$id]);
        audit($db,$me['login'],'Passage supprimé',$row['street']);
        field_ok($db,$me,'Passage supprimé.');
    }
    return '';
}
function feature_action(PDO $db,?array $me,string $action): string {
    $map=isset($_POST['map'])?1:0;$admin=isset($_POST['admin'])?1:0;$chat=isset($_POST['chat'])?1:0;
    if(in_array($action,['panel_save','panel_post','panel_post_municipal','panel_post_batch','panel_delete','street_run','street_run_delete'],true)) return field_action($db,$me,$action);
    if($action==='send') {http_response_code(410);exit(e(ct_secure_legacy_error()));}
    if($action==='join') {
        if($me)return 'Déconnecte-toi avant d’utiliser une invitation.';
        $token=post('invite_token');$pass=is_string($_POST['password']??null)?$_POST['password']:'';
        if(!preg_match('/^[a-f0-9]{64}$/D',$token)||strlen($pass)<12||strlen($pass)>72)return 'Invitation ou mot de passe invalide.';
        $db->exec('BEGIN IMMEDIATE');try{$q=$db->prepare('SELECT * FROM invitations WHERE token=? AND expires>?');$q->execute([hash('sha256',$token),time()]);$i=$q->fetch();if(!$i){$db->exec('ROLLBACK');return 'Invitation expirée ou déjà utilisée.';}$q=$db->prepare('INSERT INTO users(login,label,password,map,admin,enabled,chat) VALUES(?,?,?,?,?,1,?)');$q->execute([$i['login'],$i['label'],password_hash($pass,PASSWORD_DEFAULT),$i['map'],$i['admin'],$i['chat']]);$q=$db->prepare('DELETE FROM invitations WHERE token=?');$q->execute([$i['token']]);audit($db,$i['login'],'Invitation utilisée',$i['login']);$db->exec('COMMIT');$_SESSION['flash']='Compte créé. Connecte-toi avec ton identifiant : '.$i['login'];redirect();}catch(Throwable $ex){$db->exec('ROLLBACK');return 'Impossible d’activer cette invitation.';}
    }
    if(in_array($action,['role','invite','revoke_invite'],true)) {
        if(!$me||!$me['admin']){http_response_code(403);exit(ct_t('Accès interdit.'));}
        if($action==='role'){$name=post('role_name');if($name===''||strlen($name)>80)return 'Nom de rôle invalide.';$q=$db->prepare('INSERT INTO roles(name,map,admin,chat) VALUES(?,?,?,?) ON CONFLICT(name) DO UPDATE SET map=excluded.map,admin=excluded.admin,chat=excluded.chat');$q->execute([$name,$map,$admin,$chat]);audit($db,$me['login'],'Préréglage de rôle enregistré',$name);$_SESSION['flash']='Rôle enregistré.';redirect('./?admin=1');}
        if($action==='revoke_invite'){$q=$db->prepare('DELETE FROM invitations WHERE login=?');$q->execute([post('login')]);audit($db,$me['login'],'Invitation révoquée',post('login'));redirect('./?admin=1');}
        $login=strtolower(post('login'));$label=post('label');if($login==='admin'||!preg_match('/^[a-z0-9][a-z0-9._-]{2,31}$/D',$login)||$label===''||strlen($label)>120)return 'Nom ou identifiant invalide.';
        $q=$db->prepare('SELECT count(*) FROM users WHERE login=?');$q->execute([$login]);if($q->fetchColumn())return 'Cet identifiant existe déjà.';
        $token=bin2hex(random_bytes(32));$db->exec('BEGIN IMMEDIATE');try{$q=$db->prepare('DELETE FROM invitations WHERE login=? OR expires<?');$q->execute([$login,time()]);$q=$db->prepare('INSERT INTO invitations VALUES(?,?,?,?,?,?,?)');$q->execute([hash('sha256',$token),$login,$label,$map,$admin,$chat,time()+86400]);audit($db,$me['login'],'Invitation créée',$login);$db->exec('COMMIT');}catch(Throwable $ex){$db->exec('ROLLBACK');return 'Invitation non créée.';}
        $_SESSION['new_invite']='./?join=1#'.$token;redirect('./?admin=1');
    }
    return '';
}



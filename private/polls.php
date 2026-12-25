<?php
declare(strict_types=1);
// Availability polls are private to authorized accounts; no calendar integration.
function ctp_migrate(PDO $db): void {
 $db->exec("CREATE TABLE IF NOT EXISTS ct_polls(id INTEGER PRIMARY KEY,title TEXT NOT NULL,kind TEXT NOT NULL,description TEXT NOT NULL,timezone TEXT NOT NULL,duration INTEGER NOT NULL DEFAULT 0,author TEXT NOT NULL,created INTEGER NOT NULL,closed INTEGER NOT NULL DEFAULT 0,chosen_slot INTEGER);
 CREATE TABLE IF NOT EXISTS ct_poll_slots(id INTEGER PRIMARY KEY,poll_id INTEGER NOT NULL,start_at TEXT NOT NULL,UNIQUE(poll_id,start_at));
 CREATE INDEX IF NOT EXISTS ct_poll_slots_poll ON ct_poll_slots(poll_id);
 CREATE TABLE IF NOT EXISTS ct_poll_votes(poll_id INTEGER NOT NULL,slot_id INTEGER NOT NULL,login TEXT NOT NULL,choice TEXT NOT NULL CHECK(choice IN ('yes','maybe','no')),PRIMARY KEY(slot_id,login));
 CREATE INDEX IF NOT EXISTS ct_poll_votes_poll ON ct_poll_votes(poll_id,login)");
}
function ctp_allowed(PDO $db,array $me): bool {return ctw_allowed($db,$me,'polls');}
function ctp_create_allowed(array $me): bool {return ctw_record($me);}
function ctp_get(PDO $db,int $id): ?array {$q=$db->prepare('SELECT * FROM ct_polls WHERE id=?');$q->execute([$id]);return $q->fetch()?:null;}
function ctp_manage(array $me,array $poll): bool {return !empty($me['admin'])||$poll['author']===$me['login'];}
function ctp_types(): array {return ['points'=>ctw('Intervention sur des points','Point activity'),'streets'=>ctw('Passage dans les rues','Street activity'),'other'=>ctw('Autre action','Other activity')];}
function ctp_slots(array $raw,string $tz): array {
 if(count($raw)>12)throw new RuntimeException(ctw('12 créneaux au maximum.','Up to 12 time slots.'));
 if(!in_array($tz,DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),true)&&$tz!=='UTC')throw new RuntimeException(ctw('Fuseau horaire invalide.','Invalid time zone.'));
 $zone=new DateTimeZone($tz);$valid=[];
 foreach($raw as $v){if(!is_string($v))throw new RuntimeException('Invalid slot');$v=trim($v);if($v==='')continue;
  $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$v,$zone);
  if(!$date||$date->format('Y-m-d\TH:i')!==$v||(int)$date->format('Y')<2020||(int)$date->format('Y')>2100)throw new RuntimeException(ctw('Date ou heure invalide.','Invalid date or time.'));
  $valid[$v]=true;
 }
 $slots=array_keys($valid);sort($slots);if(count($slots)<2)throw new RuntimeException(ctw('Propose au moins deux créneaux différents.','Offer at least two distinct time slots.'));return $slots;
}
function ctp_counts(PDO $db,int $poll,string $login): array {
 $q=$db->prepare("SELECT s.id,s.start_at,SUM(CASE WHEN v.choice='yes' THEN 1 ELSE 0 END) AS yes_count,SUM(CASE WHEN v.choice='maybe' THEN 1 ELSE 0 END) AS maybe_count,SUM(CASE WHEN v.choice='no' THEN 1 ELSE 0 END) AS no_count,MAX(CASE WHEN v.login=? THEN v.choice ELSE NULL END) AS own FROM ct_poll_slots s LEFT JOIN ct_poll_votes v ON v.slot_id=s.id AND v.poll_id=s.poll_id WHERE s.poll_id=? GROUP BY s.id,s.start_at ORDER BY s.start_at,s.id");
 $q->execute([$login,$poll]);return $q->fetchAll();
}
function ctp_action(PDO $db,array $me,string $action): never {
 $id=max(0,(int)post('poll_id'));$back='./?polls=1'.($id?'&id='.$id:'');
 if(!ctp_allowed($db,$me)){http_response_code(403);exit;}
 try {
  $db->exec('BEGIN IMMEDIATE');
  if($action==='poll_create'){
   if(!ctp_create_allowed($me))throw new RuntimeException(ctw('Création non autorisée.','Creation not authorized.'));
   $kind=post('kind');if(!isset(ctp_types()[$kind]))throw new RuntimeException(ctw('Type invalide.','Invalid activity type.'));
   $title=ctw_text('title',100);$desc=ctw_text('description',1000,false);$tz=ctw_text('timezone',80);
   $duration=ctw_numeric('duration',0,1440);if($duration!==(float)(int)$duration)throw new RuntimeException(ctw('Durée invalide.','Invalid duration.'));
   $slots=ctp_slots(is_array($_POST['slots']??null)?$_POST['slots']:[],$tz);
   $db->prepare('INSERT INTO ct_polls(title,kind,description,timezone,duration,author,created) VALUES(?,?,?,?,?,?,?)')->execute([$title,$kind,$desc,$tz,(int)$duration,$me['login'],time()]);
   $id=(int)$db->lastInsertId();$q=$db->prepare('INSERT INTO ct_poll_slots(poll_id,start_at) VALUES(?,?)');foreach($slots as $slot)$q->execute([$id,$slot]);$back='./?polls=1&id='.$id;
  }else{
   $poll=ctp_get($db,$id);if(!$poll)throw new RuntimeException(ctw('Sondage introuvable.','Poll not found.'));
   if($action==='poll_vote'){
    if($poll['closed'])throw new RuntimeException(ctw('Ce sondage est clôturé.','This poll is closed.'));
    $raw=$_POST['choice']??[];if(!is_array($raw)||count($raw)>12)throw new RuntimeException(ctw('Réponses invalides.','Invalid answers.'));
    $q=$db->prepare('SELECT id FROM ct_poll_slots WHERE poll_id=?');$q->execute([$id]);$valid=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
    foreach($raw as $slot=>$choice)if(!ctype_digit((string)$slot)||!in_array((int)$slot,$valid,true)||!in_array($choice,['','yes','maybe','no'],true))throw new RuntimeException(ctw('Réponses invalides.','Invalid answers.'));
    $db->prepare('DELETE FROM ct_poll_votes WHERE poll_id=? AND login=?')->execute([$id,$me['login']]);$q=$db->prepare('INSERT INTO ct_poll_votes VALUES(?,?,?,?)');
    foreach($raw as $slot=>$choice)if($choice!=='')$q->execute([$id,(int)$slot,$me['login'],$choice]);
   }elseif($action==='poll_close'||$action==='poll_reopen'){
    if(!ctp_manage($me,$poll))throw new RuntimeException(ctw('Action non autorisée.','Action not authorized.'));
    $chosen=max(0,(int)post('chosen_slot'));if($chosen){$q=$db->prepare('SELECT 1 FROM ct_poll_slots WHERE poll_id=? AND id=?');$q->execute([$id,$chosen]);if(!$q->fetchColumn())throw new RuntimeException(ctw('Créneau invalide.','Invalid time slot.'));}
    $db->prepare('UPDATE ct_polls SET closed=?,chosen_slot=? WHERE id=?')->execute([$action==='poll_close'?1:0,$action==='poll_close'&&$chosen?$chosen:null,$id]);
   }else throw new RuntimeException(ctw('Action inconnue.','Unknown action.'));
  }
  $db->exec('COMMIT');$_SESSION['ctp_notice']=ctw('Sondage enregistré.','Poll saved.');
 }catch(Throwable $e){try{$db->exec('ROLLBACK');}catch(Throwable $ignored){}$_SESSION['ctp_error']=$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():ctw('Impossible d’enregistrer le sondage.','Unable to save the poll.');}
 redirect($back);
}
function ctp_label(string $value): string {return e($value);}
function ctp_slot_label(string $s,int $duration,string $timezone): string {
 $d=new DateTimeImmutable($s,new DateTimeZone($timezone));$fmt=ctw('d/m/Y à H\hi','Y-m-d H:i');$out=$d->format($fmt);
 if($duration>0)$out.=' – '.$d->modify('+'.$duration.' minutes')->format($d->modify('+'.$duration.' minutes')->format('Y-m-d')===$d->format('Y-m-d')?'H:i':$fmt);
 return $out;
}

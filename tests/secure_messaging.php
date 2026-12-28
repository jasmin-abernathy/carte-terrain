<?php
declare(strict_types=1);
require __DIR__.'/../private/workspace.php';
require __DIR__.'/../private/secure_messaging.php';
function ensure(bool $condition,string $message): void {if(!$condition)throw new RuntimeException($message);}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec("CREATE TABLE ct_settings(key TEXT PRIMARY KEY,value TEXT NOT NULL); CREATE TABLE ct_notify_tokens(token_hash TEXT); CREATE TABLE messages(id INTEGER PRIMARY KEY,body TEXT NOT NULL); CREATE TABLE ct_thread_messages(id INTEGER PRIMARY KEY,body TEXT NOT NULL,document_id INTEGER,point_lat REAL,point_lng REAL); INSERT INTO messages VALUES(1,'synthetic private message'); INSERT INTO ct_thread_messages VALUES(1,'synthetic thread body',42,49.12,6.17); INSERT INTO ct_notify_tokens VALUES('test');");
$config=['secret'=>str_repeat('synthetic-key-',4)];
ct_secure_migrate($db,$config);
$r=$db->query('SELECT * FROM messages')->fetch();$thread=$db->query('SELECT * FROM ct_thread_messages')->fetch();
ensure(str_starts_with($r['body'],'CT-ARCHIVE-1:'),'stored format');
ensure(!str_contains($r['body'],'synthetic private message'),'plaintext still present');
ensure(ct_secure_payload($r,'messages',$config)['body']==='synthetic private message','general decryption');
$p=ct_secure_payload($thread,'ct_thread_messages',$config);
ensure($p['body']==='synthetic thread body'&&$p['document_id']===42&&(float)$p['point_lat']===49.12,'thread metadata');
ensure($thread['document_id']===null&&$thread['point_lat']===null&&$thread['point_lng']===null,'metadata remains clear');
ensure((int)$db->query('SELECT count(*) FROM ct_notify_tokens')->fetchColumn()===0,'old tokens revoked');
ct_secure_migrate($db,$config);ensure($db->query('SELECT body FROM messages')->fetchColumn()===$r['body'],'idempotence');
try{$db->exec("INSERT INTO messages VALUES(2,'new cleartext')");throw new RuntimeException('clear write accepted');}catch(PDOException $e){}
try{$db->exec("UPDATE ct_thread_messages SET body='new cleartext' WHERE id=1");throw new RuntimeException('clear update accepted');}catch(PDOException $e){}
$failed=false;try{ct_secure_open($r['body'],ct_secure_key($config),'messages:2');}catch(RuntimeException $e){$failed=true;}ensure($failed,'record binding missing');
$group='https://simplex.chat/contact#/?v=2-4&smp='.rawurlencode('smp://example.invalid/test').'&data='.rawurlencode(json_encode(['type'=>'group','groupLinkId'=>'synthetic']));
ensure(ct_secure_group_link($group)===$group,'valid group link rejected');
ensure(ct_secure_group_link(str_replace('simplex.chat','evil.invalid',$group))===null,'foreign link accepted');
ensure(ct_secure_group_link(str_replace('https://','javascript:',$group))===null,'unsafe scheme accepted');
ensure(ct_secure_group_link('https://simplex.chat/contact#/?smp=smp%3A%2F%2Ftest')===null,'non-group accepted');
ensure(ct_secure_native_app('Mozilla/5.0 CarteTerrainAndroid/1.3.0')===true,'native 1.3 rejected');
ensure(ct_secure_native_app('CarteTerrainAndroid/1.4.2 Extra')===true,'later native rejected');
ensure(ct_secure_native_app('CarteTerrainAndroid/1.2.0')===false,'old shell treated as engine');
$owner=hash('sha256','synthetic-owner');
ensure(ct_secure_reservation_owner($owner.':'.(time()+900),time())===$owner,'active reservation lost');
ensure(ct_secure_reservation_owner($owner.':'.(time()-5),time())==='','expired reservation kept');
ensure(ct_secure_reservation_owner($owner,time())==='','unstamped reservation kept');
$view=file_get_contents(__DIR__.'/../private/secure_messaging_view.php');
ensure(is_string($view)&&!str_contains($view,'simplex.chat')&&!str_contains($view,'verger.lepotager.org'),'external messenger promo remains');
ensure(str_contains($view,"Créer l’espace messagerie"),'creation button missing');
ensure(ct_secure_reservation_owner($owner.':100',100)==='','reservation must expire at deadline');
ensure(str_contains($view,'Rejoindre / ouvrir la messagerie'),'join button missing');
// Browser messaging stays in the web interface and opens the existing pairing dialog.
require __DIR__.'/../private/secure_messaging_view.php';
function e(string $s): string {return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
$_SERVER['HTTP_USER_AGENT']='Mozilla/5.0 (Android)';
$_SESSION=[];
ob_start();ct_secure_view($db,['admin'=>1]);$html=ob_get_clean();
ensure(str_contains($html,'disponible uniquement'),'web-only explanation missing');
ensure(str_contains($html,'data-android-connect')&&str_contains($html,'aria-controls="android-dialog"'),'shared pairing button missing');
ensure(!str_contains($html,CT_APP_PAGE)&&!str_contains($html,'ct_native_chat='),'browser must not leave the messaging page');
$_SERVER['HTTP_USER_AGENT']='CarteTerrainAndroid/1.3.0';
ob_start();ct_secure_view($db,['admin'=>1]);$html=ob_get_clean();
ensure(str_contains($html,'ct_native_chat=create')&&!str_contains($html,'data-android-connect'),'native create button changed');
$index=file_get_contents(__DIR__.'/../public/index.php');
ensure(str_contains($index,'id="android-dialog"')&&str_contains($index,"\$isAndroidApp&&!\$nativeMessaging?CT_APP_PAGE:'./?chat=1'"),'browser navigation or shared dialog missing');
$app=file_get_contents(__DIR__.'/../public/assets/app.js');
ensure(str_contains($app,"querySelectorAll('[data-android-connect]')")&&str_contains($app,'androidDialog.showModal()'),'shared dialog handler missing');
echo "Secure archive and group-link checks passed\n";

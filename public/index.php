<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/private/i18n.php';
ct_set_preference();
$isAndroidApp = strpos($_SERVER['HTTP_USER_AGENT'] ?? '', 'CarteTerrainAndroid/') !== false;
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
require_once dirname(__DIR__).'/private/map_config.php';
$mapConfig=terrain_config();
$origins=terrain_origins();
header('Content-Security-Policy: default-src \'self\'; script-src \'self\' https://unpkg.com; style-src \'self\' https://unpkg.com \'unsafe-inline\'; img-src \'self\' data: blob: ' . $origins . '; connect-src \'self\' https://data.geopf.fr ' . $origins . '; worker-src \'self\' blob:; font-src \'self\' data: ' . $origins . '; object-src \'none\'; base-uri \'self\'; frame-ancestors \'none\'; form-action \'self\'');
$path = dirname(__DIR__).'/private/config.php';
$config = is_file($path) ? require $path : [];
$ready = is_array($config) && !empty($config['password_hash']) && strlen($config['secret'] ?? '') >= 32;
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', '2592000');
require_once dirname(__DIR__).'/private/features.php';
require_once dirname(__DIR__).'/private/geo_import.php';
require_once dirname(__DIR__).'/private/workspace.php';
require_once dirname(__DIR__).'/private/polls.php';
require_once dirname(__DIR__).'/private/mfa.php';
require_once dirname(__DIR__).'/private/sync.php';
require_once dirname(__DIR__).'/private/extra_sync.php';
require_once dirname(__DIR__).'/private/native_notify.php';
require_once dirname(__DIR__).'/private/backup_download.php';
require_once dirname(__DIR__).'/private/secure_messaging.php';
require_once dirname(__DIR__).'/private/secure_messaging_view.php';
session_name('CARTETERRAINSESSID');
$sessionDir=dirname(__DIR__).'/private/sessions';
if (!is_dir($sessionDir)) @mkdir($sessionDir,0700,true);
if (is_dir($sessionDir) && is_writable($sessionDir)) session_save_path($sessionDir);
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
if (!empty($_SESSION['last']) && (time() - $_SESSION['last'] > (!empty($_SESSION['remember']) ? 2592000 : 3600) || time() > ($_SESSION['expires'] ?? 0))) unset($_SESSION['user']);
function e(string $s): string {return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');}
function post(string $key): string {return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';}
function redirect(string $url='./'): never {header('Location: '.$url); exit;}
$error=''; $message=''; $me=null; $db=null;
if ($ready) {
    $db = new PDO('sqlite:'.dirname(__DIR__).'/private/auth.sqlite', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA busy_timeout=5000; CREATE TABLE IF NOT EXISTS attempts (id TEXT NOT NULL, created INTEGER NOT NULL); CREATE INDEX IF NOT EXISTS attempts_id ON attempts(id, created); CREATE TABLE IF NOT EXISTS users (login TEXT PRIMARY KEY, label TEXT NOT NULL, password TEXT NOT NULL, map INTEGER NOT NULL DEFAULT 1, admin INTEGER NOT NULL DEFAULT 0, enabled INTEGER NOT NULL DEFAULT 1)');
    migrate_features($db);ctgi_migrate($db);
    ctw_migrate($db);ctp_migrate($db);ctm_migrate($db);cts_migrate($db);ctn_migrate($db);ct_secure_migrate($db,$config);
    if(isset($_GET['ct_native_poll']))ctn_poll($db,$config);
    if (($_SESSION['user'] ?? '') === 'admin') $me=['login'=>'admin','label'=>'Administrateur','map'=>1,'admin'=>1,'chat'=>1,'password'=>$config['password_hash']];
    elseif (!empty($_SESSION['user'])) { $q=$db->prepare('SELECT login,label,map,admin,chat,password FROM users WHERE login=? AND enabled=1'); $q->execute([$_SESSION['user']]); $me=$q->fetch() ?: null; }
    if ($me && !hash_equals(hash_hmac('sha256',$me['password'],$config['secret']), (string)($_SESSION['credential']??''))) {unset($_SESSION['user']); $me=null;}
    if($me){$mfa=ctm_row($db,$me['login']);if($mfa&&!hash_equals($mfa['epoch'],(string)($_SESSION['ctm_epoch']??''))){unset($_SESSION['user']);$me=null;}}
    if ($me && !isset($_GET['message_feed'])&&!isset($_GET['ct_unread'])) $_SESSION['last']=time();
    if(isset($_GET['ct_native_messaging']))ct_secure_native_registry($db,$me,$config);
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!hash_equals($_SESSION['csrf'], post('csrf'))) {http_response_code(403); exit(ct_t('Requête expirée.'));}
        $action=post('action');
        if(in_array($action,['geo_preview','geo_commit'],true))ctgi_action($db,$me,$action);
        if($action==='secure_group_set'){if(!$me){http_response_code(403);exit;}ct_secure_group_action($db,$me);}
        if(in_array($action,['send','ct_message','ct_room','ct_dm','ct_pin'],true)){http_response_code(410);exit(e(ct_secure_legacy_error()));}
        if($action==='backup_prepare'){
            if(!$me){http_response_code(403);exit;}
            $now=time();$pass=is_string($_POST['password']??null)?$_POST['password']:'';
            unset($_SESSION['backup_until'],$_SESSION['backup_login']);
            if($now < (int)($_SESSION['backup_check_after']??0)){
                $_SESSION['ct_error']=ctw('Patiente quelques secondes avant de réessayer.','Wait a few seconds before trying again.');
            }else{
                $_SESSION['backup_check_after']=$now+5;
                if(strlen($pass)<=256 && password_verify($pass,$me['password'])){
                    $_SESSION['backup_until']=$now+300;$_SESSION['backup_login']=$me['login'];
                }else{$_SESSION['ct_error']=ctw('Mot de passe incorrect.','Incorrect password.');}
            }
            redirect('./?tools=1&tab=settings#local-backups');
        }
        if(str_starts_with($action,'poll_')){if(!$me){http_response_code(403);exit;}ctp_action($db,$me,$action);}
        if($action==='native_notify_create'){cts_json(['error'=>ct_secure_legacy_error()],410);}
        if($action==='native_notify_disable'){if(!$me)cts_json(['error'=>'Forbidden'],403);$db->prepare('DELETE FROM ct_notify_tokens WHERE login=?')->execute([$me['login']]);cts_json(['ok'=>true]);}
        if(str_starts_with($action,'mfa_')){if(!$me){http_response_code(403);exit;}ctm_action($db,$me,$config,$action);}
        if($action==='sync_workspace'){if(!$me)cts_json(['error'=>'Sign in required'],403);cts_workspace($db,$me);}
        if($action==='sync_note'){if(!$me)cts_json(['error'=>'Sign in required'],403);cts_note($db,$me);}
        if(str_starts_with($action,'ct_')){if(!$me){http_response_code(403);exit;}ctw_action($db,$me,$action);}
        if ($action==='logout') {if($me)$db->prepare('DELETE FROM ct_notify_tokens WHERE login=?')->execute([$me['login']]);$_SESSION=[];session_destroy();setcookie(session_name(),'', ['expires'=>1,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);redirect();}
        if(in_array($action,['send','join','role','invite','revoke_invite','panel_save','panel_post','panel_post_municipal','panel_post_batch','panel_delete','street_run','street_run_delete'],true)) $error=feature_action($db,$me,$action);
        if ($action==='login' && !$me) {
            $id=hash_hmac('sha256',$_SERVER['REMOTE_ADDR']??'unknown',$config['secret']);$now=time();
            $db->exec('BEGIN IMMEDIATE');
            $q=$db->prepare('DELETE FROM attempts WHERE created < ?');$q->execute([$now-900]);
            $q=$db->prepare('SELECT count(*) FROM attempts WHERE id=?');$q->execute([$id]);$limited=(int)$q->fetchColumn()>=8;
            if(!$limited){$q=$db->prepare('INSERT INTO attempts VALUES (?,?)');$q->execute([$id,$now]);}$db->exec('COMMIT');
            $login=strtolower(post('login'));$pass=is_string($_POST['password']??null)?$_POST['password']:'';$hash=$config['password_hash'];$exists=$login==='admin';
            if($login!=='admin'){$q=$db->prepare('SELECT password FROM users WHERE login=? AND enabled=1');$q->execute([$login]);$h=$q->fetchColumn();$exists=is_string($h);if($exists)$hash=$h;}
            if(!$limited && strlen($pass)<=256 && password_verify($pass,$hash) && $exists && ctm_verify($db,$login,post('otp'),$config['secret'])){session_regenerate_id(true);$_SESSION=['user'=>$login,'last'=>$now,'csrf'=>bin2hex(random_bytes(32)),'credential'=>hash_hmac('sha256',$hash,$config['secret']),'remember'=>isset($_POST['remember']),'expires'=>$now+(isset($_POST['remember'])?2592000:43200)];if($mfa=ctm_row($db,$login))$_SESSION['ctm_epoch']=$mfa['epoch'];if(isset($_POST['remember']))setcookie(session_name(),session_id(),['expires'=>$now+2592000,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);redirect(ctm_offer($db,$login)?'./?tools=1&tab=security&offer=1':'./');}
            $error=$limited?'Trop de tentatives. Réessaie dans 15 minutes.':'Identifiant, mot de passe ou code de sécurité incorrect.';
        }
        if (in_array($action,['create','update'],true)) {
            if (!$me || !$me['admin']) {http_response_code(403);exit(ct_t('Accès interdit.'));}
            $login=strtolower(post('login'));$label=post('label');$pass=is_string($_POST['password']??null)?$_POST['password']:'';
            $map=isset($_POST['map'])?1:0;$admin=isset($_POST['admin'])?1:0;$enabled=isset($_POST['enabled'])?1:0;$chat=isset($_POST['chat'])?1:0;
            if ($login==='admin' || !preg_match('/^[a-z0-9][a-z0-9._-]{2,31}$/D',$login) || $label==='' || strlen($label)>120 || ($pass!=='' && (strlen($pass)<12 || strlen($pass)>72))) $error='Nom, identifiant ou mot de passe invalide (12 à 72 octets).';
            elseif($action==='create' && $pass==='')$error='Un mot de passe est requis.';
            elseif($action==='update' && $login===$me['login'] && (!$admin || !$enabled))$error='Tu ne peux pas retirer ton propre droit administrateur.';
            else {
                try {
                    if($action==='create'){$q=$db->prepare('INSERT INTO users(login,label,password,map,admin,enabled,chat) VALUES (?,?,?,?,?,?,?)');$q->execute([$login,$label,password_hash($pass,PASSWORD_DEFAULT),$map,$admin,$enabled,$chat]);}
                    elseif($pass===''){$q=$db->prepare('UPDATE users SET label=?,map=?,admin=?,enabled=?,chat=? WHERE login=?');$q->execute([$label,$map,$admin,$enabled,$chat,$login]);}
                    else{$q=$db->prepare('UPDATE users SET label=?,password=?,map=?,admin=?,enabled=?,chat=? WHERE login=?');$q->execute([$label,password_hash($pass,PASSWORD_DEFAULT),$map,$admin,$enabled,$chat,$login]);}
                    audit($db,$me['login'],$action==='create'?'Compte créé':'Compte modifié',$login);$_SESSION['flash']='Compte enregistré.';redirect('./?admin=1');
                }catch(PDOException $ex){$error='Impossible d’enregistrer ce compte. Vérifie que l’identifiant est unique.';}
            }
        }
    }
}
$message=(string)($_SESSION['flash']??'');unset($_SESSION['flash']);
if(isset($_GET['backup_download'])){$scope=is_string($_GET['backup_download'])?$_GET['backup_download']:'';if(($_SERVER['REQUEST_METHOD']??'')!=='GET'||!$db||!$me||!in_array($scope,['personal','full'],true)){http_response_code(403);exit;}ctb_download($db,$me,$isAndroidApp||isset($_GET['mobile']),$scope);}
if(isset($_GET['ct_download'])){if(!$me||!in_array($_GET['ct_download'],['doc','photo'],true)){http_response_code(403);exit;}ctw_download($db,$me,$_GET['ct_download'],(int)($_GET['id']??0));}
if(isset($_GET['ct_csv'])){if(!$me){http_response_code(403);exit;}ctw_csv($db,$me);}
if(isset($_GET['ct_unread'])){if(!$me||!ctw_allowed($db,$me,'chat'))cts_json(['error'=>'Forbidden'],403);cts_json(['unread'=>0,'latest'=>0]);}
if(isset($_GET['ct_map'])){if(!$me||!ctw_allowed($db,$me,'field')){http_response_code(403);exit;}header('Content-Type: application/json; charset=utf-8');echo json_encode(ctw_map_data($db,$me),JSON_INVALID_UTF8_SUBSTITUTE);exit;}
$hasTools=false;if($me){$hasTools=true;foreach(ctw_modules() as $key=>$name)if(ctw_allowed($db,$me,$key))$hasTools=true;}
$pollPage=$me&&ctp_allowed($db,$me)&&isset($_GET['polls']);
$mapView=is_string($_GET['view']??null)&&in_array($_GET['view'],['overview','points','streets'],true)?$_GET['view']:'overview';
if($me&&isset($_GET['polls'])&&!$pollPage){http_response_code(403);exit;}
$toolsPage=!$pollPage&&$me&&$hasTools&&isset($_GET['tools']);
if(isset($_GET['message_feed'])){if(!$me||!ctw_allowed($db,$me,'chat')){http_response_code(403);exit;}cts_json(['error'=>ct_secure_legacy_error()],410);}
if(isset($_GET['geo_imported'])){if(!$me||empty($me['map']))ctgi_response(['error'=>'Forbidden'],403);ctgi_response(ctgi_collection($db));}
if(isset($_GET['field'])){if(!$me||!$me['map']){http_response_code(403);exit;}header('Content-Type: application/json; charset=utf-8');echo json_encode(field_data($db,$me),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
$nativeMessaging=ct_secure_native_app($_SERVER['HTTP_USER_AGENT']??'');
if($isAndroidApp&&!$nativeMessaging&&($me&&ctw_allowed($db,$me,'chat'))&&(isset($_GET['chat'])||isset($_GET['ct_native_chat']))){
    redirect(CT_APP_PAGE);
}
if($me&&ctw_allowed($db,$me,'chat')&&isset($_GET['ct_native_chat'])){
    // The WebView handles a tap on the launch link. A direct load returns to Messages.
    redirect('./?chat=1');
}
$chatPage=!$pollPage&&!$toolsPage&&$me&&ctw_allowed($db,$me,'chat')&&(isset($_GET['chat'])||(!$me['map']&&!$me['admin']));
$adminPage=!$pollPage&&!$toolsPage && $me && $me['admin'] && (isset($_GET['admin']) || (!$me['map']&&!$chatPage));
$showMap=!$pollPage&&!$toolsPage && $me && $me['map'] && !$adminPage && !$chatPage;
if ($showMap && isset($_GET['inventaire'])) { require dirname(__DIR__).'/private/inventaire.php'; exit; }
?><!doctype html>
<html data-generic="1" lang="<?=e(ct_lang())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#172e2a"><title><?=e($mapConfig['title'])?></title><link rel="icon" type="image/png" sizes="72x72" href="assets/favicon-map.png"><link rel="manifest" href="manifest.webmanifest"><link rel="stylesheet" href="assets/app.css?v=26"><link rel="stylesheet" href="assets/boitage.css?v=5"><script defer src="assets/i18n.php?v=2"></script><script defer src="assets/app.js?v=7"></script><?php if ($showMap): ?><link rel="stylesheet" crossorigin="anonymous" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css"><script defer crossorigin="anonymous" src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js"></script><script defer src="assets/map-config.php"></script><script defer src="assets/map-attribution.js?v=2"></script><script defer src="assets/street-selection.js?v=2"></script><script defer src="assets/inventory-fallback.js?v=7"></script><script defer src="assets/workspace-map.js?v=2"></script><script defer src="assets/geo-import.js?v=1"></script><script defer src="assets/map.js?v=<?=e((string)filemtime(__DIR__ . '/assets/map.js'))?>"></script><script defer src="assets/boitage.js?v=7"></script><?php endif; ?><link rel="stylesheet" href="assets/workspace.css?v=8"><script defer src="assets/workspace.js?v=2"></script><script defer src="assets/sync.js?v=7"></script><?php if($pollPage):?><script defer src="assets/polls.js?v=1"></script><?php endif;?></head>
<body data-map-view="<?=e($showMap?$mapView:($pollPage?'polls':'other'))?>"><?php if (!$me): ?><main class="login"><div class="login-card"><span class="brand-mark" aria-hidden="true">⌖</span><h1><?=e($mapConfig['title'])?></h1><p><?=e(ct_t('Espace privé'))?></p><?=ct_language_links()?><?php if (!$isAndroidApp): ?><button type="button" class="android-connect" data-android-connect><?=e(ct_t('Application Android'))?></button><?php endif; ?><?php if (!$ready): ?><p role="alert"><?=e(ct_t('L\'accès n\'a pas encore été configuré par l\'administrateur.'))?></p><?php elseif(isset($_GET['join'])): ?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="join"><label><?=e(ct_t('Code d’invitation'))?><input name="invite_token" required maxlength="64" autocomplete="off"></label><label><?=e(ct_t('Choisis ton mot de passe'))?><input name="password" required type="password" minlength="12" maxlength="72" autocomplete="new-password"></label><?php if($error):?><p role="alert" class="error"><?=e(ct_t($error))?></p><?php endif;?><button><?=e(ct_t('Activer mon compte'))?></button></form><?php else: ?><?php if($message):?><p role="status"><?=e(ct_t($message))?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="login"><label for="login"><?=e(ct_t('Identifiant'))?></label><input id="login" name="login" autocomplete="username" required maxlength="32"><label for="password"><?=e(ct_t('Mot de passe'))?></label><input id="password" name="password" type="password" autocomplete="current-password" required maxlength="256"><label for="otp"><?=e(ctw('Code de sécurité (si 2FA activée)','Security code (if 2FA enabled)'))?></label><input id="otp" name="otp" maxlength="24" autocomplete="one-time-code"><?php if($error): ?><p role="alert" class="error"><?=e(ct_t($error))?></p><?php endif; ?><label class="remember"><input type="checkbox" name="remember"> <?=e(ct_t('Rester connecté (30 jours)'))?></label><button type="submit"><?=e(ct_t('Se connecter'))?></button></form><?php endif;?></div></main><?php else: ?><header class="bar site-header">
  <h1><span class="brand-mark" aria-hidden="true">⌖</span> <?=e($mapConfig['title'])?></h1>
  <?php if($me['map']): ?>
  <button type="button" id="map-help-open" aria-label="<?=e(ct_t('Aide de la carte'))?>" aria-haspopup="dialog" aria-controls="map-help" title="<?=e(ct_t('Aide de la carte'))?>">
    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
      <circle cx="12" cy="12" r="9.5"/>
      <path d="M9.3 9a2.7 2.7 0 0 1 5.4 0c0 1.8-2.7 2.1-2.7 3.8"/>
      <circle cx="12" cy="16.4" r="1" fill="currentColor" stroke="none"/>
    </svg>
  </button>
  <?php endif; ?>
  <nav class="site-menu" aria-label="<?=e(ctw('Navigation principale','Main navigation'))?>">
    <?php if($me['map']||ctp_allowed($db,$me)): ?>
    <div class="site-menu-views" role="group" aria-label="<?=e(ctw('Carte et activité','Map and activity'))?>">
      <?php if($me['map']): foreach(['overview'=>ctw('Carte','Map'),'points'=>ctw('Points','Points'),'streets'=>ctw('Rues','Streets')] as $mode=>$label): ?>
      <a href="./?view=<?=e($mode)?>" data-map-mode="<?=e($mode)?>" <?=$showMap&&$mapView===$mode?'aria-current="page"':''?>><?=e($label)?></a>
      <?php endforeach; endif; if(ctp_allowed($db,$me)): ?>
      <a href="./?polls=1" <?=$pollPage?'aria-current="page"':''?>><?=e(ctw('Sondages','Polls'))?></a>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="site-menu-account" role="group" aria-label="<?=e(ctw('Applications et compte','Apps and account'))?>">
      <?=ct_language_links()?>
      <?php if(!$isAndroidApp): ?><button type="button" data-android-connect><?=e(ct_t('Appli'))?></button><?php endif; ?>
      <?php if(ctw_allowed($db,$me,'chat')): ?><a href="<?=e($isAndroidApp&&!$nativeMessaging?CT_APP_PAGE:'./?chat=1')?>" <?=$chatPage?'aria-current="page"':''?>><?=e(ct_t('Messages'))?></a><?php endif; ?>
      <?php if($hasTools): ?><a href="./?tools=1" <?=$toolsPage?'aria-current="page"':''?>><?=e(ctw('Outils','Tools'))?></a><?php endif; ?>
      <?php if($me['admin']): ?><a href="./?admin=1" <?=$adminPage?'aria-current="page"':''?>>Admin</a><?php endif; ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
        <button name="action" value="logout" type="submit"><?=e(ct_t('Quitter'))?></button>
      </form>
    </div>
  </nav>
</header>
<?php if($pollPage): require dirname(__DIR__).'/private/polls_view.php'; elseif($toolsPage): require dirname(__DIR__).'/private/workspace_view.php'; elseif($adminPage):?><main class="admin"><h1><?=e(ct_t('Gestion des comptes'))?></h1><?php ct_secure_admin_view($db,$me);?><p><?=e(ct_t('Attribue les droits de chaque participant.'))?></p><?php if($error):?><p role="alert" class="error"><?=e(ct_t($error))?></p><?php endif;?><?php if($message):?><p role="status"><?=e(ct_t($message))?></p><?php endif;?><section class="panel"><h2><?=e(ct_t('Nouveau compte'))?></h2><form method="post" class="account-form"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="create"><label><?=e(ct_t('Nom affiché'))?><input name="label" maxlength="120" required></label><label><?=e(ct_t('Identifiant'))?><input name="login" pattern="[a-z0-9][a-z0-9._-]{2,31}" maxlength="32" required></label><label><?=e(ct_t('Mot de passe'))?><input name="password" type="password" autocomplete="new-password" required minlength="12" maxlength="72"></label><?=roles_select($db)?><fieldset><legend><?=e(ct_t('Droits'))?></legend><?=rights_fields()?><label><input type="checkbox" name="enabled" checked> <?=e(ct_t('Compte actif'))?></label></fieldset><button type="submit"><?=e(ct_t('Créer le compte'))?></button></form></section><?php require dirname(__DIR__).'/private/admin_extra.php'; ?><h2><?=e(ct_t('Participants'))?></h2><p><?=e(ct_t('Le compte administrateur initial est géré dans la configuration du serveur.'))?></p><?php foreach($db->query('SELECT login,label,map,admin,chat,enabled FROM users ORDER BY label') as $u):?><section class="panel"><h3><?=e($u['label'])?> <small><?=e($u['login'])?></small></h3><form method="post" class="account-form"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="update"><input type="hidden" name="login" value="<?=e($u['login'])?>"><label><?=e(ct_t('Nom affiché'))?><input name="label" maxlength="120" required value="<?=e($u['label'])?>"></label><label><?=e(ct_t('Nouveau mot de passe (facultatif)'))?><input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72"></label><?=roles_select($db)?><fieldset><legend><?=e(ct_t('Droits'))?></legend><?=rights_fields($u)?><label><input type="checkbox" name="enabled" <?=$u['enabled']?'checked':''?>> <?=e(ct_t('Compte actif'))?></label></fieldset><button type="submit"><?=e(ct_t('Enregistrer'))?></button></form></section><?php endforeach;?></main><?php elseif($chatPage):?><main class="ct-workspace"><?php ct_secure_view($db,$me);?></main><?php elseif($showMap):?><div class="map-tools"><form id="search-form"><input aria-label="<?=e(ct_t('Rechercher une adresse'))?>" id="query" placeholder="<?=e(ct_t('Rue, adresse, commune'))?>" required minlength="3" maxlength="120"><button><?=e(ct_t('Rechercher'))?></button></form><div id="results" aria-live="polite"></div><div class="controls primary-controls">
  <button type="button" class="map-icon-button" id="locate" aria-label="<?=e(ct_t('Ma position'))?>" title="<?=e(ct_t('Ma position'))?>">
    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
      <path d="M8 11 3 12.5V21l6-2 6 2 6-2v-8l-4 1.4M9 15v4m6-4v6"/>
      <path d="M16.5 7.5c0 3-4.5 6.7-4.5 6.7s-4.5-3.7-4.5-6.7a4.5 4.5 0 1 1 9 0Z"/>
      <circle cx="12" cy="7.5" r="1.3"/>
    </svg>
  </button>
  <button type="button" class="map-icon-button" id="reset" aria-label="<?=e(ct_t('Recentrer'))?>" title="<?=e(ct_t('Recentrer'))?>">
    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
      <circle cx="12" cy="12" r="7.5"/>
      <path d="M12 2v5m0 10v5M2 12h5m10 0h5"/>
    </svg>
  </button>
  <button type="button" class="map-icon-button" id="route-toggle" aria-label="<?=e(ct_t('Planifier un trajet'))?>" title="<?=e(ct_t('Planifier un trajet'))?>" aria-controls="route-tools" aria-expanded="false" hidden>
    <svg viewBox="0 0 28 28" width="26" height="26" fill="currentColor" aria-hidden="true" focusable="false">
      <path d="M7 22v-3a4 4 0 0 1 4-4h6a4 4 0 0 0 4-4V6" fill="none" stroke="currentColor" stroke-width="2.25"/>
      <circle cx="7" cy="22" r="5"/>
      <circle cx="21" cy="6" r="5"/>
      <g fill="#fff" font-size="7" font-weight="700" text-anchor="middle">
        <text x="7" y="24.5">A</text>
        <text x="21" y="8.5">B</text>
      </g>
    </svg>
  </button>
  <div id="gps-controls" hidden>
    <div class="gps-actions">
      <button type="button" id="gps-follow" aria-pressed="false"><?=e(ct_t('Suivre ma position'))?></button>
      <button type="button" id="gps-resume" hidden><?=e(ct_t('Reprendre le centrage'))?></button>
    </div>
    <p id="gps-status" role="status"></p>
  </div>
</div>
<section id="route-tools" aria-labelledby="route-title" hidden>
<h2 id="route-title"><?=e(ct_t('Planifier un trajet'))?></h2>
<div class="route-body">
<p id="route-hint"><?=e(ct_t('Touche les points à visiter dans l’ordre de passage. Touche à nouveau un point pour le retirer. L’IGN calcule le trajet en voiture à partir de ces positions.'))?></p>
<div class="route-actions">
<button type="button" id="route-locate" aria-pressed="false"><?=e(ct_t('Partir de ma position'))?></button>
<button type="button" id="route-view" disabled><?=e(ct_t('Voir le trajet'))?></button>
<button type="button" id="route-optimize" hidden><?=e(ct_t('Optimiser l’ordre'))?></button>
<button type="button" id="route-save" hidden disabled><?=e(ct_t('Marquer les points comme traités'))?></button>
</div>
<div class="route-edit">
<button type="button" id="route-undo" disabled><?=e(ct_t('Retirer le dernier point'))?></button>
<button type="button" id="route-clear" disabled><?=e(ct_t('Tout effacer'))?></button>
</div>
<output id="route-count" aria-live="polite"></output>
<p id="route-geometry" role="status"></p>
<button type="button" id="route-retry" hidden><?=e(ct_t('Recalculer le trajet'))?></button>
<p id="route-message" role="status"></p>
</div></section>
<?php require dirname(__DIR__).'/private/geo_import_view.php'; ?><button type="button" id="panel-add" aria-pressed="false" disabled><?=e(ct_t('Ajouter un point d’intervention'))?></button><button type="button" class="street-select-button" id="street-select" aria-pressed="false" disabled><?=e(ct_t('Sélectionner une rue sur la carte'))?></button><p id="street-selection-info" role="status" hidden></p><details class="tool-group"><summary><?=e(ct_t('Outils et affichage'))?></summary><div class="controls secondary-controls"><button type="button" id="boundaries" aria-pressed="false"><?=e(ct_t('Communes'))?></button><button type="button" id="theme"><?=e(ct_t('Clair / sombre'))?></button><button type="button" id="economy" aria-pressed="false"><?=e(ct_t('Éco'))?></button><button type="button" id="offline-cache" aria-pressed="false"><?=e(ct_t('Cache hors ligne'))?></button></div><?php if(ctw_allowed($db,$me,'field')):?><div class="ct-map-controls"><button type="button" id="ct-map-toggle" aria-pressed="false"><?=e(ctw('Carnet et zones','Notebook and areas'))?></button><button type="button" id="ct-map-add" aria-pressed="false"><?=e(ctw('Choisir un lieu','Choose a place'))?></button><?php if($me['admin']):?><button type="button" id="ct-map-zone" aria-pressed="false"><?=e(ctw('Tracer une zone','Draw an area'))?></button><?php endif;?></div><?php endif;?></details><details id="panel-filters" class="tool-group panel-filters" hidden><summary><?=e(ct_t('Filtrer les interventions'))?></summary><fieldset><legend class="panel-filter-legend"><?=e(ct_t('États à afficher'))?></legend><label><input type="checkbox" name="panel-status" value="0" checked><i class="panel-dot approx" aria-hidden="true"></i> <?=e(ct_t('Sans intervention'))?></label><label><input type="checkbox" name="panel-status" value="1" checked><i class="panel-dot posted" aria-hidden="true"></i> <?=e(ct_t('Intervention de moins de 7 jours'))?></label><label><input type="checkbox" name="panel-status" value="2" checked><i class="panel-dot stale" aria-hidden="true"></i> <?=e(ct_t('J+7 et plus'))?></label></fieldset></details><div id="panels-legend" class="panels-legend" hidden><span><i class="panel-dot exact"></i> <?=e(ct_t('Coordonnée municipale'))?></span><span><i class="panel-dot approx"></i> <?=e(ct_t('Adresse approximative'))?></span><span><i class="panel-dot posted"></i> <?=e(ct_t('Intervention récente'))?></span><span><i class="panel-dot stale"></i> <?=e(ct_t('Intervention ≥ 7 j'))?></span><span><i class="panel-dot manual"></i> <?=e(ct_t('Point ajouté'))?></span></div><input type="hidden" id="field-csrf" value="<?=e($_SESSION['csrf'])?>"></div><main class="map-wrap"><div id="map" aria-label="<?=e(ct_t('Carte interactive du territoire'))?>"<?=($me['login']==='admin')?' data-fallback-notice="1"':''?>></div></main><p class="map-gesture-hint"><span class="touch-hint"><?=e(ct_lang()==='en'?'One finger to scroll, two fingers to move the map.':'Un doigt pour défiler, deux doigts pour déplacer la carte.')?></span><span class="desktop-hint"><?=e(ct_lang()==='en'?'Ctrl/⌘ + wheel to zoom the map.':'Ctrl/⌘ + molette pour zoomer sur la carte.')?></span></p><details id="boitage" class="boitage" open><summary><?=e(ct_t('Passage'))?></summary><div class="boitage-tabs" role="tablist"><button type="button" id="tab-done" data-tab="done" role="tab" aria-selected="true"><?=e(ct_t('Déjà faites'))?></button><button type="button" id="tab-add" data-tab="add" role="tab" aria-selected="false"><?=e(ct_t('Ajouter'))?></button><button type="button" id="tab-find" data-tab="find" role="tab" aria-selected="false"><?=e(ct_t('Rechercher'))?></button></div><div class="boitage-panel" data-panel="done"><label class="street-filter"><?=e(ct_t('Commune'))?> <select id="streets-commune"><option value=""><?=e(ct_t('Toutes'))?></option></select></label><input id="streets-query" type="search" placeholder="<?=e(ct_t('Filtrer une rue déjà parcourue…'))?>" maxlength="120"><div id="streets-list"></div><details id="runs-box"><summary><?=e(ct_t('Tous les passages'))?></summary><div id="runs-list"></div></details></div><div class="boitage-panel" data-panel="add" hidden><p><?=e(ct_t('Choisis la rue sur la carte, ou saisis-la. La commune se remplit depuis le lieu touché.'))?></p><form id="boitage-add-form"><label><?=e(ct_t('Rue'))?> <input id="boitage-add-street" required maxlength="160" autocomplete="off"></label><label><?=e(ct_t('Commune'))?> <select id="boitage-add-commune" required><option value=""><?=e(ct_t('Choisir'))?></option></select></label><label><?=e(ct_t('Passage le'))?> <input id="boitage-add-date" type="date" required></label><label><?=e(ct_t('Note'))?> <input id="boitage-add-note" maxlength="500" placeholder="<?=e(ct_t('Facultatif'))?>"></label><label><?=e(ct_t('Adresses inaccessibles'))?> <textarea id="boitage-add-misses" rows="2" maxlength="2000" placeholder="<?=e(ct_t('Une adresse par ligne, facultatif'))?>"></textarea></label><input id="boitage-add-lat" type="hidden"><input id="boitage-add-lng" type="hidden"><div class="boitage-actions"><button type="submit"><?=e(ct_t('Enregistrer le passage'))?></button></div><p id="boitage-add-status" role="status"></p></form></div><div class="boitage-panel" data-panel="find" hidden><form id="boitage-find"><label><?=e(ct_t('Rue'))?> <input id="boitage-find-q" type="search" required minlength="3" maxlength="120" placeholder="<?=e(ct_t('Nom de la rue'))?>"></label><button type="submit"><?=e(ct_t('Voir si elle a été parcourue'))?></button></form><div id="boitage-find-results"></div></div></details><section id="sheet" aria-label="<?=e(ct_t('Fiche du point sélectionné'))?>" hidden></section><section id="map-details" aria-label="<?=e(ct_t('Fiche du point sélectionné'))?>"></section><p id="status" role="status"><?=e(ct_t('Chargement de la carte…'))?></p><div id="map-attribution" class="map-attribution" aria-label="<?=e(ct_t('Sources cartographiques'))?>"></div><footer><?=e(ct_t('Fond de carte OpenStreetMap · Zoom et déplacement libres'))?></footer><?php else:?><main class="login"><p><?=e(ct_t('Aucun droit de consultation n’est actuellement attribué à ton compte.'))?></p></main><?php endif;?><?php endif;?><?php if($me&&$me['map']): require dirname(__DIR__).'/private/map_help.php'; endif; ?><?php if (!$isAndroidApp): ?><dialog id="android-dialog" class="android-dialog" aria-labelledby="android-title"><h2 id="android-title"><?=e(ct_t('Connecter Carte Terrain'))?></h2>
<section><h3><?=e(ct_t('1. Installe l’application'))?></h3>
<p><?=e(ct_t('Sur ton téléphone Android, télécharge le fichier APK puis ouvre-le pour installer Carte Terrain.'))?></p>
<a class="button" href="https://app.lepotager.org/apk-release.php?app=carte-terrain&amp;download=1" target="_blank" rel="noopener noreferrer"><?=e(ct_t('Télécharger l’APK'))?></a></section>
<section><h3><?=e(ct_t('2. Associe ta carte'))?></h3>
<p><?=e(ct_t('Copie le code ci-dessous. Ouvre Carte Terrain, colle le code puis connecte-toi avec ton compte habituel.'))?></p>
<label for="android-code"><?=e(ct_t('Code de synchronisation'))?></label>
<input id="android-code" type="text" readonly spellcheck="false" autocomplete="off">
<button type="button" id="android-copy"><?=e(ct_t('Copier le code'))?></button>
<p id="android-copy-status" role="status"></p></section>
<form method="dialog"><button><?=e(ct_t('Fermer'))?></button></form></dialog><?php endif; ?><?php if($me&&ctw_allowed($db,$me,'offline')&&ctw_record($me)):?><div hidden id="ct-sync-context" data-field="<?=!empty($me['map'])?'1':'0'?>" data-geocode="<?=e(json_encode(['endpoint'=>$mapConfig['geocode_search'],'bounds'=>$mapConfig['bounds']],JSON_THROW_ON_ERROR))?>" data-account="<?=e($me['login'])?>" data-csrf="<?=e($_SESSION['csrf'])?>"></div><?php endif;?><?php if($me&&ctw_allowed($db,$me,'chat')):?><div hidden id="ct-notify-context" data-account="<?=e($me['login'])?>" data-csrf="<?=e($_SESSION['csrf'])?>"></div><?php endif;?><?php if($me):?><footer class="ct-support-footer"><a class="ct-support-coffee" href="https://revolut.me/jasumino" rel="noopener noreferrer" referrerpolicy="no-referrer"><?=e(ctw('☕ Offrir un café au développeur','☕ Buy the developer a coffee'))?></a></footer><?php endif;?></body></html>





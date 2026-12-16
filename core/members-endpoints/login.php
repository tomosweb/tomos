<?php
declare(strict_types=1);
$root=dirname(__DIR__, 2);$config=is_file($root.'/config.php')?require $root.'/config.php':[];
if(!is_array($config)||$config===[]){http_response_code(503);exit('Tomos Membersを利用できません。');}
require_once $root.'/core/MembersSession.php';
require_once $root.'/core/BlueskyOAuthHttpClient.php';
require_once $root.'/core/BlueskyIdentityResolver.php';
require_once $root.'/core/BlueskyOAuthDiscovery.php';
require_once $root.'/core/BlueskyOAuthStateStore.php';
require_once $root.'/core/BlueskyAccountStore.php';
require_once $root.'/core/BlueskyOAuthKeyStore.php';
require_once $root.'/core/BlueskyOAuthSessionKey.php';
require_once $root.'/core/BlueskyDpop.php';
require_once $root.'/core/Es256Jwt.php';
require_once $root.'/core/BlueskyClientAssertion.php';
require_once $root.'/core/BlueskyOAuthMetadata.php';
require_once $root.'/core/BlueskyOAuthFlow.php';
if(!Tomos\MembersSession::start($config)){http_response_code(503);exit('セッションを開始できませんでした。');}
header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');
$errors=[];$identity=Tomos\MembersSession::identity();$return=Tomos\MembersSession::normalizeReturnTo(is_string($_GET['return_to']??null)?$_GET['return_to']:'/');$status=(string)($_GET['status']??'');
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!Tomos\MembersSession::verifyCsrf((string)($_POST['_token']??''))){$errors[]='フォームの有効期限が切れました。再読み込みしてください。';}
 elseif((string)($_POST['action']??'')==='logout'){
  if(Tomos\MembersSession::logout()){header('Location: '.Tomos\MembersSession::publicPath($config,'/members/login/'),true,303);exit;}
  $errors[]='ログアウトを完了できませんでした。';
 }elseif((string)($_POST['action']??'')==='login'){
  if(strtolower((string)(parse_url((string)($config['site']['url']??''),PHP_URL_SCHEME)?:''))!=='https'){$errors[]='Bluesky認証にはHTTPSで設定されたサイトURLが必要です。';}
  else try{
   $flow=new Tomos\BlueskyOAuthFlow($config,$root,null,null,null,'atproto','/members/oauth-client-metadata.json.php','/members/auth/callback/',true,'members');
   $start=$flow->start(trim((string)($_POST['identifier']??'')));
   $_SESSION['tomos_members_oauth_state']=$start->state;$_SESSION['tomos_members_oauth_return_to']=$return;
   header('Location: '.$start->authorizationUrl,true,302);exit;
  }catch(Throwable $e){$errors[]='Bluesky認証を開始できませんでした。アカウント名とサーバー設定を確認してください。';}
 }else{http_response_code(400);$errors[]='要求を処理できませんでした。';}
}
$token=Tomos\MembersSession::csrfToken();$action=Tomos\MembersSession::publicPath($config,'/members/login/');
?>
<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Blueskyでログイン - Tomos Members</title></head><body><main>
<h1>Tomos Members</h1><p>Blueskyアカウントで本人確認します。パスワードはTomosに入力・保存されません。</p>
<?php if($status==='connected'):?><p role="status">認証しました。</p><?php elseif($status==='denied'):?><p role="status">認証はキャンセルされました。</p><?php elseif($status==='failed'):?><p role="alert">認証を完了できませんでした。もう一度お試しください。</p><?php endif;?>
<?php if($errors!==[]):?><ul role="alert"><?php foreach($errors as $error):?><li><?=htmlspecialchars($error,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></li><?php endforeach;?></ul><?php endif;?>
<?php if($identity!==null):?>
<p>ログイン中: <?=htmlspecialchars($identity['handle']!==''?$identity['handle']:$identity['did'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?></p>
<form method="post" action="<?=htmlspecialchars($action,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>"><input type="hidden" name="_token" value="<?=htmlspecialchars($token,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>"><input type="hidden" name="action" value="logout"><button type="submit">ログアウト</button></form>
<?php else:?>
<form method="post" action="<?=htmlspecialchars($action.'?return_to='.rawurlencode($return),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>"><input type="hidden" name="_token" value="<?=htmlspecialchars($token,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')?>"><input type="hidden" name="action" value="login"><label for="identifier">BlueskyハンドルまたはDID</label><input id="identifier" name="identifier" type="text" autocomplete="username" required><button type="submit">Blueskyでログイン</button></form>
<?php endif;?></main></body></html>

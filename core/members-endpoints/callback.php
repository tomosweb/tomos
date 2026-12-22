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
header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');
$state=is_string($_GET['state']??null)?$_GET['state']:'';$expected=is_string($_SESSION['tomos_members_oauth_state']??null)?$_SESSION['tomos_members_oauth_state']:'';
if($state===''||$expected===''||!hash_equals($expected,$state)){http_response_code(400);exit('OAuth stateが一致しません。');}
unset($_SESSION['tomos_members_oauth_state']);$return=Tomos\MembersSession::normalizeReturnTo(is_string($_SESSION['tomos_members_oauth_return_to']??null)?$_SESSION['tomos_members_oauth_return_to']:'/');unset($_SESSION['tomos_members_oauth_return_to']);
$login=Tomos\MembersSession::publicPath($config,'/members/login/');
if(isset($_GET['error'])){header('Location: '.$login.'?status=denied',true,303);exit;}
try{
 $flow=new Tomos\BlueskyOAuthFlow($config,$root,null,null,null,'atproto','/members/oauth-client-metadata.json.php','/members/auth/callback/',true,'members');
 $account=$flow->complete($state,is_string($_GET['code']??null)?$_GET['code']:'',is_string($_GET['iss']??null)?$_GET['iss']:'');
 if(!Tomos\MembersSession::markAuthenticated((string)($account['did']??''),(string)($account['handle']??'')))throw new RuntimeException('Member session could not be secured.');
 header('Location: '.Tomos\MembersSession::publicPath($config,$return),true,303);exit;
}catch(Throwable $e){header('Location: '.$login.'?status=failed',true,303);exit;}

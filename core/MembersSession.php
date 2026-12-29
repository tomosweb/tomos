<?php
declare(strict_types=1);
namespace Tomos;
final class MembersSession
{
    public const LIFETIME = 2592000;
    public static function start(array $config): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) return true;
        if (headers_sent()) return false;
        $site = is_array($config['site'] ?? null) ? $config['site'] : [];
        $base = trim((string) (($site['public_base_path'] ?? '') ?: ($site['base_path'] ?? '')), '/');
        session_name('tomos_members');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string) self::LIFETIME);
        session_set_cookie_params(['lifetime'=>self::LIFETIME,'path'=>$base===''?'/':'/'.$base.'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
        return session_start();
    }
    public static function csrfToken(): string
    {
        if (!isset($_SESSION['tomos_members_csrf']) || !is_string($_SESSION['tomos_members_csrf'])) $_SESSION['tomos_members_csrf']=bin2hex(random_bytes(32));
        return (string)$_SESSION['tomos_members_csrf'];
    }
    public static function verifyCsrf(string $token): bool
    {
        $expected=(string)($_SESSION['tomos_members_csrf']??'');
        return $expected!=='' && $token!=='' && hash_equals($expected,$token);
    }
    public static function markAuthenticated(string $did,string $handle): bool
    {
        if (!self::validDid($did) || !session_regenerate_id(true)) return false;
        unset($_SESSION['tomos_members_oauth_state']);
        $_SESSION['tomos_members_identity']=['did'=>$did,'handle'=>$handle,'authenticated_at'=>time()];
        $_SESSION['tomos_members_csrf']=bin2hex(random_bytes(32));
        return true;
    }
    public static function identity(): ?array
    {
        $v=$_SESSION['tomos_members_identity']??null;
        if (!is_array($v)) return null;
        $did=$v['did']??null; $handle=$v['handle']??''; $at=$v['authenticated_at']??null;
        if (!is_string($did)||!self::validDid($did)||!is_string($handle)||!is_int($at)||$at<=0||$at>time()||$at<time()-self::LIFETIME) {
            unset($_SESSION['tomos_members_identity']); return null;
        }
        return ['did'=>$did,'handle'=>$handle,'authenticated_at'=>$at];
    }
    public static function logout(): bool
    {
        unset($_SESSION['tomos_members_identity'],$_SESSION['tomos_members_oauth_state'],$_SESSION['tomos_members_oauth_return_to']);
        $_SESSION['tomos_members_csrf']=bin2hex(random_bytes(32));
        return session_regenerate_id(true);
    }
    public static function validDid(string $did): bool
    {
        return preg_match('/\Adid:[a-z0-9]+:[A-Za-z0-9._:%-]+\z/i',$did)===1;
    }
    public static function normalizeReturnTo(?string $v): string
    {
        if ($v===null||$v===''||$v[0]!=='/'||substr($v,0,2)==='//'||preg_match('/[\x00-\x1F\x7F]/',$v)===1) return '/';
        $p=parse_url($v);
        if (!is_array($p)||isset($p['scheme'])||isset($p['host'])||isset($p['fragment'])) return '/';
        $path=(string)($p['path']??'/');
        return $path!==''&&$path[0]==='/'?$path.(isset($p['query'])?'?'.$p['query']:''):'/';
    }
    public static function publicPath(array $config,string $path): string
    {
        $site=is_array($config['site']??null)?$config['site']:[];
        $base='/'.trim((string)(($site['public_base_path']??'')?:($site['base_path']??'')),'/');
        return ($base==='/'?'':$base).'/'.ltrim($path,'/');
    }
}

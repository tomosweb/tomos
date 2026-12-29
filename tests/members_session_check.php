<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/core/MembersSession.php';

use Tomos\MembersSession;

function sessionCheck(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$savePath = sys_get_temp_dir() . '/tomos-members-session-check-' . bin2hex(random_bytes(6));
if (!mkdir($savePath, 0700, true)) {
    throw new RuntimeException('Could not create isolated session directory.');
}
session_save_path($savePath);

try {
    $config = ['site' => ['base_path' => '/tomos-edit']];
    sessionCheck(MembersSession::start($config), 'Members session must start');
    $cookie = session_get_cookie_params();
    sessionCheck(session_name() === 'tomos_members', 'Members must use an isolated cookie name');
    sessionCheck($cookie['path'] === '/tomos-edit/', 'session cookie must be scoped to the site subdirectory');
    sessionCheck($cookie['secure'] === true && $cookie['httponly'] === true && $cookie['samesite'] === 'Lax', 'session cookie flags must be secure, HTTP-only, and Lax');

    $csrf = MembersSession::csrfToken();
    sessionCheck(MembersSession::verifyCsrf($csrf), 'fresh CSRF token must validate');
    sessionCheck(!MembersSession::verifyCsrf('wrong-token'), 'wrong CSRF token must fail');

    $oldSessionId = session_id();
    sessionCheck(MembersSession::markAuthenticated('did:plc:fixtureviewer', 'viewer.example'), 'valid DID must establish identity');
    sessionCheck(session_id() !== $oldSessionId, 'authentication must rotate the session identifier');
    sessionCheck(!MembersSession::verifyCsrf($csrf), 'authentication must rotate CSRF token');
    sessionCheck(MembersSession::identity() === [
        'did' => 'did:plc:fixtureviewer',
        'handle' => 'viewer.example',
        'authenticated_at' => $_SESSION['tomos_members_identity']['authenticated_at'],
    ], 'authenticated identity must contain only verified identity fields');

    $_SESSION['tomos_members_identity']['authenticated_at'] = time() - MembersSession::LIFETIME - 1;
    sessionCheck(MembersSession::identity() === null, 'expired identity must be rejected');
    sessionCheck(!isset($_SESSION['tomos_members_identity']), 'expired identity must be cleared');

    sessionCheck(MembersSession::markAuthenticated('did:plc:fixtureviewer', 'viewer.example'), 'identity may reauthenticate');
    $beforeLogout = session_id();
    sessionCheck(MembersSession::logout(), 'logout must complete');
    sessionCheck(session_id() !== $beforeLogout && MembersSession::identity() === null, 'logout must rotate the session and clear identity');

    sessionCheck(MembersSession::normalizeReturnTo('/tomos-edit/article/?page=2') === '/tomos-edit/article/?page=2', 'safe local return URL must be preserved');
    sessionCheck(MembersSession::normalizeReturnTo('//attacker.example/path') === '/', 'protocol-relative return URL must be rejected');
    sessionCheck(MembersSession::normalizeReturnTo('https://attacker.example/path') === '/', 'absolute external return URL must be rejected');
    sessionCheck(MembersSession::normalizeReturnTo('/article/#fragment') === '/', 'fragment return URL must be rejected');
    sessionCheck(MembersSession::publicPath($config, 'members/login/') === '/tomos-edit/members/login/', 'public paths must preserve subdirectory installation');

    $loginSource = (string) file_get_contents(dirname(__DIR__) . '/core/members-endpoints/login.php');
    $stylesheet = (string) file_get_contents(dirname(__DIR__) . '/post/assets/tomos-post-ui.css');
    sessionCheck(strpos($loginSource, 'Blueskyアカウント</label>') !== false, 'login labels the account without technical identifiers');
    sessionCheck(strpos($loginSource, 'BlueskyハンドルまたはDID') === false, 'the old technical label is absent');
    sessionCheck(strpos($loginSource, 'placeholder="example.bsky.social"') !== false, 'login gives a handle example');
    sessionCheck(strpos($loginSource, "'/post/assets/tomos-post-ui.css'") !== false
        && strpos($stylesheet, '.members-auth-main') !== false, 'login uses the shared Tomos visual system');
    sessionCheck(strpos($loginSource, 'name="_token"') !== false && strpos($loginSource, "rawurlencode(\$return)") !== false,
        'login retains CSRF and destination parameters');

    echo "members_session_check: OK\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $remove = static function (string $path) use (&$remove): void {
        if (!file_exists($path)) return;
        if (is_file($path)) { @unlink($path); return; }
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $name) {
            $remove($path . DIRECTORY_SEPARATOR . $name);
        }
        @rmdir($path);
    };
    $remove($savePath);
}

<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/ui.php';

session_start();

spl_autoload_register(function (string $class): void {
    $prefix = 'Tomos\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $relativeClass = substr($class, strlen($prefix));
    $file = dirname(__DIR__, 2) . '/core/' . str_replace('\\', '/', $relativeClass) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

$rootDir = dirname(__DIR__, 2);
$configPath = $rootDir . '/config.php';
$config = is_file($configPath) ? require $configPath : [];
$config = is_array($config) ? $config : [];
$publicBasePath = (string) (($config['site']['public_base_path'] ?? '') ?: ($config['site']['base_path'] ?? ''));
$postUrl = Tomos\Security::publicUrl('/post/', $publicBasePath) . '?section=settings';
$uiCssUrl = Tomos\Security::publicUrl('/post/assets/tomos-post-ui.css', $publicBasePath);
$errors = [];
$criticalErrors = [];
$warnings = [];

if (empty($_SESSION['tomos_updater_finalize_token'])) {
    $_SESSION['tomos_updater_finalize_token'] = bin2hex(random_bytes(32));
}

$selfUpdate = new Tomos\UpdaterSelfUpdate($rootDir);
$pending = $selfUpdate->hasPendingUpdate();
$postPasswordHash = (string) ($config['security']['post_password_hash'] ?? '');
$authRemember = new Tomos\PostAuthRememberToken($config, $rootDir);
$authRemember->restoreSession();
Tomos\PostAuthPolicy::isAuthenticated($config);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = (string) ($_POST['_token'] ?? '');
    if (!hash_equals((string) $_SESSION['tomos_updater_finalize_token'], $token)) {
        $errors[] = '画面の有効期限が切れました。再読み込みしてください。';
    } elseif ($postPasswordHash === '') {
        $errors[] = '管理用合言葉が設定されていません。Tomos Postの設定を確認してください。';
    } elseif (empty($_SESSION['tomos_post_authenticated']) && !Tomos\PostAuthPolicy::allowsPassphrase($config)) {
        $errors[] = 'Tomos Postでパスキー認証を行ってください。';
    } elseif (empty($_SESSION['tomos_post_authenticated'])) {
        $rateLimiter = new Tomos\PostRateLimiter($config, $rootDir, clientIp());
        $limit = $rateLimiter->checkAuthAllowed();
        if (!$limit->allowed) {
            $errors[] = $limit->message;
        } elseif (!Tomos\PostPassword::verify((string) ($_POST['post_password'] ?? ''), $postPasswordHash)) {
            $rateLimiter->recordFailure();
            $errors[] = '管理用合言葉が正しくありません。';
        } else {
            $rateLimiter->clearFailures();
            Tomos\PostAuthPolicy::markAuthenticated($config, 'passphrase');
            $authRemember->refreshSessionCookiePath();
            if ((string) ($_POST['remember_post_auth'] ?? '') === '1' && !$authRemember->rememberCurrentBrowser()) {
                $warnings[] = '認証には成功しましたが、このブラウザに30日間の認証情報を保存できませんでした。';
            }
        }
    }
    if ($errors === [] && (class_exists(Tomos\UpdateLock::class) && Tomos\UpdateLock::isActive($rootDir))) {
        $errors[] = 'Tomosの更新中です。完了してからもう一度お試しください。';
    } elseif ($errors === [] && $pending) {
        try {
            $result = $selfUpdate->apply();
            if (empty($result['recording_ok'])) {
                $warnings[] = '更新は完了しましたが、結果記録を保存できませんでした。更新の仕上げ情報は再確認のため保持しています。';
            } elseif (empty($result['cleanup_ok'])) {
                $warnings[] = '更新は完了しましたが、仕上げ情報の後処理を完了できませんでした。';
            }
            $_SESSION['tomos_updater_finalize_token'] = bin2hex(random_bytes(32));
            $pending = $selfUpdate->hasPendingUpdate();
            // First installation of the new Update UI runs the old updater.
            // Prepare the store when its authenticated finalization completes.
            if (!$pending && class_exists(Tomos\MembersPrivateAttachments::class)) {
                try {
                    Tomos\MembersPrivateAttachments::provision($config, (string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
                } catch (Throwable $exception) {
                    // Show only actionable guidance in Update; never fail the core finalize.
                    error_log('Tomos Members storage preparation: ' . get_class($exception));
                }
            }
        } catch (Throwable $exception) {
            $stage = $exception instanceof Tomos\UpdaterSelfUpdateException
                ? $exception->stage()
                : 'unexpected';
            error_log('Tomos updater finalize failed at stage: ' . $stage);
            if ($exception instanceof Tomos\UpdaterSelfUpdateException && $exception->rollbackFailed()) {
                $criticalErrors[] = '更新に失敗し、自動復元も完了できませんでした。保存されたバックアップを管理者が確認してください。';
            } else {
                $errors[] = '更新を完了できませんでした。更新前の状態へ復元されています。もう一度お試しください。';
            }
            if ($exception instanceof Tomos\UpdaterSelfUpdateException && $exception->recordingFailed()) {
                $warnings[] = '更新結果の記録を完了できませんでした。';
            }
            $pending = $selfUpdate->hasPendingUpdate();
        }
    }
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

?><!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $pending ? 'Tomos Updateを完了します' : 'Tomos Updateがすべて完了しました' ?> | Tomos Post</title>
<style>
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;line-height:1.7;margin:0;background:#f6f6f4;color:#222}
main{max-width:720px;margin:48px auto;padding:0 20px}
section{background:#fff;border:1px solid #ddd;border-radius:12px;padding:28px}
h1{font-size:1.6rem;margin-top:0}.notice{padding:12px 14px;border-radius:8px;margin:0 0 16px}.error{background:#fff0f0}.critical{background:#ffe1e1;border:2px solid #a40000}.warning{background:#fff7df}.success{background:#edf8ef}
label{display:block;font-weight:700;margin:18px 0 6px}input[type=password]{box-sizing:border-box;width:100%;padding:10px;border:1px solid #aaa;border-radius:6px}
button{margin-top:18px;padding:10px 18px;border:0;border-radius:6px;background:#222;color:#fff;font-weight:700;cursor:pointer}a{color:inherit}
</style>
<link rel="stylesheet" href="<?= h($uiCssUrl) ?>">
</head>
<body class="post-standalone">
<main class="wrap">
<h1><?= $pending ? 'Tomos Updateを完了します' : 'Tomos Updateがすべて完了しました' ?></h1>
<?php foreach ($criticalErrors as $error): ?>
<p class="notice critical"><?= h((string) $error) ?></p>
<?php endforeach; ?>
<?php foreach ($errors as $error): ?>
<p class="notice error"><?= h((string) $error) ?></p>
<?php endforeach; ?>
<?php foreach ($warnings as $warning): ?>
<p class="notice warning"><?= h((string) $warning) ?></p>
<?php endforeach; ?>
<?php if ($pending): ?>
<p>更新の仕上げが残っています。<br>「更新を完了する」を押してください。</p>
<form method="post">
<input type="hidden" name="_token" value="<?= h((string) $_SESSION['tomos_updater_finalize_token']) ?>">
<?php if (empty($_SESSION['tomos_post_authenticated']) && Tomos\PostAuthPolicy::allowsPassphrase($config)): ?>
<label for="post_password">管理用合言葉</label>
<input id="post_password" name="post_password" type="password" autocomplete="current-password" required>
<label><input name="remember_post_auth" type="checkbox" value="1"> このブラウザで30日間、合言葉の入力を省略する</label>
<?php endif; ?>
<?php if (Tomos\PostAuthPolicy::isAuthenticated($config) || Tomos\PostAuthPolicy::allowsPassphrase($config)): ?>
<button type="submit">更新を完了する</button>
<?php else: ?>
<p><a href="<?= h(Tomos\Security::publicUrl('/post/passkey/login/', $publicBasePath) . '?return_to=' . rawurlencode('/post/update-finalize/')) ?>">パスキーで認証</a></p>
<?php endif; ?>
</form>
<?php else: ?>
<p>Tomosの更新が完了しました。</p>
<?php endif; ?>
<?= tomosPostReturnLink($postUrl) ?>
</main>
</body>
</html>
<?php
function clientIp(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : 'unknown';
}

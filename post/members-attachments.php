<?php

declare(strict_types=1);

use Tomos\MembersAttachmentMigration;
use Tomos\MembersPrivateAttachments;
use Tomos\PostAuthPolicy;
use Tomos\PostAuthRememberToken;
use Tomos\Security;
use Tomos\UpdateLock;

require_once __DIR__ . '/ui.php';
session_start();

$rootDir = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($rootDir): void {
    if (strpos($class, 'Tomos\\') === 0 && is_file($file = $rootDir . '/core/' . substr($class, 6) . '.php')) {
        require_once $file;
    }
});
$config = is_file($rootDir . '/config.php') ? require $rootDir . '/config.php' : [];
$config = is_array($config) ? $config : [];
$base = (string) (($config['site']['public_base_path'] ?? '') ?: ($config['site']['base_path'] ?? ''));
$self = Security::publicUrl('/post/members-attachments.php', $base);
$update = Security::publicUrl('/update/', $base);
if (empty($config['features']['post'])) {
    http_response_code(403);
    exit;
}
(new PostAuthRememberToken($config, $rootDir))->restoreSession();
if (!PostAuthPolicy::isAuthenticated($config)) {
    header('Location: ' . Security::publicUrl('/post/', $base) . '?section=settings&return_to=' . rawurlencode('/post/members-attachments.php'));
    exit;
}

header('Cache-Control: no-store, private');
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$_SESSION['tomos_members_attachment_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['tomos_members_attachment_token'];
$documentRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
$status = '';
$error = '';
$count = null;
$job = null;
$lock = null;
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $submitted = $_POST['_token'] ?? null;
        $action = $_POST['action'] ?? null;
        if (!is_string($submitted) || !hash_equals($token, $submitted)
            || !in_array($action, ['prepare', 'migrate', 'restore'], true)) {
            throw new RuntimeException('画面を更新して、もう一度操作してください。');
        }
        if (UpdateLock::isActive($rootDir)) {
            throw new RuntimeException('Tomos の更新が終わってから操作してください。');
        }
        MembersPrivateAttachments::provision($config, $documentRoot);
        $directory = MembersPrivateAttachments::storagePath($config, $documentRoot);
        $lockPath = $directory . '/web-migration.lock';
        $lock = is_link($lockPath) ? false : fopen($lockPath, 'c+b');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('別の移行操作が実行中です。');
        }
        $migration = new MembersAttachmentMigration($config, $documentRoot);
        $job = readMembersAttachmentJob($directory);
        if ($action === 'restore') {
            if (($job['state'] ?? '') !== 'applied') {
                throw new RuntimeException('復元できる移行はありません。');
            }
            $migration->restore($job['id']);
            $job['state'] = 'restored';
            writeMembersAttachmentJob($directory, $job);
            $status = '原稿を復元しました。限定専用の添付は公開領域外に保管されています。';
        } elseif ($action === 'migrate') {
            $candidates = $migration->candidates();
            if ($job === null || ($job['state'] === 'applied' && $candidates !== [])) {
                if ($candidates !== []) {
                    $job = ['id' => bin2hex(random_bytes(16)), 'state' => 'pending'];
                    writeMembersAttachmentJob($directory, $job);
                }
            }
            if ($job !== null && $job['state'] !== 'applied') {
                $journal = $directory . '/migration-' . $job['id'] . '/journal.json';
                if (!is_file($journal)) {
                    $migration->plan($job['id'], $candidates);
                }
                $migration->apply($job['id']);
                $job['state'] = 'applied';
                writeMembersAttachmentJob($directory, $job);
                $status = '限定添付の移行が完了しました。';
            }
        } else {
            $status = '限定添付用の保管先を準備しました。';
        }
    }
    if (MembersPrivateAttachments::available($config)) {
        $migration = new MembersAttachmentMigration($config, $documentRoot);
        $count = count($migration->candidates());
        $job = readMembersAttachmentJob(MembersPrivateAttachments::storagePath($config, $documentRoot));
    }
} catch (RuntimeException $exception) {
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    $error = '限定添付の状態を確認できませんでした。画面を更新して再試行してください。';
} finally {
    if (is_resource($lock)) {
        fclose($lock);
    }
}

function readMembersAttachmentJob(string $directory): ?array
{
    $path = $directory . '/web-migration.json';
    if (is_link($path)) {
        throw new RuntimeException('移行記録を安全に読み込めません。');
    }
    if (!is_file($path)) {
        return null;
    }
    $job = json_decode((string) file_get_contents($path), true);
    if (!is_array($job) || !preg_match('/\A[a-f0-9]{32}\z/', (string) ($job['id'] ?? ''))
        || !in_array($job['state'] ?? null, ['pending', 'applied', 'restored'], true)) {
        throw new RuntimeException('移行記録を読み込めません。');
    }
    return $job;
}

function writeMembersAttachmentJob(string $directory, array $job): void
{
    $path = $directory . '/web-migration.json';
    $temp = tempnam($directory, 'migration-');
    if ($temp === false) {
        throw new RuntimeException('移行記録を保存できません。');
    }
    $json = json_encode($job, JSON_THROW_ON_ERROR);
    if (file_put_contents($temp, $json) !== strlen($json) || !rename($temp, $path)) {
        @unlink($temp);
        throw new RuntimeException('移行記録を保存できません。');
    }
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$form = static function (string $action, string $label) use ($self, $token, $escape): void {
    echo '<form method="post" action="' . $escape($self) . '"><input type="hidden" name="_token" value="' . $escape($token)
        . '"><button type="submit" name="action" value="' . $escape($action) . '">' . $escape($label) . '</button></form>';
};
echo '<!doctype html><html lang="ja"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<title>限定添付 | Tomos Update</title><link rel="stylesheet" href="' . $escape(Security::publicUrl('/post/assets/tomos-post-ui.css', $base))
    . '"><body class="post-standalone"><main class="wrap"><h1>限定添付</h1>';
if ($status !== '') {
    echo '<p role="status">' . $escape($status) . '</p>';
}
if ($error !== '') {
    echo '<p role="alert">' . $escape($error) . '</p>';
}
if ($count === null) {
    echo '<p role="status">限定添付機能は停止中です。公開領域外に安全な保管先を確認・準備できるまで、限定記事は閲覧できず、新しい限定記事も投稿できません。</p>';
    echo '<p>アップデートはこの状態でも続行できます。サーバーが保管先を作成できる状態になったら、下の操作で再確認してください。</p>';
    $form('prepare', '保管先を準備する');
} else {
    echo '<p>移行対象の記事 ' . $count . ' 件</p>';
    if ($count > 0 || in_array($job['state'] ?? '', ['pending', 'restored'], true)) {
        echo '<p>限定専用の添付を公開領域外へ移します。一般公開記事が参照する添付は従来の URL でも配信されます。</p>';
        $form('migrate', '限定添付を移行する');
    }
    if (($job['state'] ?? '') === 'applied') {
        echo '<p>直近の移行前の原稿に戻せます。隔離された添付の旧 URL は停止した状態を保ちます。</p>';
        $form('restore', '移行前の原稿に戻す');
    }
}
echo tomosPostReturnLink($update, 'Tomos Update へ戻る') . '</main></body></html>';

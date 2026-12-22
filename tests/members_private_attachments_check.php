<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/tools/migrate-members-attachments.php';

use Tomos\App;
use Tomos\FrontMatterParser;
use Tomos\ImageEmbedParser;
use Tomos\MembersAccessGate;
use Tomos\MembersAttachmentMigration;
use Tomos\MembersAssetAccess;
use Tomos\MembersPrivateAttachments;
use Tomos\MembersSession;
use Tomos\PostPublisher;

function privateAttachmentCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function removePrivateAttachmentFixture(string $root): void
{
    $tree = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($tree as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}

$tmp = sys_get_temp_dir() . '/tomos-members-storage-' . bin2hex(random_bytes(8));
mkdir($tmp, 0700);
$tmp = realpath($tmp);
$web = $tmp . '/web';
$content = $web . '/content';
$cache = $tmp . '/cache';
$private = $tmp . '/private';
foreach ([$content . '/images', $cache . '/index/members-relationships-v2', $private, $tmp . '/sessions'] as $dir) {
    mkdir($dir, 0700, true);
}
$_SERVER['DOCUMENT_ROOT'] = $web;
$_SERVER['REQUEST_METHOD'] = 'GET';
ini_set('session.save_path', $tmp . '/sessions');

$owner = 'did:plc:fixtureowner';
$config = [
    'paths' => ['content_dir' => $content, 'cache_dir' => $cache, 'members_private_dir' => $private],
    'site' => ['url' => 'https://example.test/demo', 'base_path' => '/demo'],
    'members' => ['site_visibility' => 'public', 'owner_did' => $owner],
];
$chunk = static fn (string $type, string $data): string =>
    pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
$png = "\x89PNG\r\n\x1a\n"
    . $chunk('IHDR', pack('NNCCCCC', 1, 1, 8, 2, 0, 0, 0))
    . $chunk('IDAT', gzcompress("\0\x12\x34\x56"))
    . $chunk('IEND', '');
$source = $tmp . '/source.png';
file_put_contents($source, $png);
$file = 'tms-1234567890abcdef.png';
$link = "![fixture](images/$file)";
$store = new MembersPrivateAttachments($config, $web);
$publisher = new PostPublisher($content, $cache, new FrontMatterParser(), false, false, $config['site'], '', $config);

try {
    $automatic = $config;
    unset($automatic['paths']['members_private_dir']);
    MembersPrivateAttachments::provision($automatic, $web);
    MembersPrivateAttachments::provision($automatic, $web);
    $automaticPath = MembersPrivateAttachments::storagePath($automatic, $web);
    privateAttachmentCheck(dirname($automaticPath) === $tmp && (fileperms($automaticPath) & 0777) === 0700, 'setup creates a private sibling of the document root');
    privateAttachmentCheck(MembersPrivateAttachments::stagingRoot($automatic, $cache) === $automaticPath, 'the auto-created store is usable without config edits');
    require_once dirname(__DIR__) . '/post/ui.php';
    $noticeConfig = $config;
    $noticeConfig['features']['post'] = true;
    privateAttachmentCheck(strpos(tomosPostReturnLink('/demo/post/?section=settings'), 'members-attachments.php') === false,
        'the shared return link never exposes attachment management');
    privateAttachmentCheck(tomosPostMembersAttachmentNotice($noticeConfig) === '', 'healthy storage with no migration needs no notice');
    $unavailable = $noticeConfig;
    $unavailable['paths']['members_private_dir'] = $tmp . '/unavailable';
    privateAttachmentCheck(strpos(tomosPostMembersAttachmentNotice($unavailable), '保管先を準備する') !== false,
        'unavailable storage has an actionable retry notice');
    $updateSource = (string) file_get_contents(dirname(__DIR__) . '/update/index.php');
    privateAttachmentCheck(strpos($updateSource, 'MembersPrivateAttachments::provision($config') !== false
        && strpos($updateSource, 'if ($authenticated && $summary === null') !== false,
        'Update prepares storage after apply and shows the notice only to authenticated administrators');

    $misconfigured = $config;
    $misconfigured['paths']['members_private_dir'] = $content . '/images';
    try {
        new MembersPrivateAttachments($misconfigured, $web);
        throw new LogicException('storage inside the document root was accepted');
    } catch (RuntimeException $expected) {
        // The invalid location is rejected before writing any attachment.
    }
    privateAttachmentCheck(!MembersPrivateAttachments::available($misconfigured), 'an unsafe existing store does not activate Members');
    $disabledGate = new MembersAccessGate($misconfigured);
    privateAttachmentCheck(!$disabledGate->canView(['visibility' => 'followers']), 'restricted pages are denied while private storage is unavailable');
    privateAttachmentCheck($disabledGate->canView(['visibility' => 'public']), 'ordinary public pages remain available while Members is disabled');
    $setupSource = (string) file_get_contents(dirname(__DIR__) . '/setup/index.php');
    $prepareAt = strpos($setupSource, 'MembersPrivateAttachments::provision($newConfig');
    $writeAt = strpos($setupSource, 'ConfigWriter::write($configPath, $newConfig');
    privateAttachmentCheck($prepareAt !== false && $writeAt !== false && $prepareAt < $writeAt, 'setup prepares storage before writing the active configuration');
    $managementSource = (string) file_get_contents(dirname(__DIR__) . '/post/members-attachments.php');
    privateAttachmentCheck(strpos($managementSource, "['prepare', 'migrate', 'restore']") !== false
        && strpos($managementSource, 'MembersPrivateAttachments::provision($config, $documentRoot)') !== false,
        'the standard Update screen can retry private-store preparation');

    // Re-running the regular setup/update preparation path recovers from the
    // fail-closed state once a safe sibling directory can be created.
    $recovered = $misconfigured;
    unset($recovered['paths']['members_private_dir']);
    MembersPrivateAttachments::provision($recovered, $web);
    privateAttachmentCheck(MembersPrivateAttachments::available($recovered), 'the normal preparation action re-enables Members after storage becomes available');

    $restricted = "---\nvisibility: followers\n---\n$link\n";
    $saved = $publisher->publishNew($content . '/restricted.md', $restricted, [$file => $source], '', false);
    privateAttachmentCheck($saved->ok && !file_exists($content . '/images/' . $file), 'restricted upload must write only outside the document root: ' . implode(', ', $saved->errors));
    $markdown = file_get_contents($content . '/restricted.md');
    $reference = MembersPrivateAttachments::references($markdown)[0];
    privateAttachmentCheck(MembersPrivateAttachments::isReference($reference), 'publisher records an explicit private attachment reference');
    $token = substr($reference, -32);
    $render = new ImageEmbedParser($content, '/demo');
    $restoredHtml = $render->restore($render->replace($markdown, 'restricted.md'));
    privateAttachmentCheck(strpos($restoredHtml, '/demo' . $reference) !== false, 'article rendering points to the regular entry point under a subdirectory');
    privateAttachmentCheck(file_exists($private . '/' . $token . '/body'), 'attachment resides in the separate store');

    $failure = $publisher->publishNew($content . '/restricted.md', $restricted, [$file => $source], '', false);
    privateAttachmentCheck(!$failure->ok && count(glob($private . '/*/body')) === 1, 'failed article writes roll back their private upload');

    $public = $publisher->publishNew($content . '/public.md', "---\nvisibility: public\n---\n$link\n", [$file => $source], '', false);
    privateAttachmentCheck($public->ok && file_exists($content . '/images/' . $file), 'ordinary public upload remains in the existing public directory');
    privateAttachmentCheck(!$publisher->updateExisting($content . '/public.md', $restricted, [$file => $source], '')->ok, 'existing static attachments must be migrated before narrowing');
    privateAttachmentCheck(MembersPrivateAttachments::stagingRoot($config, $cache) === $private, 'pending uploads and conflict staging also use private storage');
    $originalPublicImage = hash_file('sha256', $content . '/images/' . $file);

    privateAttachmentCheck(MembersSession::start($config), 'start the fixture session');
    $serve = static function (string $id, bool $draftPreview = false) use ($config): array {
        http_response_code(200);
        ob_start();
        if ($draftPreview) {
            (new MembersAssetAccess($config))->servePrivate($id, true);
        } else {
            $_GET = ['__tomos_private_asset' => $id];
            (new App($config))->run('/demo' . MembersPrivateAttachments::reference($id));
            $_GET = [];
        }
        return [http_response_code(), ob_get_clean()];
    };
    privateAttachmentCheck($serve($token) === [404, 'Not Found'], 'anonymous private delivery fails closed');

    $identity = static function (string $viewer, bool $follows, bool $reverse) use ($cache, $owner): void {
        privateAttachmentCheck(MembersSession::markAuthenticated($viewer, 'fixture.test'), 'seed fixture identity');
        file_put_contents($cache . '/index/members-relationships-v2/' . hash('sha256', $viewer . "\n" . $owner) . '.json', json_encode([
            'viewer_follows_owner' => $follows, 'owner_follows_viewer' => $reverse, 'checked_at' => time(),
        ], JSON_THROW_ON_ERROR));
    };
    $identity('did:plc:fixtureviewer', false, false);
    privateAttachmentCheck($serve($token) === [404, 'Not Found'], 'unauthorized logged-in viewer is denied');
    $identity('did:plc:fixtureviewer', true, false);
    privateAttachmentCheck($serve($token)[0] === 200, 'authorized follower can receive the private attachment');
    $_SERVER['REQUEST_METHOD'] = 'HEAD';
    privateAttachmentCheck($serve($token) === [200, ''], 'authorized HEAD emits no body');
    $_SERVER['REQUEST_METHOD'] = 'GET';

    file_put_contents($content . '/restricted.md', str_replace('followers', 'mutual', $markdown));
    privateAttachmentCheck($serve($token) === [404, 'Not Found'], 'one-way follower is denied after an audience change');
    $identity('did:plc:fixtureviewer', true, true);
    privateAttachmentCheck($serve($token)[0] === 200, 'a mutual follower can receive the attachment');
    file_put_contents($content . '/restricted.md', str_replace("visibility: followers\n", "visibility: followers\ndraft: true\n", $markdown));
    privateAttachmentCheck($serve($token) === [404, 'Not Found'], 'a draft with a valid stored token cannot serve private files');
    privateAttachmentCheck($serve($token, true)[0] === 200, 'the Post-only authenticated preview can render a draft asset');
    file_put_contents($content . '/restricted.md', $markdown);
    rename($content . '/restricted.md', $content . '/other.md');
    privateAttachmentCheck($serve($token) === [404, 'Not Found'], 'copying a reference to a different article never grants access');
    rename($content . '/other.md', $content . '/restricted.md');

    $legacy = "---\nvisibility: followers\nimage: images/only.png\n---\n![only](images/only.png)\n![shared](images/$file)\n";
    file_put_contents($content . '/legacy.md', $legacy);
    file_put_contents($content . '/images/only.png', $png);
    $operation = str_repeat('a', 32);
    $migration = new MembersAttachmentMigration($config, $web);
    privateAttachmentCheck($migration->candidates() === ['legacy.md'], 'the browser workflow discovers affected restricted articles automatically');
    privateAttachmentCheck(strpos(tomosPostMembersAttachmentNotice($noticeConfig), '添付ファイルの移行を確認する') !== false,
        'affected restricted articles trigger migration guidance');
    $migration->plan($operation, $migration->candidates());
    privateAttachmentCheck(is_file($content . '/images/only.png'), 'planning does not touch public files');
    file_put_contents($content . '/new-reference.md', "![unexpected](images/only.png)\n");
    try {
        $migration->apply($operation);
        throw new LogicException('migration accepted a concurrent reference');
    } catch (RuntimeException $expected) {
        privateAttachmentCheck(is_file($content . '/images/only.png'), 'a stale plan keeps the original file');
    }
    unlink($content . '/new-reference.md');
    $migration->apply($operation);
    $migration->apply($operation);
    privateAttachmentCheck(!is_file($content . '/images/only.png'), 'apply retires the old public URL even without a rewrite rule');
    privateAttachmentCheck(hash_file('sha256', $content . '/images/' . $file) === $originalPublicImage, 'migration preserves shared public bytes');
    $migrated = MembersPrivateAttachments::references(file_get_contents($content . '/legacy.md'));
    privateAttachmentCheck(count($migrated) === 2, 'body and cover images become private references');
    foreach ($migrated as $ref) {
        privateAttachmentCheck(MembersPrivateAttachments::isReference($ref) && $serve(substr($ref, -32))[0] === 200, 'authorized read survives migration');
    }
    MembersSession::logout();
    privateAttachmentCheck($serve(substr($migrated[0], -32)) === [404, 'Not Found'], 'migrated attachments are denied anonymously');
    $migration->restore($operation);
    $migration->restore($operation);
    privateAttachmentCheck(file_get_contents($content . '/legacy.md') === $legacy, 'restore recovers the original Markdown exactly');
    privateAttachmentCheck(!file_exists($content . '/images/only.png'), 'restore never puts quarantined bytes back under the document root');
    privateAttachmentCheck($serve(substr($migrated[0], -32)) === [404, 'Not Found'], 'a removed reference invalidates its delivery URL');
    $migration->apply($operation);
    privateAttachmentCheck(file_get_contents($content . '/legacy.md') !== $legacy, 'migration can be reapplied after a safe restore');
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    removePrivateAttachmentFixture($tmp);
}

echo "members_private_attachments_check: OK\n";

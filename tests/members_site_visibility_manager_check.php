<?php

declare(strict_types=1);

use Tomos\MembersSiteVisibilityManager;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Tomos\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = dirname(__DIR__) . '/core/' . substr($class, strlen($prefix)) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

function membersSiteVisibilityCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$settings = ['site_name' => 'Members test', 'members_site_visibility' => 'public'];
$original = ['members' => ['site_visibility' => 'public', 'owner_did' => 'did:plc:old']];
$resolve = static function (string $handle): Tomos\BlueskyIdentity {
    membersSiteVisibilityCheck($handle === 'example.bsky.social', 'handle must be normalized');
    return new Tomos\BlueskyIdentity('did:plc:new', $handle, 'https://bsky.social');
};
$neverResolve = static function (): Tomos\BlueskyIdentity {
    throw new RuntimeException('unexpected lookup');
};
[$saved, $errors] = Tomos\SiteSettingsConfigWriter::update($original, $settings + ['members_owner_account' => '@Example.BSky.Social'], $resolve);
membersSiteVisibilityCheck($errors === [] && $saved['members']['owner_did'] === 'did:plc:new' && $saved['members']['owner_handle'] === 'example.bsky.social', 'save verified handle and DID');
[$same, $errors] = Tomos\SiteSettingsConfigWriter::update($saved, $settings + ['members_owner_account' => 'example.bsky.social'], $neverResolve);
membersSiteVisibilityCheck($errors === [] && $same['members'] === $saved['members'], 'unchanged handle must retain stable DID without lookup');
[$rejected, $errors] = Tomos\SiteSettingsConfigWriter::update($saved, $settings + ['members_owner_account' => 'other.bsky.social'], $neverResolve);
membersSiteVisibilityCheck($errors !== [] && $rejected === $saved, 'lookup failure must retain previous settings');
[$rejected, $errors] = Tomos\SiteSettingsConfigWriter::update($saved, $settings + ['members_owner_account' => 'other.bsky.social'], static function (): Tomos\BlueskyIdentity {
    return new Tomos\BlueskyIdentity('did:plc:new', 'example.bsky.social', 'https://bsky.social');
});
membersSiteVisibilityCheck($errors !== [] && $rejected === $saved, 'incorrect identity must not replace authorization target');
[$rejected, $errors] = Tomos\SiteSettingsConfigWriter::update($saved, $settings + ['members_owner_account' => 'https://example.com'], $neverResolve);
membersSiteVisibilityCheck($errors !== [] && $rejected === $saved, 'URL is not a handle');
[$legacy, $errors] = Tomos\SiteSettingsConfigWriter::update($original, $settings + ['members_owner_account' => 'did:plc:old'], $neverResolve);
membersSiteVisibilityCheck($errors === [] && $legacy['members']['owner_did'] === 'did:plc:old', 'legacy DID remains valid without lookup');
[$cleared, $errors] = Tomos\SiteSettingsConfigWriter::update($saved, $settings + ['members_owner_account' => ''], $neverResolve);
membersSiteVisibilityCheck($errors === [] && $cleared['members']['owner_did'] === '' && $cleared['members']['owner_handle'] === '', 'clear account on public site');
[$rejected, $errors] = Tomos\SiteSettingsConfigWriter::update($saved, array_merge($settings, ['members_site_visibility' => 'followers', 'members_owner_account' => '']), $neverResolve);
membersSiteVisibilityCheck($errors !== [] && $rejected === $saved, 'restricted site cannot clear account');

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tomos-members-narrow-' . bin2hex(random_bytes(8));
$contentDir = $root . DIRECTORY_SEPARATOR . 'content';
$cacheDir = $root . DIRECTORY_SEPARATOR . 'cache';
if (!mkdir($contentDir, 0775, true)) {
    throw new RuntimeException('Could not create Members narrowing fixture.');
}

file_put_contents($contentDir . DIRECTORY_SEPARATOR . 'public.md', "# Public\n\nPublic body.\n");
file_put_contents($contentDir . DIRECTORY_SEPARATOR . 'followers.md', "---\nvisibility: followers\n---\n# Followers\n");
file_put_contents($contentDir . DIRECTORY_SEPARATOR . 'mutual.md', "---\nvisibility: mutual\n---\n# Mutual\n");

$config = [
    'paths' => ['content_dir' => $contentDir, 'cache_dir' => $cacheDir],
    'members' => ['site_visibility' => 'public', 'owner_did' => 'did:plc:owner'],
];
$preview = MembersSiteVisibilityManager::preview($config, 'followers');
membersSiteVisibilityCheck(!empty($preview['ok']) && (int) $preview['count'] === 1, 'preview must count only articles broader than the target');

$wrongCount = MembersSiteVisibilityManager::narrow($config, 'followers', 2);
membersSiteVisibilityCheck(empty($wrongCount['ok']), 'a changed impact count must cancel narrowing');

$result = MembersSiteVisibilityManager::narrow($config, 'followers', 1);
membersSiteVisibilityCheck(!empty($result['ok']) && (int) $result['count'] === 1, 'confirmed narrowing must update only the broader article');
$publicAfter = file_get_contents($contentDir . DIRECTORY_SEPARATOR . 'public.md');
$followersAfter = file_get_contents($contentDir . DIRECTORY_SEPARATOR . 'followers.md');
$mutualAfter = file_get_contents($contentDir . DIRECTORY_SEPARATOR . 'mutual.md');
membersSiteVisibilityCheck(strpos((string) $publicAfter, 'visibility: followers') !== false, 'public article must be narrowed to the site ceiling');
membersSiteVisibilityCheck(substr_count((string) $followersAfter, 'visibility: followers') === 1, 'already allowed article must remain unchanged');
membersSiteVisibilityCheck(substr_count((string) $mutualAfter, 'visibility: mutual') === 1, 'already narrower article must remain unchanged');

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($iterator as $entry) {
    $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
}
rmdir($root);

echo "members_site_visibility_manager_check: OK\n";

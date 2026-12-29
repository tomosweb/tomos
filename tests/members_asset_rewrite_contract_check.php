<?php

declare(strict_types=1);

function membersAssetRewriteCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$htaccessPath = $root . '/.htaccess';
$manifestPath = $root . '/core/required-installed-files.txt';
$htaccess = file_get_contents($htaccessPath);
$manifest = file($manifestPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

membersAssetRewriteCheck(is_string($htaccess), 'root .htaccess must be readable');
membersAssetRewriteCheck(is_array($manifest), 'installed-files manifest must be readable');

$assetRule = 'RewriteRule ^content/(.+\\.(?:jpe?g|png|gif|webp|avif|pdf|mp4|webm|mp3|ogg|zip))$ index.php?__tomos_member_asset=$1 [END,QSA,NC]';
membersAssetRewriteCheck(
    preg_match('/^' . preg_quote($assetRule, '/') . '$/m', $htaccess) === 1,
    'direct content media URLs must dispatch to the Core access gate'
);
membersAssetRewriteCheck(
    in_array('.htaccess', $manifest, true),
    'the access-gating rewrite must be included in installed distributions'
);

echo "members_asset_rewrite_contract_check: OK\n";

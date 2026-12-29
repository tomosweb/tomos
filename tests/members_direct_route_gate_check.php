<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Tomos\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = dirname(__DIR__) . '/core/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use Tomos\App;
use Tomos\HtmlCache;
use Tomos\MembersAssetAccess;

function membersDirectRouteFail(string $message): void
{
    fwrite(STDERR, "FAIL: {$message}\n");
    exit(1);
}

function membersDirectRouteWrite(string $path, string $contents): void
{
    if (file_put_contents($path, $contents, LOCK_EX) === false) {
        membersDirectRouteFail('could not write dummy fixture');
    }
}

function membersDirectRouteRemoveTree(string $path): void
{
    if (!file_exists($path) && !is_link($path)) {
        return;
    }
    if (is_file($path) || is_link($path)) {
        @unlink($path);
        return;
    }
    foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $item) {
        membersDirectRouteRemoveTree($path . DIRECTORY_SEPARATOR . $item);
    }
    @rmdir($path);
}

$root = sys_get_temp_dir() . '/tomos-members-direct-route-' . bin2hex(random_bytes(6));
$contentDir = $root . '/content';
$cacheDir = $root . '/cache';
$themeDir = $root . '/themes/test-theme';
@mkdir($contentDir, 0777, true);
@mkdir($cacheDir . '/html', 0777, true);
@mkdir($themeDir . '/templates', 0777, true);
@mkdir($themeDir . '/assets', 0777, true);

try {
    membersDirectRouteWrite($themeDir . '/theme.json', json_encode([
        'name' => 'test-theme',
        'display_name' => 'Members Direct Route Fixture',
        'version' => '1.0.0',
        'supports' => ['responsive' => true],
    ], JSON_UNESCAPED_SLASHES));
    membersDirectRouteWrite($themeDir . '/templates/layout.html', '<html><body>{{{ page.body }}}</body></html>');
    membersDirectRouteWrite($themeDir . '/templates/page.html', '<article>{{{ page.content }}}</article>');
    membersDirectRouteWrite($themeDir . '/assets/style.css', 'body{}');
    membersDirectRouteWrite($root . '/theme-settings.php', "<?php\nreturn [];\n");
    membersDirectRouteWrite(
        $contentDir . '/restricted-fixture.md',
        "---\ntitle: Restricted Fixture\nvisibility: followers\n---\n![private](/content/restricted-fixture.png)\nMEMBERS_PRIVATE_BODY_SENTINEL\n"
    );
    membersDirectRouteWrite($contentDir . '/restricted-fixture.png', 'MEMBERS_PRIVATE_ASSET_SENTINEL');

    $config = [
        'site' => [
            'name' => 'Members Direct Route Fixture',
            'description' => '',
            'url' => 'https://example.test',
            'base_path' => '',
            'public_base_path' => '',
        ],
        'paths' => [
            'content_dir' => $contentDir,
            'cache_dir' => $cacheDir,
            'theme_dir' => $root . '/themes',
            'inbox_dir' => $root . '/inbox',
        ],
        'theme' => ['name' => 'test-theme'],
        'features' => [
            'metadata_cache' => false,
            'html_cache' => true,
            'rss' => false,
            'sitemap' => false,
        ],
        'security' => [
            'allow_raw_html' => false,
            'content_security_policy' => false,
        ],
        'analytics' => ['ga4_measurement_id' => ''],
        'members' => [
            'site_visibility' => 'public',
            'owner_did' => 'did:plc:fixtureowner',
        ],
    ];

    $app = new App($config);
    http_response_code(200);
    ob_start();
    try {
        $app->run('/restricted-fixture/');
        $html = (string) ob_get_contents();
    } finally {
        ob_end_clean();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    if (http_response_code() !== 404) {
        membersDirectRouteFail('anonymous direct route to followers-only article must return 404');
    }
    if (strpos($html, 'MEMBERS_PRIVATE_BODY_SENTINEL') !== false) {
        membersDirectRouteFail('denied response must not include the private article body');
    }
    $cachedHtml = (new HtmlCache($cacheDir, true))->getPath('restricted-fixture.md');
    if (is_file($cachedHtml)) {
        membersDirectRouteFail('denied request must not render or cache the private article body');
    }

    http_response_code(200);
    ob_start();
    try {
        (new MembersAssetAccess($config))->serve('restricted-fixture.png');
        $assetResponse = (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (http_response_code() !== 404) {
        membersDirectRouteFail('direct request to an image referenced by a followers-only article must return 404');
    }
    if (strpos($assetResponse, 'MEMBERS_PRIVATE_ASSET_SENTINEL') !== false) {
        membersDirectRouteFail('denied image response must not include the private asset bytes');
    }

    echo "members_direct_route_gate_check: OK\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    membersDirectRouteRemoveTree($root);
}

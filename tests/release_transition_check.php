<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$targetVersion = trim((string) file_get_contents($root . '/VERSION'));
$fromVersion = trim((string) (getenv('TOMOS_RELEASE_FROM_VERSION') ?: ''));
$fromRef = trim((string) (getenv('TOMOS_RELEASE_FROM_REF') ?: ''));
$installMembersRoutes = $fromVersion === '1.1.16' && $targetVersion === '1.1.17';
if ($fromVersion === '' || preg_match('/\A[0-9]+(?:\.[0-9]+)*\z/', $fromVersion) !== 1) {
    throw new RuntimeException('TOMOS_RELEASE_FROM_VERSION must be provided as a stable version');
}
if ($fromRef === '') {
    $fromRef = 'refs/tomos-public/v' . $fromVersion;
}
require_once $root . '/tools/UpdateFileSet.php';
if ($targetVersion === '1.1.11') {
    require_once $root . '/tools/check-v1.1.11-scope.php';
    checkV111Scope($root, $fromRef);
}
// The caller provides the formally released public baseline explicitly.
$runtimeFiles = UpdateFileSet::fromGitDiff($root, $fromRef, 'HEAD');
if (!in_array('VERSION', $runtimeFiles, true)) {
    $runtimeFiles[] = 'VERSION';
    sort($runtimeFiles);
}

if (preg_match('/\A[0-9]+(?:\.[0-9]+)*\z/', $targetVersion) !== 1) {
    throw new RuntimeException('release transition check requires a stable VERSION');
}
if (!version_compare($fromVersion, $targetVersion, '<')) {
    throw new RuntimeException($fromVersion . ' must compare older than ' . $targetVersion);
}

$tmp = sys_get_temp_dir() . '/tomos-release-transition-' . bin2hex(random_bytes(8));
if (!mkdir($tmp, 0700, true)) {
    throw new RuntimeException('could not create release transition fixture');
}

try {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $privateKey = '';
    if ($key === false || !openssl_pkey_export($key, $privateKey)) {
        throw new RuntimeException('could not create test signing key');
    }
    $keyPath = $tmp . '/private.pem';
    file_put_contents($keyPath, $privateKey, LOCK_EX);

    $legacyRequiredList = $tmp . '/required-installed-files-' . $fromVersion . '.txt';
    $legacyRequiredRaw = shell_exec('git -C ' . escapeshellarg($root) . ' show ' . escapeshellarg($fromRef . ':core/required-installed-files.txt'));
    if (!is_string($legacyRequiredRaw) || $legacyRequiredRaw === '' || file_put_contents($legacyRequiredList, $legacyRequiredRaw, LOCK_EX) === false) {
        throw new RuntimeException('could not materialize legacy required-installed-files baseline');
    }

    $output = $tmp . '/tomos-update-' . $fromVersion . '-to-' . $targetVersion . '.zip';
    $command = escapeshellarg(PHP_BINARY)
        . ' ' . escapeshellarg($root . '/tools/build-update-package.php')
        . ' ' . escapeshellarg('--from=' . $fromVersion)
        . ' ' . escapeshellarg('--version=' . $targetVersion)
        . ' ' . escapeshellarg('--private-key=' . $keyPath)
        . ' ' . escapeshellarg('--output=' . $output);
    if (!$installMembersRoutes) {
        $command .= ' ' . escapeshellarg('--bootstrap-legacy-required-list=' . $legacyRequiredList);
    }
    foreach ($runtimeFiles as $runtimeFile) {
        $command .= ' ' . escapeshellarg('--file=' . $runtimeFile);
    }

    $lines = [];
    $code = 0;
    exec($command . ' 2>&1', $lines, $code);
    if ($code !== 0) {
        throw new RuntimeException($fromVersion . ' -> ' . $targetVersion . ' update package build failed: ' . implode("\n", $lines));
    }

    $zip = new ZipArchive();
    if ($zip->open($output) !== true) {
        throw new RuntimeException($fromVersion . ' -> ' . $targetVersion . ' update package is not readable');
    }
    try {
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        if (!is_array($manifest)) {
            throw new RuntimeException($targetVersion . ' manifest is not valid JSON');
        }
        if (($manifest['product'] ?? null) !== 'Tomos') {
            throw new RuntimeException($targetVersion . ' manifest product mismatch');
        }
        if (($manifest['from_version'] ?? null) !== $fromVersion) {
            throw new RuntimeException($targetVersion . ' manifest from_version mismatch');
        }
        if (($manifest['version'] ?? null) !== $targetVersion) {
            throw new RuntimeException($targetVersion . ' manifest version mismatch');
        }
        if (array_key_exists('minimum_version', $manifest)) {
            throw new RuntimeException($targetVersion . ' normal update must not contain legacy minimum_version');
        }
        $manifestPaths = array_keys(is_array($manifest['files'] ?? null) ? $manifest['files'] : []);
        sort($manifestPaths);
        if ($targetVersion === '1.1.11') {
            checkV111Zip($zip, $root);
        }
        $expectedPaths = UpdateFileSet::packagePaths($runtimeFiles);
        if (!$installMembersRoutes && in_array('core/required-installed-files.txt', $runtimeFiles, true)) {
            $expectedPaths[] = 'core/updater-pending/required-installed-files.txt';
            $expectedPaths[] = 'core/updater-pending/required-installed-files.meta.json';
        }
        sort($expectedPaths);
        if ($manifestPaths !== $expectedPaths) {
            throw new RuntimeException('manifest does not exactly cover the derived runtime update set');
        }
        foreach ($runtimeFiles as $path) {
            $packagePaths = UpdateFileSet::packagePaths([$path]);
            $protectedGuardPayloads = [
                'cache/.htaccess' => 'core/updater-pending/cache-htaccess',
                'storage/.htaccess' => 'core/updater-pending/storage-htaccess',
                'trash/.htaccess' => 'core/updater-pending/trash-htaccess',
            ];
            $payloadPath = $path === 'docs/theme/theme-rules.json'
                ? 'core/updater-pending/theme-rules.json'
                : (!$installMembersRoutes && $path === 'core/required-installed-files.txt'
                    ? 'core/updater-pending/required-installed-files.txt'
                    : (($protectedGuardPayloads[$path] ?? null)
                        ?: (array_values(array_filter($packagePaths, static fn (string $value): bool => substr($value, -4) === '.php'))[0] ?? $path)));
            $bytes = $zip->getFromName('files/' . $payloadPath);
            if (!is_string($bytes)) {
                throw new RuntimeException($targetVersion . ' package payload missing: ' . $path);
            }
            if (($manifest['files'][$payloadPath] ?? null) !== hash('sha256', $bytes)) {
                throw new RuntimeException($targetVersion . ' manifest hash mismatch: ' . $path);
            }
            if ((!$installMembersRoutes || $path !== 'core/required-installed-files.txt')
                && in_array($path, ['update/index.php', 'core/UpdateService.php', 'core/UpdateLock.php', 'docs/theme/theme-rules.json', 'cache/.htaccess', 'storage/.htaccess', 'trash/.htaccess', 'core/required-installed-files.txt', 'oauth-client-metadata.json.php', 'tomos-bluesky-jwks.json.php'], true)) {
                $metadataPath = $path === 'docs/theme/theme-rules.json'
                    ? 'core/updater-pending/theme-rules.meta.json'
                    : ($path === 'core/required-installed-files.txt'
                        ? 'core/updater-pending/required-installed-files.meta.json'
                        : (string) (array_values(array_filter($packagePaths, static fn (string $value): bool => substr($value, -5) === '.json'))[0] ?? ''));
                $metadataBytes = $zip->getFromName('files/' . $metadataPath);
                if (!is_string($metadataBytes)) {
                    throw new RuntimeException($targetVersion . ' pending updater metadata missing');
                }
                $metadata = json_decode($metadataBytes, true);
                if (!is_array($metadata) || ($metadata['target'] ?? null) !== $path) {
                    throw new RuntimeException($targetVersion . ' pending updater metadata target mismatch');
                }
                if (($manifest['files'][$metadataPath] ?? null) !== hash('sha256', $metadataBytes)) {
                    throw new RuntimeException($targetVersion . ' pending updater metadata hash mismatch');
                }
            }
        }
        if (in_array('core/required-installed-files.txt', $runtimeFiles, true)) {
            $requiredBytes = $zip->getFromName('files/core/required-installed-files.txt');
            $expectedRequiredBytes = $installMembersRoutes
                ? file_get_contents($root . '/core/required-installed-files.txt')
                : $legacyRequiredRaw;
            if (!is_string($requiredBytes) || $requiredBytes !== $expectedRequiredBytes) {
                throw new RuntimeException($targetVersion . ' update required-file list mismatch');
            }
        } elseif ($zip->getFromName('files/core/required-installed-files.txt') !== false) {
            throw new RuntimeException($targetVersion . ' update must not include an unchanged required-file list');
        }

        $versionBytes = $zip->getFromName('files/VERSION');
        if (!is_string($versionBytes) || trim($versionBytes) !== $targetVersion) {
            throw new RuntimeException($targetVersion . ' package VERSION payload mismatch');
        }

        foreach (['VERSION'] as $requiredCurrentRuntime) {
            if (!in_array($requiredCurrentRuntime, $runtimeFiles, true)) {
                throw new RuntimeException('required current-release runtime was not derived: ' . $requiredCurrentRuntime);
            }
            $packagePaths = UpdateFileSet::packagePaths([$requiredCurrentRuntime]);
            $manifestHasPackagePath = false;
            foreach ($packagePaths as $packagePath) {
                if (isset($manifest['files'][$packagePath])) {
                    $manifestHasPackagePath = true;
                    break;
                }
            }
            if (!$manifestHasPackagePath) {
                throw new RuntimeException('required current-release runtime is missing from manifest: ' . $requiredCurrentRuntime);
            }
        }
    } finally {
        $zip->close();
    }

    $releaseNote = (string) file_get_contents($root . '/docs/releases/v' . $targetVersion . '.md');
    if (strpos($releaseNote, 'v' . $fromVersion . 'からv' . $targetVersion) === false) {
        throw new RuntimeException($targetVersion . ' release note must document the exact update transition');
    }

    if ($installMembersRoutes) {
        $publicKey = openssl_pkey_get_details($key)['key'];
        checkMembersUpgradeFromLegacy($root, $tmp, $fromRef, $output, $publicKey);
    }

    $artifactDir = trim((string) getenv('TOMOS_RELEASE_TRANSITION_ARTIFACT_DIR'));
    if ($artifactDir !== '') {
        if (!is_dir($artifactDir) && !mkdir($artifactDir, 0700, true)) {
            throw new RuntimeException('could not create release transition artifact directory');
        }
        $artifactName = 'tomos-update-' . $fromVersion . '-to-' . $targetVersion . '-TEST.zip';
        $artifactPath = rtrim($artifactDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $artifactName;
        if (!copy($output, $artifactPath)) {
            throw new RuntimeException('could not preserve test Update ZIP artifact');
        }
        $keyDetails = openssl_pkey_get_details($key);
        $publicKey = is_array($keyDetails) ? (string) ($keyDetails['key'] ?? '') : '';
        if ($publicKey === '') {
            throw new RuntimeException('could not export test public key');
        }
        $publicKeyPath = rtrim($artifactDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'test-public-key.pem';
        file_put_contents($publicKeyPath, $publicKey, LOCK_EX);
        $sha256 = hash_file('sha256', $artifactPath);
        file_put_contents(
            rtrim($artifactDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'SHA256SUMS',
            $sha256 . '  ' . $artifactName . "\n",
            LOCK_EX
        );
        file_put_contents(
            rtrim($artifactDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'TEST-ONLY.txt',
            "TEST ONLY - DO NOT PUBLISH\n"
            . 'Transition: v' . $fromVersion . ' -> v' . $targetVersion . "\n"
            . "This Update ZIP is signed with an ephemeral test key.\n"
            . "Use test-public-key.pem only in an isolated copy of the v{$fromVersion} test environment.\n",
            LOCK_EX
        );
        echo 'test update artifact: ' . $artifactPath . PHP_EOL;
        echo 'test update sha256: ' . $sha256 . PHP_EOL;
    }

    echo "release_transition_check: OK\n";
} finally {
    removeTree($tmp);
}

function checkMembersUpgradeFromLegacy(
    string $source,
    string $tmp,
    string $fromRef,
    string $package,
    string $publicKey
): void {
    $installation = $tmp . '/v1.1.16';
    mkdir($installation, 0700);
    $archive = $tmp . '/baseline.tar';
    $git = 'git -C ' . escapeshellarg($source);
    exec($git . ' archive --format=tar -o ' . escapeshellarg($archive) . ' ' . escapeshellarg($fromRef), $ignored, $status);
    if ($status !== 0) {
        throw new RuntimeException('could not archive the legacy installation');
    }
    exec('tar -xf ' . escapeshellarg($archive) . ' -C ' . escapeshellarg($installation), $ignored, $status);
    if ($status !== 0) {
        throw new RuntimeException('could not extract the legacy installation');
    }

    // Match the deployed copy, where the three physical endpoint files were absent.
    removeTree($installation . '/members');
    foreach (['update-tmp', 'update-backups', 'update-logs'] as $directory) {
        $storagePath = $installation . '/storage/' . $directory;
        if (!is_dir($storagePath) && !mkdir($storagePath, 0700, true)) {
            throw new RuntimeException('could not prepare the legacy update storage');
        }
    }
    file_put_contents($installation . '/update/public-key.pem', $publicKey);
    exec('cp -R ' . escapeshellarg($source . '/core/webauthn/vendor') . ' '
        . escapeshellarg($installation . '/core/webauthn/vendor'), $ignored, $status);
    if ($status !== 0) {
        throw new RuntimeException('could not copy installed WebAuthn dependencies to the legacy fixture');
    }

    require_once $installation . '/core/UpdateLock.php';
    require_once $installation . '/core/UpdateService.php';
    require_once $installation . '/core/InstalledIntegrityVerifier.php';
    $service = new Tomos\UpdateService($installation);
    if ($service->currentVersion() !== '1.1.16') {
        throw new RuntimeException('incorrect legacy fixture version');
    }
    $summary = $service->stageDownloadedPackage($package, 'members-transition', '1.1.16', '1.1.17');
    (new Tomos\InstalledIntegrityVerifier($installation))->verifyAfterUpdate(
        $service->apply($summary['id'], 'members-transition')
    );
    if ($service->currentVersion() !== '1.1.17') {
        throw new RuntimeException('the legacy updater did not retain v1.1.17');
    }

    $siteUrl = 'https://example.test/tomos-edit';
    file_put_contents($installation . '/config.php', '<?php return ' . var_export([
        'site' => ['url' => $siteUrl, 'base_path' => '/tomos-edit'],
    ], true) . ';');

    $entrypoint = $installation . '/index.php';
    foreach ([
        '/members/login/' => 'name="identifier"',
        '/members/auth/callback/' => 'OAuth state',
        '/members/oauth-client-metadata.json.php' => 'redirect_uris',
    ] as $path => $expectedBody) {
        $code = '$_SERVER["REQUEST_URI"] = ' . var_export('/tomos-edit' . $path, true)
            . '; $_SERVER["REQUEST_METHOD"] = "GET"; require ' . var_export($entrypoint, true) . ';';
        $body = shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code));
        if (!is_string($body) || strpos($body, $expectedBody) === false) {
            throw new RuntimeException('the updated front controller did not serve ' . $path);
        }
        if ($path === '/members/oauth-client-metadata.json.php') {
            $metadata = json_decode($body, true);
            if (($metadata['client_id'] ?? '') !== $siteUrl . $path
                || ($metadata['redirect_uris'] ?? []) !== [$siteUrl . '/members/auth/callback/']
            ) {
                throw new RuntimeException('the Members OAuth URLs changed after the Browser Update');
            }
        }
    }
}

function removeTree(string $path): void
{
    if (!file_exists($path) && !is_link($path)) {
        return;
    }
    if (is_file($path) || is_link($path)) {
        @unlink($path);
        return;
    }
    foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $item) {
        removeTree($path . DIRECTORY_SEPARATOR . $item);
    }
    @rmdir($path);
}

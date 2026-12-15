<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$targetVersion = trim((string) file_get_contents($root . '/VERSION'));
$fromVersion = trim((string) (getenv('TOMOS_RELEASE_FROM_VERSION') ?: ''));
$fromRef = trim((string) (getenv('TOMOS_RELEASE_FROM_REF') ?: ''));
$bootstrapUpdate = getenv('TOMOS_UPDATE_BOOTSTRAP') === '1';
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
// The bootstrap artifact updates the server allowlist first; defer endpoint paths to the next signed transition.
if (getenv('TOMOS_UPDATE_BOOTSTRAP') === '1') {
    $runtimeFiles = array_values(array_filter(
        $runtimeFiles,
        static fn (string $path): bool => strpos($path, 'members/') !== 0
    ));
} elseif ($fromVersion === '1.1.16' && $targetVersion === '1.1.17') {
    $runtimeFiles = array_merge($runtimeFiles, [
        'members/oauth-client-metadata.json.php',
        'members/login/index.php',
        'members/auth/callback/index.php',
    ]);
}
$runtimeFiles = array_values(array_unique($runtimeFiles));
sort($runtimeFiles);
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
        . ' ' . escapeshellarg('--output=' . $output)
        . ' ' . escapeshellarg('--bootstrap-legacy-required-list=' . $legacyRequiredList);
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
        if (in_array('core/required-installed-files.txt', $runtimeFiles, true)) {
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
                : ($path === 'core/required-installed-files.txt'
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
            if (in_array($path, ['update/index.php', 'core/UpdateService.php', 'core/UpdateLock.php', 'docs/theme/theme-rules.json', 'cache/.htaccess', 'storage/.htaccess', 'trash/.htaccess', 'core/required-installed-files.txt', 'oauth-client-metadata.json.php', 'tomos-bluesky-jwks.json.php'], true)) {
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
            $legacyRequiredBytes = $zip->getFromName('files/core/required-installed-files.txt');
            if (!is_string($legacyRequiredBytes) || $legacyRequiredBytes !== $legacyRequiredRaw) {
                throw new RuntimeException($targetVersion . ' main update must retain the v' . $fromVersion . ' required-file list until finalize');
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
            . 'Stage 1 (bootstrap): v' . $fromVersion . ' -> v' . $targetVersion . "\n"
            . 'Stage 2 (Members recovery): v' . $targetVersion . ' -> v' . $targetVersion . "\n"
            . "Both ZIPs use the same ephemeral test key.\n"
            . "Use only in the isolated verification site.\n",
            LOCK_EX
        );
        echo 'test update artifact: ' . $artifactPath . PHP_EOL;
        echo 'test update sha256: ' . $sha256 . PHP_EOL;
    }

    if ($bootstrapUpdate) {
        $recoveryFiles = [
            'VERSION',
            'members/oauth-client-metadata.json.php',
            'members/login/index.php',
            'members/auth/callback/index.php',
        ];
        sort($recoveryFiles);
        $recoveryOutput = $tmp . '/tomos-update-' . $targetVersion . '-recovery.zip';
        $recoveryCommand = escapeshellarg(PHP_BINARY)
            . ' ' . escapeshellarg($root . '/tools/build-update-package.php')
            . ' ' . escapeshellarg('--from=' . $targetVersion)
            . ' ' . escapeshellarg('--version=' . $targetVersion)
            . ' ' . escapeshellarg('--recovery')
            . ' ' . escapeshellarg('--private-key=' . $keyPath)
            . ' ' . escapeshellarg('--output=' . $recoveryOutput);
        foreach ($recoveryFiles as $recoveryFile) {
            $recoveryCommand .= ' ' . escapeshellarg('--file=' . $recoveryFile);
        }
        $recoveryLines = [];
        $recoveryCode = 0;
        exec($recoveryCommand . ' 2>&1', $recoveryLines, $recoveryCode);
        if ($recoveryCode !== 0) {
            throw new RuntimeException('same-version Members recovery package build failed: ' . implode("\n", $recoveryLines));
        }

        $recoveryZip = new ZipArchive();
        if ($recoveryZip->open($recoveryOutput) !== true) {
            throw new RuntimeException('Members recovery package is not readable');
        }
        try {
            $recoveryManifestRaw = $recoveryZip->getFromName('manifest.json');
            $recoverySignature = $recoveryZip->getFromName('manifest.sig');
            $recoveryManifest = is_string($recoveryManifestRaw) ? json_decode($recoveryManifestRaw, true) : null;
            $keyDetails = openssl_pkey_get_details($key);
            $testPublicKey = is_array($keyDetails) ? (string) ($keyDetails['key'] ?? '') : '';
            if (!is_array($recoveryManifest)
                || ($recoveryManifest['product'] ?? null) !== 'Tomos'
                || ($recoveryManifest['from_version'] ?? null) !== $targetVersion
                || ($recoveryManifest['version'] ?? null) !== $targetVersion
                || ($recoveryManifest['recovery'] ?? null) !== true
                || !is_string($recoveryManifestRaw)
                || !is_string($recoverySignature)
                || $testPublicKey === ''
                || openssl_verify($recoveryManifestRaw, $recoverySignature, $testPublicKey, OPENSSL_ALGO_SHA256) !== 1
            ) {
                throw new RuntimeException('Members recovery manifest or signature is invalid');
            }
            $recoveryManifestPaths = array_keys(is_array($recoveryManifest['files'] ?? null) ? $recoveryManifest['files'] : []);
            sort($recoveryManifestPaths);
            $expectedRecoveryPaths = UpdateFileSet::packagePaths($recoveryFiles);
            sort($expectedRecoveryPaths);
            if ($recoveryManifestPaths !== $expectedRecoveryPaths
                || $recoveryZip->numFiles !== count($expectedRecoveryPaths) + 2
            ) {
                throw new RuntimeException('Members recovery manifest does not exactly cover its files');
            }
            foreach ($expectedRecoveryPaths as $recoveryPath) {
                $bytes = $recoveryZip->getFromName('files/' . $recoveryPath);
                if (!is_string($bytes)
                    || ($recoveryManifest['files'][$recoveryPath] ?? null) !== hash('sha256', $bytes)
                ) {
                    throw new RuntimeException('Members recovery payload hash mismatch: ' . $recoveryPath);
                }
            }
        } finally {
            $recoveryZip->close();
        }

        if ($artifactDir !== '') {
            $recoveryArtifactName = 'tomos-update-' . $targetVersion . '-recovery-TEST.zip';
            $recoveryArtifactPath = rtrim($artifactDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $recoveryArtifactName;
            if (!copy($recoveryOutput, $recoveryArtifactPath)) {
                throw new RuntimeException('could not preserve Members recovery Update ZIP artifact');
            }
            $recoverySha256 = hash_file('sha256', $recoveryArtifactPath);
            file_put_contents(
                rtrim($artifactDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'SHA256SUMS',
                $recoverySha256 . '  ' . $recoveryArtifactName . "\n",
                FILE_APPEND | LOCK_EX
            );
            file_put_contents(
                rtrim($artifactDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'TEST-ONLY.txt',
                "Stage 2 recovery: v{$targetVersion} -> v{$targetVersion}; same ephemeral TEST key as stage 1.\n",
                FILE_APPEND | LOCK_EX
            );
            echo 'Members recovery artifact: ' . $recoveryArtifactPath . PHP_EOL;
            echo 'Members recovery sha256: ' . $recoverySha256 . PHP_EOL;
        }
    }

    echo "release_transition_check: OK\n";
} finally {
    removeTree($tmp);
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

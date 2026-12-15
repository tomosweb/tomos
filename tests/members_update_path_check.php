<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/tools/UpdateFileSet.php';
require_once dirname(__DIR__) . '/core/UpdateService.php';

use Tomos\UpdateService;

function membersUpdatePathCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$service = new UpdateService(sys_get_temp_dir());
$method = new ReflectionMethod(UpdateService::class, 'isAllowedUpdatePath');
$method->setAccessible(true);
$membersEndpoints = [
    'members/oauth-client-metadata.json.php',
    'members/login/index.php',
    'members/auth/callback/index.php',
];
foreach ($membersEndpoints as $path) {
    membersUpdatePathCheck(UpdateFileSet::isAllowedUpdatePath($path), 'builder must allow the explicit Members endpoint: ' . $path);
    membersUpdatePathCheck($method->invoke($service, $path), 'runtime updater must allow the explicit Members endpoint: ' . $path);
}
foreach ([
    'members/private/index.php',
    'members/admin/index.php',
    'members/login/../../config.php',
    'members/auth/callback/extra.php',
] as $path) {
    membersUpdatePathCheck(!UpdateFileSet::isAllowedUpdatePath($path), 'builder must reject non-entrypoint Members paths: ' . $path);
    membersUpdatePathCheck(!$method->invoke($service, $path), 'runtime updater must reject non-entrypoint Members paths: ' . $path);
}

echo "members_update_path_check: OK\\n";

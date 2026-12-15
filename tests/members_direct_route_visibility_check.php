<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Tomos\\\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = dirname(__DIR__) . '/core/' . str_replace('\\\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

function membersDirectRouteVisibilityCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tomos-members-direct-route-' . bin2hex(random_bytes(8));
$contentDir = $root . DIRECTORY_SEPARATOR . 'content';
if (!mkdir($contentDir, 0775, true)) {
    throw new RuntimeException('Could not create direct-route visibility fixture.');
}

try {
    file_put_contents(
        $contentDir . DIRECTORY_SEPARATOR . 'limited.md',
        "---\\ntitle: Limited fixture\\nvisibility: followers\\n---\\nRestricted fixture body.\\n"
    );
    file_put_contents(
        $contentDir . DIRECTORY_SEPARATOR . 'public.md',
        "---\\ntitle: Public fixture\\nvisibility: public\\n---\\nPublic fixture body.\\n"
    );

    $repository = new Tomos\\PageRepository($contentDir);
    $router = new Tomos\\Router('');
    $gate = new Tomos\\MembersAccessGate([]);

    $limitedResult = $repository->findByRoute($router->resolve('/limited'));
    membersDirectRouteVisibilityCheck($limitedResult->status === 'ok' && $limitedResult->page !== null, 'direct page lookup must find the limited article');
    membersDirectRouteVisibilityCheck(($limitedResult->page['visibility'] ?? null) === 'followers', 'direct page lookup must preserve the article visibility for Core authorization');
    membersDirectRouteVisibilityCheck(!$gate->canView($limitedResult->page), 'a limited article must remain denied with missing Members site configuration and no authenticated identity');

    $publicResult = $repository->findByRoute($router->resolve('/public'));
    membersDirectRouteVisibilityCheck($publicResult->status === 'ok' && $publicResult->page !== null, 'direct page lookup must find the public article');
    membersDirectRouteVisibilityCheck(($publicResult->page['visibility'] ?? null) === 'public', 'direct page lookup must preserve explicit public visibility');
    membersDirectRouteVisibilityCheck($gate->canView($publicResult->page), 'legacy public articles must remain visible when Members configuration is absent');
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}

echo "members_direct_route_visibility_check: OK\\n";

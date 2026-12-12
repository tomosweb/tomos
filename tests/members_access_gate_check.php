<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/MembersAccessPolicy.php';
require_once dirname(__DIR__) . '/core/MembersSession.php';
require_once dirname(__DIR__) . '/core/BlueskyOAuthHttpClient.php';
require_once dirname(__DIR__) . '/core/MembersRelationshipResolver.php';
require_once dirname(__DIR__) . '/core/MembersAccessGate.php';

use Tomos\MembersAccessGate;

function membersGateCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$publicGate = new MembersAccessGate([]);
membersGateCheck(
    $publicGate->canView(['visibility' => null]),
    'sites without Members configuration must keep existing pages public'
);
membersGateCheck(
    $publicGate->canView(['visibility' => 'public']),
    'public articles must not depend on an authenticated Members session'
);
membersGateCheck(
    !$publicGate->canView(['visibility' => 'invalid']),
    'unknown article visibility must deny access'
);

$limitedGate = new MembersAccessGate([
    'members' => ['site_visibility' => 'followers', 'owner_did' => 'did:plc:owner'],
]);
membersGateCheck(
    !$limitedGate->canView(['visibility' => 'public']),
    'site ceiling must reject explicitly public articles on a followers-only site'
);
membersGateCheck(
    !$limitedGate->canView(['visibility' => 'followers']),
    'limited content must deny unauthenticated visitors'
);
membersGateCheck(
    $limitedGate->filterVisiblePages([
        ['path' => 'public.md', 'visibility' => 'public'],
        ['path' => 'private.md', 'visibility' => 'followers'],
    ]) === [],
    'a followers-only site must not expose broader content in any caller-provided list'
);

echo "members_access_gate_check: OK\n";

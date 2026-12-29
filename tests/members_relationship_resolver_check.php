<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/MembersSession.php';
require_once dirname(__DIR__) . '/core/BlueskyOAuthHttpClient.php';
require_once dirname(__DIR__) . '/core/MembersRelationshipResolver.php';

use Tomos\MembersRelationshipResolver;
use Tomos\BlueskyOAuthHttpClient;
use Tomos\BlueskyOAuthHttpResponse;

function membersRelationshipCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$viewer = 'did:plc:viewer123';
$owner = 'did:plc:owner456';
$both = [
    'actor' => $viewer,
    'relationships' => [[
        '$type' => 'app.bsky.graph.defs#relationship',
        'did' => $owner,
        'following' => 'at://did:plc:viewer123/app.bsky.graph.follow/one',
        'followedBy' => 'at://did:plc:owner456/app.bsky.graph.follow/two',
    ]],
];
$query = parse_url(MembersRelationshipResolver::requestUrl($viewer, $owner), PHP_URL_QUERY);
membersRelationshipCheck(
    $query === 'actor=did%3Aplc%3Aviewer123&others=did%3Aplc%3Aowner456',
    'XRPC must receive the owner under the unindexed others parameter'
);

$parsed = MembersRelationshipResolver::parseRelationship($viewer, $owner, $both);
membersRelationshipCheck($parsed === [
    'viewer_follows_owner' => true,
    'owner_follows_viewer' => true,
], 'relationship direction must be explicit and mutual');

$oneWay = $both;
unset($oneWay['relationships'][0]['followedBy']);
$parsedOneWay = MembersRelationshipResolver::parseRelationship($viewer, $owner, $oneWay);
membersRelationshipCheck($parsedOneWay === [
    'viewer_follows_owner' => true,
    'owner_follows_viewer' => false,
], 'missing reverse edge must not satisfy mutual follow');

$none = $both;
unset($none['relationships'][0]['following'], $none['relationships'][0]['followedBy']);
$parsedNone = MembersRelationshipResolver::parseRelationship($viewer, $owner, $none);
membersRelationshipCheck($parsedNone === [
    'viewer_follows_owner' => false,
    'owner_follows_viewer' => false,
], 'no public relationship URIs must be treated as no follow');

membersRelationshipCheck(
    MembersRelationshipResolver::parseRelationship('did:plc:attacker', $owner, $both) === null,
    'response actor mismatch must fail closed'
);
$mismatchedOther = $both;
$mismatchedOther['relationships'][0]['did'] = 'did:plc:someoneelse';
membersRelationshipCheck(
    MembersRelationshipResolver::parseRelationship($viewer, $owner, $mismatchedOther) === null,
    'response for another account must fail closed'
);
membersRelationshipCheck(
    MembersRelationshipResolver::parseRelationship($viewer, $owner, ['actor' => $viewer, 'relationships' => []]) === null,
    'missing relationship response must fail closed'
);
membersRelationshipCheck(
    MembersRelationshipResolver::parseRelationship($viewer, $owner, [
        'actor' => $viewer,
        'relationships' => [['did' => $owner, 'following' => 'at://did:plc:someoneelse/app.bsky.graph.follow/forged']],
    ]) === null,
    'a follow URI belonging to a different actor is indeterminate, not an allow'
);
membersRelationshipCheck(
    MembersRelationshipResolver::CACHE_TTL === 300,
    'relationship allow decisions must not be cached longer than five minutes'
);

foreach (['blocking', 'blockedBy', 'blockingByList', 'blockedByList'] as $field) {
    $blocked = $both;
    $blocked['relationships'][0][$field] = 'at://did:plc:viewer123/example/one';
    membersRelationshipCheck(
        MembersRelationshipResolver::parseRelationship($viewer, $owner, $blocked) === $parsedNone,
        'a block must suppress both follow edges'
    );
}

$fixtureRoot = sys_get_temp_dir() . '/tomos-members-relationship-' . bin2hex(random_bytes(8));
mkdir($fixtureRoot, 0700);
$resolveFixture = static function (
    string $name,
    int $status = 200,
    ?array $payload = null,
    bool $invalidJson = false,
    bool $transportFailure = false
) use ($fixtureRoot, $viewer, $owner): ?array {
    $url = '';
    $request = static function (string $requestUrl, array $headers) use (&$url, $status, $payload, $invalidJson, $transportFailure): BlueskyOAuthHttpResponse {
        $url = $requestUrl;
        if ($transportFailure) {
            throw new RuntimeException('fixture transport failure');
        }
        $body = $invalidJson ? '{' : json_encode($payload ?? [], JSON_THROW_ON_ERROR);
        return new BlueskyOAuthHttpResponse($status, $body, []);
    };
    $resolver = new MembersRelationshipResolver($fixtureRoot . '/' . $name, null, $request);
    $result = $resolver->relationship($viewer, $owner);
    if (strpos($url, 'others=did%3Aplc%3Aowner456') === false || strpos($url, 'others%5B0%5D=') !== false) {
        throw new RuntimeException('resolver sent an invalid XRPC others parameter');
    }
    return $result;
};
$resolvedMutual = $resolveFixture('mutual', 200, $both);
membersRelationshipCheck(
    ($resolvedMutual['viewer_follows_owner'] ?? null) === true
        && ($resolvedMutual['owner_follows_viewer'] ?? null) === true
        && is_int($resolvedMutual['checked_at'] ?? null),
    'valid mutual follow response resolves both directions'
);
$resolvedFollower = $resolveFixture('follower', 200, $oneWay);
membersRelationshipCheck(
    ($resolvedFollower['viewer_follows_owner'] ?? null) === true
        && ($resolvedFollower['owner_follows_viewer'] ?? null) === false,
    'valid one-way follower resolves only the viewer-to-owner edge'
);
$ownerOnly = $both;
unset($ownerOnly['relationships'][0]['following']);
$resolvedOwnerOnly = $resolveFixture('owner-only', 200, $ownerOnly);
membersRelationshipCheck(
    ($resolvedOwnerOnly['viewer_follows_owner'] ?? null) === false
        && ($resolvedOwnerOnly['owner_follows_viewer'] ?? null) === true,
    'owner-only follow is an explicit non-follower result'
);
$resolvedNone = $resolveFixture('none', 200, $none);
membersRelationshipCheck(
    ($resolvedNone['viewer_follows_owner'] ?? null) === false
        && ($resolvedNone['owner_follows_viewer'] ?? null) === false,
    'a verified response with no edges is an explicit non-follower result'
);
membersRelationshipCheck($resolveFixture('http-error', 503, $both) === null, 'upstream errors are indeterminate');
membersRelationshipCheck($resolveFixture('invalid-json', 200, null, true) === null, 'invalid JSON is indeterminate');
membersRelationshipCheck($resolveFixture('transport-error', 200, null, false, true) === null, 'transport errors are indeterminate');
$wrongActor = $both;
$wrongActor['actor'] = 'did:plc:someoneelse';
membersRelationshipCheck($resolveFixture('wrong-actor', 200, $wrongActor) === null, 'a response for another actor is indeterminate');
membersRelationshipCheck($resolveFixture('missing-target', 200, ['actor' => $viewer, 'relationships' => []]) === null, 'an omitted target is indeterminate');

$tree = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($fixtureRoot, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($tree as $entry) {
    $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
}
rmdir($fixtureRoot);

echo "members_relationship_resolver_check: OK\n";

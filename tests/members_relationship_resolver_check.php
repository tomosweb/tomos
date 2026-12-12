<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/MembersSession.php';
require_once dirname(__DIR__) . '/core/BlueskyOAuthHttpClient.php';
require_once dirname(__DIR__) . '/core/MembersRelationshipResolver.php';

use Tomos\MembersRelationshipResolver;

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
    MembersRelationshipResolver::CACHE_TTL === 300,
    'relationship allow decisions must not be cached longer than five minutes'
);

echo "members_relationship_resolver_check: OK\n";

<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/MembersAccessPolicy.php';

use Tomos\MembersAccessPolicy;

function membersCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$matrix = [
    'public' => ['public', 'followers', 'mutual'],
    'followers' => ['followers', 'mutual'],
    'mutual' => ['mutual'],
];
foreach ($matrix as $site => $expected) {
    membersCheck(
        MembersAccessPolicy::allowedArticleVisibilities($site) === $expected,
        'site ' . $site . ' must expose only the configured and narrower audiences'
    );
}

membersCheck(
    MembersAccessPolicy::siteVisibility(null) === MembersAccessPolicy::PUBLIC,
    'missing site visibility must preserve existing public-site behavior'
);
membersCheck(
    MembersAccessPolicy::siteVisibility('invalid') === MembersAccessPolicy::MUTUAL,
    'invalid site visibility must fail closed'
);
membersCheck(
    MembersAccessPolicy::forNewArticle('followers', null) === 'followers',
    'new articles without a visibility field must use the site default'
);
membersCheck(
    MembersAccessPolicy::forNewArticle('public', 'mutual') === 'mutual',
    'new articles may select a narrower visibility'
);
membersCheck(
    MembersAccessPolicy::forNewArticle('followers', 'public') === null,
    'site ceiling must reject a broader new-article visibility'
);
membersCheck(
    MembersAccessPolicy::forExistingArticle('public', 'mutual', null) === 'mutual',
    'old clients must preserve the current visibility on update'
);
membersCheck(
    MembersAccessPolicy::forExistingArticle('followers', 'mutual', null) === 'mutual',
    'old clients must preserve an allowed limited visibility on update'
);
membersCheck(
    MembersAccessPolicy::forExistingArticle('followers', 'public', null) === null,
    'an article outside a narrowed site ceiling must not be silently published'
);
membersCheck(
    MembersAccessPolicy::forExistingArticle('public', 'mutual', 'public') === 'public',
    'an explicit visibility change may widen an article on a public site'
);
membersCheck(
    MembersAccessPolicy::forExistingArticle('mutual', 'followers', 'followers') === null,
    'site ceiling must reject a broader existing-article update'
);

membersCheck(
    MembersAccessPolicy::canView('public', null, null),
    'public content must remain available during relationship API outages'
);
membersCheck(
    !MembersAccessPolicy::canView('followers', null, true),
    'unknown follower status must deny limited content'
);
membersCheck(
    !MembersAccessPolicy::canView('followers', false, true),
    'a non-follower must not view follower-only content'
);
membersCheck(
    MembersAccessPolicy::canView('followers', true, false),
    'a follower may view follower-only content'
);
membersCheck(
    !MembersAccessPolicy::canView('mutual', true, false),
    'one-way following must not satisfy mutual-follow visibility'
);
membersCheck(
    MembersAccessPolicy::canView('mutual', true, true),
    'two-way following may view mutual-only content'
);
membersCheck(
    !MembersAccessPolicy::canView('unexpected', true, true),
    'unknown article visibility must deny limited content'
);

echo "members_access_policy_check: OK\n";

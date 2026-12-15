<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/MembersAccessPolicy.php';
require_once dirname(__DIR__) . '/core/FrontMatterParser.php';
require_once dirname(__DIR__) . '/core/MembersArticleVisibility.php';

use Tomos\MembersArticleVisibility;

function membersArticleVisibilityCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$created = MembersArticleVisibility::prepare("# Hello\n\nBody\n", '', false, []);
membersArticleVisibilityCheck(!empty($created['ok']), 'new public articles must be accepted');
membersArticleVisibilityCheck(strpos($created['content'], "visibility: public\n") !== false, 'new articles must persist their default visibility');

$existing = "---\ntitle: Existing\nvisibility: mutual\n---\nBody\n";
$updated = MembersArticleVisibility::prepare("---\ntitle: Existing\n---\nEdited\n", $existing, true, []);
membersArticleVisibilityCheck(!empty($updated['ok']), 'older clients may edit existing articles');
membersArticleVisibilityCheck(($updated['visibility'] ?? '') === 'mutual', 'omitted visibility must preserve the existing article value');
membersArticleVisibilityCheck(substr_count($updated['content'], 'visibility:') === 1, 'preserved visibility must be written exactly once');

$tooBroad = MembersArticleVisibility::prepare("---\nvisibility: public\n---\n", '', false, ['site_visibility' => 'followers']);
membersArticleVisibilityCheck(empty($tooBroad['ok']), 'the site ceiling must reject an explicitly broader new article');
$allowed = MembersArticleVisibility::prepare("---\nvisibility: mutual\n---\n", '', false, ['site_visibility' => 'followers']);
membersArticleVisibilityCheck(!empty($allowed['ok']) && ($allowed['visibility'] ?? '') === 'mutual', 'a narrower article visibility must be accepted');

echo "members_article_visibility_check: OK\n";

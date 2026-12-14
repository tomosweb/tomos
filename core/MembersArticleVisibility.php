<?php

declare(strict_types=1);

namespace Tomos;

/**
 * Resolves and persists article visibility at the Core write boundary.
 */
final class MembersArticleVisibility
{
    public static function prepare(string $markdown, string $currentMarkdown, bool $existingArticle, array $members): array
    {
        $siteVisibility = MembersAccessPolicy::siteVisibility(
            isset($members['site_visibility']) ? (string) $members['site_visibility'] : null
        );
        $parser = new FrontMatterParser();
        $currentVisibility = MembersAccessPolicy::PUBLIC;

        if ($existingArticle) {
            $current = $parser->parse($currentMarkdown);
            if (!$current['has_frontmatter']) {
                if (preg_match('/\A---(?:\r\n|\n|\r|\z)/', $currentMarkdown) === 1) {
                    return self::error();
                }
            } else {
                $currentKeys = (array) ($current['metadata']['__frontmatter_keys'] ?? []);
                if (in_array('visibility', $currentKeys, true)) {
                    $raw = $current['metadata']['visibility'] ?? null;
                    if (!is_string($raw)) {
                        return self::error();
                    }
                    $normalized = MembersAccessPolicy::normalize(str_replace(["'", '"'], '', trim($raw)));
                    if ($normalized === null) {
                        return self::error();
                    }
                    $currentVisibility = $normalized;
                }
            }
        }

        $parsed = $parser->parse($markdown);
        if (!$parsed['has_frontmatter'] && preg_match('/\A---(?:\r\n|\n|\r|\z)/', $markdown) === 1) {
            return self::error();
        }
        $keys = (array) ($parsed['metadata']['__frontmatter_keys'] ?? []);
        $requested = null;
        if (in_array('visibility', $keys, true)) {
            $rawRequested = $parsed['metadata']['visibility'] ?? null;
            if (!is_string($rawRequested)) {
                return self::error();
            }
            $rawRequested = trim(str_replace(["'", '"'], '', $rawRequested));
            if ($rawRequested !== '') {
                $requested = MembersAccessPolicy::normalize($rawRequested);
                if ($requested === null) {
                    return self::error();
                }
            }
        }

        $visibility = $existingArticle
            ? MembersAccessPolicy::forExistingArticle($siteVisibility, $currentVisibility, $requested)
            : MembersAccessPolicy::forNewArticle($siteVisibility, $requested);
        if ($visibility === null) {
            return self::error();
        }

        $content = self::writeVisibility($markdown, $parsed['has_frontmatter'], $visibility);
        if ($content === null) {
            return self::error();
        }
        return ['ok' => true, 'error' => '', 'content' => $content, 'visibility' => $visibility];
    }

    public static function set(string $markdown, string $visibility): ?string
    {
        $normalized = MembersAccessPolicy::normalize($visibility);
        if ($normalized === null) {
            return null;
        }
        $parsed = (new FrontMatterParser())->parse($markdown);
        if (!$parsed['has_frontmatter'] && preg_match('/\A---(?:\r\n|\n|\r|\z)/', $markdown) === 1) {
            return null;
        }
        return self::writeVisibility($markdown, $parsed['has_frontmatter'], $normalized);
    }

    private static function writeVisibility(string $markdown, bool $hasFrontMatter, string $visibility): ?string
    {
        if (!$hasFrontMatter) {
            $lineEnding = strpos($markdown, "\r\n") !== false ? "\r\n" : "\n";
            return '---' . $lineEnding . 'visibility: ' . $visibility . $lineEnding . '---' . $lineEnding . $markdown;
        }
        if (preg_match('/\A---(\r\n|\n|\r)/', $markdown, $opening) !== 1) {
            return null;
        }
        $lineEnding = $opening[1];
        $frontStart = strlen($opening[0]);
        if (preg_match('/(\r\n|\n|\r)---[ \t]*(?=(?:\r\n|\n|\r)|\z)/', $markdown, $closing, PREG_OFFSET_CAPTURE, $frontStart) !== 1) {
            return null;
        }
        $offset = (int) $closing[0][1];
        $frontMatter = substr($markdown, $frontStart, $offset - $frontStart);
        $frontMatter = preg_replace('/^visibility:[^\r\n]*(?:\r\n|\n|\r)?/mi', '', $frontMatter) ?? $frontMatter;
        $frontMatter = 'visibility: ' . $visibility . $lineEnding . $frontMatter;
        return substr($markdown, 0, $frontStart) . $frontMatter . substr($markdown, $offset);
    }

    private static function error(): array
    {
        return [
            'ok' => false,
            'error' => '公開範囲が不正か、サイト全体の公開範囲より広いため保存できません。',
            'content' => '',
        ];
    }
}

<?php

declare(strict_types=1);

namespace Tomos;

/**
 * Shared server-side rules for Tomos Members publication visibility.
 *
 * Values are deliberately strings so PHP 7.4 installations can use them.
 * Unknown site settings fail closed to mutual followers; unknown article
 * values and unknown relationship results never grant access.
 */
final class MembersAccessPolicy
{
    public const PUBLIC = 'public';
    public const FOLLOWERS = 'followers';
    public const MUTUAL = 'mutual';

    /** @var string[] least restrictive to most restrictive */
    private const LEVELS = [
        self::PUBLIC,
        self::FOLLOWERS,
        self::MUTUAL,
    ];

    /**
     * Missing visibility preserves existing public-site behavior.
     * An invalid configured value must never broaden access.
     */
    public static function siteVisibility(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return self::PUBLIC;
        }

        $normalized = self::normalize($value);
        return $normalized ?? self::MUTUAL;
    }

    public static function normalize(string $value): ?string
    {
        $value = strtolower(trim($value));
        return in_array($value, self::LEVELS, true) ? $value : null;
    }

    /**
     * Return article levels permitted by the site's maximum audience.
     *
     * @return string[]
     */
    public static function allowedArticleVisibilities(string $siteVisibility): array
    {
        $site = self::siteVisibility($siteVisibility);
        $minimumRank = self::rank($site);
        $allowed = [];

        foreach (self::LEVELS as $level) {
            if (self::rank($level) >= $minimumRank) {
                $allowed[] = $level;
            }
        }

        return $allowed;
    }

    /**
     * Choose visibility for a new article. Omitting it follows the site
     * default; an explicitly broader or unknown value is rejected.
     */
    public static function forNewArticle(string $siteVisibility, ?string $requested): ?string
    {
        $site = self::siteVisibility($siteVisibility);
        if ($requested === null || trim($requested) === '') {
            return $site;
        }

        $article = self::normalize($requested);
        return $article !== null && self::isAllowedBySite($site, $article) ? $article : null;
    }

    /**
     * Choose visibility for an existing article. Omission preserves the
     * current value for old clients; it never resets the article to public.
     */
    public static function forExistingArticle(
        string $siteVisibility,
        ?string $currentVisibility,
        ?string $requested
    ): ?string {
        $site = self::siteVisibility($siteVisibility);
        $candidate = $requested === null || trim($requested) === ''
            ? self::normalize($currentVisibility ?? self::PUBLIC)
            : self::normalize($requested);

        return $candidate !== null && self::isAllowedBySite($site, $candidate)
            ? $candidate
            : null;
    }

    public static function isAllowedBySite(string $siteVisibility, string $articleVisibility): bool
    {
        $site = self::normalize($siteVisibility);
        $article = self::normalize($articleVisibility);
        if ($site === null || $article === null) {
            return false;
        }

        return self::rank($article) >= self::rank($site);
    }

    /**
     * Public pages need no relationship lookup. Limited pages require a
     * successful current relationship result; null (API unavailable/unknown)
     * always denies access.
     */
    public static function canView(
        string $visibility,
        ?bool $viewerFollowsOwner,
        ?bool $ownerFollowsViewer
    ): bool {
        $level = self::normalize($visibility);
        if ($level === self::PUBLIC) {
            return true;
        }
        if ($level === self::FOLLOWERS) {
            return $viewerFollowsOwner === true;
        }
        if ($level === self::MUTUAL) {
            return $viewerFollowsOwner === true && $ownerFollowsViewer === true;
        }

        return false;
    }

    private static function rank(string $level): int
    {
        $rank = array_search($level, self::LEVELS, true);
        return $rank === false ? count(self::LEVELS) : (int) $rank;
    }
}

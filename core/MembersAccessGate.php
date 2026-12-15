<?php

declare(strict_types=1);

namespace Tomos;

/**
 * Server-side visibility gate shared by page routes, indexes, feeds and search.
 * Missing Members configuration preserves existing public-site behavior.
 */
final class MembersAccessGate
{
    private array $config;
    private string $siteVisibility;
    private string $ownerDid;
    private ?MembersRelationshipResolver $resolver = null;
    private ?array $identity = null;
    private bool $sessionChecked = false;

    public function __construct(array $config)
    {
        $this->config = $config;
        $members = is_array($config['members'] ?? null) ? $config['members'] : [];
        $this->siteVisibility = MembersAccessPolicy::siteVisibility(
            isset($members['site_visibility']) ? (string) $members['site_visibility'] : null
        );
        $this->ownerDid = trim((string) ($members['owner_did'] ?? ''));
    }

    public function filterVisiblePages(array $pages): array
    {
        $visible = [];
        foreach ($pages as $page) {
            if (is_array($page) && $this->canView($page)) {
                $visible[] = $page;
            }
        }
        return $visible;
    }

    public function canView(array $page): bool
    {
        $requested = $page['visibility'] ?? null;
        if ($requested === null || trim((string) $requested) === '') {
            $visibility = $this->siteVisibility;
        } else {
            $visibility = MembersAccessPolicy::normalize((string) $requested);
            if ($visibility === null) {
                return false;
            }
        }

        if (!MembersAccessPolicy::isAllowedBySite($this->siteVisibility, $visibility)
            || !$this->allowedDuringNarrowing($visibility)
        ) {
            return false;
        }
        if ($visibility === MembersAccessPolicy::PUBLIC) {
            return true;
        }

        $identity = $this->currentIdentity();
        if ($identity === null || !MembersSession::validDid($this->ownerDid)) {
            return false;
        }

        $relationship = $this->relationships()->relationship($identity['did'], $this->ownerDid);
        if ($relationship === null) {
            return false;
        }

        return MembersAccessPolicy::canView(
            $visibility,
            $relationship['viewer_follows_owner'],
            $relationship['owner_follows_viewer']
        );
    }

    private function allowedDuringNarrowing(string $visibility): bool
    {
        $cacheDir = (string) ($this->config['paths']['cache_dir'] ?? dirname(__DIR__) . '/cache');
        $path = rtrim($cacheDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
            . 'index' . DIRECTORY_SEPARATOR . 'members-narrowing.json';
        if (is_link($path) || !is_file($path)) {
            return !is_link($path);
        }
        $raw = @file_get_contents($path);
        $record = is_string($raw) ? json_decode($raw, true) : null;
        $target = is_array($record) && is_string($record['target'] ?? null)
            ? MembersAccessPolicy::normalize($record['target'])
            : MembersAccessPolicy::MUTUAL;
        return $target !== null && MembersAccessPolicy::isAllowedBySite($target, $visibility);
    }

    private function currentIdentity(): ?array
    {
        if ($this->sessionChecked) {
            return $this->identity;
        }
        $this->sessionChecked = true;
        if (MembersSession::start($this->config)) {
            $this->identity = MembersSession::identity();
        }
        return $this->identity;
    }

    private function relationships(): MembersRelationshipResolver
    {
        if ($this->resolver === null) {
            $cacheDir = (string) ($this->config['paths']['cache_dir'] ?? dirname(__DIR__) . '/storage/cache');
            $this->resolver = new MembersRelationshipResolver($cacheDir);
        }
        return $this->resolver;
    }
}

<?php

declare(strict_types=1);

namespace Tomos;

final class MembersRelationshipResolver
{
    public const CACHE_TTL = 300;

    private string $cacheDir;
    private BlueskyOAuthHttpClient $http;

    public function __construct(string $cacheDir, ?BlueskyOAuthHttpClient $http = null)
    {
        $this->cacheDir = rtrim($cacheDir, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'index'
            . DIRECTORY_SEPARATOR . 'members-relationships';
        $this->http = $http ?? new BlueskyOAuthHttpClient();
    }

    /**
     * @return array{viewer_follows_owner:bool,owner_follows_viewer:bool,checked_at:int}|null
     */
    public function relationship(string $viewerDid, string $ownerDid): ?array
    {
        if (!MembersSession::validDid($viewerDid) || !MembersSession::validDid($ownerDid)) {
            return null;
        }

        $path = $this->cachePath($viewerDid, $ownerDid);
        $cached = $this->readCache($path);
        if ($cached !== null) {
            return $cached;
        }

        $query = http_build_query(
            ['actor' => $viewerDid, 'others' => [$ownerDid]],
            '',
            '&',
            PHP_QUERY_RFC3986
        );
        $url = 'https://public.api.bsky.app/xrpc/app.bsky.graph.getRelationships?' . $query;

        try {
            $response = $this->http->get($url, ['Accept: application/json']);
            if ($response->status !== 200) {
                return null;
            }
            $payload = $this->http->json($response);
        } catch (\Throwable $exception) {
            return null;
        }

        if (!is_array($payload)) {
            return null;
        }
        $relationship = self::parseRelationship($viewerDid, $ownerDid, $payload);
        if ($relationship === null) {
            return null;
        }
        $relationship['checked_at'] = time();
        $this->writeCache($path, $relationship);
        return $relationship;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{viewer_follows_owner:bool,owner_follows_viewer:bool}|null
     */
    public static function parseRelationship(string $viewerDid, string $ownerDid, array $payload): ?array
    {
        if (!MembersSession::validDid($viewerDid)
            || !MembersSession::validDid($ownerDid)
            || !is_string($payload['actor'] ?? null)
            || !hash_equals($viewerDid, $payload['actor'])
            || !is_array($payload['relationships'] ?? null)
            || count($payload['relationships']) !== 1
        ) {
            return null;
        }

        $relationship = $payload['relationships'][0];
        if (!is_array($relationship)
            || !is_string($relationship['did'] ?? null)
            || !hash_equals($ownerDid, $relationship['did'])
        ) {
            return null;
        }

        return [
            'viewer_follows_owner' => is_string($relationship['following'] ?? null)
                && trim((string) $relationship['following']) !== '',
            'owner_follows_viewer' => is_string($relationship['followedBy'] ?? null)
                && trim((string) $relationship['followedBy']) !== '',
        ];
    }

    private function cachePath(string $viewerDid, string $ownerDid): string
    {
        return $this->cacheDir . DIRECTORY_SEPARATOR
            . hash('sha256', $viewerDid . "\n" . $ownerDid) . '.json';
    }

    /** @return array{viewer_follows_owner:bool,owner_follows_viewer:bool,checked_at:int}|null */
    private function readCache(string $path): ?array
    {
        if (is_link($path) || !is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        $record = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($record)
            || !is_bool($record['viewer_follows_owner'] ?? null)
            || !is_bool($record['owner_follows_viewer'] ?? null)
            || !is_int($record['checked_at'] ?? null)
            || $record['checked_at'] > time()
            || $record['checked_at'] < time() - self::CACHE_TTL
        ) {
            @unlink($path);
            return null;
        }
        return $record;
    }

    /** @param array{viewer_follows_owner:bool,owner_follows_viewer:bool,checked_at:int} $record */
    private function writeCache(string $path, array $record): void
    {
        if (!is_dir($this->cacheDir)
            && !@mkdir($this->cacheDir, 0775, true)
            && !is_dir($this->cacheDir)
        ) {
            return;
        }
        $json = json_encode($record, JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return;
        }
        $temporary = $path . '.tmp-' . bin2hex(random_bytes(8));
        if (@file_put_contents($temporary, $json . "\n", LOCK_EX) === false) {
            @unlink($temporary);
            return;
        }
        if (!@rename($temporary, $path)) {
            @unlink($temporary);
            return;
        }
        @chmod($path, 0600);
    }
}

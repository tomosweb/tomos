<?php

declare(strict_types=1);

namespace Tomos;

final class MembersRelationshipResolver
{
    public const CACHE_TTL = 300;

    private string $cacheDir;
    private BlueskyOAuthHttpClient $http;
    /** @var callable|null */
    private $httpGet;

    public function __construct(string $cacheDir, ?BlueskyOAuthHttpClient $http = null, ?callable $httpGet = null)
    {
        $this->cacheDir = rtrim($cacheDir, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'index'
            . DIRECTORY_SEPARATOR . 'members-relationships-v2';
        $this->http = $http ?? new BlueskyOAuthHttpClient();
        $this->httpGet = $httpGet;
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

        try {
            $url = self::requestUrl($viewerDid, $ownerDid);
            $response = $this->httpGet === null
                ? $this->http->get($url, ['Accept: application/json'])
                : ($this->httpGet)($url, ['Accept: application/json']);
        } catch (\Throwable $exception) {
            error_log('Tomos Members relationship: transport_error');
            return null;
        }
        if ($response->status !== 200) {
            error_log('Tomos Members relationship: upstream_http_' . $response->status);
            return null;
        }

        try {
            $payload = $this->http->json($response);
        } catch (\Throwable $exception) {
            error_log('Tomos Members relationship: invalid_json');
            return null;
        }

        $relationship = self::parseRelationship($viewerDid, $ownerDid, $payload);
        if ($relationship === null) {
            error_log('Tomos Members relationship: unverified_subjects');
            return null;
        }
        $relationship['checked_at'] = time();
        $this->writeCache($path, $relationship);
        return $relationship;
    }

    public static function requestUrl(string $viewerDid, string $ownerDid): string
    {
        // XRPC encodes array values by repeating the parameter name, without PHP's indexed suffix.
        return 'https://public.api.bsky.app/xrpc/app.bsky.graph.getRelationships?'
            . http_build_query(['actor' => $viewerDid, 'others' => $ownerDid], '', '&', PHP_QUERY_RFC3986);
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

        foreach (['blocking', 'blockedBy', 'blockingByList', 'blockedByList'] as $field) {
            if (array_key_exists($field, $relationship)) {
                if (!is_string($relationship[$field]) || trim($relationship[$field]) === '') {
                    return null;
                }
                return ['viewer_follows_owner' => false, 'owner_follows_viewer' => false];
            }
        }

        $viewerFollowsOwner = self::hasFollowEdge($relationship, 'following', $viewerDid);
        $ownerFollowsViewer = self::hasFollowEdge($relationship, 'followedBy', $ownerDid);
        if ($viewerFollowsOwner === null || $ownerFollowsViewer === null) {
            return null;
        }

        return [
            'viewer_follows_owner' => $viewerFollowsOwner,
            'owner_follows_viewer' => $ownerFollowsViewer,
        ];
    }

    /** @param array<string,mixed> $relationship */
    private static function hasFollowEdge(array $relationship, string $field, string $subjectDid): ?bool
    {
        if (!array_key_exists($field, $relationship)) {
            return false;
        }
        $uri = $relationship[$field];
        if (!is_string($uri)) {
            return null;
        }
        $prefix = 'at://' . $subjectDid . '/app.bsky.graph.follow/';
        if (strpos($uri, $prefix) !== 0) {
            return null;
        }
        $rkey = substr($uri, strlen($prefix));
        return preg_match('/\A[A-Za-z0-9._~:-]{1,512}\z/', $rkey) === 1 ? true : null;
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

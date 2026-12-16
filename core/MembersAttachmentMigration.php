<?php

declare(strict_types=1);

namespace Tomos;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

final class MembersAttachmentMigration
{
    private MembersPrivateAttachments $storage;
    private string $content;
    private string $siteVisibility;
    private string $base;
    private string $siteHost;

    public function __construct(array $config, string $documentRoot)
    {
        $this->storage = new MembersPrivateAttachments($config, $documentRoot);
        $this->content = $this->storage->contentRoot();
        $this->siteVisibility = MembersAccessPolicy::siteVisibility($config['members']['site_visibility'] ?? null);
        $this->base = '/' . trim((string) (($config['site']['public_base_path'] ?? '') ?: ($config['site']['base_path'] ?? '')), '/');
        $this->siteHost = (string) parse_url((string) ($config['site']['url'] ?? ''), PHP_URL_HOST);
    }

    public function candidates(): array
    {
        return array_keys(array_filter($this->inventory(), function (string $markdown): bool {
            return !$this->isPublic($markdown)
                && MembersPrivateAttachments::localMediaReferences($markdown, 'https://' . $this->siteHost) !== [];
        }));
    }

    public function plan(string $id, array $articles, bool $prepareNarrowing = false): void
    {
        $dir = $this->storage->migrationDirectory($id);
        $lock = $this->storage->lock();
        $private = [];
        $created = false;
        try {
            $inventory = $this->inventory();
            $pages = [];
            $files = [];
            foreach (array_unique($articles) as $article) {
                if (!is_string($article) || !isset($inventory[$article]) || (!$prepareNarrowing && $this->isPublic($inventory[$article]))) {
                    throw new RuntimeException('Every selected article must exist and be restricted.');
                }
                $original = $inventory[$article];
                $changes = [];
                foreach (MembersPrivateAttachments::references($original) as $reference) {
                    $local = $this->localAsset($article, $reference);
                    if ($local === null) {
                        continue;
                    }
                    if (!isset($files[$local])) {
                        $files[$local] = $this->recordAsset($inventory, $articles, $local, $prepareNarrowing);
                    }
                    $asset = $this->storage->store($article, $this->content . '/' . $local, pathinfo($local, PATHINFO_EXTENSION));
                    $private[] = $asset;
                    $changes[$reference] = MembersPrivateAttachments::reference($asset);
                }
                $updated = MembersPrivateAttachments::replaceReferences($original, static fn (string $ref): string => $changes[$ref] ?? $ref);
                if (MembersPrivateAttachments::localMediaReferences($updated, $this->siteHost === '' ? '' : 'https://' . $this->siteHost) !== []) {
                    throw new RuntimeException('An article has attachments in unsupported legacy markup.');
                }
                if ($changes !== []) {
                    $pages[$article] = ['before' => $original, 'after' => $updated];
                }
            }
            if ($pages === []) {
                throw new RuntimeException('No migratable attachments were selected.');
            }
            if (!mkdir($dir, 0700)) {
                throw new RuntimeException('Could not create an unused migration journal.');
            }
            $created = true;
            self::replace($dir . '/journal.json', json_encode(['pages' => $pages, 'files' => $files], JSON_THROW_ON_ERROR));
        } catch (Throwable $failure) {
            foreach ($private as $asset) {
                $this->storage->discard($asset);
            }
            if ($created) {
                @rmdir($dir);
            }
            throw $failure;
        } finally {
            fclose($lock);
        }
    }

    public function apply(string $id): void
    {
        $this->finish($id, false);
    }

    public function restore(string $id): void
    {
        $this->finish($id, true);
    }

    private function finish(string $id, bool $restore): void
    {
        $dir = $this->storage->migrationDirectory($id);
        $lock = $this->storage->lock();
        try {
            $journalPath = $dir . '/journal.json';
            if (realpath($dir) !== $dir || is_link($journalPath) || !is_file($journalPath)) {
                throw new RuntimeException('Migration journal does not exist.');
            }
            $journal = json_decode((string) file_get_contents($journalPath), true, 512, JSON_THROW_ON_ERROR);
            $inventory = $this->inventory();
            foreach ($journal['pages'] as $article => $page) {
                if (!isset($inventory[$article]) || !in_array($inventory[$article], [$page['before'], $page['after']], true)) {
                    throw new RuntimeException('An article changed since this migration was planned.');
                }
            }

            foreach ($journal['files'] as $relative => $file) {
                if (!Security::isSafeRelativePath($relative)) {
                    throw new RuntimeException('Invalid path in migration journal.');
                }
                $source = $this->content . '/' . $relative;
                $backup = $dir . '/' . hash('sha256', $relative) . '.quarantine';
                if ($file['shared']) {
                    self::assertHash($source, $file['hash']);
                    $hasPublicReference = false;
                    foreach ($inventory as $article => $markdown) {
                        if (isset($journal['pages'][$article]) || !$this->isPublic($markdown)) {
                            continue;
                        }
                        foreach (MembersPrivateAttachments::references($markdown) as $ref) {
                            if ($this->localAsset($article, $ref) === $relative) {
                                $hasPublicReference = true;
                                break 2;
                            }
                        }
                    }
                    if (!$hasPublicReference) {
                        throw new RuntimeException('A shared attachment lost its public article reference.');
                    }
                    continue;
                }
                foreach ($inventory as $article => $markdown) {
                    if (!isset($journal['pages'][$article]) && $this->mentions($markdown, $relative)) {
                        throw new RuntimeException('A new reference prevents the planned quarantine.');
                    }
                }
                if (!file_exists($source) && !is_link($source)) {
                    self::assertHash($backup, $file['hash']);
                } else {
                    self::assertHash($source, $file['hash']);
                    if ($restore) {
                        throw new RuntimeException('Apply the quarantine before restoring article text.');
                    }
                    if (!is_file($backup)) {
                        $temp = $backup . '.tmp-' . bin2hex(random_bytes(8));
                        if (!copy($source, $temp) || !chmod($temp, 0600) || !rename($temp, $backup)) {
                            @unlink($temp);
                            throw new RuntimeException('Could not save the quarantined attachment.');
                        }
                    }
                    self::assertHash($backup, $file['hash']);
                    if (!unlink($source)) {
                        throw new RuntimeException('Could not quarantine the old public file.');
                    }
                }
            }

            foreach ($journal['pages'] as $article => $page) {
                // Restoring the original article never restores a restricted file to a static URL.
                self::replace($this->content . '/' . $article, $page[$restore ? 'before' : 'after'], true);
            }
        } finally {
            fclose($lock);
        }
    }

    private function recordAsset(array $inventory, array $selected, string $relative, bool $prepareNarrowing): array
    {
        $path = $this->content . '/' . $relative;
        if (realpath($path) !== $path || !is_file($path) || !Security::isPathInside($path, $this->content)
            || !is_string($hash = hash_file('sha256', $path))) {
            throw new RuntimeException('An attachment could not be resolved safely.');
        }
        $shared = false;
        foreach ($inventory as $article => $markdown) {
            if (!$this->mentions($markdown, $relative)) {
                continue;
            }
            $matches = array_filter(MembersPrivateAttachments::references($markdown), function (string $ref) use ($article, $relative): bool {
                return $this->localAsset($article, $ref) === $relative;
            });
            if ($matches === []) {
                throw new RuntimeException('An ambiguous legacy reference requires manual review.');
            }
            $masked = MembersPrivateAttachments::replaceReferences($markdown, static fn (string $ref): string => in_array($ref, $matches, true) ? 'migration-reference' : $ref);
            if ($this->mentions($masked, $relative)) {
                throw new RuntimeException('A legacy reference uses unsupported markup.');
            }
            if ($this->isPublic($markdown)) {
                $shared = $shared || !$prepareNarrowing || !in_array($article, $selected, true);
            } elseif (!in_array($article, $selected, true)) {
                throw new RuntimeException('Include every restricted article referencing this attachment.');
            }
        }
        return ['hash' => $hash, 'shared' => $shared];
    }

    private function localAsset(string $article, string $reference): ?string
    {
        $host = parse_url($reference, PHP_URL_HOST);
        if (is_string($host) && $host !== $this->siteHost) {
            return null;
        }
        $rawPath = parse_url($reference, PHP_URL_PATH);
        if (!is_string($rawPath)) {
            return null;
        }
        $path = rawurldecode($rawPath);
        if (MembersPrivateAttachments::mediaExtension($path) === null) {
            return null;
        }
        $prefix = rtrim($this->base, '/') . '/content/';
        if (strpos($path, $prefix) === 0) {
            $path = substr($path, strlen($prefix));
        } elseif (strpos($path, '/content/') === 0) {
            $path = substr($path, strlen('/content/'));
        } elseif ($path[0] === '/') {
            $path = ltrim($path, '/');
        } else {
            $folder = dirname($article);
            $path = ($folder === '.' ? '' : $folder . '/') . $path;
        }
        if (!Security::isSafeRelativePath($path) || strpos($path, './') !== false) {
            throw new RuntimeException('An attachment has an ambiguous relative path.');
        }
        return $path;
    }

    private function mentions(string $markdown, string $relative): bool
    {
        return stripos(rawurldecode($markdown), basename($relative)) !== false;
    }

    private function isPublic(string $markdown): bool
    {
        $metadata = (new FrontMatterParser())->parse($markdown)['metadata'];
        return empty($metadata['draft']) && $this->siteVisibility === MembersAccessPolicy::PUBLIC
            && ($metadata['visibility'] ?? $this->siteVisibility) === MembersAccessPolicy::PUBLIC;
    }

    private function inventory(): array
    {
        $inventory = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->content, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $entry) {
            if ($entry->isLink()) {
                throw new RuntimeException('Review symbolic links before migrating legacy content.');
            }
            if (!$entry->isFile() || strtolower($entry->getExtension()) !== 'md') {
                continue;
            }
            $path = $entry->getPathname();
            $markdown = file_get_contents($path);
            if (!is_string($markdown)) {
                throw new RuntimeException('Could not inspect an article for shared references.');
            }
            $inventory[substr($path, strlen($this->content) + 1)] = $markdown;
        }
        return $inventory;
    }

    private static function assertHash(string $path, string $expected): void
    {
        if (realpath($path) !== $path || !is_file($path) || hash_file('sha256', $path) !== $expected) {
            throw new RuntimeException('An attachment changed since this migration was planned.');
        }
    }

    private static function replace(string $path, string $bytes, bool $preserveMode = false): void
    {
        $temp = $path . '.tmp-' . bin2hex(random_bytes(8));
        $mode = $preserveMode ? (fileperms($path) & 0777) : 0600;
        if (file_put_contents($temp, $bytes, LOCK_EX) !== strlen($bytes) || !chmod($temp, $mode) || !rename($temp, $path)) {
            @unlink($temp);
            throw new RuntimeException('Could not atomically write a migration file.');
        }
    }
}

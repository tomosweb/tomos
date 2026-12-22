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

    /**
     * Protect local attachments and commit the requested article changes as one operation.
     * $changes maps an article path to its expected original (null for new) and new Markdown.
     * The private store lock serializes this with regular Post saves.
     */
    public function protectAndSave(array $changes, array $uploads = [], ?callable $commitSettings = null, ?string $siteTarget = null, ?callable $checkWritable = null): void
    {
        $lock = $this->storage->lock();
        $created = [];
        $staged = [];
        $committed = [];
        $quarantined = [];
        $rollbackOk = true;
        $dir = $this->storage->migrationDirectory(bin2hex(random_bytes(16)));
        try {
            if ($checkWritable !== null) {
                $checkWritable();
            }
            $inventory = $this->inventory();
            if ($siteTarget !== null) {
                foreach ($inventory as $article => $markdown) {
                    if (isset($changes[$article])) {
                        continue;
                    }
                    $metadata = (new FrontMatterParser())->parse($markdown)['metadata'];
                    $visibility = MembersAccessPolicy::normalize((string) ($metadata['visibility'] ?? MembersAccessPolicy::PUBLIC));
                    if ($visibility === null || !MembersAccessPolicy::isAllowedBySite($siteTarget, $visibility)
                        || MembersPrivateAttachments::localMediaReferences($markdown, 'https://' . $this->siteHost) !== []) {
                        throw new RuntimeException('The article inventory changed before saving. | ' . $article);
                    }
                }
            }
            foreach ($changes as $article => $change) {
                if (!Security::isSafeRelativePath($article) || strtolower(pathinfo($article, PATHINFO_EXTENSION)) !== 'md'
                    || ($inventory[$article] ?? null) !== $change['before']
                    || realpath(dirname($this->content . '/' . $article)) !== dirname($this->content . '/' . $article)) {
                    throw new RuntimeException('An article changed or its path is unsafe. | ' . $article);
                }
            }
            // Include already-restricted articles sharing any legacy asset of a selected article.
            // Unrelated public articles retain their static references.
            $assets = [];
            do {
                $expanded = false;
                foreach ($changes as $article => $change) {
                    foreach ([$change['before'] ?? '', $change['after']] as $revision => $markdown) {
                        foreach (MembersPrivateAttachments::localMediaReferences($markdown, 'https://' . $this->siteHost) as $ref) {
                            if ($revision === 1 && isset($uploads[$article][$ref])) {
                                continue;
                            }
                            $local = $this->localAsset($article, $ref);
                            if ($local !== null) {
                                $assets[$local] = true;
                            }
                        }
                    }
                }
                foreach ($inventory as $article => $markdown) {
                    if (isset($changes[$article]) || $this->isPublic($markdown)) {
                        continue;
                    }
                    foreach (MembersPrivateAttachments::localMediaReferences($markdown, 'https://' . $this->siteHost) as $ref) {
                        $local = $this->localAsset($article, $ref);
                        if ($local !== null && isset($assets[$local])) {
                            $changes[$article] = ['before' => $markdown, 'after' => $markdown];
                            $expanded = true;
                            break;
                        }
                    }
                }
            } while ($expanded);

            $files = [];
            foreach (array_keys($assets) as $local) {
                $path = $this->content . '/' . $local;
                if (!file_exists($path) && !is_link($path)) {
                    // A removed or already absent image has no old public bytes to quarantine.
                    continue;
                }
                $files[$local] = $this->recordAsset($inventory, array_keys($changes), $local, true);
            }
            foreach ($changes as $article => $change) {
                $markdown = $change['after'];
                $rewrites = [];
                $usedUploads = [];
                foreach (MembersPrivateAttachments::references($markdown) as $ref) {
                    if (!MembersPrivateAttachments::isLegacyLocalMedia($ref, 'https://' . $this->siteHost)) {
                        continue;
                    }
                    $local = $this->localAsset($article, $ref);
                    $upload = $uploads[$article][$ref] ?? null;
                    if ($upload !== null) {
                        $source = $upload;
                        $usedUploads[$ref] = true;
                    } else {
                        if ($local === null || !isset($files[$local])) {
                            throw new RuntimeException('A referenced local attachment is missing. | ' . $article . ' / ' . ($local ?? ''));
                        }
                        $source = $this->content . '/' . $local;
                        self::assertHash($source, $files[$local]['hash']);
                    }
                    $id = $this->storage->store($article, $source, pathinfo((string) parse_url($ref, PHP_URL_PATH), PATHINFO_EXTENSION), $upload !== null);
                    $created[] = $id;
                    $rewrites[$ref] = MembersPrivateAttachments::reference($id);
                }
                if (count($usedUploads) !== count($uploads[$article] ?? [])) {
                    throw new RuntimeException('Private uploads must match article references.');
                }
                $after = MembersPrivateAttachments::replaceReferences($markdown, static fn (string $ref): string => $rewrites[$ref] ?? $ref);
                if (MembersPrivateAttachments::localMediaReferences($after, 'https://' . $this->siteHost) !== []) {
                    throw new RuntimeException('An attachment uses unsupported legacy markup. | ' . $article);
                }
                if ($after === $change['before']) {
                    continue;
                }
                $path = $this->content . '/' . $article;
                $temp = $path . '.tmp-' . bin2hex(random_bytes(8));
                $staged[$article] = $temp;
                $mode = $change['before'] === null ? 0644 : (fileperms($path) & 0777);
                if (file_put_contents($temp, $after, LOCK_EX) !== strlen($after) || !chmod($temp, $mode)) {
                    throw new RuntimeException('Could not stage the article. | ' . $article);
                }
            }
            // Save all old bytes outside the document root before removing any static URL.
            if (!mkdir($dir, 0700)) {
                throw new RuntimeException('Could not create the private transaction directory.');
            }
            self::replace($dir . '/journal.json', json_encode(['changes' => $changes, 'files' => $files], JSON_THROW_ON_ERROR));
            foreach ($files as $local => $file) {
                $source = $this->content . '/' . $local;
                self::assertHash($source, $file['hash']);
                if ($file['shared']) {
                    continue;
                }
                $backup = $dir . '/' . hash('sha256', $local) . '.quarantine';
                if (!copy($source, $backup) || !chmod($backup, 0600)) {
                    throw new RuntimeException('Could not protect the original attachment.');
                }
                self::assertHash($backup, $file['hash']);
                if (!unlink($source)) {
                    throw new RuntimeException('Could not retire the old public URL.');
                }
                $quarantined[$local] = $backup;
            }
            foreach ($staged as $article => $temp) {
                $path = $this->content . '/' . $article;
                if ($changes[$article]['before'] === null ? file_exists($path) || is_link($path)
                    : @file_get_contents($path) !== $changes[$article]['before']) {
                    throw new RuntimeException('An article changed before saving.');
                }
                if (!rename($temp, $path)) {
                    throw new RuntimeException('Could not save the protected article.');
                }
                $committed[] = $article;
            }
            if ($commitSettings !== null && !$commitSettings()) {
                throw new RuntimeException('Could not save the site settings.');
            }
        } catch (Throwable $failure) {
            // Restore the previous article state first; never re-open an old static URL
            // if the corresponding article could not be restored.
            foreach (array_reverse($committed) as $article) {
                $path = $this->content . '/' . $article;
                try {
                    if ($changes[$article]['before'] === null) {
                        if (!unlink($path)) {
                            throw new RuntimeException('Could not remove the new article.');
                        }
                    } else {
                        self::replace($path, $changes[$article]['before'], true);
                    }
                } catch (Throwable $restoreFailure) {
                    $rollbackOk = false;
                }
            }
            if ($rollbackOk) {
                foreach ($quarantined as $local => $backup) {
                    $path = $this->content . '/' . $local;
                    if (file_exists($path) || is_link($path) || !copy($backup, $path)) {
                        $rollbackOk = false;
                    }
                }
                foreach ($created as $id) {
                    $this->storage->discard($id);
                }
            }
            if (!$rollbackOk) {
                throw new RuntimeException('添付ファイルの自動処理を完全に復元できませんでした。管理者にご相談ください。', 0, $failure);
            }
            throw $failure;
        } finally {
            foreach ($staged as $temp) {
                if (is_file($temp)) {
                    @unlink($temp);
                }
            }
            if ($rollbackOk && is_dir($dir)) {
                foreach (glob($dir . '/*.quarantine') ?: [] as $backup) {
                    @unlink($backup);
                }
                @unlink($dir . '/journal.json');
                @rmdir($dir);
            }
            fclose($lock);
        }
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
            $matches = [];
            $known = [];
            foreach (MembersPrivateAttachments::references($markdown) as $ref) {
                $refPath = parse_url($ref, PHP_URL_PATH);
                if (!is_string($refPath) || strcasecmp(basename(rawurldecode($refPath)), basename($relative)) !== 0) {
                    continue;
                }
                $known[] = $ref;
                if ($this->localAsset($article, $ref) === $relative) {
                    $matches[] = $ref;
                }
            }
            // Identical basenames in different folders are not shared assets.
            // Still fail closed for any remaining unknown references to the name.
            $masked = MembersPrivateAttachments::replaceReferences($markdown, static fn (string $ref): string => in_array($ref, $known, true) ? 'migration-reference' : $ref);
            if ($this->mentions($masked, $relative)) {
                throw new RuntimeException('A legacy reference uses unsupported markup. | ' . $article . ' / ' . $relative);
            }
            if ($matches === []) {
                continue;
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
        if (is_string($host) && strcasecmp($host, $this->siteHost) !== 0) {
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
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '.' || $segment === '') {
                continue;
            }
            if ($segment === '..') {
                if ($segments === []) {
                    throw new RuntimeException('An attachment has an ambiguous relative path. | ' . $article);
                }
                array_pop($segments);
            } else {
                $segments[] = $segment;
            }
        }
        $path = implode('/', $segments);
        if (!Security::isSafeRelativePath($path)) {
            throw new RuntimeException('An attachment has an ambiguous relative path. | ' . $article);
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
        // Match the visible article inventory used by MetadataIndex. Hidden
        // backups and editor metadata are not public articles.
        $tree = new \RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($this->content, FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $entry): bool => $entry->getFilename()[0] !== '.'
        );
        $iterator = new RecursiveIteratorIterator($tree);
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

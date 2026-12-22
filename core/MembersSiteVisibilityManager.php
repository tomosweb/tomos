<?php

declare(strict_types=1);

namespace Tomos;

/**
 * Previews and applies fail-closed site-wide audience reductions.
 */
final class MembersSiteVisibilityManager
{
    public static function preview(array $config, string $target): array
    {
        $normalizedTarget = MembersAccessPolicy::normalize($target);
        if ($normalizedTarget === null) {
            return ['ok' => false, 'count' => 0, 'error' => 'サイトの公開範囲が正しくありません。'];
        }
        $pages = self::pages($config);
        if ($pages === null) {
            return ['ok' => false, 'count' => 0, 'error' => '記事一覧を確認できませんでした。'];
        }
        $count = 0;
        foreach ($pages as $page) {
            $current = self::articleVisibility($page['visibility'] ?? null);
            if ($current === null || !MembersAccessPolicy::isAllowedBySite($normalizedTarget, $current)) {
                $count++;
            }
        }
        return ['ok' => true, 'count' => $count, 'error' => ''];
    }

    public static function narrow(array $config, string $target, ?int $expectedCount = null, ?callable $commitSettings = null): array
    {
        $target = MembersAccessPolicy::normalize($target) ?? '';
        if ($target === '' || $target === MembersAccessPolicy::PUBLIC) {
            return ['ok' => false, 'count' => 0, 'error' => 'サイトの公開範囲が正しくありません。'];
        }
        $cacheDir = (string) (($config['paths']['cache_dir'] ?? '') ?: (dirname(__DIR__) . '/cache'));
        $lockDir = rtrim($cacheDir, DIRECTORY_SEPARATOR) . '/index';
        if (!is_dir($lockDir) && !@mkdir($lockDir, 0775, true) && !is_dir($lockDir)) {
            return ['ok' => false, 'count' => 0, 'error' => '公開範囲変更の準備ができませんでした。'];
        }
        $lockPath = $lockDir . '/members-narrowing.json';
        $lock = @fopen($lockPath, 'x');
        if (!is_resource($lock)) {
            return ['ok' => false, 'count' => 0, 'error' => '別の公開範囲変更が実行中です。'];
        }
        $record = json_encode(['target' => $target, 'started_at' => time()]);
        $ready = is_string($record) && @fwrite($lock, $record) === strlen($record);
        @fclose($lock);
        @chmod($lockPath, 0600);
        if (!$ready) {
            @unlink($lockPath);
            return ['ok' => false, 'count' => 0, 'error' => '公開範囲変更の準備ができませんでした。'];
        }
        $count = 0;
        try {
            $pages = self::pages($config);
            $base = realpath((string) (($config['paths']['content_dir'] ?? '') ?: dirname(__DIR__) . '/content'));
            if ($pages === null || $base === false) {
                throw new \RuntimeException('Could not inspect articles.');
            }
            $changes = [];
            foreach ($pages as $page) {
                $relative = (string) ($page['path'] ?? '');
                if (!Security::isSafeRelativePath($relative) || !Security::hasAllowedExtension($relative, ['md'])) {
                    throw new \RuntimeException('Unsafe article path.');
                }
                $file = $base . '/' . $relative;
                if (realpath($file) !== $file || is_link($file) || !is_file($file)) {
                    throw new \RuntimeException('Unsafe article file.');
                }
                $before = @file_get_contents($file);
                if (!is_string($before)) {
                    throw new \RuntimeException('Could not read article.');
                }
                $current = self::articleVisibility($page['visibility'] ?? null);
                $after = $before;
                if ($current === null || !MembersAccessPolicy::isAllowedBySite($target, $current)) {
                    $count++;
                    $after = MembersArticleVisibility::set($before, $target);
                    if (!is_string($after)) {
                        throw new \RuntimeException('Could not change article visibility.');
                    }
                }
                // Also protect existing restricted articles with legacy media.
                if ($after !== $before || MembersPrivateAttachments::localMediaReferences($before, (string) ($config['site']['url'] ?? '')) !== []) {
                    $changes[$relative] = ['before' => $before, 'after' => $after];
                }
            }
            if ($expectedCount !== null && $count !== $expectedCount) {
                return ['ok' => false, 'count' => $count, 'error' => '対象記事数が変わりました。もう一度確認してください。'];
            }
            $documentRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
            MembersPrivateAttachments::provision($config, $documentRoot);
            (new MembersAttachmentMigration($config, $documentRoot))->protectAndSave($changes, [], $commitSettings, $target);
            return ['ok' => true, 'count' => $count, 'error' => ''];
        } catch (\Throwable $failure) {
            error_log('Tomos Members site visibility: ' . $failure->getMessage());
            return ['ok' => false, 'count' => 0, 'error' => '公開範囲を変更できませんでした。添付ファイルの自動保護または設定の保存に失敗しました。再試行しても解決しない場合は管理者にご相談ください。'];
        } finally {
            @unlink($lockPath);
        }
    }

    private static function pages(array $config): ?array
    {
        $contentDir = (string) (($config['paths']['content_dir'] ?? '') ?: (dirname(__DIR__) . '/content'));
        $cacheDir = (string) (($config['paths']['cache_dir'] ?? '') ?: (dirname(__DIR__) . '/cache'));
        try {
            return (new MetadataIndex($contentDir, $cacheDir, new FrontMatterParser(), true))->build();
        } catch (\Throwable $exception) {
            return null;
        }
    }

    private static function articleVisibility($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return MembersAccessPolicy::PUBLIC;
        }
        return MembersAccessPolicy::normalize((string) $value);
    }
}

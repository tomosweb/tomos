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

    public static function narrow(array $config, string $target, ?int $expectedCount = null): array
    {
        $target = MembersAccessPolicy::normalize($target) ?? '';
        if ($target === '') {
            return ['ok' => false, 'count' => 0, 'error' => 'サイトの公開範囲が正しくありません。'];
        }

        $pages = self::pages($config);
        if ($pages === null) {
            return ['ok' => false, 'count' => 0, 'error' => '記事一覧を確認できませんでした。'];
        }

        $contentDir = (string) (($config['paths']['content_dir'] ?? '') ?: (dirname(__DIR__) . '/content'));
        $base = realpath($contentDir);
        if ($base === false || !is_dir($base)) {
            return ['ok' => false, 'count' => 0, 'error' => 'content/ フォルダを確認できませんでした。'];
        }

        $plans = [];
        foreach ($pages as $page) {
            $currentVisibility = self::articleVisibility($page['visibility'] ?? null);
            if ($currentVisibility !== null && MembersAccessPolicy::isAllowedBySite($target, $currentVisibility)) {
                continue;
            }

            $relative = (string) ($page['path'] ?? '');
            if (!Security::isSafeRelativePath($relative) || !Security::hasAllowedExtension($relative, ['md'])) {
                return ['ok' => false, 'count' => 0, 'error' => '対象記事のパスが安全ではありません。'];
            }
            $file = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $real = realpath($file);
            if ($real === false || is_link($file) || !is_file($real) || !Security::isPathInside($real, $base)) {
                return ['ok' => false, 'count' => 0, 'error' => '対象記事を安全に読み込めませんでした。'];
            }
            $original = @file_get_contents($real);
            if (!is_string($original)) {
                return ['ok' => false, 'count' => 0, 'error' => '対象記事を読み込めませんでした。'];
            }
            if (MembersPrivateAttachments::localMediaReferences($original, (string) ($config['site']['url'] ?? '')) !== []) {
                return ['ok' => false, 'count' => 0, 'error' => '公開範囲を変更する前に、このサイトの添付ファイルを限定保管先へ移行してください。'];
            }
            $updated = MembersArticleVisibility::set($original, $target);
            if (!is_string($updated)) {
                return ['ok' => false, 'count' => 0, 'error' => 'Front Matterを安全に更新できない記事があるため、変更を中止しました。'];
            }
            $plans[] = [
                'path' => $real,
                'original' => $original,
                'updated' => $updated,
                'mode' => @fileperms($real) !== false ? ((int) fileperms($real) & 0777) : 0644,
            ];
        }

        if ($expectedCount !== null && count($plans) !== $expectedCount) {
            return ['ok' => false, 'count' => count($plans), 'error' => '対象記事数が確認時から変わりました。もう一度件数を確認してください。'];
        }
        if ($plans === []) {
            return ['ok' => true, 'count' => 0, 'error' => ''];
        }

        $cacheDir = (string) (($config['paths']['cache_dir'] ?? '') ?: (dirname(__DIR__) . '/cache'));
        $lockDir = rtrim($cacheDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'index';
        if (!is_dir($lockDir) && !@mkdir($lockDir, 0775, true) && !is_dir($lockDir)) {
            return ['ok' => false, 'count' => 0, 'error' => '公開範囲変更ロックを作成できませんでした。'];
        }
        $lockPath = $lockDir . DIRECTORY_SEPARATOR . 'members-narrowing.json';
        $lock = @fopen($lockPath, 'x');
        if (!is_resource($lock)) {
            return ['ok' => false, 'count' => 0, 'error' => '別の公開範囲変更が実行中です。'];
        }
        $lockJson = json_encode(['target' => $target, 'started_at' => time()], JSON_UNESCAPED_SLASHES);
        $lockReady = is_string($lockJson) && @fwrite($lock, $lockJson . "\n") !== false;
        @fflush($lock);
        @fclose($lock);
        @chmod($lockPath, 0600);
        if (!$lockReady) {
            @unlink($lockPath);
            return ['ok' => false, 'count' => 0, 'error' => '公開範囲変更ロックを保存できませんでした。'];
        }

        $staged = [];
        $committed = [];
        $rollbackOk = true;
        try {
            foreach ($plans as $plan) {
                $tmp = dirname($plan['path']) . DIRECTORY_SEPARATOR . '.tomos-members-' . bin2hex(random_bytes(12)) . '.tmp';
                if (@file_put_contents($tmp, $plan['updated'], LOCK_EX) === false) {
                    throw new \RuntimeException('一括変更用の一時ファイルを作成できませんでした。');
                }
                @chmod($tmp, $plan['mode']);
                $staged[] = ['tmp' => $tmp, 'plan' => $plan];
            }

            foreach ($staged as $item) {
                if (!@rename($item['tmp'], $item['plan']['path'])) {
                    throw new \RuntimeException('一括変更を保存できませんでした。');
                }
                $committed[] = $item['plan'];
            }
        } catch (\Throwable $exception) {
            foreach (array_reverse($committed) as $plan) {
                $restore = dirname($plan['path']) . DIRECTORY_SEPARATOR . '.tomos-members-restore-' . bin2hex(random_bytes(12)) . '.tmp';
                if (@file_put_contents($restore, $plan['original'], LOCK_EX) === false) {
                    $rollbackOk = false;
                    continue;
                }
                @chmod($restore, $plan['mode']);
                if (!@rename($restore, $plan['path'])) {
                    @unlink($restore);
                    $rollbackOk = false;
                }
            }
            foreach ($staged as $item) {
                @unlink($item['tmp']);
            }
            if ($rollbackOk) {
                @unlink($lockPath);
            }
            return [
                'ok' => false,
                'count' => count($committed),
                'error' => $rollbackOk
                    ? $exception->getMessage()
                    : '一括変更の復元に失敗しました。漏えい防止のため閲覧を制限したままにしています。',
            ];
        }

        foreach ($staged as $item) {
            @unlink($item['tmp']);
        }
        foreach ($plans as $plan) {
            clearstatcache(true, $plan['path']);
        }
        if (!@unlink($lockPath)) {
            return ['ok' => false, 'count' => count($plans), 'error' => '公開範囲変更ロックを解除できませんでした。閲覧制限は維持されています。'];
        }
        return ['ok' => true, 'count' => count($plans), 'error' => ''];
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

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

    /** Serialize site-level visibility changes and regular article saves, even before a private store exists. */
    public static function acquireWriteLock(string $cacheDir)
    {
        // The cache index is rebuildable and can be temporarily unavailable.
        // Keep the publication mutex independent so public saves can report an
        // index warning without bypassing the Members narrowing marker or lock.
        $directory = rtrim($cacheDir, DIRECTORY_SEPARATOR);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Could not prepare the publication lock.');
        }
        $path = $directory . '/members-publication.lock';
        $lock = is_link($path) ? false : @fopen($path, 'c+b');
        if (!is_resource($lock) || !flock($lock, LOCK_EX)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new \RuntimeException('Could not acquire the publication lock.');
        }
        return $lock;
    }

    public static function narrow(array $config, string $target, ?int $expectedCount = null, ?callable $commitSettings = null): array
    {
        $target = MembersAccessPolicy::normalize($target) ?? '';
        if ($target === '' || $target === MembersAccessPolicy::PUBLIC) {
            return ['ok' => false, 'count' => 0, 'error' => 'サイトの公開範囲が正しくありません。'];
        }
        $cacheDir = (string) (($config['paths']['cache_dir'] ?? '') ?: (dirname(__DIR__) . '/cache'));
        try {
            $publicationLock = self::acquireWriteLock($cacheDir);
        } catch (\Throwable $failure) {
            return ['ok' => false, 'count' => 0, 'error' => '公開範囲変更の準備ができませんでした。'];
        }
        $lockDir = rtrim($cacheDir, DIRECTORY_SEPARATOR) . '/index';
        if (!is_dir($lockDir) && !@mkdir($lockDir, 0775, true) && !is_dir($lockDir)) {
            fclose($publicationLock);
            return ['ok' => false, 'count' => 0, 'error' => '公開範囲変更の準備ができませんでした。'];
        }
        $lockPath = $lockDir . '/members-narrowing.json';
        $lock = @fopen($lockPath, 'x');
        if (!is_resource($lock)) {
            fclose($publicationLock);
            return ['ok' => false, 'count' => 0, 'error' => '別の公開範囲変更が実行中です。'];
        }
        $record = json_encode(['target' => $target, 'started_at' => time()]);
        $ready = is_string($record) && @fwrite($lock, $record) === strlen($record);
        @fclose($lock);
        @chmod($lockPath, 0600);
        if (!$ready) {
            @unlink($lockPath);
            fclose($publicationLock);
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
            return ['ok' => false, 'count' => 0, 'error' => self::failureMessage($failure)];
        } finally {
            @unlink($lockPath);
            fclose($publicationLock);
        }
    }

    public static function failureMessage(\Throwable $failure): string
    {
        [$reason, $context] = array_pad(explode(' | ', $failure->getMessage(), 2), 2, '');
        $messages = [
            'Could not inspect articles.' => '記事一覧を読み込めませんでした。',
            'Unsafe article path.' => '対象記事のパスが正しくありません。',
            'Unsafe article file.' => '対象記事のファイルを安全に確認できませんでした。',
            'Could not read article.' => '対象記事を読み込めませんでした。',
            'Could not change article visibility.' => '対象記事の公開範囲を書き換えられませんでした。',
            'Could not resolve the public or content directory.' => 'サーバーの公開領域または記事の保存先を確認できませんでした。',
            'Members storage requires an existing canonical absolute directory.' => '添付ファイルの保管先を安全に確認できませんでした。',
            'Members private storage must be separate from the document and content roots.' => '添付ファイルの保管先が公開領域と重なっています。',
            '公開領域外に保管先を作成できません。サーバーの書き込み権限を確認してください。' => 'サーバーが公開領域外に添付ファイルの保管先を作成できません。',
            '保管先のアクセス権限が安全ではありません。' => '添付ファイルの保管先の権限が安全ではありません。',
            '保管先を PHP 実行ユーザーだけが使用できる状態にしてください。' => '添付ファイルの保管先への書き込み権限を確認できませんでした。',
            'The article inventory changed before saving.' => '記事一覧が変更されたか、一覧に含められない記事が見つかりました。',
            'An article changed or its path is unsafe.' => '記事が変更されたか、パスを確認できませんでした。',
            'A referenced local attachment is missing.' => '記事内で参照している添付ファイルが見つかりません。',
            'Private uploads must match article references.' => 'アップロードされた添付ファイルと記事内の参照が一致しません。',
            'An attachment uses unsupported legacy markup.' => '記事内に自動保護できない形式の添付ファイル参照があります。',
            'An ambiguous legacy reference requires manual review.' => '同じファイル名の参照先を特定できません。',
            'A legacy reference uses unsupported markup.' => '記事内に自動保護できない形式の添付ファイル参照があります。',
            'An attachment has an ambiguous relative path.' => '添付ファイルの参照先が安全な記事保存領域にありません。',
            'An attachment could not be resolved safely.' => '添付ファイルの実体を安全に確認できません。',
            'An attachment changed since this migration was planned.' => '処理中に添付ファイルが変更されました。',
            'Review symbolic links before migrating legacy content.' => '記事保存領域に確認できないシンボリックリンクがあります。',
            'Could not stage the article.' => '記事の一時ファイルを保存できません。',
            'Could not create the private transaction directory.' => '添付ファイル処理用の保管領域を作成できません。',
            'Could not protect the original attachment.' => '元の添付ファイルを安全な場所にコピーできません。',
            'Could not retire the old public URL.' => '旧画像URLを停止できません。',
            'An article changed before saving.' => '保存直前に記事が変更されました。',
            'Could not save the protected article.' => '保護処理後の記事を保存できません。',
            'Could not save the site settings.' => 'サイト設定ファイルを保存できません。',
            '添付ファイルの自動処理を完全に復元できませんでした。管理者にご相談ください。' => '自動処理の復元が完了していません。これ以上変更せずサポートへご連絡ください。',
        ];
        $message = $messages[$reason] ?? '添付ファイルの自動保護中に予期しないエラーが発生しました。';
        // Context comes only from known relative paths in the article store.
        if (isset($messages[$reason]) && $context !== '' && strlen($context) <= 400
            && Security::isSafeRelativePath($context) && strpos($context, '<') === false && strpos($context, '>') === false) {
            $message .= ' 対象：' . $context;
        }
        if (!isset($messages[$reason])) {
            $message .= ' エラーID：' . substr(hash('sha256', $reason), 0, 10);
        }
        return $message;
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

<?php

declare(strict_types=1);

namespace Tomos;

use RuntimeException;

final class MembersPrivateAttachments
{
    private const PREFIX = '/index.php?__tomos_private_asset=';
    private const ID = '[a-f0-9]{32}';
    private const MIME = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif',
        'pdf' => 'application/pdf', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
        'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'zip' => 'application/zip',
    ];

    private string $root;
    private string $content;

    public function __construct(array $config, string $documentRoot)
    {
        $this->content = self::publicDirectory((string) (($config['paths']['content_dir'] ?? '') ?: dirname(__DIR__) . '/content'));
        $web = self::publicDirectory($documentRoot);
        $this->root = self::directory(self::storagePath($config, $documentRoot));
        if ((fileperms($this->root) & 0077) !== 0) {
            throw new RuntimeException('保管先のアクセス権限が安全ではありません。');
        }
        foreach ([$web, $this->content, self::publicDirectory(dirname(__DIR__))] as $public) {
            if ($this->root === $public || Security::isPathInside($this->root, $public)
                || Security::isPathInside($public, $this->root)) {
                throw new RuntimeException('Members private storage must be separate from the document and content roots.');
            }
        }
    }

    public static function storagePath(array $config, string $documentRoot): string
    {
        $configured = (string) ($config['paths']['members_private_dir'] ?? '');
        if ($configured !== '') {
            return $configured;
        }
        $web = realpath($documentRoot);
        if ($documentRoot === '' || $web === false || dirname($web) === $web) {
            return '';
        }
        return dirname($web) . '/.tomos-members-' . substr(hash('sha256', dirname(__DIR__)), 0, 24);
    }

    public static function provision(array $config, string $documentRoot): void
    {
        $path = self::storagePath($config, $documentRoot);
        if ($path === '' || (!is_dir($path) && (!empty($config['paths']['members_private_dir']) || (!@mkdir($path, 0700) && !is_dir($path))))) {
            throw new RuntimeException('公開領域外に保管先を作成できません。サーバーの書き込み権限を確認してください。');
        }
        $store = new self($config, $documentRoot);
        if (!is_writable($store->root) || (fileperms($store->root) & 0077) !== 0) {
            throw new RuntimeException('保管先を PHP 実行ユーザーだけが使用できる状態にしてください。');
        }
    }

    public static function available(array $config): bool
    {
        $documentRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
        $path = self::storagePath($config, $documentRoot);
        if ($path === '' || !is_dir($path) || is_link($path)) {
            return false;
        }
        try {
            $store = new self($config, $documentRoot);
            return is_writable($store->root) && (fileperms($store->root) & 0077) === 0;
        } catch (\Throwable $error) {
            return false;
        }
    }

    public static function stagingRoot(array $config, string $fallback): string
    {
        if (!self::available($config)) {
            return $fallback;
        }

        return (new self($config, (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')))->root;
    }

    public static function isLegacyLocalMedia(string $reference, string $siteUrl): bool
    {
        $path = parse_url($reference, PHP_URL_PATH);
        $host = parse_url($reference, PHP_URL_HOST);
        return is_string($path) && self::mediaExtension(rawurldecode($path)) !== null
            && ($host === null || (is_string($host) && strcasecmp($host, (string) parse_url($siteUrl, PHP_URL_HOST)) === 0));
    }

    public static function isReference(string $reference): bool
    {
        return preg_match('~\A' . preg_quote(self::PREFIX, '~') . self::ID . '\z~', $reference) === 1;
    }

    public static function reference(string $id): string
    {
        return self::PREFIX . $id;
    }

    public function contentRoot(): string
    {
        return $this->content;
    }

    /** @return resource */
    public function lock()
    {
        $path = $this->root . '/members.lock';
        if (is_link($path)) {
            throw new RuntimeException('Unsafe Members storage lock.');
        }
        $lock = @fopen($path, 'c+b');
        if ($lock === false) {
            throw new RuntimeException('Could not open the Members storage lock.');
        }
        if (!flock($lock, LOCK_EX)) {
            fclose($lock);
            throw new RuntimeException('Could not acquire the Members storage lock.');
        }
        return $lock;
    }

    public function store(string $article, string $source, string $extension, bool $prepareImage = false): string
    {
        $extension = strtolower($extension);
        if (!Security::isSafeRelativePath($article) || !isset(self::MIME[$extension])
            || !is_file($source) || is_link($source)) {
            throw new RuntimeException('Invalid private attachment.');
        }

        $id = bin2hex(random_bytes(16));
        $dir = $this->root . '/' . $id;
        if (!mkdir($dir, 0700)) {
            throw new RuntimeException('Could not allocate private attachment storage.');
        }

        try {
            if ($prepareImage) {
                $image = (new ImageProcessor(false))->process($source, $extension, $dir);
                if (!$image->ok || !rename($image->path, $dir . '/body')) {
                    if ($image->ok) {
                        @unlink($image->path);
                    }
                    throw new RuntimeException('Could not process the private image.');
                }
            } elseif (!copy($source, $dir . '/body')) {
                throw new RuntimeException('Could not copy the private attachment.');
            }
            chmod($dir . '/body', 0600);
            $record = json_encode(['article' => $article, 'extension' => $extension], JSON_THROW_ON_ERROR);
            if (file_put_contents($dir . '/record.json', $record, LOCK_EX) !== strlen($record)) {
                throw new RuntimeException('Could not record the private attachment.');
            }
        } catch (\Throwable $error) {
            $this->discard($id);
            throw $error;
        }

        return $id;
    }

    public function discard(string $id): void
    {
        if (preg_match('/\A' . self::ID . '\z/', $id) !== 1) {
            return;
        }
        $dir = $this->root . '/' . $id;
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        @unlink($dir . '/record.json');
        @unlink($dir . '/body');
        @rmdir($dir);
    }

    /** @return array{file:string,mime:string}|null */
    public function authorizedFile(string $id, MembersAccessGate $gate): ?array
    {
        return $this->resolve($id, static fn (array $metadata): bool =>
            empty($metadata['draft']) && $gate->canView($metadata)
        );
    }

    /** @return array{file:string,mime:string}|null */
    public function draftPreviewFile(string $id): ?array
    {
        return $this->resolve($id, static fn (array $metadata): bool => !empty($metadata['draft']));
    }

    /** @return array{file:string,mime:string}|null */
    private function resolve(string $id, callable $authorize): ?array
    {
        if (preg_match('/\A' . self::ID . '\z/', $id) !== 1) {
            return null;
        }
        $dir = $this->root . '/' . $id;
        $metadata = $dir . '/record.json';
        $file = $dir . '/body';
        if (is_link($dir) || is_link($metadata) || is_link($file) || !is_readable($metadata)
            || !is_file($file) || !is_readable($file)) {
            return null;
        }
        $raw = @file_get_contents($metadata);
        $record = is_string($raw) ? json_decode($raw, true) : null;
        $article = $record['article'] ?? null;
        $extension = $record['extension'] ?? null;
        if (!is_string($article) || !Security::isSafeRelativePath($article)
            || strtolower(pathinfo($article, PATHINFO_EXTENSION)) !== 'md'
            || !is_string($extension) || !isset(self::MIME[$extension])) {
            return null;
        }
        $path = $this->content . '/' . $article;
        if (realpath($path) !== $path || !is_file($path)) {
            return null;
        }
        $markdown = @file_get_contents($path);
        if (!is_string($markdown) || !in_array(self::reference($id), self::references($markdown), true)) {
            return null;
        }
        $metadata = (new FrontMatterParser())->parse($markdown)['metadata'];
        if (!$authorize($metadata)) {
            return null;
        }
        return ['file' => $file, 'mime' => self::MIME[$extension]];
    }

    /** @return string[] */
    public static function references(string $markdown): array
    {
        $targets = [];
        self::replaceReferences($markdown, static function (string $target) use (&$targets): string {
            $targets[] = $target;
            return $target;
        });
        return array_values(array_unique($targets));
    }

    /** @return string[] */
    public static function localMediaReferences(string $markdown, string $siteUrl): array
    {
        $targets = self::references($markdown);
        // Also detect legacy forms that the automatic rewriter deliberately leaves alone.
        $patterns = [
            '~(?:src|href|poster)\s*=\s*(["\x27])([^"\x27]+)\1~i',
            '~^\s*\[[^]\r\n]+\]:[ \t]*<?([^>\s]+)~m',
            '~\[[^]\r\n]*\]\(<?([^>\s)]+)>?(?=[ \t]+["\x27])~',
        ];
        foreach ($patterns as $index => $pattern) {
            if (preg_match_all($pattern, $markdown, $matches) > 0) {
                $targets = array_merge($targets, $matches[$index === 0 ? 2 : 1]);
            }
        }
        return array_values(array_unique(array_filter(
            $targets,
            static fn (string $target): bool => self::isLegacyLocalMedia($target, $siteUrl)
        )));
    }

    public static function replaceReferences(string $markdown, callable $rewrite): string
    {
        $markdown = preg_replace_callback(
            '~(\[[^\]\r\n]*\]\()([^\s)]+)(\))~u',
            static fn (array $match): string => $match[1] . $rewrite($match[2]) . $match[3],
            $markdown
        ) ?? $markdown;
        $markdown = preg_replace_callback(
            '~(!\[\[)([^\]|\r\n]+)([^\]\r\n]*\]\])~u',
            static fn (array $match): string => $match[1] . $rewrite(trim($match[2])) . $match[3],
            $markdown
        ) ?? $markdown;

        return preg_replace_callback(
            '~\A(---[ \t]*\R)(.*?)(^---[ \t]*(?:\R|\z))~ms',
            static function (array $front) use ($rewrite): string {
                $fields = preg_replace_callback(
                    '~^(image:[ \t]*)(["\x27]?)([^\s"\x27]+)\2([ \t]*\r?)$~mi',
                    static fn (array $match): string => $match[1] . $match[2] . $rewrite($match[3]) . $match[2] . $match[4],
                    $front[2]
                );
                return $front[1] . ($fields ?? $front[2]) . $front[3];
            },
            $markdown
        ) ?? $markdown;
    }

    public static function mediaExtension(string $path): ?string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return isset(self::MIME[$extension]) ? $extension : null;
    }

    // The hosting server can expose a canonical directory under an alias
    // (e.g. macOS /var and /private/var). Compare canonical public roots;
    // the private store itself must still be a non-symlink canonical path.
    private static function publicDirectory(string $path): string
    {
        $real = $path !== '' && $path[0] === '/' ? realpath($path) : false;
        if ($real === false || !is_dir($real)) {
            throw new RuntimeException('Could not resolve the public or content directory.');
        }
        return $real;
    }

    public static function directory(string $path): string
    {
        $real = $path !== '' && $path[0] === '/' ? realpath($path) : false;
        if ($real === false || $real !== rtrim($path, '/') || !is_dir($real)) {
            throw new RuntimeException('Members storage requires an existing canonical absolute directory.');
        }
        return $real;
    }

    public function migrationDirectory(string $id): string
    {
        if (preg_match('/\A' . self::ID . '\z/', $id) !== 1) {
            throw new RuntimeException('Invalid migration identifier.');
        }
        return $this->root . '/migration-' . $id;
    }
}

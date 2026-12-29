<?php

declare(strict_types=1);

namespace Tomos;

/**
 * Delivers content media only when at least one published referencing article
 * is visible to the current visitor. Unreferenced media keeps legacy public
 * behavior on public sites and follows the site ceiling on limited sites.
 */
final class MembersAssetAccess
{
    private array $config;
    private string $contentDir;
    private string $cacheDir;
    private string $publicBasePath;

    public function __construct(array $config)
    {
        $this->config = $config;
        $rootDir = dirname(__DIR__);
        $this->contentDir = (string) (($config['paths']['content_dir'] ?? '') ?: ($rootDir . DIRECTORY_SEPARATOR . 'content'));
        $this->cacheDir = (string) (($config['paths']['cache_dir'] ?? '') ?: ($rootDir . DIRECTORY_SEPARATOR . 'cache'));
        $site = is_array($config['site'] ?? null) ? $config['site'] : [];
        $this->publicBasePath = (string) (($site['public_base_path'] ?? '') ?: ($site['base_path'] ?? ''));
    }

    /** @param mixed $id */
    public function servePrivate($id, bool $authenticatedDraftPreview = false): void
    {
        if (!is_string($id) || !in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
            $this->notFound();
            return;
        }

        try {
            $store = new MembersPrivateAttachments($this->config, (string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
            $resource = $authenticatedDraftPreview
                ? $store->draftPreviewFile($id)
                : $store->authorizedFile($id, new MembersAccessGate($this->config));
        } catch (\Throwable $error) {
            $resource = null;
        }
        if ($resource === null) {
            $this->notFound();
            return;
        }

        header('Content-Type: ' . $resource['mime']);
        header('Content-Length: ' . (string) filesize($resource['file']));
        header('Content-Disposition: inline');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            readfile($resource['file']);
        }
    }

    public function serve(string $relativePath): void
    {
        $relativePath = rawurldecode(str_replace('\\', '/', $relativePath));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'pdf', 'mp4', 'webm', 'mp3', 'ogg', 'zip'];
        if (!Security::isSafeRelativePath($relativePath)
            || !Security::hasAllowedExtension($relativePath, $allowed)
        ) {
            $this->notFound();
            return;
        }

        $base = realpath($this->contentDir);
        $candidate = $this->contentDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        if ($base === false || $this->hasSymlinkSegment($candidate)) {
            $this->notFound();
            return;
        }
        $real = realpath($candidate);
        if ($real === false || !is_file($real) || !is_readable($real) || !Security::isPathInside($real, $base)) {
            $this->notFound();
            return;
        }

        $accessGate = new MembersAccessGate($this->config);
        $contentPath = str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen(rtrim($base, DIRECTORY_SEPARATOR)) + 1));
        if (!$this->canServeToVisitor($contentPath, $accessGate)) {
            $this->notFound();
            return;
        }

        $mime = $this->mimeType($relativePath);
        if ($mime === '') {
            $this->notFound();
            return;
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($real));
        header('Content-Disposition: inline');
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        readfile($real);
    }

    private function canServeToVisitor(string $assetPath, MembersAccessGate $gate): bool
    {
        try {
            $index = new MetadataIndex($this->contentDir, $this->cacheDir, new FrontMatterParser(), true);
            $pages = $index->build();
        } catch (\Throwable $exception) {
            return false;
        }

        $hasReference = false;
        foreach ($pages as $page) {
            $path = (string) ($page['path'] ?? '');
            if ($path === '') {
                continue;
            }
            $fullPath = $this->contentDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
            if (is_link($fullPath) || !is_file($fullPath) || !Security::isPathInside($fullPath, $this->contentDir)) {
                continue;
            }
            $markdown = @file_get_contents($fullPath);
            if (!is_string($markdown)) {
                return false;
            }
            if (!$this->referencesAsset($markdown, $path, $assetPath)) {
                continue;
            }
            $hasReference = true;
            if (!empty($page['draft'])) {
                continue;
            }
            if ($gate->canView(['visibility' => $page['visibility'] ?? null])) {
                return true;
            }
        }

        if ($hasReference) {
            return false;
        }
        return $gate->canView(['visibility' => null]);
    }

    private function referencesAsset(string $markdown, string $pagePath, string $assetPath): bool
    {
        if (strpos($markdown, $assetPath) !== false
            || strpos($markdown, basename($assetPath)) !== false
        ) {
            return true;
        }
        $parsed = (new FrontMatterParser())->parse($markdown);
        $embedParser = new ImageEmbedParser($this->contentDir, $this->publicBasePath);
        $rendered = $embedParser->replace($parsed['body'], $pagePath);
        if (strpos($rendered, '/content/' . $assetPath) !== false) {
            return true;
        }
        $image = is_string($parsed['metadata']['image'] ?? null) ? trim($parsed['metadata']['image']) : '';
        if ($image !== '' && strpos($image, basename($assetPath)) !== false) {
            return true;
        }
        return false;
    }

    private function hasSymlinkSegment(string $path): bool
    {
        $realBase = realpath($this->contentDir);
        if ($realBase === false) {
            return true;
        }
        $relative = substr($path, strlen(rtrim($realBase, DIRECTORY_SEPARATOR)) + 1);
        $current = $realBase;
        foreach (explode(DIRECTORY_SEPARATOR, $relative) as $segment) {
            if ($segment === '') {
                continue;
            }
            $current .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($current)) {
                return true;
            }
        }
        return false;
    }

    private function mimeType(string $path): string
    {
        $types = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif',
            'pdf' => 'application/pdf', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
            'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'zip' => 'application/zip',
        ];
        return $types[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? '';
    }

    private function notFound(): void
    {
        http_response_code(404);
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Not Found';
    }
}

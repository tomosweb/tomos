<?php

declare(strict_types=1);

namespace Tomos;

final class TemplateRenderer
{
    private array $config;
    private string $themePath;
    private ThemeSettings $themeSettings;
    private SiteBrandingAssets $siteBrandingAssets;
    private array $allowedHtmlVariables = [
        'page.body' => true,
        'page.content' => true,
        'page.meta_html' => true,
        'page.seo_head_html' => true,
        'page.toc' => true,
        'page.tags_html' => true,
        'page.folder_pages_html' => true,
        'nav.tree' => true,
        'nav.mobile_tree' => true,
        'nav.sections' => true,
        'nav.primary_links' => true,
        'nav.breadcrumbs' => true,
        'list.pages' => true,
        'list.latest_pages' => true,
        'tag.list' => true,
        'search.results' => true,
        'site.analytics_html' => true,
    ];
    private array $urlVariables = [
        'site.home_url' => true,
        'site.about_url' => true,
        'site.feed_url' => true,
        'site.sitemap_url' => true,
        'page.url' => true,
        'nav.home_url' => true,
        'nav.about_url' => true,
        'nav.all_url' => true,
        'theme.asset_url' => true,
        'theme.favicon_url' => true,
        'theme.apple_touch_icon_url' => true,
        'theme.hero_image_url' => true,
        'theme.hero_button_url' => true,
        'theme.logo_url' => true,
        'home.news_url' => true,
    ];
    private array $absoluteUrlVariables = [
        'site.ogp_url' => true,
        'page.absolute_url' => true,
    ];
    private array $undefinedVariables = [];
    private array $blockedHtmlVariables = [];
    private string $effectiveThemeName;
    private string $analyticsNonce;
    private string $rootDir;

    public function __construct(array $config, string $analyticsNonce = '', ?string $rootDir = null)
    {
        $this->config = $config;
        $this->analyticsNonce = $analyticsNonce;
        $themesDir = rtrim((string) ($config['paths']['theme_dir'] ?? ''), DIRECTORY_SEPARATOR);
        $this->effectiveThemeName = $this->resolveThemeName((string) ($config['theme']['name'] ?? 'tomos-minimal'));
        $this->themePath = $themesDir . DIRECTORY_SEPARATOR . $this->effectiveThemeName;
        $this->rootDir = rtrim($rootDir ?? dirname($themesDir), DIRECTORY_SEPARATOR);
        $this->themeSettings = new ThemeSettings($this->rootDir);
        $this->siteBrandingAssets = new SiteBrandingAssets($this->rootDir);
        $this->assertThemeDoesNotContainPhp();
    }

    public function renderPage(array $page): string
    {
        $pageTemplate = $this->loadTemplate($this->pageTemplateName($page));
        $layoutTemplate = $this->loadTemplate('layout.html');

        $context = $this->baseContext($page);
        $pageBody = $this->renderTemplate($pageTemplate, $context);
        $context['page']['body'] = $pageBody;

        return $this->renderTemplate($layoutTemplate, $context);
    }

    /**
     * @return array<string, bool>
     */
    public function requiredVariablesForPage(array $page): array
    {
        $template = $this->loadTemplate($this->pageTemplateName($page))
            . "\n"
            . $this->loadTemplate('layout.html');
        $matched = preg_match_all(
            '/\{\{\{?\s*(?:#|\/)?\s*([a-zA-Z0-9_.]+)\s*\}?\}\}/',
            $template,
            $matches
        );
        if ($matched === false || empty($matches[1])) {
            return [];
        }

        $required = array_fill_keys(array_values(array_unique($matches[1])), true);
        if (($page['page_type'] ?? '') === 'virtual_folder_index' && isset($required['list.pages'])) {
            $required['page.folder_pages_html'] = true;
        }

        return $required;
    }

    private function pageTemplateName(array $page): string
    {
        $internalUrl = (string) ($page['internal_url'] ?? $page['url'] ?? '');

        if ($internalUrl === '/' && $this->templateExists('home.html')) {
            return 'home.html';
        }

        if (($page['page_type'] ?? '') === 'virtual_folder_index' && $this->templateExists('list.html')) {
            return 'list.html';
        }

        return 'page.html';
    }

    public function renderStringForCheck(string $template, array $context): string
    {
        return $this->renderTemplate($template, $context);
    }

    public function getDiagnostics(): array
    {
        return [
            'undefined_variables' => array_values(array_unique($this->undefinedVariables)),
            'blocked_html_variables' => array_values(array_unique($this->blockedHtmlVariables)),
        ];
    }

    public function renderErrorPage(int $status, string $title, string $message): string
    {
        $publicBasePath = $this->publicBasePath();

        return $this->renderPage([
            'title' => $title,
            'description' => $message,
            'url' => Security::publicUrl('/404', $publicBasePath),
            'internal_url' => '/404',
            'page_type' => 'website',
            'title_explicit' => true,
            'excerpt' => $message,
            'image' => '',
            'date' => '',
            'published' => '',
            'updated' => '',
            'content' => '<p>' . $this->escape($message) . '</p>',
            'status' => $status,
            'is_not_found' => $status === 404,
            'track_page' => false,
        ]);
    }

    private function baseContext(array $page): array
    {
        $basePath = (string) ($this->config['site']['base_path'] ?? '');
        $publicBasePath = $this->publicBasePath();
        $site = $this->config['site'];
        $site['language'] = LanguageTag::fallback($site['language'] ?? null);
        $page['language'] = LanguageTag::fallback($page['language'] ?? null, $site['language']);
        $page['direction'] = LanguageTag::direction($page['language']);
        [$page['title'], $page['description'], $page['excerpt']] = PublicText::systemPage($page, $page['language']);
        if (!empty($page['is_not_found'])) {
            $message = PublicText::text($page['language'], strpos((string) ($page['internal_url'] ?? ''), '/tags/') === 0 ? 'tag_page_empty' : 'not_found_description');
            $page['content'] = '<p>' . $this->escape($message) . '</p><p><a href="' . $this->escape(Security::publicUrl('/', $publicBasePath)) . '">' . $this->escape(PublicText::text($page['language'], 'home')) . '</a></p>';
        }
        $page['tags_html'] = str_replace('aria-label="タグ"', 'aria-label="' . $this->escape(PublicText::text($page['language'], 'tag')) . '"', (string) ($page['tags_html'] ?? ''));
        $page['toc'] = str_replace('aria-label="目次"', 'aria-label="' . $this->escape(PublicText::text($page['language'], 'toc')) . '"', (string) ($page['toc'] ?? ''));
        $metadata = [];
        $date = trim((string) ($page['date'] ?? ''));
        $updated = trim((string) ($page['updated'] ?? ''));
        if ($date !== '') {
            $metadata[] = '<time datetime="' . $this->escape($date) . '">' . $this->escape(PublicText::text($page['language'], 'published')) . ': ' . $this->escape(PublicText::date($date, $page['language'])) . '</time>';
        }
        if ($updated !== '' && $updated !== $date) {
            $metadata[] = '<time datetime="' . $this->escape($updated) . '">' . $this->escape(PublicText::text($page['language'], 'updated')) . ': ' . $this->escape(PublicText::date($updated, $page['language'])) . '</time>';
        }
        $page['meta_html'] = $metadata === [] ? '' : '<div class="page-meta">' . implode(' ', $metadata) . '</div>';
        $site['base_path'] = Security::normalizeBasePath($basePath);
        $site['public_base_path'] = Security::normalizeBasePath($publicBasePath);
        $site['home_url'] = Security::publicUrl('/', $publicBasePath);
        $site['about_url'] = Security::publicUrl('/about', $publicBasePath);
        $site['feed_url'] = !empty($this->config['features']['rss'])
            ? Security::publicUrl('/feed.xml', $publicBasePath)
            : '';
        $site['sitemap_url'] = Security::publicUrl('/sitemap.xml', $publicBasePath);
        $canRenderAnalytics = empty($this->config['security']['content_security_policy']) || $this->analyticsNonce !== '';
        $site['analytics_html'] = $canRenderAnalytics && (!array_key_exists('track_page', $page) || !empty($page['track_page']))
            ? Ga4::headHtml($this->config, $this->analyticsNonce)
            : '';
        $brandingOgpUrl = $this->siteBrandingAssets->absoluteUrl(
            'ogp',
            (string) ($site['url'] ?? ''),
            $publicBasePath
        );
        $ogpAsset = $this->themeAsset('ogp.png');
        $defaultSocialImageUrl = $brandingOgpUrl !== ''
            ? $brandingOgpUrl
            : (is_file($ogpAsset['path'])
                ? Security::absolutePublicUrl(
                    (string) ($site['url'] ?? ''),
                    '/themes/' . rawurlencode($ogpAsset['theme']) . '/assets/' . rawurlencode($ogpAsset['file']),
                    $publicBasePath
                )
                : null);
        $site['ogp_url'] = $defaultSocialImageUrl ?? '';
        $seo = SeoMetadata::build(
            $page,
            $site,
            $publicBasePath,
            $defaultSocialImageUrl,
            (string) ($this->config['paths']['content_dir'] ?? '')
        );
        $page['absolute_url'] = $seo['canonical_url'];
        $page['seo_head_html'] = SeoMetadata::headHtml(
            $seo,
            !empty($this->config['features']['rss']) ? Security::publicUrl('/feed.xml', $publicBasePath) : ''
        );
        $page['seo'] = $seo;
        $nav = [
            'home_url' => Security::publicUrl('/', $publicBasePath),
            'about_url' => Security::publicUrl('/about', $publicBasePath),
            'all_url' => Security::publicUrl('/all/', $publicBasePath),
            'tree' => $page['nav']['tree'] ?? '',
            'mobile_tree' => $page['nav']['mobile_tree'] ?? '',
            'sections' => $page['nav']['sections'] ?? '',
            'primary_links' => $page['nav']['primary_links'] ?? '',
            'primary_items' => is_array($page['nav']['primary_items'] ?? null) ? $page['nav']['primary_items'] : [],
            'breadcrumbs' => $page['nav']['breadcrumbs'] ?? '',
        ];
        $listPages = (string) ($page['list']['pages'] ?? '');
        if ($listPages === '' && ($page['page_type'] ?? '') === 'virtual_folder_index') {
            $listPages = (string) ($page['folder_pages_html'] ?? '');
        }
        $list = [
            'pages' => $listPages,
            'latest_pages' => $page['list']['latest_pages'] ?? '',
        ];
        $faviconAsset = $this->faviconAsset();
        $brandingFavicon = $this->siteBrandingAssets->asset('favicon');
        $brandingFaviconUrl = $this->siteBrandingAssets->publicUrl('favicon', $publicBasePath);
        $appleTouchIconAsset = $this->themeAsset('apple-touch-icon.png');
        $themeVersion = $this->themeVersion();
        $theme = array_merge([
            'asset_url' => Security::publicUrl('/themes/' . rawurlencode($this->effectiveThemeName) . '/assets', $publicBasePath),
            'asset_version' => $themeVersion,
            'version' => $themeVersion,
            'favicon_url' => $brandingFaviconUrl !== '' ? $brandingFaviconUrl : $this->faviconUrl($faviconAsset, $publicBasePath),
            'favicon_type' => $brandingFavicon !== null
                ? (string) $brandingFavicon['mime']
                : ($faviconAsset['file'] === 'favicon.svg' ? 'image/svg+xml' : 'image/png'),
            'apple_touch_icon_url' => Security::publicUrl(
                '/themes/' . rawurlencode($appleTouchIconAsset['theme']) . '/assets/' . rawurlencode($appleTouchIconAsset['file']),
                $publicBasePath
            ),
        ], $this->themeSettings->templateContext($publicBasePath));
        $theme['text'] = PublicText::catalog($page['language']);
        $home = [
            'has_news' => false,
            'news_items' => [],
            'news_url' => Security::publicUrl('/news/', $publicBasePath),
        ];
        if ((string) ($page['internal_url'] ?? '') === '/') {
            $home = HomeNewsProvider::fromConfig($this->config, $this->themeSettings, $publicBasePath)->context();
        }

        $tag = [
            'list' => (string) ($page['tag']['list'] ?? ''),
            'items' => is_array($page['tag']['items'] ?? null) ? $page['tag']['items'] : [],
        ];

        return [
            'site' => $site,
            'page' => $page,
            'nav' => $nav,
            'list' => $list,
            'tag' => $tag,
            'theme' => $theme,
            'home' => $home,
        ];
    }

    private function resolveThemeName(string $themeName): string
    {
        $themesDir = rtrim((string) ($this->config['paths']['theme_dir'] ?? ''), DIRECTORY_SEPARATOR);
        $validator = new ThemeValidator($themesDir);
        if (!empty($validator->validate($themeName)['valid'])) {
            return $themeName;
        }

        if ($themeName !== 'tomos-minimal' && !empty($validator->validate('tomos-minimal')['valid'])) {
            return 'tomos-minimal';
        }

        return $themeName;
    }

    private function faviconAsset(): array
    {
        foreach (['favicon.svg', 'favicon.png'] as $file) {
            if (is_file($this->themePath . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $file)) {
                return [
                    'theme' => $this->effectiveThemeName,
                    'file' => $file,
                    'path' => $this->themePath . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $file,
                ];
            }
        }

        $path = $this->rootDir . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'tomos-default-favicon.png';
        return ['theme' => '', 'file' => 'tomos-default-favicon.png', 'path' => $path, 'core' => true];
    }

    private function faviconUrl(array $asset, string $publicBasePath): string
    {
        $path = !empty($asset['core'])
            ? '/assets/' . rawurlencode((string) $asset['file'])
            : '/themes/' . rawurlencode((string) $asset['theme']) . '/assets/' . rawurlencode((string) $asset['file']);
        $url = Security::publicUrl($path, $publicBasePath);
        $version = is_file((string) ($asset['path'] ?? ''))
            ? hash_file('sha256', (string) $asset['path'])
            : $this->themeVersion();
        return $url . '?v=' . rawurlencode((string) $version);
    }

    private function themeVersion(): string
    {
        $path = $this->themePath . DIRECTORY_SEPARATOR . 'theme.json';
        $json = is_file($path) ? file_get_contents($path) : false;
        $theme = is_string($json) ? json_decode($json, true) : null;
        $version = is_array($theme) ? trim((string) ($theme['version'] ?? '')) : '';
        return preg_replace('/[^A-Za-z0-9._-]/', '', $version) ?? '';
    }

    private function themeAsset(string $file): array
    {
        $themeAssetPath = $this->themePath . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $file;
        if (is_file($themeAssetPath)) {
            return ['theme' => $this->effectiveThemeName, 'file' => $file, 'path' => $themeAssetPath];
        }

        $fallbackPath = $this->themeDirectory('tomos-minimal')
            . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $file;
        if (is_file($fallbackPath)) {
            return ['theme' => 'tomos-minimal', 'file' => $file, 'path' => $fallbackPath];
        }

        return [
            'theme' => $this->effectiveThemeName,
            'file' => $file,
            'path' => $this->themePath . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $file,
        ];
    }

    private function themeDirectory(string $themeName): string
    {
        return rtrim((string) ($this->config['paths']['theme_dir'] ?? ''), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . $themeName;
    }

    private function publicBasePath(): string
    {
        $publicBasePath = (string) ($this->config['site']['public_base_path'] ?? '');
        if ($publicBasePath !== '') {
            return $publicBasePath;
        }

        return (string) ($this->config['site']['base_path'] ?? '');
    }

    private function renderTemplate(string $template, array $context): string
    {
        $template = $this->renderSections($template, $context);

        $template = preg_replace_callback('/\{\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}\}/', function (array $matches) use ($context): string {
            $name = $matches[1];
            if (!isset($this->allowedHtmlVariables[$name])) {
                $this->blockedHtmlVariables[] = $name;
                return '';
            }

            $resolved = $this->resolve($context, $name);
            if (!$resolved['found']) {
                $this->undefinedVariables[] = $name;
                return '';
            }

            return $this->stringValue($resolved['value']);
        }, $template) ?? $template;

        return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/', function (array $matches) use ($context): string {
            $name = $matches[1];
            $resolved = $this->resolve($context, $name);
            if (!$resolved['found']) {
                $this->undefinedVariables[] = $name;
                return '';
            }

            $value = $this->stringValue($resolved['value']);
            if (isset($this->urlVariables[$name]) || $name === 'url') {
                $value = Security::sanitizeAttributeUrl($value);
            } elseif (isset($this->absoluteUrlVariables[$name])) {
                $value = Security::safeHref($value);
            }

            return $this->escape($value);
        }, $template) ?? $template;
    }

    private function renderSections(string $template, array $context): string
    {
        $pattern = '/\{\{#\s*([a-zA-Z0-9_.]+)\s*\}\}(.*?)\{\{\/\s*\1\s*\}\}/s';

        do {
            $changed = false;
            $template = preg_replace_callback($pattern, function (array $matches) use ($context, &$changed): string {
                $changed = true;
                $name = $matches[1];
                $block = $matches[2];
                $resolved = $this->resolve($context, $name);
                if (!$resolved['found']) {
                    $this->undefinedVariables[] = $name;
                    return '';
                }

                $value = $resolved['value'];
                if (is_array($value)) {
                    if ($value === []) {
                        return '';
                    }

                    $html = '';
                    $lastIndex = count($value) - 1;
                    foreach ($value as $index => $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        $itemContext = array_merge($context, $item);
                        $itemContext['index'] = $index;
                        $itemContext['first'] = $index === 0;
                        $itemContext['last'] = $index === $lastIndex;
                        $html .= $this->renderTemplate($block, $itemContext);
                    }
                    return $html;
                }

                return $value ? $this->renderTemplate($block, $context) : '';
            }, $template) ?? $template;
        } while ($changed && preg_match($pattern, $template) === 1);

        return $template;
    }

    private function loadTemplate(string $name): string
    {
        $path = $this->themePath . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $name;
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new \RuntimeException('Theme template not found: ' . $name);
        }

        return $content;
    }

    private function templateExists(string $name): bool
    {
        return is_file($this->themePath . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $name);
    }

    private function resolve(array $context, string $path): array
    {
        $value = $context;
        foreach (explode('.', $path) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return ['found' => false, 'value' => null];
            }
            $value = $value[$part];
        }

        return ['found' => true, 'value' => $value];
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function stringValue($value): string
    {
        if (is_scalar($value) || $value === null) {
            return (string) $value;
        }

        return '';
    }

    private function assertThemeDoesNotContainPhp(): void
    {
        $themeRoot = realpath($this->themePath);
        if ($themeRoot === false || !is_dir($themeRoot)) {
            throw new \RuntimeException('Theme directory not found.');
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($themeRoot, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && in_array(strtolower($file->getExtension()), ['php', 'phtml', 'phar', 'php5', 'php7'], true)) {
                throw new \RuntimeException('Theme PHP files are not allowed.');
            }
        }
    }
}

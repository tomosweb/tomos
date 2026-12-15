<?php

declare(strict_types=1);

namespace Tomos;

final class NavigationBuilder
{
    private const NAV_FOLDER_PAGE_LIMIT = 30;

    private string $publicBasePath;
    private array $navigationSettings;
    private string $language;

    public function __construct(string $publicBasePath = '', array $navigationSettings = [], string $language = 'ja')
    {
        $this->publicBasePath = $publicBasePath;
        $this->navigationSettings = $navigationSettings;
        $this->language = LanguageTag::fallback($language);
    }

    public function tree(array $pages, string $currentUrl = '/', bool $openAllFolders = false, bool $includeFeed = true): string
    {
        $this->setLanguageFromPages($pages, $currentUrl);
        $pages = $this->publicPages($pages);
        if ($pages === []) {
            return $this->fallbackTree($currentUrl, $includeFeed);
        }

        $currentUrl = $this->normalizeInternalUrl($currentUrl);

        $children = [];
        $rootPages = [];

        foreach ($pages as $page) {
            $path = (string) ($page['path'] ?? '');
            if ($path === '') {
                continue;
            }

            $parts = explode('/', $path);
            if (count($parts) === 1) {
                $rootPages[] = $page;
                continue;
            }

            $folder = (string) $parts[0];
            $folderKey = 'folder:' . $folder;
            if (!isset($children[$folderKey])) {
                $children[$folderKey] = [
                    'folder' => $folder,
                    'pages' => [],
                ];
            }
            $children[$folderKey]['pages'][] = $page;
        }

        usort($rootPages, [$this, 'comparePages']);
        ksort($children, SORT_NATURAL);
        $resolved = $this->resolvedPrimaryItems($this->autoPrimaryItems($pages, $currentUrl, $includeFeed));
        $resolvedByPath = $this->navigationItemsByPath($resolved);
        $manual = ($this->navigationSettings['mode'] ?? 'auto') === 'manual';

        $html = '<nav class="page-tree" aria-label="' . $this->escape(PublicText::text($this->language, 'site_pages')) . '">' . "\n<ul>";

        foreach ($rootPages as $page) {
            $navigationPath = $this->navigationPathForPage($page);
            $navigationItem = $navigationPath !== null
                ? ($resolvedByPath[$this->navigationKey($navigationPath)] ?? null)
                : null;
            if ($manual && $navigationPath !== null && ($navigationItem === null || !empty($navigationItem['navigation_hidden']))) {
                continue;
            }
            $html .= $this->pageListItem($page, $currentUrl, $navigationItem['label'] ?? null);
        }

        $children = $this->orderedTreeChildren($children, $resolvedByPath, $manual);
        foreach ($children as $folderGroup) {
            $folder = (string) $folderGroup['folder'];
            $allFolderPages = $folderGroup['pages'];
            usort($allFolderPages, [$this, 'comparePages']);
            $folderIndex = $this->folderIndexPage($allFolderPages, $folder);
            $folderKey = $this->navigationKey('/' . $folder . '/');
            $folderLabel = $resolvedByPath[$folderKey]['label']
                ?? ($folderIndex !== null ? $this->pageTitle($folderIndex) : $folder);
            $open = $openAllFolders || $this->folderContainsCurrentPage($allFolderPages, $currentUrl);
            $openAttribute = $open ? ' open' : '';
            $folderPages = $this->limitedFolderPages($allFolderPages, $currentUrl);
            $html .= '<li class="nav-folder-item">';
            $html .= '<details class="nav-folder"' . $openAttribute . '>';
            $html .= '<summary>' . $this->escape($folderLabel) . '</summary>';
            $html .= '<ul>';
            foreach ($folderPages as $page) {
                $label = $this->isFolderIndexPage($page, $folder) ? $folderLabel . (strtolower(explode('-', $this->language)[0]) === 'ja' ? 'トップ' : ' home') : null;
                $html .= $this->pageListItem($page, $currentUrl, $label);
            }
            if (count($allFolderPages) > count($folderPages)) {
                $articleCount = count($allFolderPages) - ($folderIndex !== null ? 1 : 0);
                $folderUrl = Security::publicUrl('/' . rawurlencode($folder) . '/', $this->publicBasePath);
                $label = strtolower(explode('-', $this->language)[0]) === 'ja' ? 'すべて見る（' . $articleCount . '件）' : 'View all (' . $articleCount . ')';
                $html .= '<li class="nav-folder-all"><a href="' . $this->escape($folderUrl) . '">' . $this->escape($label) . '</a></li>';
            }
            $html .= '</ul></details></li>';
        }

        if ($manual) {
            foreach ($resolved as $item) {
                if (in_array(($item['type'] ?? ''), ['search', 'tags', 'rss'], true) && empty($item['navigation_hidden'])) {
                    $html .= $this->systemListItem((string) $item['path'], (string) $item['label'], $currentUrl);
                }
            }
        } else {
            $html .= $this->systemListItem('/search/', PublicText::text($this->language, 'search'), $currentUrl);
            $html .= $this->systemListItem('/tags/', PublicText::text($this->language, 'tags'), $currentUrl);
            if ($includeFeed) {
                $html .= $this->systemListItem('/feed.xml', 'RSS', $currentUrl);
            }
        }
        $html .= '</ul>' . "\n</nav>";

        return $html;
    }

    public function breadcrumbs(array $pages, string $currentUrl): string
    {
        $this->setLanguageFromPages($pages, $currentUrl);
        $currentUrl = $this->normalizeInternalUrl($currentUrl);
        $byUrl = [];
        foreach ($this->publicPages($pages) as $page) {
            if (!empty($page['url'])) {
                $byUrl[$this->normalizeInternalUrl((string) $page['url'])] = $page;
            }
        }

        $resolvedByPath = $this->navigationItemsByPath($this->resolvedPrimaryItems($this->autoPrimaryItems($pages, $currentUrl)));
        $homeLabel = $resolvedByPath[$this->navigationKey('/')]['label'] ?? PublicText::text($this->language, 'nav_home');
        $html = '<nav class="breadcrumbs" aria-label="' . $this->escape(PublicText::text($this->language, 'breadcrumbs')) . '">';
        $html .= '<a href="' . $this->escape(Security::publicUrl('/', $this->publicBasePath)) . '">' . $this->escape((string) $homeLabel) . '</a>';

        if ($currentUrl === '/') {
            $html .= '</nav>';
            return $html;
        }

        $segments = array_values(array_filter(explode('/', trim($currentUrl, '/')), 'strlen'));
        $accumulated = '';
        $lastIndex = count($segments) - 1;

        foreach ($segments as $index => $segment) {
            $accumulated .= '/' . $segment;
            $candidateUrl = $index < $lastIndex ? $accumulated . '/' : $accumulated;
            $html .= ' <span aria-hidden="true">/</span> ';

            $navigationItem = $resolvedByPath[$this->navigationKey($candidateUrl)] ?? null;
            if ($index === $lastIndex) {
                $label = $this->breadcrumbLabel($byUrl[$candidateUrl] ?? null, $segment);
                if ($navigationItem !== null) {
                    $label = (string) $navigationItem['label'];
                }
                $html .= '<span>' . $this->escape($label) . '</span>';
                continue;
            }

            if (isset($byUrl[$candidateUrl]) || $this->folderHasPublicPages($pages, trim($candidateUrl, '/'))) {
                $label = $navigationItem !== null ? (string) $navigationItem['label'] : $segment;
                $html .= '<a href="' . $this->escape(Security::publicUrl($candidateUrl, $this->publicBasePath)) . '">' . $this->escape($label) . '</a>';
            } else {
                $html .= '<span>' . $this->escape($segment) . '</span>';
            }
        }

        $html .= '</nav>';

        return $html;
    }

    public function notFoundBreadcrumbs(string $label = ''): string
    {
        $label = $label !== '' ? $label : (strtolower(explode('-', $this->language)[0]) === 'ja' ? 'ページが見つかりません' : 'Page not found');
        $html = '<nav class="breadcrumbs" aria-label="' . $this->escape(PublicText::text($this->language, 'breadcrumbs')) . '">';
        $html .= '<a href="' . $this->escape(Security::publicUrl('/', $this->publicBasePath)) . '">' . $this->escape(PublicText::text($this->language, 'home')) . '</a>';
        $html .= ' <span aria-hidden="true">/</span> ';
        $html .= '<span>' . $this->escape($label) . '</span>';
        $html .= '</nav>';

        return $html;
    }

    public function pageList(array $pages): string
    {
        $this->setLanguageFromPages($pages);
        $pages = $this->publicPages($pages);
        if ($pages === []) {
            return '';
        }

        usort($pages, [$this, 'comparePages']);
        $html = '<ul class="page-list-items">';
        foreach ($pages as $page) {
            $html .= $this->pageListItem($page, '');
        }
        $html .= '</ul>';

        return $html;
    }

    public function latestPageList(array $pages, int $limit = 12): string
    {
        $this->setLanguageFromPages($pages);
        if ($limit < 1) {
            return '';
        }

        $pages = array_values(array_filter($this->publicPages($pages), function ($page): bool {
            $path = trim(str_replace('\\', '/', (string) ($page['path'] ?? '')), '/');
            if ($path === '' || $path === 'index.md' || $path === 'about.md') {
                return false;
            }

            return substr($path, -9) !== '/index.md';
        }));

        if ($pages === []) {
            return '';
        }

        usort($pages, [$this, 'comparePages']);
        $pages = array_slice($pages, 0, $limit);

        $html = '<ul class="page-list-items">';
        foreach ($pages as $page) {
            $html .= $this->pageListItem($page, '');
        }
        $html .= '</ul>';

        return $html;
    }

    public function folderPageList(array $pages, string $folder, int $currentPage = 1, int $perPage = 30): string
    {
        $this->setLanguageFromPages($pages);
        $folder = trim(str_replace('\\', '/', $folder), '/');
        if ($folder === '' || $perPage < 1) {
            return '';
        }

        $prefix = $folder . '/';
        $indexPath = $prefix . 'index.md';
        $folderPages = array_values(array_filter($this->publicPages($pages), function ($page) use ($prefix, $indexPath): bool {
            $path = (string) ($page['path'] ?? '');
            $relative = strpos($path, $prefix) === 0 ? substr($path, strlen($prefix)) : '';
            return $path !== $indexPath && $relative !== '' && strpos($relative, '/') === false;
        }));

        if ($folderPages === []) {
            return '';
        }

        usort($folderPages, [$this, 'comparePages']);

        $totalItems = count($folderPages);
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        $currentPage = max(1, min($currentPage, $totalPages));
        $offset = ($currentPage - 1) * $perPage;
        $visiblePages = array_slice($folderPages, $offset, $perPage);
        $rangeStart = $offset + 1;
        $rangeEnd = $offset + count($visiblePages);

        $html = '<section class="folder-page-list" aria-label="' . $this->escape($folder) . ' page list">';
        $summary = strtolower(explode('-', $this->language)[0]) === 'ja'
            ? '全' . $totalItems . '件中 ' . $rangeStart . '–' . $rangeEnd . '件を表示'
            : 'Showing ' . $rangeStart . '–' . $rangeEnd . ' of ' . $totalItems;
        $html .= '<p class="folder-page-summary">' . $this->escape($summary) . '</p>';
        $html .= '<ul class="page-list-items">';
        foreach ($visiblePages as $page) {
            $html .= $this->pageListItem($page, '');
        }
        $html .= '</ul>';
        if ($totalPages > 1) {
            $html .= $this->folderPagination($folder, $currentPage, $totalPages);
        }
        $html .= '</section>';

        return $html;
    }

    private function folderPagination(string $folder, int $currentPage, int $totalPages): string
    {
        $html = '<nav class="folder-pagination" aria-label="' . $this->escape(PublicText::text($this->language, 'article_list')) . '">';
        if ($currentPage > 1) {
            $html .= $this->paginationLink($folder, $currentPage - 1, strtolower(explode('-', $this->language)[0]) === 'ja' ? '前へ' : 'Previous', 'folder-pagination-prev', 'prev');
        } else {
            $html .= '<span class="folder-pagination-prev is-disabled" aria-disabled="true">' . (strtolower(explode('-', $this->language)[0]) === 'ja' ? '前へ' : 'Previous') . '</span>';
        }

        $html .= '<ol class="folder-pagination-pages">';
        $pageNumbers = [1, $totalPages];
        for ($page = max(1, $currentPage - 2); $page <= min($totalPages, $currentPage + 2); $page++) {
            $pageNumbers[] = $page;
        }
        $pageNumbers = array_values(array_unique($pageNumbers));
        sort($pageNumbers, SORT_NUMERIC);

        $previousPage = null;
        foreach ($pageNumbers as $pageNumber) {
            if ($previousPage !== null && $pageNumber > $previousPage + 1) {
                $html .= '<li class="folder-pagination-ellipsis" aria-hidden="true">…</li>';
            }
            $html .= '<li>';
            if ($pageNumber === $currentPage) {
                $html .= '<span aria-current="page">' . $pageNumber . '</span>';
            } else {
                $html .= $this->paginationLink($folder, $pageNumber, (string) $pageNumber);
            }
            $html .= '</li>';
            $previousPage = $pageNumber;
        }
        $html .= '</ol>';

        if ($currentPage < $totalPages) {
            $html .= $this->paginationLink($folder, $currentPage + 1, strtolower(explode('-', $this->language)[0]) === 'ja' ? '次へ' : 'Next', 'folder-pagination-next', 'next');
        } else {
            $html .= '<span class="folder-pagination-next is-disabled" aria-disabled="true">' . (strtolower(explode('-', $this->language)[0]) === 'ja' ? '次へ' : 'Next') . '</span>';
        }
        $html .= '</nav>';

        return $html;
    }

    private function paginationLink(
        string $folder,
        int $page,
        string $label,
        string $class = '',
        string $rel = ''
    ): string {
        $segments = array_values(array_filter(explode('/', $folder), 'strlen'));
        $internalUrl = '/' . implode('/', array_map('rawurlencode', $segments)) . '/';
        $href = Security::publicUrl($internalUrl, $this->publicBasePath);
        if ($page > 1) {
            $href .= '?page=' . $page;
        }

        $attributes = $class !== '' ? ' class="' . $this->escape($class) . '"' : '';
        if ($rel !== '') {
            $attributes .= ' rel="' . $this->escape($rel) . '"';
        }

        return '<a href="' . $this->escape($href) . '"' . $attributes . '>' . $this->escape($label) . '</a>';
    }

    public function sectionLinks(array $pages, string $currentUrl = ''): string
    {
        $this->setLanguageFromPages($pages, $currentUrl);
        $pages = $this->publicPages($pages);
        if ($pages === []) {
            return '';
        }

        $currentUrl = $this->normalizeInternalUrl($currentUrl);
        $sections = [];

        foreach ($pages as $page) {
            $path = (string) ($page['path'] ?? '');
            if ($path === '' || strpos($path, '/') === false) {
                continue;
            }

            $parts = explode('/', $path);
            $folder = (string) $parts[0];
            if ($folder === '') {
                continue;
            }

            if (!isset($sections[$folder])) {
                $sections[$folder] = [
                    'folder' => $folder,
                ];
            }
        }

        if ($sections === []) {
            return '';
        }

        if (($this->navigationSettings['mode'] ?? 'auto') === 'manual') {
            $resolved = $this->resolvedPrimaryItems($this->autoPrimaryItems($pages, $currentUrl));
            $ordered = [];
            foreach ($resolved as $item) {
                if (($item['type'] ?? '') !== 'section' || !empty($item['navigation_hidden'])) {
                    continue;
                }
                $folder = ltrim(rtrim((string) ($item['path'] ?? ''), '/'), '/');
                if (isset($sections[$folder])) {
                    $ordered[$folder] = $sections[$folder] + ['label' => (string) $item['label']];
                }
            }
            $sections = $ordered;
        } else {
            ksort($sections, SORT_NATURAL);
        }

        $html = '';
        foreach ($sections as $section) {
            $folder = (string) $section['folder'];
            $internalUrl = '/' . rawurlencode($folder) . '/';
            $href = Security::publicUrl($internalUrl, $this->publicBasePath);
            $active = $this->isCurrentSection($currentUrl, $folder);
            $attributes = $active ? ' class="site-section-link is-active" aria-current="page"' : ' class="site-section-link"';
            $html .= '<a href="' . $this->escape($href) . '"' . $attributes . '>' . $this->escape((string) ($section['label'] ?? $folder)) . '</a>';
        }

        return $html;
    }

    public function primaryLinks(array $pages, string $currentUrl = '', bool $includeFeed = true): string
    {
        $this->setLanguageFromPages($pages, $currentUrl);
        $items = $this->primaryItems($pages, $currentUrl, $includeFeed);

        $html = '';
        foreach ($items as $index => $item) {
            $href = (string) $item['url'];
            $active = !empty($item['active']);
            $attributes = $active ? ' class="is-active" aria-current="page"' : '';
            if ($index > 0) {
                $html .= '<span class="site-link-separator" aria-hidden="true"> | </span>';
            }

            $html .= '<span class="site-link-item">';
            if ($active) {
                $html .= '<span class="site-link-current-mark" aria-hidden="true">[</span>';
            }
            $html .= '<a href="' . $this->escape($href) . '"' . $attributes . '>' . $this->escape((string) $item['label']) . '</a>';
            if ($active) {
                $html .= '<span class="site-link-current-mark" aria-hidden="true">]</span>';
            }
            $html .= '</span>';
        }

        return $html;
    }

    public function primaryItems(array $pages, string $currentUrl = '', bool $includeFeed = true): array
    {
        $this->setLanguageFromPages($pages, $currentUrl);
        return $this->resolvedPrimaryItems($this->autoPrimaryItems($pages, $currentUrl, $includeFeed), true);
    }

    private function setLanguageFromPages(array $pages, string $currentUrl = ''): void
    {
        $currentKey = $this->normalizeInternalUrl($currentUrl);
        if ($currentKey !== '/') {
            foreach ($pages as $page) {
                if (!is_array($page) || $this->normalizeInternalUrl((string) ($page['url'] ?? '/')) !== $currentKey) { continue; }
                $this->language = LanguageTag::fallback($page['language'] ?? null, $this->language);
                return;
            }
        }
        $this->language = PublicText::dominantLanguage($pages, $this->language);
    }

    private function autoPrimaryItems(array $pages, string $currentUrl = '', bool $includeFeed = true): array
    {
        $items = [
            $this->primaryLinkItem('/', PublicText::text($this->language, 'home'), 'home', $currentUrl, '', false, true),
            $this->primaryLinkItem('/about', PublicText::text($this->language, 'nav_about'), 'about', $currentUrl),
        ];

        foreach ($this->firstLevelFolders($pages) as $folder) {
            $internalUrl = '/' . rawurlencode($folder) . '/';
            $items[] = [
                'label' => $folder,
                'url' => Security::publicUrl($internalUrl, $this->publicBasePath),
                'path' => $internalUrl,
                'type' => 'section',
                'active' => $this->isCurrentSection($currentUrl, $folder),
                'slug' => $folder,
                'is_section' => true,
            ];
        }

        $items[] = $this->primaryLinkItem('/search/', PublicText::text($this->language, 'nav_search'), 'search', $currentUrl);
        $items[] = $this->primaryLinkItem('/tags/', PublicText::text($this->language, 'nav_tags'), 'tags', $currentUrl);
        if ($includeFeed) {
            $items[] = [
                'label' => 'RSS',
                'url' => Security::publicUrl('/feed.xml', $this->publicBasePath),
                'path' => '/feed.xml',
                'type' => 'rss',
                'active' => false,
                'slug' => '',
                'is_section' => false,
            ];
        }

        return $items;
    }

    private function resolvedPrimaryItems(array $items, bool $visibleOnly = false): array
    {
        if (($this->navigationSettings['mode'] ?? 'auto') !== 'manual') {
            return $items;
        }
        $autoByPath = [];
        foreach ($items as $item) {
            $autoByPath[$this->navigationKey((string) ($item['path'] ?? ''))] = $item;
        }
        $manual = [];
        foreach (is_array($this->navigationSettings['items'] ?? null) ? $this->navigationSettings['items'] : [] as $configured) {
            $path = $this->normalizeInternalUrl((string) ($configured['path'] ?? ''));
            if ($path === '') {
                continue;
            }
            $item = $autoByPath[$this->navigationKey($path)] ?? null;
            if ($item === null) {
                // Manual navigation may only refer to destinations known to the
                // existing auto navigation. Never invent a label for an
                // unresolved path.
                continue;
            }
            $item['navigation_hidden'] = !empty($configured['hidden']);
            if ($visibleOnly && $item['navigation_hidden']) {
                continue;
            }
            if (($configured['label'] ?? '') !== '') {
                $item['label'] = (string) $configured['label'];
            }
            $manual[] = $item;
        }
        return $manual;
    }

    private function navigationItemsByPath(array $items): array
    {
        $byPath = [];
        foreach ($items as $item) {
            $path = $this->navigationKey((string) ($item['path'] ?? ''));
            if ($path !== '') {
                $byPath[$path] = $item;
            }
        }
        return $byPath;
    }

    private function navigationPathForPage(array $page): ?string
    {
        $path = trim(str_replace('\\', '/', (string) ($page['path'] ?? '')), '/');
        if ($path === 'index.md') {
            return '/';
        }
        if ($path === 'about.md') {
            return '/about';
        }
        return null;
    }

    private function orderedTreeChildren(array $children, array $resolvedByPath, bool $manual): array
    {
        if (!$manual) {
            return $children;
        }

        $ordered = [];
        foreach ($resolvedByPath as $path => $item) {
            if (($item['type'] ?? '') !== 'section' || !empty($item['navigation_hidden'])) {
                continue;
            }
            $folderKey = 'folder:' . ltrim(rtrim($path, '/'), '/');
            if (isset($children[$folderKey])) {
                $ordered[$folderKey] = $children[$folderKey];
            }
        }
        return $ordered;
    }

    private function fallbackTree(string $currentUrl, bool $includeFeed = true): string
    {
        $href = Security::publicUrl('/', $this->publicBasePath);
        $class = $this->normalizeInternalUrl($currentUrl) === '/' ? ' class="is-active" aria-current="page"' : '';

        $html = '<nav class="page-tree" aria-label="' . $this->escape(PublicText::text($this->language, 'site_pages')) . '"><ul><li><a href="' . $this->escape($href) . '"' . $class . '>' . $this->escape(PublicText::text($this->language, 'home')) . '</a></li>';
        $html .= $this->systemListItem('/search/', PublicText::text($this->language, 'search'), $currentUrl);
        $html .= $this->systemListItem('/tags/', PublicText::text($this->language, 'tags'), $currentUrl);
        if ($includeFeed) {
            $html .= $this->systemListItem('/feed.xml', 'RSS', $currentUrl);
        }
        $html .= '</ul></nav>';

        return $html;
    }

    private function systemListItem(string $internalUrl, string $label, string $currentUrl): string
    {
        $normalizedUrl = $this->normalizeInternalUrl($internalUrl);
        $normalizedCurrent = $this->normalizeInternalUrl($currentUrl);
        $href = Security::publicUrl($normalizedUrl, $this->publicBasePath);
        $active = $normalizedCurrent === $normalizedUrl || strpos($normalizedCurrent, rtrim($normalizedUrl, '/') . '/') === 0;
        $attributes = $active ? ' class="is-active" aria-current="page"' : '';

        return '<li class="nav-system-item"><a href="' . $this->escape($href) . '"' . $attributes . '>' . $this->escape($label) . '</a></li>';
    }

    private function primaryLinkItem(
        string $internalUrl,
        string $label,
        string $type,
        string $currentUrl,
        string $slug = '',
        bool $isSection = false,
        bool $exactOnly = false
    ): array
    {
        $normalizedUrl = $this->normalizeInternalUrl($internalUrl);
        $normalizedCurrent = $this->normalizeInternalUrl($currentUrl);
        $active = $exactOnly
            ? $normalizedCurrent === $normalizedUrl
            : $normalizedCurrent === $normalizedUrl || strpos($normalizedCurrent, rtrim($normalizedUrl, '/') . '/') === 0;

        return [
            'label' => $label,
            'url' => Security::publicUrl($normalizedUrl, $this->publicBasePath),
            'path' => $normalizedUrl,
            'type' => $type,
            'active' => $active,
            'slug' => $slug,
            'is_section' => $isSection,
        ];
    }

    private function firstLevelFolders(array $pages): array
    {
        $folders = [];
        foreach ($this->publicPages($pages) as $page) {
            $path = (string) ($page['path'] ?? '');
            if ($path === '' || strpos($path, '/') === false) {
                continue;
            }

            $folder = (string) explode('/', $path)[0];
            if ($folder !== '') {
                $folders[$folder] = true;
            }
        }

        $folders = array_map('strval', array_keys($folders));
        sort($folders, SORT_NATURAL);
        return $folders;
    }

    private function limitedFolderPages(array $folderPages, string $currentUrl): array
    {
        $limit = self::NAV_FOLDER_PAGE_LIMIT;
        foreach ($folderPages as $page) {
            $path = trim(str_replace('\\', '/', (string) ($page['path'] ?? '')), '/');
            if (substr($path, -9) === '/index.md') {
                $limit++;
                break;
            }
        }

        if (count($folderPages) <= $limit) {
            return $folderPages;
        }

        $limited = array_slice($folderPages, 0, $limit);
        foreach ($folderPages as $page) {
            $pageUrl = $this->normalizeInternalUrl((string) ($page['url'] ?? '/'));
            if ($pageUrl !== $currentUrl) {
                continue;
            }

            foreach ($limited as $visiblePage) {
                if ($this->normalizeInternalUrl((string) ($visiblePage['url'] ?? '/')) === $currentUrl) {
                    return $limited;
                }
            }

            array_pop($limited);
            $limited[] = $page;
            break;
        }

        return $limited;
    }

    private function isCurrentSection(string $currentUrl, string $folder): bool
    {
        $normalizedCurrent = $this->normalizeInternalUrl($currentUrl);
        $sectionUrl = '/' . rawurlencode($folder) . '/';

        return $normalizedCurrent === $sectionUrl || strpos($normalizedCurrent, $sectionUrl) === 0;
    }

    private function pageListItem(array $page, string $currentUrl, ?string $labelOverride = null): string
    {
        $internalUrl = $this->normalizeInternalUrl((string) ($page['url'] ?? '/'));
        $href = Security::publicUrl($internalUrl, $this->publicBasePath);
        $title = $labelOverride !== null ? $labelOverride : $this->pageTitle($page);
        $date = trim((string) ($page['date'] ?? ''));
        $active = $currentUrl !== '' && $this->normalizeInternalUrl($currentUrl) === $internalUrl;
        $attributes = $active ? ' class="is-active" aria-current="page"' : '';
        $itemAttributes = $date !== '' ? ' data-published-date="' . $this->escape($date) . '"' : '';

        return '<li' . $itemAttributes . '><a href="' . $this->escape($href) . '"' . $attributes . '>' . $this->escape($title) . '</a></li>';
    }

    private function folderIndexPage(array $pages, string $folder): ?array
    {
        foreach ($pages as $page) {
            if ($this->isFolderIndexPage($page, $folder)) {
                return $page;
            }
        }

        return null;
    }

    private function folderHasPublicPages(array $pages, string $folder): bool
    {
        if ($folder === '') {
            return false;
        }

        $prefix = $folder . '/';
        foreach ($this->publicPages($pages) as $page) {
            $path = (string) ($page['path'] ?? '');
            $relative = strpos($path, $prefix) === 0 ? substr($path, strlen($prefix)) : '';
            if ($path !== $prefix . 'index.md' && $relative !== '' && strpos($relative, '/') === false) {
                return true;
            }
        }

        return false;
    }

    private function isFolderIndexPage(array $page, string $folder): bool
    {
        return (string) ($page['path'] ?? '') === $folder . '/index.md';
    }

    private function folderContainsCurrentPage(array $pages, string $currentUrl): bool
    {
        foreach ($pages as $page) {
            $internalUrl = $this->normalizeInternalUrl((string) ($page['url'] ?? '/'));
            if ($internalUrl === $currentUrl) {
                return true;
            }
        }

        return false;
    }

    private function pageTitle(array $page): string
    {
        $title = trim((string) ($page['title'] ?? ''));
        if ($title !== '') {
            return $title;
        }

        $path = (string) ($page['path'] ?? '');
        if ($path === '') {
            return 'Untitled';
        }

        return basename($path, '.md');
    }

    private function breadcrumbLabel(?array $page, string $fallback): string
    {
        if ($page === null) {
            return $fallback;
        }

        $title = trim((string) ($page['title'] ?? ''));
        return $title !== '' ? $title : $fallback;
    }

    private function publicPages(array $pages): array
    {
        return array_values(array_filter($pages, function ($page): bool {
            return is_array($page) && empty($page['draft']);
        }));
    }

    private function comparePages(array $a, array $b): int
    {
        $pathA = (string) ($a['path'] ?? '');
        $pathB = (string) ($b['path'] ?? '');
        $indexA = $this->isIndexPath($pathA);
        $indexB = $this->isIndexPath($pathB);

        if ($indexA !== $indexB) {
            return $indexA ? -1 : 1;
        }

        return PageSorter::compare($a, $b);
    }

    private function isIndexPath(string $path): bool
    {
        return $path === 'index.md' || substr($path, -9) === '/index.md';
    }

    private function pageDate(array $page): ?string
    {
        $date = trim((string) ($page['date'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $date) === 1) {
            return substr($date, 0, 10);
        }

        $path = (string) ($page['path'] ?? '');
        $basename = basename($path, '.md');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $basename) === 1) {
            return $basename;
        }

        return null;
    }

    private function normalizeInternalUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '/';
        }

        $url = parse_url($url, PHP_URL_PATH);
        $url = is_string($url) ? $url : '/';
        $url = preg_replace('#/+#', '/', $url) ?? '/';

        if ($url[0] !== '/') {
            $url = '/' . $url;
        }

        if ($url !== '/' && substr($url, -1) === '/' && substr_count($url, '/') > 1) {
            return $url;
        }

        return $url;
    }

    private function navigationKey(string $path): string
    {
        $path = $this->normalizeInternalUrl($path);
        return $path === '/' ? '/' : rtrim($path, '/');
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

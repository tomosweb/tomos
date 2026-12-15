<?php

declare(strict_types=1);

namespace Tomos;

/** Public-facing labels used by core routes and official themes. */
final class PublicText
{
    private const CATALOGS = [
        'ja' => [
            'about' => 'このサイトについて', 'home' => 'ホーム', 'nav_home' => 'Home', 'nav_about' => 'About', 'nav_search' => 'Search', 'nav_tags' => 'Tags', 'all' => 'すべての項目', 'all_description' => '公開中のすべてのページを一覧します。', 'article_list' => '記事一覧',
            'article_list_link' => '記事一覧へのリンク', 'articles_suffix' => ' の記事を見る',
            'home_suffix' => ' のホーム', 'blog_intro' => '日々の記録と、作って考えたこと。', 'menu' => 'メニュー', 'mobile_menu' => 'モバイルメニュー',
            'open_menu' => 'メニューを開く', 'primary_pages' => '主要ページ', 'site_pages' => 'サイト内ページ', 'page_list' => 'ページ一覧',
            'profile' => 'プロフィール', 'profile_links' => 'プロフィールリンク', 'author_links' => '著者リンク',
            'search' => '検索', 'search_label' => '検索語', 'search_placeholder' => 'キーワードを検索',
            'search_prompt' => '検索語を入力してください。', 'search_no_results' => '「{query}」に一致するページはありませんでした。',
            'search_results' => '「{query}」の検索結果: {count}件', 'search_description' => 'サイト内を検索します。',
            'tag' => 'タグ', 'tag_description' => 'タグ「{tag}」のページ一覧です。', 'tags' => 'タグ一覧', 'tags_description' => 'タグからページを探します。', 'tag_not_found' => 'タグが見つかりません',
            'tags_empty' => 'タグはまだありません。', 'tag_page_empty' => 'このタグのページはありません。',
            'toc' => '目次', 'updated' => '更新日', 'published' => '公開日', 'related' => '関連記事',
            'navigation' => 'ナビゲーション', 'breadcrumbs' => 'パンくず',
            'not_found' => 'ページが見つかりません', 'not_found_description' => '指定されたページは存在しないか、非公開になっています。',
            'view_articles_prefix' => '', 'view_articles_suffix' => 'の記事を見る', 'product_docs' => 'Tomosの使い方',
        ],
        'en' => [
            'about' => 'About this site', 'home' => 'Home', 'nav_home' => 'Home', 'nav_about' => 'About', 'nav_search' => 'Search', 'nav_tags' => 'Tags', 'all' => 'All pages', 'all_description' => 'Browse all published pages.', 'article_list' => 'Articles',
            'article_list_link' => 'Article list', 'articles_suffix' => ' articles',
            'home_suffix' => ' home', 'blog_intro' => 'Notes on daily life, ideas, and projects.', 'menu' => 'Menu', 'mobile_menu' => 'Mobile menu',
            'open_menu' => 'Open menu', 'primary_pages' => 'Main navigation', 'site_pages' => 'Site pages', 'page_list' => 'Pages',
            'profile' => 'Profile', 'profile_links' => 'Profile links', 'author_links' => 'Author links',
            'search' => 'Search', 'search_label' => 'Search terms', 'search_placeholder' => 'Search this site',
            'search_prompt' => 'Enter a search term.', 'search_no_results' => 'No pages matched “{query}”.',
            'search_results' => 'Search results for “{query}”: {count}', 'search_description' => 'Search this site.',
            'tag' => 'Tag', 'tag_description' => 'Pages tagged “{tag}”.', 'tags' => 'Tags', 'tags_description' => 'Browse pages by tag.', 'tag_not_found' => 'Tag not found',
            'tags_empty' => 'There are no tags yet.', 'tag_page_empty' => 'There are no pages for this tag.',
            'toc' => 'Contents', 'updated' => 'Updated', 'published' => 'Published', 'related' => 'Related pages',
            'navigation' => 'Navigation', 'breadcrumbs' => 'Breadcrumbs',
            'not_found' => 'Page not found', 'not_found_description' => 'This page does not exist or is not public.',
            'view_articles_prefix' => 'View ', 'view_articles_suffix' => ' posts', 'product_docs' => 'Tomos user guide',
        ],
    ];

    public static function catalog(string $language): array
    {
        $primary = strtolower(explode('-', LanguageTag::fallback($language))[0]);
        return self::CATALOGS[$primary] ?? self::CATALOGS['en'];
    }

    public static function text(string $language, string $key): string
    {
        $catalog = self::catalog($language);
        return (string) ($catalog[$key] ?? self::CATALOGS['en'][$key] ?? $key);
    }

    public static function interpolate(string $language, string $key, array $values = []): string
    {
        $message = self::text($language, $key);
        foreach ($values as $name => $value) {
            $message = str_replace('{' . $name . '}', (string) $value, $message);
        }
        return $message;
    }

    public static function dominantLanguage(array $pages, string $fallback = 'ja'): string
    {
        $counts = [];
        foreach ($pages as $page) {
            if (!is_array($page) || !empty($page['draft'])) { continue; }
            $language = LanguageTag::normalizeOrNull($page['language'] ?? null);
            if ($language !== null) { $counts[$language] = ($counts[$language] ?? 0) + 1; }
        }
        if ($counts === []) { return LanguageTag::fallback($fallback); }
        arsort($counts);
        $mostCommon = reset($counts);
        $leaders = array_keys(array_filter($counts, static function (int $count) use ($mostCommon): bool {
            return $count === $mostCommon;
        }));
        return count($leaders) === 1 ? $leaders[0] : LanguageTag::fallback($fallback);
    }

    public static function systemPage(array $page, string $language): array
    {
        $url = (string) ($page['internal_url'] ?? $page['url'] ?? '');
        if (!empty($page['is_not_found'])) {
            $isMissingTag = strpos($url, '/tags/') === 0;
            $title = self::text($language, $isMissingTag ? 'tag_not_found' : 'not_found');
            $description = self::text($language, $isMissingTag ? 'tag_page_empty' : 'not_found_description');
            return [$title, $description, $description];
        }
        $route = rtrim($url, '/') . '/';
        if ($route === '/search/') {
            $title = self::text($language, 'search');
            $description = self::text($language, 'search_description');
            return [$title, $description, $description];
        }
        if ($route === '/tags/') {
            $title = self::text($language, 'tags');
            $description = self::text($language, 'tags_description');
            return [$title, $description, $description];
        }
        if ($route === '/all/') {
            $title = self::text($language, 'all');
            $description = self::text($language, 'all_description');
            return [$title, $description, $description];
        }
        if (strpos($url, '/tags/') === 0) {
            $tag = rawurldecode(trim(substr($url, strlen('/tags/')), '/'));
            $description = self::interpolate($language, 'tag_description', ['tag' => $tag]);
            return [self::text($language, 'tag') . ': ' . $tag, $description, $description];
        }
        return [(string) ($page['title'] ?? ''), (string) ($page['description'] ?? ''), (string) ($page['excerpt'] ?? '')];
    }

    public static function date(string $value, string $language): string
    {
        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return $value;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            return $value;
        }
        $primary = strtolower(explode('-', LanguageTag::fallback($language))[0]);
        if ($primary === 'en') {
            return $date->format('M j, Y');
        }
        return $value;
    }
}

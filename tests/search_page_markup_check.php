<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (strpos($class, 'Tomos\\') === 0) {
        $file = dirname(__DIR__) . '/core/' . substr($class, 6) . '.php';
        if (is_file($file)) require_once $file;
    }
});
function searchMarkupCheck(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$index = new Tomos\SearchIndex([
    ['title' => '公開記事', 'url' => '/entry', 'description' => '検索用テスト', 'draft' => false],
    ['title' => '非公開記事', 'url' => '/draft', 'description' => '検索用テスト', 'draft' => true],
], '/repo');
foreach (['', 'テスト', 'nonexistent', '<script>'] as $query) {
    $html = $index->pageHtml($query);
    searchMarkupCheck(strpos($html, '<h1') === false, 'search body must not render a second H1');
    searchMarkupCheck(strpos($html, 'action="/repo/search/"') !== false, 'wrong search action');
    searchMarkupCheck(strpos($html, 'for="search-q"') !== false && strpos($html, 'id="search-q"') !== false, 'search label missing');
    searchMarkupCheck(strpos($html, 'placeholder="検索キーワードを入力"') !== false, 'search placeholder missing');
    searchMarkupCheck(strpos($html, '<script>') === false, 'query must be escaped');
    if ($query === '') searchMarkupCheck(strpos($html, '検索語を入力してください。') === false, 'redundant empty prompt');
    if ($query === 'テスト') searchMarkupCheck(strpos($html, '/repo/entry') !== false && strpos($html, '/repo/draft') === false, 'search result or draft filtering failed');
    if ($query === 'nonexistent') searchMarkupCheck(strpos($html, '一致するページはありませんでした') !== false, 'missing zero-result state');
}
echo "search_page_markup_check: OK\n";

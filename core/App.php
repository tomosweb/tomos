<?php

declare(strict_types=1);

namespace Tomos;

final class App
{
    private array $config;
    private string $ga4Nonce = '';
    private ?ThemeSettings $themeSettings = null;

    public function __construct(array $config)
    {
        $this->config = $config;
        if (Ga4::measurementId($config) !== '') {
            try {
                $this->ga4Nonce = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
            } catch (\Throwable $exception) {
                $this->ga4Nonce = '';
            }
        }
    }

    public function run(string $requestUri): void
    {
        $this->applyRuntimeSettings();
        $this->sendSecurityHeaders();
        $performance = new PerformanceLogger($this->config);

        try {
        $basePath = (string) ($this->config['site']['base_path'] ?? '');
        $publicBasePath = $this->publicBasePath();
        $router = new Router($basePath);
        $frontMatterParser = new FrontMatterParser();
        try {
            (new PostInboxAutoPublisher(
                new PostInbox($this->config, dirname(__DIR__)),
                $this->config,
                dirname(__DIR__)
            ))->process(null, '');
        } catch (\Throwable $exception) {
            // Public page rendering must continue when best-effort Inbox processing fails.
        }
        $metadataIndex = $this->createMetadataIndex($frontMatterParser);
        $markdownParser = new MarkdownParser(
            (bool) $this->config['security']['allow_raw_html'],
            $publicBasePath,
            (string) ($this->config['paths']['cache_dir'] ?? ''),
            null,
            (string) ($this->config['site']['language'] ?? 'ja')
        );
        $htmlCache = new HtmlCache(
            (string) $this->config['paths']['cache_dir'],
            (bool) ($this->config['features']['html_cache'] ?? false)
        );
        $renderer = new TemplateRenderer($this->config, $this->ga4Nonce);

        $route = $router->resolve($requestUri);
        $performance->lap('route_resolve');
        $pages = $metadataIndex !== null ? $this->loadPages($metadataIndex, $performance) : [];
        $performance->lap('pages_ready');
        $language = (string) ($this->config['site']['language'] ?? 'ja');
        $navigation = new NavigationBuilder($publicBasePath, $this->themeSettings()->settings()['navigation'] ?? [], $language);

        if ($route->isValid && $this->isRobotsRoute($route->urlPath)) {
            header('Content-Type: text/plain; charset=utf-8');
            echo $this->robotsTxt($publicBasePath);
            return;
        }

        if ($route->isValid && $this->isFeedRoute($route->urlPath)) {
            if (empty($this->config['features']['rss'])) {
                http_response_code(404);
                echo $this->renderNotFoundPage($renderer, $markdownParser, $navigation, $pages, $route->urlPath);
                return;
            }

            header('Content-Type: application/rss+xml; charset=utf-8');
            $feedConfig = is_array($this->config['feed'] ?? null) ? $this->config['feed'] : [];
            echo (new FeedGenerator(
                $pages,
                $this->config['site'],
                20,
                (string) ($feedConfig['path_prefix'] ?? '')
            ))->xml();
            return;
        }

        if ($route->isValid && $this->isSitemapRoute($route->urlPath)) {
            if (empty($this->config['features']['sitemap'])) {
                http_response_code(404);
                echo $this->renderNotFoundPage($renderer, $markdownParser, $navigation, $pages, $route->urlPath);
                return;
            }

            header('Content-Type: application/xml; charset=utf-8');
            echo (new SitemapGenerator(
                $pages,
                (string) ($this->config['site']['url'] ?? ''),
                $publicBasePath
            ))->xml();
            return;
        }

        if ($route->isValid && $this->isSearchRoute($route->urlPath)) {
            $searchIndex = new SearchIndex($pages, $publicBasePath, $language);
            $performance->lap('search_index_ready');
            echo $this->renderSearchPage($renderer, $navigation, $searchIndex, $pages, $requestUri, $publicBasePath);
            return;
        }

        if ($route->isValid && $this->isTagsRoute($route->urlPath)) {
            $tagIndex = new TagIndex($pages, $publicBasePath, $language);
            $performance->lap('tag_index_ready');
            echo $this->renderTagsPage($renderer, $navigation, $tagIndex, $pages, $route->urlPath, $publicBasePath);
            return;
        }

        if ($route->isValid && $this->isAllRoute($route->urlPath)) {
            echo $this->renderAllPage($renderer, $navigation, $pages, $publicBasePath);
            return;
        }

        $page = $this->findIndexedPageForRoute($pages, $route);
        $contentHtml = null;
        $contentToc = '';
        $relatedItems = [];
        if ($page !== null) {
            $page['file'] = $this->sourceFileForIndexedPage($page);
            $cachedContent = $htmlCache->readWithToc((string) ($page['path'] ?? ''), (string) ($page['file'] ?? ''));
            if ($cachedContent !== null) {
                $contentHtml = $cachedContent['html'];
                $contentToc = $cachedContent['toc'];
                $relatedItems = $this->relatedItemsFromHtml($contentHtml, (string) ($page['url'] ?? ''), $pages, $publicBasePath);
                $performance->set('html_cache', 'hit');
            } else {
                $performance->set('html_cache', 'miss');
            }
            $performance->lap('html_cache_check');
        }

        if ($page === null) {
            $page = VirtualFolderIndex::find($route, $pages);
            if ($page !== null) {
                $page['title'] = $this->themeSettings()->virtualFolderTitle((string) ($page['folder_path'] ?? ''));
                $contentHtml = '';
                $performance->set('html_cache', 'skipped');
                $performance->set('markdown_render', 'skipped');
                $performance->set('wiki_link_parse', 'skipped');
            }
        }

        if ($page === null || $contentHtml === null) {
            if ($page === null || ($page['page_type'] ?? '') !== 'virtual_folder_index') {
                $repository = $this->createPageRepository($frontMatterParser);
                $lookup = $repository !== null
                    ? $repository->findByRoute($route)
                    : new PageLookupResult('not_found');
                $performance->lap('page_repository_lookup');

                if ($lookup->status !== 'ok' || $lookup->page === null) {
                    http_response_code(404);
                    echo $this->renderNotFoundPage($renderer, $markdownParser, $navigation, $pages, $route->urlPath);
                    return;
                }

                $page = $lookup->page;
                $renderedContent = $this->renderMarkdownContent($page, $markdownParser, $pages, $publicBasePath, $htmlCache, $performance);
                $contentHtml = $renderedContent['html'];
                $contentToc = $renderedContent['toc'];
                $relatedItems = $renderedContent['related_items'];
            }
        } else {
            $performance->set('markdown_render', 'skipped');
            $performance->set('wiki_link_parse', 'skipped');
        }

        echo $this->renderPage($renderer,#n}ß‹h‘éì¶»§q«^vVEW&ÂÒGF†—2Óææ÷&ÖÆ—¦T–çFW&æÅW&Â‚F–çFW&æÅW&Â“°¢Fæ÷&ÖÆ—¦VD7W'&VçBÒGF†—2Óææ÷&ÖÆ—¦T–çFW&æÅW&Â‚F7W'&VçEW&Â“°¢F7F—fRÒFW†7DöæÇ¢òFæ÷&ÖÆ—¦VD7W'&VçBÓÓÒFæ÷&ÖÆ—¦VEW&À¢¢Fæ÷&ÖÆ—¦VD7W'&VçBÓÓÒFæ÷&ÖÆ—¦VEW&ÂÇÂ7G'÷2‚Fæ÷&ÖÆ—¦VD7W'&VçBÂ'G&–Ò‚Fæ÷&ÖÆ—¦VEW&ÂÂròr’âròr’ÓÓÒ° ¢&WGW&â°¢vÆ&VÂrÓâFÆ&VÂÀ¢wW&ÂrÓâ6V7W&—G“£§V&Æ–5W&Â‚Fæ÷&ÖÆ—¦VEW&ÂÂGF†—2ÓçV&Æ–4&6UF‚’À¢wF‚rÓâFæ÷&ÖÆ—¦VEW&ÂÀ¢wG—RrÓâGG—RÀ¢v7F—fRrÓâF7F—fRÀ¢w6ÇVrrÓâG6ÇVrÀ¢v—5÷6V7F–öârÓâF—56V7F–öâÀ¢Ó°¢Ð ¢&—fFRgVæ7F–öâf—'7DÆWfVÄföÆFW'2†'&’GvW2“¢'&¢°¢FföÆFW'2ÒµÓ°¢f÷&V6‚‚GF†—2ÓçV&Æ–5vW2‚GvW2’2GvR’°¢GF‚Ò‡7G&–ær’‚GvU²wF‚uÒóòrr“°¢–b‚GF‚ÓÓÒrrÇÂ7G'÷2‚GF‚Âròr’ÓÓÒfÇ6R’°¢6öçF–çVS°¢Ð ¢FföÆFW"Ò‡7G&–ær’W‡ÆöFR‚ròrÂGF‚•³Ó°¢–b‚FföÆFW"ÓÒrr’°¢FföÆFW'5²FföÆFW%ÒÒG'VS°¢Ð¢Ð ¢FföÆFW'2Ò'&•öÖ‚w7G'fÂrÂ'&•ö¶W—2‚FföÆFW'2’“°¢6÷'B‚FföÆFW'2Â4õ%EôäEU$Â“°¢&WGW&âFföÆFW'3°¢Ð ¢&—fFRgVæ7F–öâÆ–Ö—FVDföÆFW%vW2†'&’FföÆFW%vW2Â7G&–ærF7W'&VçEW&Â“¢'&¢°¢FÆ–Ö—BÒ6VÆc£¤äeôdôÄDU%õtUôÄ”Ô•C°¢f÷&V6‚‚FföÆFW%vW22GvR’°¢GF‚ÒG&–Ò‡7G%÷&WÆ6R‚uÅÂrÂròrÂ‡7G&–ær’‚GvU²wF‚uÒóòrr’’Âròr“°¢–b‡7V'7G"‚GF‚ÂÓ’’ÓÓÒrö–æFW‚æÖBr’°¢FÆ–Ö—B²³°¢'&V³°¢Ð¢Ð ¢–b†6÷VçB‚FföÆFW%vW2’ÃÒFÆ–Ö—B’°¢&WGW&âFföÆFW%vW3°¢Ð ¢FÆ–Ö—FVBÒ'&•÷6Æ–6R‚FföÆFW%vW2ÂÂFÆ–Ö—B“°¢f÷&V6‚‚FföÆFW%vW22GvR’°¢GvUW&ÂÒGF†—2Óææ÷&ÖÆ—¦T–çFW&æÅW&Â‚‡7G&–ær’‚GvU²wW&ÂuÒóòròr’“°¢–b‚GvUW&ÂÓÒF7W'&VçEW&Â’°¢6öçF–çVS°¢Ð ¢f÷&V6‚‚FÆ–Ö—FVB2Gf—6–&ÆUvR’°¢–b‚GF†—2Óææ÷&ÖÆ—¦T–çFW&æÅW&Â‚‡7G&–ær’‚Gf—6–&ÆUvU²wW&ÂuÒóòròr’’ÓÓÒF7W'&VçEW&Â’°¢&WGW&âFÆ–Ö—FVC°¢Ð¢Ð ¢'&•÷÷‚FÆ–Ö—FVB“°¢FÆ–Ö—FVEµÒÒGvS°¢'&V³°¢Ð ¢&WGW&âFÆ–Ö—FVC°¢Ð ¢&—fFRgVæ7F–öâ—47W'&VçE6V7F–öâ‡7G&–ærF7W'&VçEW&ÂÂ7G&–ærFföÆFW"“¢&ööÀ¢°¢Fæ÷&ÖÆ—¦VD7W'&VçBÒGF†—2Óææ÷&ÖÆ—¦T–çFW&æÅW&Â‚F7W'&VçEW&Â“°¢G6V7F–öåW&ÂÒròrâ&wW&ÆVæ6öFR‚FföÆFW"’âròs° ¢&WGW&âFæ÷&ÖÆ—¦VD7W'&VçBÓÓÒG6V7F–öåW&ÂÇÂ7G'÷2‚Fæ÷&ÖÆ—¦VD7W'&VçBÂG6V7F–öåW&Â’ÓÓÒ°¢Ð ¢&—fFRgVæ7F–öâvTÆ—7D—FVÒ†'&’GvRÂ7G&–ærF7W'&VçEW&ÂÂ÷7G&–ærFÆ&VÄ÷fW'&–FRÒçVÆÂ“¢7G&–æp¢°¢F–çFW&æÅW&ÂÒGF†—2Óææ÷&ÖÆ—¦T–çFW&æÅW&Â‚‡7G&–ær’‚GvU²wW&ÂuÒóòròr’“°¢F‡&VbÒ6V7W&—G“£§V&Æ–5W&Â‚F–çFW&æÅW&ÂÂGF†—2ÓçV&Æ–4&6UF‚“°¢GF—FÆRÒFÆ&VÄ÷fW'&–FRÓÒçVÆÂòFÆ&VÄ÷fW'&–FR¢GF†—2ÓçvUF—FÆR‚GvR“°¢FFFRÒG&–Ò‚‡7G&–ær’‚GvU²vFFRuÒóòrr’“°¢F7F—fRÒF7W'&VçEW&ÂÓÒrrbbGF†—2Óææ÷&ÖÆ—¦T–çFW&æÅW&Â‚F7W'&VçEW&Â’ÓÓÒF–çFW&æÅW&Ã°¢FGG&–'WFW2ÒF7F—fRòr6Æ73Ò&—2Ö7F—fR"&–Ö7W'&VçCÒ'vR"r¢rs°¢F—FVÔGG&–'WFW2ÒFFFRÓÒrròrFF×V&Æ—6†VBÖFFSÒ"râGF†—2ÓæW66R‚FFFR’âr"r¢rs° ¢&WGW&âsÆÆ’râF—FVÔGG&–'WFW2âsãÆ‡&VcÒ"râGF†—2ÓæW66R‚F‡&Vb’âr"râFGG&–'WFW2âsârâGF†—2ÓæW66R‚GF—FÆR’âsÂöãÂöÆ“âs°¢Ð ¢&—fFRgVæ7F–öâföÆFW$–æFW…vR†'&’GvW2Â7G&–ærFföÆFW"“¢ö'&¢°¢f÷&V6‚‚GvW22GvR’°¢–b‚GF†—2Óæ—4föÆFW$–æFW…vR‚GvRÂFföÆFW"’’°¢&WGW&âGvS°¢Ð¢Ð ¢&WGW&âçVÆÃ°¢Ð ¢&—fFRgVæ7F–öâföÆFW$†5V&Æ–5vW2†'&’GvW2Â7G&–ærFföÆFW"“¢&ööÀ¢°¢–b‚FföÆFW"ÓÓÒrr’°¢&WGW&âfÇ6S°¢Ð ¢G&Vf—‚ÒFföÆFW"âròs°¢f÷&V6‚‚GF†—2ÓçV&Æ–5vW2‚GvW2’2GvR’°¢GF‚Ò‡7G&–ær’‚GvU²wF‚uÒóòrr“°¢G&VÆF—fRÒ7G'÷2‚GF‚ÂG&Vf—‚’ÓÓÒò7V'7G"‚GF‚Â7G&ÆVâ‚G&Vf—‚’’¢rs°¢–b‚GF‚ÓÒG&Vf—‚âv–æFW‚æÖBrbbG&VÆF—fRÓÒrrbb7G'÷2‚G&VÆF—fRÂròr’ÓÓÒfÇ6R’°¢&WGW&âG'VS°¢Ð¢Ð ¢&WGW&âfÇ6S°¢Ð ¢&—fFRgVæ7F–öâ—4föÆFW$–æFW…vR†'&’GvRÂ7G&–ærFföÆFW"“¢&ööÀ¢°¢&WGW&â‡7G&–ær’‚GvU²wF‚uÒóòrr’ÓÓÒFföÆFW"ârö–æFW‚æÖBs°¢Ð ¢&—fFRgVæ7F–öâföÆFW$6öçF–ç47W'&VçEvR†'&’GvW2Â7G&–ærF7W'&VçEW&Â“¢&ööÀ¢°¢f÷&V6‚‚GvW22GvR’°¢F–çFW&æÅW&ÂÒGF†—2Óææ÷&ÖÆ—¦T–çFW&æÅW&Â‚‡7G&–ær’‚GvU²wW&ÂuÒóòròr’“°¢–b‚F–çFW&æÅW&ÂÓÓÒF7W'&VçEW&Â’°¢&WGW&âG'VS°¢Ð¢Ð ¢&WGW&âfÇ6S°¢Ð ¢&—fFRgVæ7F–öâvUF—FÆR†'&’GvR“¢7G&–æp¢°¢GF—FÆRÒG&–Ò‚‡7G&–ær’‚GvU²wF—FÆRuÒóòrr’“°¢–b‚GF—FÆRÓÒrr’°¢&WGW&âGF—FÆS°¢Ð ¢GF‚Ò‡7G&–ær’‚GvU²wF‚uÒóòrr“°¢–b‚GF‚ÓÓÒrr’°¢&WGW&âuVçF—FÆVBs°¢Ð ¢&WGW&â&6VæÖR‚GF‚ÂræÖBr“°¢Ð ¢&—fFRgVæ7F–öâ'&VF7'VÖ$Æ&VÂƒö'&’GvRÂ7G&–ærFfÆÆ&6²“¢7G&–æp¢°¢–b‚GvRÓÓÒçVÆÂ’°¢&WGW&âFfÆÆ&6³°¢Ð ¢GF—FÆRÒG&–Ò‚‡7G&–ær’‚GvU²wF—FÆRuÒóòrr’“°¢&WGW&âGF—FÆRÓÒrròGF—FÆR¢FfÆÆ&6³°¢Ð ¢&—fFRgVæ7F–öâV&Æ–5vW2†'&’GvW2“¢'&¢°¢&WGW&â'&•÷fÇVW2†'&•öf–ÇFW"‚GvW2ÂgVæ7F–öâ‚GvR“¢&ööÂ°¢&WGW&â—5ö'&’‚GvR’bbV×G’‚GvU²vG&gBuÒ“°¢Ò’“°¢Ð ¢&—fFRgVæ7F–öâ6ö×&UvW2†'&’FÂ'&’F"“¢–ç@¢°¢GF„Ò‡7G&–ær’‚F²wF‚uÒóòrr“°¢GF„"Ò‡7G&–ær’‚F%²wF‚uÒóòrr“°¢F–æFW„ÒGF†—2Óæ—4–æFW…F‚‚GF„“°¢F–æFW„"ÒGF†—2Óæ—4–æFW…F‚‚GF„"“° ¢–b‚F–æFW„ÓÒF–æFW„"’°¢&WGW&âF–æFW„òÓ¢°¢Ð ¢&WGW&âvU6÷'FW#£¦6ö×&R‚FÂF"“°¢Ð ¢&—fFRgVæ7F–öâ—4–æFW…F‚‡7G&–ærGF‚“¢&ööÀ¢°¢&WGW&âGF‚ÓÓÒv–æFW‚æÖBrÇÂ7V'7G"‚GF‚ÂÓ’’ÓÓÒrö–æFW‚æÖBs°¢Ð ¢&—fFRgVæ7F–öâvTFFR†'&’GvR“¢÷7G&–æp¢°¢FFFRÒG&–Ò‚‡7G&–ær’‚GvU²vFFRuÒóòrr’“°¢–b‡&VuöÖF6‚‚rõåÆG³GÒÕÆG³'ÒÕÆG³'ÒòrÂFFFR’ÓÓÒ’°¢&WGW&â7V'7G"‚FFFRÂÂ“°¢Ð ¢GF‚Ò‡7G&–ær’‚GvU²wF‚uÒóòrr“°¢F&6VæÖRÒ&6VæÖR‚GF‚ÂræÖBr“°¢–b‡&VuöÖF6‚‚rõåÆG³GÒÕÆG³'ÒÕÆG³'ÒBòrÂF&6VæÖR’ÓÓÒ’°¢&WGW&âF&6VæÖS°¢Ð ¢&WGW&âçVÆÃ°¢Ð ¢&—fFRgVæ7F–öâæ÷&ÖÆ—¦T–çFW&æÅW&Â‡7G&–ærGW&Â“¢7G&–æp¢°¢GW&ÂÒG&–Ò‚GW&Â“°¢–b‚GW&ÂÓÓÒrr’°¢&WGW&âròs°¢Ð ¢GW&ÂÒ'6U÷W&Â‚GW&ÂÂ…õU$ÅõD‚“°¢GW&ÂÒ—5÷7G&–ær‚GW&Â’òGW&Â¢ròs°¢GW&ÂÒ&Vu÷&WÆ6R‚r2ò²2rÂròrÂGW&Â’óòròs° ¢–b‚GW&Å³ÒÓÒròr’°¢GW&ÂÒròrâGW&Ã°¢Ð ¢–b‚GW&ÂÓÒròrbb7V'7G"‚GW&ÂÂÓ’ÓÓÒròrbb7V'7G%ö6÷VçB‚GW&ÂÂròr’â’°¢&WGW&âGW&Ã°¢Ð ¢&WGW&âGW&Ã°¢Ð ¢&—fFRgVæ7F–öâæf–vF–öä¶W’‡7G&–ærGF‚“¢7G&–æp¢°¢GF‚ÒGF†—2Óææ÷&ÖÆ—¦T–çFW&æÅW&Â‚GF‚“°¢&WGW&âGF‚ÓÓÒròròròr¢'G&–Ò‚GF‚Âròr“°¢Ð ¢&—fFRgVæ7F–öâW66R‡7G&–ærGfÇVR“¢7G&–æp¢°¢&WGW&â‡FÖÇ7V6–Æ6†'2‚GfÇVRÂTåEõTõDU2ÂTåEõ5T%5D•EUDRÂuUDbÓ‚r“°¢Ð§Ð
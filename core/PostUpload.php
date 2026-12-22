<?php

declare(strict_types=1);

namespace Tomos;

foreach ([
    'Security' => 'Security.php',
    'MembersPrivateAttachments' => 'MembersPrivateAttachments.php',
    'MembersAccessPolicy' => 'MembersAccessPolicy.php',
    'MembersArticleVisibility' => 'MembersArticleVisibility.php',
    'FrontMatterParser' => 'FrontMatterParser.php',
    'SeoMetadata' => 'SeoMetadata.php',
    'Route' => 'Router.php',
    'PageRepository' => 'PageRepository.php',
    'HtmlCache' => 'HtmlCache.php',
    'ImageProcessor' => 'ImageProcessor.php',
    'SiteBrandingAssets' => 'SiteBrandingAssets.php',
    'ImageReferenceIndex' => 'ImageReferenceIndex.php',
    'ImageDeletionRetryQueue' => 'ImageDeletionRetryQueue.php',
    'LinkAliasIndex' => 'LinkAliasIndex.php',
    'MetadataIndex' => 'MetadataIndex.php',
    'PostUploadTempStore' => 'PostUploadTempStore.php',
    'PostBasicPage' => 'PostBasicPage.php',
    'PostEditableMarkdown' => 'PostEditableMarkdown.php',
    'PostUploadInput' => 'PostUploadInput.php',
    'PostSubmissionPreparer' => 'PostSubmissionPreparer.php',
    'PostPublisher' => 'PostPublisher.php',
    'PostConflictManager' => 'PostConflictManager.php',
    'PostMarkdownComparator' => 'PostMarkdownComparator.php',
    'PostInbox' => 'PostInbox.php',
    'SocialPublishResult' => 'SocialPublishResult.php',
    'SocialPostIntent' => 'SocialPostIntent.php',
    'SocialProvider' => 'SocialProvider.php',
    'SocialPostStore' => 'SocialPostStore.php',
    'SocialPublishingService' => 'SocialPublishingService.php',
    'BlueskyOAuthSessionClient' => 'BlueskyOAuthSessionClient.php',
    'BlueskyProvider' => 'BlueskyProvider.php',
] as $dependency => $file) {
    if (!class_exists(__NAMESPACE__ . '\\' . $dependency)) {
        require_once __DIR__ . DIRECTORY_SEPARATOR . $file;
    }
}

final class PostUploadResult
{
    public bool $ok;
    /** @var string[] */
    public array $errors;
    /** @var string[] */
    public array $warnings;
    public string $contentPath;
    public string $internalUrl;
    public string $absoluteUrl;
    public string $originalFileName;
    public string $savedFileName;
    public bool $conflict;
    public string $tempId;
    public string $existingTitle;
    public string $newTitle;
    public string $expiresAt;
    public string $operation;
    public string $suggestedFileName;
    public int $imageCount;
    public string $sourceStatus = '';
    public string $sourcePath = '';
    public bool $sourceConflict = false;
    public bool $destinationChanged = false;
    public bool $hasRelativeImages = false;
    public bool $isDraft = false;
    public ?SocialPublishResult $socialResult = null;

    /**
     * @param string[] $errors
     * @param string[] $warnings
     */
    public function __construct(
        bool $ok,
        array $errors = [],
        array $warnings = [],
        string $contentPath = '',
        string $internalUrl = '',
        string $absoluteUrl = '',
        string $originalFileName = '',
        string $savedFileName = '',
        bool $conflict = false,
        string $tempId = '',
        string $existingTitle = '',
        string $newTitle = '',
        string $expiresAt = '',
        string $operation = 'create',
        string $suggestedFileName = '',
        int $imageCount = 0
    ) {
        $this->ok = $ok;
        $this->errors = $errors;
        $this->warnings = $warnings;
        $this->contentPath = $contentPath;
        $this->internalUrl = $internalUrl;
        $this->absoluteUrl = $absoluteUrl;
        $this->originalFileName = $originalFileName;
        $this->savedFileName = $savedFileName;
        $this->conflict = $conflict;
        $this->tempId = $tempId;
        $this->existingTitle = $existingTitle;
        $this->newTitle = $newTitle;
        $this->expiresAt = $expiresAt;
        $this->operation = $operation;
        $this->suggestedFileName = $suggestedFileName;
        $this->imageCount = $imageCount;
    }
}

final class PostUpload
{
    private const MAX_IMAGE_BYTES = 10485760;
    private const MAX_IMAGE_COUNT = 5;
    /** @var array<string,string> */
    private const ACCEPTED_IMAGE_EXTENSIONS = [
        'jpg' => 'jpg',
        'jpeg' => 'jpg',
        'png' => 'png',
        'gif' => 'gif',
        'webp' => 'webp',
    ];
    /** @var string[] */

    private string $contentDir;
    private string $cacheDir;
    private string $rootDir;
    private array $site;
    private array $members;
    private SiteBrandingAssets $siteBrandingAssets;
    private bool $htmlCacheEnabled;
    private bool $includeDrafts;
    private FrontMatterParser $frontMatterParser;
    private PostEditableMarkdown $editableMarkdown;
    private PostSubmissionPreparer $submissionPreparer;
    private PostPublisher $publisher;
    private PostConflictManager $conflictManager;
    private PostInbox $inbox;
    private SocialPublishingService $socialPublishing;

    public function __construct(array $config, string $rootDir, ?SocialProvider $socialProvider = null)
    {
        $this->rootDir = rtrim($rootDir, DIRECTORY_SEPARATOR);
        $this->contentDir = (string) (($config['paths']['content_dir'] ?? '') ?: ($rootDir . DIRECTORY_SEPARATOR . 'content'));
        $this->cacheDir = (string) (($config['paths']['cache_dir'] ?? '') ?: ($rootDir . DIRECTORY_SEPARATOR . 'cache'));
        $this->site = is_array($config['site'] ?? null) ? $config['site'] : [];
        $this->members = is_array($config['members'] ?? null) ? $config['members'] : [];
        $this->siteBrandingAssets = new SiteBrandingAssets($this->rootDir);
        $this->htmlCacheEnabled = (bool) ($config['features']['html_cache'] ?? false);
        $this->includeDrafts = (bool) ($config['metadata']['include_drafts'] ?? false);
        $this->frontMatterParser = new FrontMatterParser();
        $tempStore = new PostUploadTempStore(
            MembersPrivateAttachments::stagingRoot($config, $this->cacheDir)
        );
        $this->editableMarkdown = new PostEditableMarkdown($config, $rootDir);
        $this->submissionPreparer = new PostSubmissionPreparer($this->editableMarkdown);
        $this->inbox = new PostInbox($config, $rootDir);
        $this->conflictManager = new PostConflictManager(
            $this->contentDir,
            $this->site,
            $this->frontMatterParser,
            $tempStore,
            $this->editableMarkdown,
            $this->submissionPreparer
        );
        $this->publisher = new PostPublisher(
            $this->contentDir,
            $this->cacheDir,
            $this->frontMatterParser,
            $this->htmlCacheEnabled,
            $this->includeDrafts,
            $this->site,
            rtrim($rootDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'image-processing-diagnostics.log',
            $config
        );
        if ($socialProvider === null) {
            try {
                $blueskySession = new BlueskyOAuthSessionClient($config, $rootDir);
                if ($blueskySession->isConnected()) {
                    $socialProvider = new BlueskyProvider(
                        $blueskySession,
                        rtrim($rootDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'bluesky-thumbnail-diagnostics.log'
                    );
                }
            } catch (\Throwable $exception) {
                $socialProvider = null;
            }
        }
        $this->socialPublishing = new SocialPublishingService(
            $this->frontMatterParser,
            new SocialPostStore($config, $rootDir),
            $socialProvider
        );
    }

    public function handle(array $file, string $folderInput, string $fileNameInput, ?string $sessionId = null, array $imageFiles = [], array $omittedImages = [], bool $trustedStagedImages = false, string $submissionId = '', ?string $requestedVisibility = null): PostUploadResult
    {
        $input = PostUploadInput::read($file);
        if (!$input->canContinue) {
            return new PostUploadResult(false, $input->errors);
        }

        $content = $this->applyRequestedVisibility($input->content, $requestedVisibility);
        if (!is_string($content)) {
            return new PostUploadResult(false, ['記事の公開範囲を確認できませんでした。']);
        }
        return $this->handlePreparedContent(
            $content,
            $input->originalFileName,
            $folderInput,
            $fileNameInput,
            $sessionId,
            $imageFiles,
            $omittedImages,
            $trustedStagedImages,
            $submissionId
        );
    }

    public function handleDeferredSocial(array $file, string $folderInput, string $fileNameInput, ?string $sessionId = null, array $imageFiles = [], array $omittedImages = [], bool $trustedStagedImages = false, string $submissionId = '', ?string $requestedVisibility = null): PostUploadResult
    {
        $input = PostUploadInput::read($file);
        if (!$input->canContinue) {
            return new PostUploadResult(false, $input->errors);
        }

        $content = $this->applyRequestedVisibility($input->content, $requestedVisibility);
        if (!is_string($content)) {
            return new PostUploadResult(false, ['記事の公開範囲を確認できませんでした。']);
        }
        return $this->handlePreparedContent(
            $content,
            $input->originalFileName,
            $folderInput,
            $fileNameInput,
            $sessionId,
            $imageFiles,
            $omittedImages,
            $trustedStagedImages,
            $submissionId,
            true
        );
    }

    public function handleContentDeferredSocial(
        string $content,
        string $originalFileName,
        string $folderInput = '',
        string $fileNameInput = '',
        ?string $sessionId = null,
        array $imageFiles = [],
        array $omittedImages = [],
        bool $trustedStagedImages = false,
        string $submissionId = '',
        ?string $requestedVisibility = null
    ): PostUploadResult {
        if ($content === '') {
            return new PostUploadResult(false, ['空のファイルは投稿できません。']);
        }
        if (strlen($content) > PostUploadInput::MAX_BYTES) {
            return new PostUploadResult(false, ['ファイルサイズが大きすぎます。Markdownは1MBまでです。']);
        }
        $content = $this->applyRequestedVisibility($content, $requestedVisibility);
        if (!is_string($content)) {
            return new PostUploadResult(false, ['記事の公開範囲を確認できませんでした。']);
        }
        return $this->handlePreparedContent(
            $content,
            $originalFileName,
            $folderInput,
            $fileNameInput,
            $sessionId,
            $imageFiles,
            $omittedImages,
            $trustedStagedImages,
            $submissionId,
            true
        );
    }

    public function handleContent(
        string $content,
        string $originalFileName,
        string $folderInput = '',
        string $fileNameInput = '',
        ?string $sessionId = null,
        array $imageFiles = [],
        array $omittedImages = [],
        bool $trustedStagedImages = false,
        string $submissionId = '',
        ?string $requestedVisibility = null
    ): PostUploadResult {
        if ($content === '') {
            return new PostUploadResult(false, ['空のファイルは投稿できません。']);
        }
        if (strlen($content) > PostUploadInput::MAX_BYTES) {
            return new PostUploadResult(false, ['ファイルサイズが大きすぎます。Markdownは1MBまでです。']);
        }
        $content = $this->applyRequestedVisibility($content, $requestedVisibility);
        if (!is_string($content)) {
            return new PostUploadResult(false, ['記事の公開範囲を確認できませんでした。']);
        }
        return $this->handlePreparedContent(
            $content,
            $originalFileName,
            $folderInput,
            $fileNameInput,
            $sessionId,
            $imageFiles,
            $omittedImages,
            $trustedStagedImages,
            $submissionId
        );
    }

    public function publishDraft(string $contentPath, string $expectedHash = '', ?string $sessionId = null, string $submissionId = ''): PostUploadResult
    {
        if (!Security::isSafeRelativePath($contentPath) || !Security::hasAllowedExtension($contentPath, ['md'])) {
            return new PostUploadResult(false, ['下書き原稿の保存先が正しくありません。']);
        }
        $contentBase = realpath($this->contentDir);
        $candidate = rtrim($this->contentDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $contentPath);
        if ($this->hasSymlinkSegment($candidate)) {
            return new PostUploadResult(false, ['下書き原稿を安全に確認できません。']);
        }
        $current = realpath($candidate);
        if ($contentBase === false || $current === false || is_link($current) || !is_file($current) || !Security::isPathInside($current, $contentBase)) {
            return new PostUploadResult(false, ['下書き原稿が見つかりません。']);
        }
        $markdown = @file_get_contents($current);
        if ($markdown === false) {
            return new PostUploadResult(false, ['下書き原稿を読み込めません。']);
        }
        if ($expectedHash !== '' && !hash_equals(strtolower($expectedHash), hash('sha256', $markdown))) {
            return new PostUploadResult(false, ['下書き原稿が変更されています。画面を再読み込みしてください。']);
        }
        $parsed = $this->frontMatterParser->parse($markdown);
        $metadata = $this->frontMatterParser->buildPageMetadata($parsed['metadata'], $parsed['body'], $contentPath);
        if (empty($metadata['draft'])) {
            return new PostUploadResult(false, ['この原稿はすでに公開されています。']);
        }
        $published = $this->editableMarkdown->applyDraftState($markdown, false);
        if ($published === null) {
            return new PostUploadResult(false, ['Front Matterの公開状態を安全に更新できませんでした。']);
        }
        $published = $this->setDraftFalse($published);
        $published = $this->publisher->withInitialPublishedMetadata($published);
        $folder = dirname(str_replace('/', DIRECTORY_SEPARATOR, $contentPath));
        $folder = $folder === '.' ? '' : str_replace(DIRECTORY_SEPARATOR, '/', $folder);
        $publish = $this->publisher->updateExisting($current, $published, [], $folder);
        if (!$publish->ok) {
            return new PostUploadResult(false, $publish->errors);
        }
        $warnings = array_merge($publish->warnings, $this->publisher->rebuildIndexes($contentPath));
        $result = new PostUploadResult(true, [], $warnings, $contentPath, $this->urlFromContentPath($contentPath), $this->absolutePublicUrl($this->urlFromContentPath($contentPath)), basename($contentPath), basename($contentPath), false, '', '', (string) ($metadata['title'] ?? ''), '', 'draft_publish', '', 0);
        return $this->attachSocialResult($result, $published);
    }

    private function applyRequestedVisibility(string $markdown, ?string $requested): ?string
    {
        if ($requested === null || trim($requested) === '') {
            return $markdown;
        }
        $normalized = MembersAccessPolicy::normalize($requested);
        if ($normalized === null) {
            return null;
        }
        $updated = MembersArticleVisibility::set($markdown, $normalized);
        if (!is_string($updated)) {
            return null;
        }
        return $updated;
    }

    private function handlePreparedContent(
        string $content,
        string $originalFileName,
        string $folderInput,
        string $fileNameInput,
        ?string $sessionId,
        array $imageFiles,
        array $omittedImages,
        bool $trustedStagedImages,
        string $submissionId,
        bool $deferSocial = false
    ): PostUploadResult {

        $prepared = $this->submissionPreparer->prepare(
            $content,
            $originalFileName,
            $folderInput,
            $fileNameInput
        );
        $errors = $prepared->errors;
        $warnings = [];

        if ($errors !== []) {
            return new PostUploadResult(false, $errors);
        }

        $content = $prepared->content;
        $chosenName = $prepared->chosenFileName;
        $safeFileName = $prepared->safeFileName;
        $folder = $prepared->folder;
        $basicPageType = $prepared->basicPageType;
        $isEditable = $prepared->editable;
        $editable = $prepared->editableInfo;

        $content = $this->applyImageOmissions($content, $omittedImages, $errors, $warnings);
        if ($errors !== []) {
            return new PostUploadResult(false, $errors);
        }

        if (!$this->hasUploadedImages($imageFiles)) {
            $staged = $this->inbox->stagedImageFiles($originalFileName);
            if ($staged !== []) {
                $imageFiles = $staged;
                $trustedStagedImages = true;
            }
        }

        $existingImageReferences = $isEditable
            ? $this->existingEditableImageReferences($editable, $content)
            : [];
        $imagePlan = $this->prepareImages(
            $content,
            $imageFiles,
            $errors,
            $warnings,
            $trustedStagedImages,
            $existingImageReferences
        );
        if ($errors !== []) {
            return new PostUploadResult(false, $errors);
        }

        $contentDir = rtrim($this->contentDir, DIRECTORY_SEPARATOR);
        if (!is_dir($contentDir)) {
            return new PostUploadResult(false, ['content/ フォルダが見つかりません。']);
        }

        $targetDir = $contentDir;
        if ($folder !== '') {
            $targetDir .= DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $folder);
        }

        if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            return new PostUploadResult(false, ['保存先フォルダを作成できませんでした。']);
        }

        $targetPath = $targetDir . DIRECTORY_SEPARATOR . $safeFileName;
        $contentBase = realpath($contentDir);
        $targetDirReal = realpath($targetDir);
        if ($contentBase === false || $targetDirReal === false || strpos(rtrim($targetDirReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR, rtrim($contentBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) !== 0) {
            return new PostUploadResult(false, ['保存先は content/ 配下にしてください。']);
        }

        if (!file_exists($targetPath)) {
            $equivalentFileName = $this->conflictManager->equivalentExistingFileName($targetDirReal, $safeFileName);
            if ($equivalentFileName !== '') {
                $safeFileName = $equivalentFileName;
                $targetPath = $targetDirReal . DIRECTORY_SEPARATOR . $safeFileName;
            }
        }

        $contentPath = ($folder === '' ? '' : $folder . '/') . $safeFileName;
        $currentMarkdown = '';
        $existingArticle = false;
        if ($isEditable && !empty($editable['source_exists'])) {
            $currentMarkdown = (string) ($editable['current_markdown'] ?? '');
            $existingArticle = true;
        } elseif (is_file($targetPath) && !is_link($targetPath)) {
            $loadedCurrent = @file_get_contents($targetPath);
            if (!is_string($loadedCurrent)) {
                return new PostUploadResult(false, ['既存記事の公開範囲を安全に確認できません。']);
            }
            $currentMarkdown = $loadedCurrent;
            $existingArticle = true;
        }
        $visibilityResult = MembersArticleVisibility::prepare(
            $content,
            $currentMarkdown,
            $existingArticle,
            $this->members
        );
        if (empty($visibilityResult['ok'])) {
            return new PostUploadResult(false, [(string) ($visibilityResult['error'] ?? '記事の公開範囲を確認できませんでした。')]);
        }
        $content = (string) $visibilityResult['content'];

        if ($isEditable) {
            return $this->resultFromConflictDecision($this->conflictManager->prepareEditableConfirmation(
                $editable,
                $content,
                $contentPath,
                $folder,
                $chosenName,
                $safeFileName,
                $targetPath,
                $imagePlan,
                $warnings,
                $sessionId,
                $submissionId
            ));
        }

        $conflict = $this->conflictManager->inspectNew(
            $targetPath,
            $contentPath,
            $content,
            $folder,
            $chosenName,
            $safeFileName,
            $imagePlan,
            $warnings,
            $sessionId,
            $submissionId
        );
        if ($conflict->requiresConfirmation || !$conflict->ok) {
            return $this->resultFromConflictDecision($conflict, count($imagePlan));
        }

        $publish = $this->publisher->publishNew($targetPath, $content, $imagePlan, $folder);
        if (!$publish->ok) {
            return new PostUploadResult(false, $publish->errors);
        }
        $warnings = array_merge($warnings, $publish->warnings);

        $internalUrl = $this->urlFromContentPath($contentPath);
        $absoluteUrl = $this->absolutePublicUrl($internalUrl);

        $warnings = array_merge($warnings, $this->publisher->rebuildIndexes($contentPath));

        $isDraft = $this->isDraftMarkdown($content);
        $result = new PostUploadResult(true, [], $warnings, $contentPath, $internalUrl, $absoluteUrl, $chosenName, $safeFileName, false, '', '', '', '', $isDraft ? 'draft_create' : 'create', '', count($imagePlan));
        $result->isDraft = $isDraft;
        return $deferSocial ? $result : $this->attachSocialResult($result, $content);
    }

    public function updateFromTemp(string $tempId, ?string $sessionId = null, string $submissionId = ''): PostUploadResult
    {
        $loaded = $this->conflictManager->loadForAction($tempId, $sessionId, $submissionId);
        if (!$loaded->ok || $loaded->record === null) {
            return new PostUploadResult(false, $loaded->errors);
        }
        $record = $loaded->record;
        $validated = $this->conflictManager->validateExistingUpdate($record);
        if (!$validated->ok || $validated->targetPath === null) {
            return new PostUploadResult(false, $validated->errors);
        }
        $targetPath = $validated->targetPath;
        $current = $validated->currentMarkdown;
        $updatedMarkdown = PublishedMetadata::preserveExisting($current, $record->markdown);

        $contentPath = (string) ($record->meta['content_path'] ?? '');
        $oldImageRefs = $this->managedImageReferences($current, $contentPath);
        $newImageRefs = $this->managedImageReferences($updatedMarkdown, $contentPath);

        $publish = $this->publisher->updateExisting(
            $targetPath,
            $updatedMarkdown,
            $record->imagePaths,
            (string) ($record->meta['folder'] ?? '')
        );
        if (!$publish->ok) {
            return new PostUploadResult(false, $publish->errors);
        }

        $this->conflictManager->delete($tempId);

        $warnings = array_merge($publish->warnings, $this->publisher->rebuildIndexes($contentPath));
        $warnings = array_merge(
            $warnings,
            $this->publisher->deleteUnreferencedImagesIfSafe(
                array_values(array_diff($oldImageRefs, $newImageRefs)),
                $warnings
            )
        );
        $result = new PostUploadResult(
            true,
            [],
            $warnings,
            $contentPath,
            (string) ($record->meta['internal_url'] ?? ''),
            (string) ($record->meta['absolute_url'] ?? ''),
            (string) ($record->meta['original_file_name'] ?? ''),
            (string) ($record->meta['saved_file_name'] ?? ''),
            false,
            '',
            (string) ($record->meta['existing_title'] ?? ''),
            (string) ($record->meta['new_title'] ?? ''),
            '',
            'update',
            '',
            (int) ($record->meta['image_count'] ?? count($record->imagePaths))
        );
        $result->isDraft = $this->isDraftMarkdown($updatedMarkdown);
        return $this->attachSocialResult($result, $updatedMarkdown);
    }

    public function publishSocialFromSavedContent(string $contentPath): SocialPublishResult
    {
        if (!Security::isSafeRelativePath($contentPath) || !Security::hasAllowedExtension($contentPath, ['md'])) {
            return SocialPublishResult::failed('bluesky', 'invalid_article', '公開済み記事を確認できませんでした。');
        }

        $contentBase = realpath($this->contentDir);
        $candidate = rtrim($this->contentDir, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $contentPath);
        $real = realpath($candidate);
        if ($contentBase === false || $real === false || !is_file($real) || !Security::isPathInside($real, $contentBase)) {
            return SocialPublishResult::failed('bluesky', 'invalid_article', '公開済み記事を確認できませんでした。');
        }

        $markdown = @file_get_contents($real);
        if (!is_string($markdown) || $markdown === '') {
            return SocialPublishResult::failed('bluesky', 'invalid_article', '公開済み記事を読み込めませんでした。');
        }

        try {
            $socialImage = $this->socialImageForPublishing($markdown, $contentPath);
            $internalUrl = $this->urlFromContentPath($contentPath);
            return $this->socialPublishing->publishArticle(
                $contentPath,
                $this->absolutePublicUrl($internalUrl),
                $markdown,
                [
                    'social_image_url' => $socialImage['url'],
                    'social_image_path' => $socialImage['path'],
                ]
            );
        } catch (\Throwable $exception) {
            return SocialPublishResult::failed(
                'bluesky',
                'provider_error',
                '記事は公開しましたが、Bluesky投稿処理を完了できませんでした。'
            );
        }
    }

    public function publishSocialForEquivalentContent(string $contentPath, string $markdown): ?SocialPublishResult
    {
        $parsed = $this->frontMatterParser->parse($markdown);
        $metadata = is_array($parsed['metadata'] ?? null) ? $parsed['metadata'] : [];
        $intent = SocialPostIntent::fromMetadata($metadata);
        if (!$intent->blueskyEnabled) {
            return null;
        }

        if (!Security::isSafeRelativePath($contentPath) || !Security::hasAllowedExtension($contentPath, ['md'])) {
            return SocialPublishResult::failed('bluesky', 'invalid_article', '公開済み記事を確認できませんでした。');
        }

        $contentBase = realpath($this->contentDir);
        $candidate = rtrim($this->contentDir, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $contentPath);
        $real = realpath($candidate);
        if ($contentBase === false || $real === false || !is_file($real) || !Security::isPathInside($real, $contentBase)) {
            return SocialPublishResult::failed('bluesky', 'invalid_article', '公開済み記事を確認できませんでした。');
        }

        try {
            $socialImage = $this->socialImageForPublishing($markdown, $contentPath);
            $internalUrl = $this->urlFromContentPath($contentPath);
            return $this->socialPublishing->publishArticle(
                $contentPath,
                $this->absolutePublicUrl($internalUrl),
                $markdown,
                [
                    'social_image_url' => $socialImage['url'],
                    'social_image_path' => $socialImage['path'],
                ]
            );
        } catch (\Throwable $exception) {
            return SocialPublishResult::failed(
                'bluesky',
                'provider_error',
                '記事は公開済みですが、Bluesky投稿処理を完了できませんでした。'
            );
        }
    }

    public function isPublishedContentEquivalent(string $contentPath, string $markdown): bool
    {
        if (!Security::isSafeRelativePath($contentPath) || !Security::hasAllowedExtension($contentPath, ['md'])) {
            return false;
        }

        $contentBase = realpath($this->contentDir);
        $candidate = rtrim($this->contentDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $contentPath);
        $current = realpath($candidate);
        if ($contentBase === false || $current === false || is_link($current) || !is_file($current) || !Security::isPathInside($current, $contentBase)) {
            return false;
        }

        $existing = @file_get_contents($current);
        return $existing !== false && PostMarkdownComparator::equivalent($existing, $markdown);
    }

    public function updateEditableFromTemp(
        string $tempId,
        string $mode,
        bool $allowConflict,
        ?string $sessionId = null,
        string $submissionId = ''
    ): PostUploadResult {
        $loaded = $this->conflictManager->loadForAction($tempId, $sessionId, $submissionId, 'editable_update');
        if (!$loaded->ok || $loaded->record === null) {
            return new PostUploadResult(false, $loaded->errors);
        }
        $record = $loaded->record;
        $validated = $this->conflictManager->validateEditableUpdate($record, $mode, $allowConflict);
        if (!$validated->ok || $validated->targetPath === null) {
            return new PostUploadResult(false, $validated->errors);
        }
        $sourceStatus = $validated->sourceStatus;
        $source = $validated->source;
        $targetPath = $validated->targetPath;
        $contentPath = (string) ($record->meta['content_path'] ?? '');

        $draft = $mode === 'draft';
        $markdown = $this->editableMarkdown->applyDraftState($record->markdown, $draft);
        if ($markdown === null) {
            return new PostUploadResult(false, ['Front Matterの公開状態を安全に更新できませんでした。']);
        }
        if (!$draft && $sourceStatus === 'draft') {
            $markdown = PublishedMetadata::addIfMissing($markdown, $this->publishedNow());
        }
        $oldImageRefs = $this->managedImageReferences((string) ($source['markdown'] ?? ''), $contentPath);
        $newImageRefs = $this->managedImageReferences($markdown, $contentPath);

        $publish = $this->publisher->updateExisting(
            $targetPath,
            $markdown,
            $record->imagePaths,
            (string) ($record->meta['folder'] ?? '')
        );
        if (!$publish->ok) {
            return new PostUploadResult(false, $publish->errors);
        }

        $this->conflictManager->delete($tempId);
        $warnings = array_merge($publish->warnings, $this->publisher->rebuildIndexes($contentPath));
        $warnings = array_merge(
            $warnings,
            $this->publisher->deleteUnreferencedImagesIfSafe(
                array_values(array_diff($oldImageRefs, $newImageRefs)),
                $warnings
            )
        );
        $operation = $mode === 'draft'
            ? 'editable_draft'
            : ($sourceStatus === 'draft' ? 'editable_publish' : 'editable_update');

        $result = new PostUploadResult(
            true,
            [],
            $warnings,
            $contentPath,
            (string) ($record->meta['internal_url'] ?? ''),
            (string) ($record->meta['absolute_url'] ?? ''),
            (string) ($record->meta['original_file_name'] ?? ''),
            (string) ($record->meta['saved_file_name'] ?? ''),
            false,
            '',
            (string) ($record->meta['existing_title'] ?? ''),
            $this->titleFromMarkdown($markdown, $contentPath),
            '',
            $operation,
            '',
            (int) ($record->meta['image_count'] ?? count($record->imagePaths))
        );
        $result->isDraft = $draft;
        return $this->attachSocialResult($result, $markdown);
    }

    public function createEditableFromTemp(string $tempId, ?string $sessionId = null, string $submissionId = ''): PostUploadResult
    {
        $loaded = $this->conflictManager->loadForAction($tempId, $sessionId, $submissionId, 'editable_new');
        if (!$loaded->ok || $loaded->record === null) {
            return new PostUploadResult(false, $loaded->errors);
        }
        $record = $loaded->record;
        $validated = $this->conflictManager->validateEditableNew($record);
        if (!$validated->ok || $validated->targetPath === null) {
            return new PostUploadResult(false, $validated->errors);
        }
        $targetPath = $validated->targetPath;

        $draft = (string) ($record->meta['source_status'] ?? '') === 'draft';
        $markdown = $this->editableMarkdown->applyDraftState($record->markdown, $draft);
        if ($markdown === null) {
            return new PostUploadResult(false, ['Front Matterの公開状態を安全に更新できませんでした。']);
        }
        if (!$draft) {
            $markdown = PublishedMetadata::addIfMissing($markdown, $this->publishedNow());
        }

        $folder = (string) ($record->meta['folder'] ?? '');
        $publish = $this->publisher->publishNew($targetPath, $markdown, $record->imagePaths, $folder, false);
        if (!$publish->ok) {
            return new PostUploadResult(false, $publish->errors);
        }

        $this->conflictManager->delete($tempId);
        $contentPath = (string) ($record->meta['content_path'] ?? '');
        $warnings = array_merge($publish->warnings, $this->publisher->rebuildIndexes($contentPath));

        $result = new PostUploadResult(
            true,
            [],
            $warnings,
            $contentPath,
            (string) ($record->meta['internal_url'] ?? ''),
            (string) ($record->meta['absolute_url'] ?? ''),
            (string) ($record->meta['original_file_name'] ?? ''),
            (string) ($record->meta['saved_file_name'] ?? ''),
            false,
            '',
            '',
            $this->titleFromMarkdown($markdown, $contentPath),
            '',
            'editable_new',
            '',
            (int) ($record->meta['image_count'] ?? count($record->imagePaths))
        );
        $result->isDraft = $draft;
        return $this->attachSocialResult($result, $markdown);
    }

    public function createRenamedFromTemp(string $tempId, string $fileNameInput, ?string $sessionId = null, string $submissionId = ''): PostUploadResult
    {
        $loaded = $this->conflictManager->loadForAction($tempId, $sessionId, $submissionId);
        if (!$loaded->ok || $loaded->record === null) {
            return new PostUploadResult(false, $loaded->errors);
        }
        $record = $loaded->record;
        $decision = $this->conflictManager->prepareRename($record, $fileNameInput);
        if (!$decision->ok || $decision->targetPath === null) {
            return new PostUploadResult(false, $decision->errors, [], '', '', '', $decision->originalFileName, $decision->savedFileName);
        }
        $folder = (string) ($record->meta['folder'] ?? '');
        $contentPath = $decision->contentPath;
        $safeFileName = $decision->savedFileName;
        $targetPath = $decision->targetPath;

        $publish = $this->publisher->publishNew($targetPath, $record->markdown, $record->imagePaths, $folder);
        if (!$publish->ok) {
            return new PostUploadResult(false, $publish->errors);
        }

        $this->conflictManager->delete($tempId);

        $internalUrl = $this->urlFromContentPath($contentPath);
        $absoluteUrl = $this->absolutePublicUrl($internalUrl);
        $warnings = array_merge($publish->warnings, $this->publisher->rebuildIndexes($contentPath));

        $result = new PostUploadResult(
            true,
            [],
            $warnings,
            $contentPath,
            $internalUrl,
            $absoluteUrl,
            $decision->originalFileName,
            $safeFileName,
            false,
            '',
            (string) ($record->meta['existing_title'] ?? ''),
            $this->titleFromMarkdown($record->markdown, $contentPath),
            '',
            'rename_create',
            '',
            (int) ($record->meta['image_count'] ?? count($record->imagePaths))
        );
        $result->isDraft = $this->isDraftMarkdown($record->markdown);
        return $this->attachSocialResult($result, $record->markdown);
    }

    public function cancelTemp(string $tempId, ?string $sessionId = null): bool
    {
        return $this->conflictManager->cancel($tempId, $sessionId);
    }

    public function loadTemp(string $tempId, ?string $sessionId = null): ?PostUploadTempRecord
    {
        return $this->conflictManager->loadTemp($tempId, $sessionId);
    }

    public function suggestedRenamedFileName(PostUploadTempRecord $record): string
    {
        return $this->conflictManager->suggestedRenamedFileName($record);
    }

    private function resultFromConflictDecision(PostConflictDecision $decision, int $imageCount = 0): PostUploadResult
    {
        $result = new PostUploadResult(
            $decision->ok && !$decision->requiresConfirmation,
            $decision->errors,
            $decision->warnings,
            $decision->contentPath,
            $decision->internalUrl,
            $decision->absoluteUrl,
            $decision->originalFileName,
            $decision->savedFileName,
            $decision->requiresConfirmation,
            $decision->tempId ?? '',
            $decision->existingTitle,
            $decision->newTitle,
            $decision->expiresAt,
            $decision->action,
            $decision->suggestedFileName,
            $imageCount
        );
        $result->sourceStatus = $decision->sourceStatus;
        $result->sourcePath = $decision->sourcePath;
        $result->sourceConflict = $decision->sourceConflict;
        $result->destinationChanged = $decision->destinationChanged;
        $result->hasRelativeImages = $decision->hasRelativeImages;
        return $result;
    }

    /**
     * @return array<string,string>
     */
    private function prepareImages(
        string $markdown,
        array $files,
        array &$errors,
        array &$warnings,
        bool $trustedStagedImages = false,
        array $existingReferences = []
    ): array
    {
        $references = $this->extractImageReferences($markdown);
        if ($references === []) {
            if ($this->hasUploadedImages($files)) {
                $warnings[] = 'Markdown内に画像指定がないため、選択された画像は保存しませんでした。';
            }
            return [];
        }

        if (count($references) > self::MAX_IMAGE_COUNT) {
            $errors[] = '画像は5点まで投稿できます。';
            return [];
        }

        $uploadedImages = [];
        foreach ($this->normalizeUploadedImages($files) as $file) {
            $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($error !== UPLOAD_ERR_OK) {
                $errors[] = PostUploadInput::uploadErrorMessage($error);
                continue;
            }

            $tmpPath = (string) ($file['tmp_name'] ?? '');
            if ($tmpPath === '' || ($trustedStagedImages ? !is_file($tmpPath) : !is_uploaded_file($tmpPath))) {
                $errors[] = '選択された画像を確認できませんでした。';
                continue;
            }

            $size = (int) ($file['size'] ?? 0);
            if ($size <= 0) {
                $errors[] = '空の画像は投稿できません。';
                continue;
            }
            if ($size > self::MAX_IMAGE_BYTES) {
                $errors[] = '10MB以下の画像を選んでください。';
                continue;
            }

            $extension = $this->imageExtensionFromUpload($file);
            if ($extension === '') {
                $errors[] = 'JPEG、PNG、WebP、GIFの画像を選んでください。';
                continue;
            }

            $uploadName = strtolower(basename((string) ($file['name'] ?? '')));
            if (
                preg_match('/\Atms-[a-f0-9]{16}\.(?:jpg|jpeg|png|gif|webp)\z/', $uploadName) === 1
                && in_array($uploadName, $references, true)
            ) {
                // The staged name is the content hash of the browser-prepared image and is
                // rewritten into the submitted Markdown before this upload is finalized.
                $fileName = $uploadName;
            } else {
                $hash = hash_file('sha256', $tmpPath);
                if (!is_string($hash)) {
                    $errors[] = '選択された画像を読み込めませんでした。';
                    continue;
                }
                $fileName = 'tms-' . substr($hash, 0, 16) . '.' . $extension;
            }
            $uploadedImages[$fileName] = $tmpPath;
        }

        if ($errors !== []) {
            return [];
        }

        $missing = [];
        $plan = [];
        foreach ($references as $fileName) {
            if (isset($uploadedImages[$fileName])) {
                $plan[$fileName] = $uploadedImages[$fileName];
            } elseif (in_array($fileName, $existingReferences, true)) {
                continue;
            } else {
                $missing[] = $fileName;
            }
        }

        if ($missing !== []) {
            $errors[] = 'Markdown内の画像に対応する元画像を選んでください。';
            return [];
        }

        return $plan;
    }

    /**
     * @param mixed[] $omittedImages
     * @param string[] $errors
     * @param string[] $warnings
     */
    private function applyImageOmissions(string $markdown, array $omittedImages, array &$errors, array &$warnings): string
    {
        $references = $this->extractImageReferences($markdown);
        if (count($references) > self::MAX_IMAGE_COUNT) {
            $errors[] = '画像は5点まで投稿できます。';
            return $markdown;
        }

        $requested = [];
        foreach ($omittedImages as $imageName) {
            if (!is_string($imageName)) {
                $errors[] = '掲載をやめる画像を確認できませんでした。';
                return $markdown;
            }
            $normalized = strtolower(trim($imageName));
            if (
                preg_match('/\Atms-[a-f0-9]{16}\.(?:jpg|jpeg|png|gif|webp)\z/', $normalized) !== 1
                || !in_array($normalized, $references, true)
            ) {
                $errors[] = '掲載をやめる画像を確認できませんでした。';
                return $markdown;
            }
            $requested[$normalized] = true;
        }

        if ($requested === []) {
            return $markdown;
        }

        $updated = preg_replace_callback(
            '/!\[([^\]\n]*)\]\(images\/(tms-[a-f0-9]{16}\.(?:jpg|jpeg|png|gif|webp))\)/iu',
            static function (array $matches) use ($requested): string {
                return isset($requested[strtolower((string) $matches[2])]) ? '' : (string) $matches[0];
            },
            $markdown
        );
        if (!is_string($updated)) {
            $errors[] = '画像の掲載設定を反映できませんでした。';
            return $markdown;
        }

        $warnings[] = '選択した画像' . count($requested) . '点は、投稿用Markdownから画像記述を外します。端末に保存されているMarkdownは変更しません。';
        return $updated;
    }

    /**
     * @return string[]
     */
    private function extractImageReferences(string $markdown): array
    {
        $references = [];

        if (preg_match_all('/!\[[^\]\n]*\]\(images\/(tms-[a-f0-9]{16}\.(?:jpg|jpeg|png|gif|webp))\)/iu', $markdown, $matches) >= 1) {
            foreach ($matches[1] as $fileName) {
                $references[] = strtolower((string) $fileName);
            }
        }

        $parsed = $this->frontMatterParser->parse($markdown);
        $metadata = is_array($parsed['metadata'] ?? null) ? $parsed['metadata'] : [];
        $ogpImage = trim((string) ($metadata['image'] ?? ''));
        if (preg_match('/\Aimages\/(tms-[a-f0-9]{16}\.(?:jpg|jpeg|png|gif|webp))\z/i', $ogpImage, $match) === 1) {
            $references[] = strtolower((string) $match[1]);
        }

        return array_values(array_unique($references));
    }

    /**
     * @return string[]
     */
    private function existingEditableImageReferences(array $editable, string $markdown): array
    {
        $references = $this->extractImageReferences((string) ($editable['current_markdown'] ?? ''));
        $sourceFile = (string) ($editable['source_file'] ?? '');
        if ($sourceFile === '' || !is_file($sourceFile)) {
            return $references;
        }

        $contentBase = realpath($this->contentDir);
        if ($contentBase === false) {
            return $references;
        }

        $imageDir = dirname($sourceFile) . DIRECTORY_SEPARATOR . 'images';
        foreach ($this->extractImageReferences($markdown) as $fileName) {
            $candidate = $imageDir . DIRECTORY_SEPARATOR . $fileName;
            if (is_link($candidate)) {
                continue;
            }
            $realPath = realpath($candidate);
            if (
                $realPath !== false
                && is_file($realPath)
                && Security::isPathInside($realPath, $contentBase)
            ) {
                $references[] = $fileName;
            }
        }

        return array_values(array_unique($references));
    }

    private function hasUploadedImages(array $files): bool
    {
        foreach ($this->normalizeUploadedImages($files) as $file) {
            if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function normalizeUploadedImages(array $files): array
    {
        if ($files === []) {
            return [];
        }

        if (is_array($files['name'] ?? null)) {
            $normalized = [];
            foreach ($files['name'] as $index => $name) {
                $normalized[] = [
                    'name' => $name,
                    'type' => $files['type'][$index] ?? '',
                    'tmp_name' => $files['tmp_name'][$index] ?? '',
                    'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $files['size'][$index] ?? 0,
                ];
            }
            return $normalized;
        }

        return [$files];
    }

    private function imageExtensionFromUpload(array $file): string
    {
        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (isset(self::ACCEPTED_IMAGE_EXTENSIONS[$extension])) {
            return self::ACCEPTED_IMAGE_EXTENSIONS[$extension];
        }

        $mimeType = strtolower((string) ($file['type'] ?? ''));
        if ($mimeType === 'image/jpeg') {
            return 'jpg';
        }
        if ($mimeType === 'image/png') {
            return 'png';
        }
        if ($mimeType === 'image/gif') {
            return 'gif';
        }
        if ($mimeType === 'image/webp') {
            return 'webp';
        }

        return '';
    }

    private function withInitialPublishedMetadata(string $markdown): string
    {
        return $this->publisher->withInitialPublishedMetadata($markdown);
    }

    private function isDraftMarkdown(string $markdown): bool
    {
        $parsed = $this->frontMatterParser->parse($markdown);
        $metadata = $this->frontMatterParser->buildPageMetadata($parsed['metadata'], $parsed['body'], 'post.md');
        return !empty($metadata['draft']);
    }

    private function publishedNow(): string
    {
        $timezoneName = (string) ($this->site['timezone'] ?? 'Asia/Tokyo');
        try {
            $timezone = new \DateTimeZone($timezoneName);
        } catch (\Throwable $exception) {
            $timezone = new \DateTimeZone('Asia/Tokyo');
        }

        return (new \DateTimeImmutable('now', $timezone))->format('Y-m-d\\TH:i:sP');
    }

    private function setDraftFalse(string $markdown): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $markdown);
        if (preg_match('/\A---\n(.*?)\n---(?=\n|\z)/s', $normalized, $matches) !== 1) {
            return $normalized;
        }
        $frontMatter = $matches[1];
        if (preg_match('/^draft\s*:/mi', $frontMatter) === 1) {
            $frontMatter = preg_replace('/^([ \t]*draft[ \t]*:).*$/mi', '$1 false', $frontMatter, 1) ?? $frontMatter;
        } else {
            $frontMatter .= ($frontMatter === '' ? '' : "\n") . 'draft: false';
        }
        return "---\n" . $frontMatter . "\n---" . substr($normalized, strlen($matches[0]));
    }

    private function hasSymlinkSegment(string $candidate): bool
    {
        $current = rtrim($this->contentDir, DIRECTORY_SEPARATOR);
        $relative = substr($candidate, strlen($current) + 1);
        foreach (explode(DIRECTORY_SEPARATOR, $relative) as $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($current)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return string[]
     */
    private function managedImageReferences(string $markdown, string $contentPath): array
    {
        try {
            return $this->imageReferenceIndex()->managedReferencesFromMarkdown($markdown, $contentPath);
        } catch (\Throwable $exception) {
            return [];
        }
    }

    private function imageReferenceIndex(): ImageReferenceIndex
    {
        return new ImageReferenceIndex(
            $this->contentDir,
            $this->cacheDir,
            $this->frontMatterParser,
            $this->includeDrafts
        );
    }

    private function titleFromMarkdown(string $markdown, string $contentPath): string
    {
        $parsed = $this->frontMatterParser->parse($markdown);
        $metadata = $this->frontMatterParser->buildPageMetadata($parsed['metadata'], $parsed['body'], $contentPath);
        return (string) ($metadata['title'] ?? '');
    }

    private function normalizeFolder(string $folder, array &$errors): string
    {
        return $this->submissionPreparer->normalizeFolder($folder, $errors);
    }

    private function normalizeFileName(string $fileName, array &$errors): string
    {
        return $this->submissionPreparer->normalizeFileName($fileName, $errors);
    }

    private function urlFromContentPath(string $contentPath): string
    {
        if ($contentPath === 'index.md') {
            return '/';
        }

        if (substr($contentPath, -9) === '/index.md') {
            return '/' . substr($contentPath, 0, -8);
        }

        return '/' . substr($contentPath, 0, -3);
    }

    private function absolutePublicUrl(string $internalUrl): string
    {
        if ($internalUrl === '') {
            $internalUrl = '/';
        }
        if (strpos($internalUrl, '/') !== 0) {
            $internalUrl = '/' . $internalUrl;
        }

        $siteUrl = (string) ($this->site['url'] ?? '');
        $sitePath = parse_url($siteUrl, PHP_URL_PATH);
        if (is_string($sitePath) && trim($sitePath, '/') !== '') {
            return Security::absoluteUrl($siteUrl, $internalUrl);
        }

        return Security::absoluteUrl($siteUrl, Security::publicUrl($internalUrl, $this->publicBasePath()));
    }

    private function attachSocialResult(PostUploadResult $result, string $markdown): PostUploadResult
    {
        if (!$result->ok || $result->isDraft || $result->contentPath === '' || $result->absoluteUrl === '') {
            return $result;
        }

        try {
            $socialImage = $this->socialImageForPublishing($markdown, $result->contentPath);
            $result->socialResult = $this->socialPublishing->publishArticle(
                $result->contentPath,
                $result->absoluteUrl,
                $markdown,
                [
                    'social_image_url' => $socialImage['url'],
                    'social_image_path' => $socialImage['path'],
                ]
            );
        } catch (\Throwable $exception) {
            $result->socialResult = SocialPublishResult::failed(
                'bluesky',
                'provider_error',
                '記事は公開しましたが、Bluesky投稿処理を完了できませんでした。'
            );
        }

        return $result;
    }


    /** @return array{url:string,path:string} */
    private function socialImageForPublishing(string $markdown, string $contentPath): array
    {
        $parsed = $this->frontMatterParser->parse($markdown);
        $metadata = is_array($parsed['metadata'] ?? null) ? $parsed['metadata'] : [];
        $target = trim((string) ($metadata['image'] ?? ''));
        if ($target === '') {
            $siteOgp = $this->siteBrandingAssets->asset('ogp');
            if ($siteOgp !== null) {
                return [
                    'url' => $this->siteBrandingAssets->absoluteUrl(
                        'ogp',
                        (string) ($this->site['url'] ?? ''),
                        $this->publicBasePath()
                    ),
                    'path' => $siteOgp['path'],
                ];
            }

            return ['url' => '', 'path' => ''];
        }

        $page = $this->frontMatterParser->buildPageMetadata(
            $metadata,
            (string) ($parsed['body'] ?? ''),
            $contentPath
        );
        $seo = SeoMetadata::build(
            $page,
            $this->site,
            $this->publicBasePath(),
            null,
            $this->contentDir
        );
        $url = trim((string) ($seo['social_image_url'] ?? ''));

        if (!Security::isSafeRelativePath($target)) {
            return ['url' => $url, 'path' => ''];
        }

        $pageDirectory = dirname(str_replace('\\', '/', $contentPath));
        $base = rtrim($this->contentDir, DIRECTORY_SEPARATOR);
        if ($pageDirectory !== '' && $pageDirectory !== '.') {
            $base .= DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, trim($pageDirectory, '/'));
        }

        $candidate = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $target);
        $realContentDir = realpath($this->contentDir);
        $realCandidate = realpath($candidate);
        if (
            $realContentDir === false ||
            $realCandidate === false ||
            !is_file($realCandidate) ||
            !Security::isPathInside($realCandidate, $realContentDir) ||
            !in_array(strtolower(pathinfo($realCandidate, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)
        ) {
            return ['url' => $url, 'path' => ''];
        }

        return ['url' => $url, 'path' => $realCandidate];
    }

    private function publicBasePath(): string
    {
        $publicBasePath = (string) ($this->site['public_base_path'] ?? '');
        if ($publicBasePath !== '') {
            return $publicBasePath;
        }

        return (string) ($this->site['base_path'] ?? '');
    }

}

## v1.1.18 - Release Candidate

- 標準6テーマのページ・一覧テンプレートを更新ZIPに含め、設置先で欠けている場合に復元します。
- 更新元は正式公開済みのv1.1.17です。

## v1.1.17 - Release Candidate

- Tomos Postのテーマ画面で「新しいテーマを追加」ボタンを明示し、テーマ一覧とZIP登録の表示を整理しました。
- 新規テーマを追加すると使用テーマに切り替わることを確認画面で明示します。選択不可のテーマの理由は折りたたんで確認できます。
- テーマ検証、認証、削除制御、公開サイトの言語設定、記事・サイト固有データの保持は変更しません。
- 更新元は正式公開済みv1.1.16です。本番署名・公開は正式リリース工程で行います。

## v1.1.16

- テーマ一覧、テーマZIPの追加確認、初期セットアップのテーマ選択で、開発者向けの検証警告を非表示にしました。
- 選択できないテーマの理由と、既存テーマを置き換える際の案内は引き続き表示します。
- 検索ページの見出し重複・入力欄の幅・余白を修正しました。PC・スマートフォンで公式テーマの検索表示を改善します。
- 標準6テーマは本体更新で、追加テーマは新版ZIPで更新できます。
- 署名付きTomos Updateの更新元はv1.1.15です。

## v1.1.15

- AlbumとMagazineを追加しました。どちらもテーマZIPをTomos Postから登録できます。
- トップページのテンプレートで、新着記事の画像、タイトル、リンク、日付、抜粋を一覧にできるようになりました。
- 署名付きTomos Updateの更新元はv1.1.14です。

## v1.1.14 - Release Candidate（2026-11-05準備）

### Improved

- Tomos Post「設定 → 連携」の「Obsidian」を「投稿用トークン」に変更しました。
- トークン発行画面・発行後の案内・再発行時の注意を、Tomos Write、Tomos Workspace、Tomos Publisher共通の表現へ整理しました。

### Compatibility / Update

- 正式公開済みv1.1.13からv1.1.14への署名付きTomos Update候補です。
- 既存の投稿用トークン、発行・再発行処理、認証方式、/post/obsidian/、/post/inbox/api/、Bluesky連携は変更しません。
- config.php、記事、画像、利用者追加Theme、認証・運用データは更新時に保持します。
- 本番署名・公開配布物・公式mirror・オンライン更新カタログの切替は正式リリース工程で行います。GitHubへのマージだけでは公開されません。

## v1.1.13 - Release Candidate（2026-11-02準備）

### Fixed

- Bluesky自動投稿文にMarkdown画像のalt文字列が混入する問題を修正しました。
- 冒頭の画像のみの段落と本文の間に空行があっても本文を抽出します。
- 明示的なdescription・social_text、見出し由来のタイトル、記事原稿・画像添付・認証を維持します。
- 記事一覧・SEOの自動概要文にも反映し、派生キャッシュを再生成します。

### Compatibility / Update

- 正式公開済みv1.1.12からv1.1.13への更新候補です。
- 本番署名、公開配布物、更新カタログ切替は正式公開工程で行います。

## v1.1.12 - Release Candidate（2026-10-25準備）

### Security / Improved

- Tomos Postに、管理用合言葉とパスキーの両方式、およびパスキー専用ログインを追加しました。
- パスキー認証でログイン方式と管理用合言葉を変更できます。ログイン画面・セキュリティ画面・復旧画面の操作を整理しました。
- 認証世代と記憶Cookieを結びつけ、方式変更・合言葉変更後の旧ログインを無効化します。
- パスキー専用モードでは、合言葉の直接送信・記憶認証による迂回を拒否し、最後の登録済みパスキーの削除を禁止します。
- 認証を必要とするTomos Update、Tomos Writeとの受け渡し、Bluesky管理、Obsidian投稿APIの動作境界を強化しました。
- 設定一覧ではTomos Update・セキュリティを先頭に配置し、Obsidian投稿用トークンを「連携」に独立させました。

### Compatibility / Update

- 正式公開済みv1.1.11からv1.1.12への更新候補です。GitHubへのマージだけでは公開されません。
- PHP 7.4では従来の合言葉認証を継続します。パスキー機能はPHP 8.0以上・HTTPS等の対応環境で利用します。
- `config.php`、記事、画像、独自Theme、認証情報、運用データを更新パッケージで上書きしません。
- 正式署名・配布ZIP・Tomos Update ZIP・公開サイトのニュースは別工程で準備・検証します。

## v1.1.11 - Release Candidate（2026-10-21準備）

### UI / Improved

- 投稿画面の原稿作成ツール案内を、Tomos Write・Tomos Workspace・Obsidianの3ボタンに統一しました。
- 「公開済み」を「ページ一覧」に改め、「公開済み記事」と「固定ページ」のタブ切り替えを追加しました。
- `index.md`（トップページ）と`about.md`（About）を固定ページタブにまとめ、従来のMarkdownダウンロード・ページ確認を残しました。
- 固定ページにも「Tomos Writeで編集」を設置し、公開済み記事の既存編集連携で更新できるようにしました。
- 公開済み記事タブから固定ページの重複を除き、検索・件数・ページング・公開年も通常記事だけを数えます。

### Compatibility / Update

- Tomos Write通信プロトコル・受け渡しAPI・画像処理・更新競合確認は変更しません。
- v1.1.10からv1.1.11への署名付きTomos Updateを準備します。
- `config.php`、`content/`、uploads、サイト固有Theme、cache/storage/trashなどの運用データを保護します。
- 配布範囲の承認、Release Gate・実ブラウザ試験・正式配布物検証が完了するまでは正式公開しません。

## v1.1.10 - 2026-10-08

### Fixed / Improved

- Tomos Postで画像ごとの「この画像を選ぶ」を追加し、写真のファイル名やデータが変わった場合も対応する画像を指定できます。
- 画像選択をDataTransferに依存しない形に変更し、追加選択した画像を保持します。
- `![写真](<IMG_6286.jpeg>)`などの画像記法を認識し、投稿時に公開用パスへ書き換えます。
- 選択欄が未選択に戻る表示と、画像の照合失敗を成功と表示する問題を修正しました。

### Compatibility / Update

- v1.1.9からv1.1.10へ、署名付きTomos Updateで更新します。
- `config.php`、`content/`、uploads、サイト固有Themeなどの運用データを保持します。

## v1.1.9 - 2026-10-05

### UI / Information Design

- Tomos Postの投稿・下書き・公開済み・設定画面を再構成し、視認性と操作の分かりやすさを改善しました。
- NavigationとGoogle Analyticsの設定を独立画面に整理しました。
- Theme、Bluesky、Security、Passkey、Tomos Update関連画面のUIを共通デザインへ統一しました。
- ローカルSVGアイコン、文字コントラスト、レスポンシブ表示を改善しました。
- 既存機能の追加・仕様変更ではなく、画面構成・情報設計・表示の改善です。

### Compatibility / Update

- v1.1.8からv1.1.9へ、署名付きTomos Updateで更新します。
- 更新時も`config.php`、`content/`、uploads、サイト固有Themeなどの運用データを保持します。

## v1.1.8 - 2026-10-04

### Added / Improved

- Tomos WriteからTomos Postへ、新規Markdown原稿を直接渡して投稿画面へ読み込めるようにしました。
- Tomos WriteとTomos Postが別originでも、opener・origin・source・session・transactionを検証しながら安全にhandoffします。
- 認証が必要な場合も、Tomos Postでログインしたあと同じhandoff sessionへ戻って原稿を受け取れます。
- 新規投稿handoffと既存記事編集handoffを分離し、新規投稿では編集用の`tomos_source_*`情報を除去します。
- Tomos Writeから受け取った原稿であることをTomos Postの投稿画面上部に表示します。
- MarkdownはURLへ含めず、本文サイズは1MiBまでに制限します。最終公開はTomos Postで人間が実行します。

### Compatibility / Update

- v1.1.7からv1.1.8へ、署名付きTomos Updateで更新します。
- 更新時も`config.php`、`content/`、uploads、サイト固有Theme、cache/storage/trashの運用データを保持します。

## v1.1.7 - 2026-10-03

### Fixed

- Bluesky external cardでOGP画像を取得するとき、元画像の取得上限10MBとBlueskyへ添付する画像の上限2MB以下を正しく分けて扱います。元画像取得時に添付画像用の上限を誤って適用し、OGP画像がカードへ添付されない問題を修正しました。
- 記事にFront Matter `image:` がない場合、サイト共通OGP画像をBlueskyカードに使用します。

### Compatibility / Update

- v1.1.6からv1.1.7へ、署名付きTomos Updateで更新します。
- 更新時も`config.php`、`content/`、uploads、サイト固有Theme、cache/storage/trashの運用データを保持します。

# 更新履歴

## v1.1.6 - 2026-10-02

### Added / Improved

- Tomos Postの「サイト設定」から、サイト固有のFaviconと共通OGP画像を変更できるようにしました
- サイト固有画像は `theme-assets/` に保存し、Theme変更・更新後も維持します
- サイト固有画像を解除して、現在のThemeのFavicon・OGP画像へ戻せます
- 記事ごとのFront Matter `image:` は従来どおりサイト共通OGPより優先します
- PNG / JPEG / WebPに対応し、1ファイル10MBまで登録できます

## v1.1.5 - 2026-10-02

### Fixed

- Tomos Workspace本番OriginからInbox APIへ接続できるよう、CORS preflightを許可します
- 既存サイトで古いCORS許可リストが設定されている場合も、公式Workspace Originを利用できます

### Compatibility / Update

- v1.1.4からv1.1.5へのBrowser Updateで反映します
- Tomos Publisher token認証と、既存のTomosサイト設定・記事・画像・Themeを維持します

## v1.1.4 - 2026-10-01

### Improved

- Tomos Postで長辺2,048pxを超えるJPEG・PNG・WebPを端末側で縮小してから送信し、共有ホスティングのPHPメモリ上限に対する画像加工失敗を減らします
- 画像の縮小で画像データが変わった場合も、保存画像名とMarkdown内の参照を一致させます
- 記事画像とBlueskyサムネイルのGDメモリ推定を共通化し、画像寸法・判定・処理結果を保護ログへ記録します
- Bluesky用画像の取得上限を元画像10MB、添付サムネイル2MB以下に分離します

## v1.1.3 - 2026-09-29

### Fixed / Improved

- Bluesky接続開始前にOAuth Metadata/JWKSのstatic backingを自動生成します
- 既存サイトでは必要時のみ安全な`.htaccess` migrationを実行します
- static endpoint準備に失敗した場合はOAuth開始前に停止します

### Compatibility / Update

- `client_id` / `jwks_uri` / `scope` / Bluesky posting仕様は変更しません

## v1.1.2 - 2026-09-27

Bluesky投稿とObsidian Publisher連携を含むv1.1.1の改善に加え、Bluesky投稿文をより自然に扱えるようにしました。

### Fixed / Improved

- `social_text`を引用符付きで指定した場合も、引用符を投稿本文へ含めずにBlueskyへ投稿します
- 日本語、URL、複数ハッシュタグを含む`social_text`の既存投稿処理を維持します
- Browser Updateの更新元をリリース実行時に明示できるようにし、公開済み一般配布版からの差分を誤生成しないようにしました

### Compatibility / Update

- v1.1.0からv1.1.2へのBrowser Updateでは、設定、記事、画像、追加Themeなどの運用データを保護します

## v1.1.1 - 2026-09-27

Bluesky投稿、Obsidianからの公開、PHP 7.4互換性を改善し、Bluesky OAuth公開情報を静的JSONで安全に応答できるようにしました。

### Added / Improved

- Bluesky投稿文の `#Tomos` や `#個人サイト` などをAT Protocolのtag facetとして送信します。UTF-8 byte offsetを使い、tag値に `#` や末尾句読点を含めません
- Obsidian本文内のinline tagを外部公開用に正規化し、Inbox経由の公開・自動公開でも同じ内容を使用します
- Bluesky OAuth MetadataとJWKSについて、既存の `.json.php` URLを維持したまま、明示生成した静的JSONをApache内部rewriteで応答できるようにしました
- 既存サイト向けに、backup・atomic write・rollbackを備えたmanaged block限定の`.htaccess` migrationを提供します

### Fixed

- 数字開始タグ、単独の `#`、本文中の単なる `#` をBluesky tag facetとして誤検出しません
- PHP 7.4で`mixed`実型宣言が名前空間内の型として解釈される問題を修正し、Inbox自動公開を含む対象経路の互換性を維持します

### Compatibility / Update

- static backingは明示的に生成した場合だけ使用し、存在しない場合は従来のPHP endpointへfallbackします
- static JWKSには公開鍵だけを書き出し、秘密鍵・token・session情報を含めません
- v1.0.8からv1.1.1へのBrowser Updateでは、設定、記事、画像、追加Themeなどの運用データを保護します

## v1.1.0 - 2026-09-27

Wiki・百科事典型Themeから利用できる、記事内移動とサイト全体探索のためのCore APIを追加しました。

### Added

- MarkdownのH2〜H4見出しへ安全で一意なHTMLアンカーを付与し、`page.toc`として記事内目次をThemeへ提供します
- サイト全体のタグ名・URL・記事数を構造化した`tag.items`としてThemeへ提供します
- 公開中の全ページを一覧できる`/all/` routeと、Themeから利用できる`nav.all_url`を追加します
- 記事本文から明示的にリンクされた公開内部ページを`page.related_items`としてThemeへ提供します

### Theme developer API

- `page.toc`
- `tag.items`
- `nav.all_url`
- `page.related_items`

### Compatibility / Update

- 既存Themeは新しいContextを使用しない限り表示変更ありません
- 既存の標準Theme・Quiet・Indexとの互換性を維持します
- v1.0.8からv1.1.0へのBrowser Updateでは、設定・記事・画像・追加Themeなどの運用データを更新対象に含めません

## v1.0.8 - 2026-09-23

BlueskyのOGP画像付き投稿を安定化し、記事保存とSocial Publishingを分離しました。高メモリ負荷の画像を含む投稿でも、記事公開を先に確定し、その後の別リクエストでBluesky投稿を行います。

### Fixed / Improved

- Tomos Postの記事保存とBluesky投稿を同一リクエストから分離し、記事保存完了後の新しいリクエストでSocial Publishingを再開するようにしました
- 保存済みMarkdownを読み直してFront Matterの `image:` を解決し、保存済みOGP画像をBluesky external cardへ渡すようにしました
- ローカルOGP JPEGと外部取得JPEGのEXIF Orientation 2〜8をBluesky送信用画像へ反映し、画像の向きが回転したまま投稿される問題を修正しました
- 1.8MB未満のJPEGでもOrientation補正が必要な場合はraw bytesをそのまま送らず、補正済み画像を生成します
- Bluesky用GD画像処理の前に展開後メモリを見積もり、危険な場合は画像なしexternal cardへ安全にフォールバックします
- Social Publishingに失敗しても、すでに保存された記事とMarkdownは維持します
- deferred Social Publishing、Front Matter OGP解決、EXIF Orientation 2〜8、PNG/WebP、大容量JPEG、メモリガードの回帰テストを追加しました

### Compatibility / Update

- v1.0.7からv1.0.8へ、署名付きTomos Updateで更新します
- `config.php`、`content/`、uploads、サイト固有Theme、cache/storage/trashの運用データを保持します
- Blueskyへの画像アップロードに失敗した場合も記事公開を維持し、可能な場合は画像なしカードとして投稿を継続します

## v1.0.7 - 2026-09-21

Tomos Postで、記事Front Matterに指定したローカルOGP画像を投稿時にTomos管理画像へ変換し、記事単位のOGP画像として正しく利用できるようにしました。

### Fixed / Improved

- `image: image/example.jpg` のようなFront Matterのローカル画像指定をTomos Postで検出し、元画像を選択して投稿できるようにしました
- 投稿時だけFront Matterを `image: images/tms-....jpg` へ変換し、元のローカルMarkdownは変更しません
- Tomos PostでFront MatterのOGP画像と本文画像を別々に検出・確認し、それぞれ独立して管理画像へ変換するようにしました
- Obsidianの `![[image.jpg]]` を本文画像として検出し、Front Matterの `image:` と混同しないようにしました
- BlueskyのOGPカード画像は、保存済み記事OGP画像をBlob uploadし、返却Blobをexternal cardの `thumb` に設定する公式フローへ統一しました
- Blueskyの画像上限を超える場合は、記事画像を変更せずBluesky送信用だけ縮小・再圧縮して2MB未満に収めるようにしました
- 記事Front Matterに有効な `image:` がある場合はその記事画像をOGPへ優先し、未指定時はサイト既定OGPを使う既存仕様を維持します
- 外部HTTP/HTTPS画像、サイトルート相対画像、既存のTomos管理画像参照は従来どおり扱います

### Compatibility / Update

- v1.0.6からv1.0.7へ、署名付きTomos Updateで更新します
- `config.php`、`content/`、uploads、サイト固有Theme、cache/storage/trashの運用データを保持します
- Bluesky external cardはBlob upload → external.thumbの公式フローを維持します

## v1.0.6 - 2026-09-21

Blueskyの外部リンクカードへ記事のOGP画像を表示できるようにし、Tomos WorkspaceからInbox APIへ安全に接続するためのCORS対応を正式収録します。

### Added / Improved

- Bluesky投稿のexternal cardで、公開記事に `og:image` がある場合は画像付きカードを表示します
- OGP画像はBlueskyへBlobとしてアップロードし、取得・アップロードできない場合は従来の画像なしカードへ安全にフォールバックします
- Bluesky OAuthに画像Blobアップロード権限を追加します
- Front Matterの `image:` にTomos管理画像を指定した場合も、画像参照index・cleanup・Publisher Inbox受信で管理対象として扱います
- Tomos Workspaceなど許可したブラウザクライアントから `/post/inbox/api/` を利用できるCORS / OPTIONS preflight対応を収録します

### Compatibility / Update

- v1.0.5からv1.0.6へ、署名付きTomos Updateで更新します
- 既存のBluesky接続は従来どおり投稿できますが、画像付きカードを利用するには更新後にBlueskyを一度再接続して新しいBlob権限を取得する必要があります
- OGP画像がない場合、または画像取得・Blob uploadに失敗した場合もTomos記事公開とBlueskyのテキストカード投稿は維持されます
- Workspace向けCORS対応後も従来のTomos Publisher token認証を維持します
- `config.php`、`content/`、uploads、サイト固有Theme、cache/storage/trashの運用データを保持します

## v1.0.5 - 2026-09-19

Tomosの記事をBlueskyへ告知できるSocial Publishingを追加し、Tomos Publisherからの公開結果確認と安全な再送更新に対応しました。

### Added

- Frontmatterの `social` / `social_text` 指定に応じて、Tomos記事公開後にBlueskyへ告知できるようにしました
- Bluesky OAuth接続、投稿文の自動生成・手動指定、external card、投稿履歴、二重投稿防止に対応しました
- Tomos Publisherが送信ごとの `request_id` で公開結果を取得し、Tomos公開・Bluesky投稿・再投稿防止・下書きをNoticeへ表示できるようにしました

### Improved

- Publisherから作成した記事は安全な管理記録に基づいて再送更新し、Publisher管理外の既存記事は自動上書きしないようにしました
- Bluesky連携設定画面をTomos Post共通UIへ統一しました
- Social Publishing失敗時もTomos記事公開を維持する分離構造にしました
- 初期Setupで選べるThemeをTomos本体に同梱する標準Themeだけに限定します

### Compatibility / Update

- v1.0.4からv1.0.5へ、署名付きTomos Updateで更新します
- `config.php`、`content/`、uploads、サイト固有Theme、cache/storage/trashの運用データを保持します
- Markdownを `content/` へ直接配置した場合の自動Social Publishingはv1.0.5では対象外です

## v1.0.4 - 2026-09-18

Tomos PostとTomos Writeの往復編集を安定させ、公開済み記事の画像管理を安全にしました。

### Improved

- Tomos Writeとのhandoffで、ready probe、bounded retry、ACK、transaction ID、重複抑止に対応しました
- Tomos WriteからのMarkdownをdirect importし、1 MiBの自動handoff/import上限をTomos Postと統一しました
- 公開済み記事の編集で既存管理画像を再アップロード不要として扱います
- Markdownから削除された管理画像を、他記事からの参照を確認したうえで安全にcleanupします
- 画像参照indexのwarning、conflict、更新失敗時は既存画像を保持します
- Tomos Write canonical endpoint、exact origin/session/source validation、COOP互換を維持します

### Compatibility / Update

- v1.0.3からv1.0.4へ、署名付きTomos Updateで更新します
- 更新時も`config.php`、`content/`、uploads、サイト固有Theme、cache/storage/trashの運用データを保持します

## v1.0.3 - hotfix candidate

### Fixed / Compatibility

- ThemeのCSS URLに`theme.json`のversionを自動付与し、Theme更新時に古いCSSキャッシュを再利用しないようにしました。
- Theme固有faviconがない場合は、Tomos Coreが所有する公式丸型faviconへフォールバックするようにしました。公式faviconはSHA-256で固定し、favicon URLにもfingerprintを付与します。
- 既存Themeの固有faviconと、サイト設定のTheme assetは引き続き優先して使用します。
- v1.0.2からv1.0.3への署名付きTomos Updateで更新する予定です。

## v1.0.2 - 2026-09-17

### Improved

- Tomos Postの公開済み記事検索で、空白区切りの複数語を使えるようにしました。title、filename、path、search textを横断して全語一致で検索します。
- 新しいTheme ZIPを追加した場合、追加完了後にそのThemeを自動で有効化し、生成済みHTMLキャッシュを更新して公開サイトへ反映するようにしました。
- ユーザーが追加したThemeをTomos Postから削除できるようにしました。同梱6Themeと使用中Themeは削除できません。

### Fixed / Compatibility

- 既存Themeの同一Theme ID・同一version再配置を含む更新で、内部の一時作業領域が残っていると `duplicate_theme` になることがある問題を修正しました。
- 既存ThemeのZIP更新は現在のTheme選択を維持し、更新後の内容をそのまま公開サイトへ反映します。
- トップページの最新記事12件と、セクション一覧30件＋ページングの既存表示契約を回帰テストで固定しました。
- v1.0.1からv1.0.2へ、署名付きTomos Updateで更新します。

## v1.0.1 - 2026-09-16

### Fixed / Compatibility

- 青空文庫式のルビ記法をMarkdown本文で表示できるようにしました。
- v1.0.0からv1.0.1へ、署名付きTomos Updateで更新できます。
- 更新時も保護領域と既存の運用データを維持します。

## v1.0.0 - 2026-09-13

### Stable Release

- v0.9.0で確立した保護領域、Browser Update migration、Distribution境界、Updater仕上げフローをv1.0.0へ引き継ぎました。
- Daily Use UX、Withdraw context retention、認証アクセシビリティ、Reduced Motion、Tomos Messageを含む凍結済みv1.0 scopeを収録しました。
- Human device/browser acceptanceと自動Release Gateを完了した正式版です。

### Compatibility / Update

- v0.9.0からv1.0.0へ、署名付きTomos Updateで更新できます。
- 更新時も`config.php`、`content/`、uploads、カスタムTheme、運用データを保持します。

## v0.7.3 - 2026-09-11

### Fixed / Compatibility

- 一部の設置環境で、公開済み原稿からTomos Writeへ移動できない問題を修正しました。
- v0.7.2からv0.7.3へ、署名付きTomos Updateで更新できます。

## v0.7.2 - 2026-09-11

### Fixed / Security

- サブディレクトリ設置環境でTomos Postの認証後にリダイレクトループする深刻な不具合を修正しました。
- Tomos Postの共通認証境界をApacheのRewrite/Referer推測からPHPへ移し、`post/index.php`が認証境界を所有する構造へ変更しました。
- `post/.htaccess`の認証用Rewriteを廃止し、Browser Update互換のためコメントのみのtombstoneとして残します。

### Fixed / Compatibility

- 認証境界変更後も、公開済み記事からTomos Writeを開き、原稿を渡し、編集後にTomos Postへ戻す既存handoffを維持しました。
- サブディレクトリ設置でPost API、保護preview/download、Passkey、Settings、Theme、Security、Updateの既存経路を維持します。
- v0.7.1からv0.7.2へ、署名付きTomos Updateで更新できます。`config.php`、`content/`、uploads、サイト固有Theme、運用データはCore Updateの更新対象に含めません。

## v0.7.1 - 2026-09-10

### Added / Security

- Tomos Postを開く前に認証画面を表示し、パスキーまたは管理用合言葉で認証してから既存のTomos Postへ進むようにしました。
- 管理用合言葉の30日間の記憶認証を引き続き利用できます。

### Compatibility

- `post/index.php`の既存Tomos Post実装は変更せず、認証境界を`post/auth-gate.php`と`post/.htaccess`で追加しました。
- Browser Updateで認証壁の追加ファイルを配布し、root `.htaccess`は更新対象にしません。
- v0.7.0からv0.7.1へ、署名付きTomos Updateで更新できます。`config.php`、`content/`、uploads、サイト固有Theme、運用データはCore Updateの更新対象に含めません。

## v0.7.0 - 2026-09-10

### Added

- Amazon URLを単独行で記述するとAmazonリンクカードを表示します。Amazonの商品情報取得に失敗した場合は汎用カードへ安全にfallbackします。
- 通常のAmazon URL、`amzn.asia`、`link.amazon`を扱い、記事に記述した元URLを保持します。
- Apple Musicのsong、album、playlistを公式Embedで表示します。
- Spotifyのtrack、album、artist、playlist、episodeを公式Embedで表示します。

### Fixed / Security

- 外部サービスの障害時は通常リンクへ安全にfallbackし、外部URLのcache、HTTP取得安全性、CSPを強化しました。
- description自動生成を修正し、6つの公式Themeで外部リンク表示に対応しました。
- YouTubeの既存Embed機能は維持しています。

### Compatibility

- API keyやcredentialの設定は必要ありません。
- v0.6.8からv0.7.0へ、署名付きTomos Updateで更新できます。`config.php`、`content/`、uploads、サイト固有Theme、運用データはCore Updateの更新対象に含めません。

## v0.6.8 - 2026-09-09

### Fixed

- 公開済み記事をTomos Writeで編集し、Markdownの`folder`を変更してTomos Postへ戻した場合、変更後の保存先フォルダを投稿フォームへ反映するよう修正しました。
- 編集元フォルダは初期値として保持しつつ、Markdown内に有効な`folder`がある場合はその値を優先します。
- 保存先変更時は、元原稿を残して新しい保存先へ投稿することが分かる案内を表示します。

### Compatibility

- Tomos Writeとの既存handoff、承認、origin/source/session検証、ACK確認、自動公開しない仕様は変更ありません。
- v0.6.7からv0.6.8へ、署名付きTomos Updateで更新できます。
- `config.php`、`content/`、uploads、サイト固有Theme、運用データはCore Updateの更新対象に含めません。

## v0.6.7 - 2026-09-06

### Fixed

- v0.6.6で承認後にTomos Writeタブが開かないことがある往路popup regressionを修正しました。
- PR #179で導入した、click user activation中のpopup予約、確認ダイアログ、予約windowのWrite URL遷移の順序へ戻しました。
- v0.6.6で修正したTomos WriteからTomosへ戻る復路receiverは維持しています。

### Security / Compatibility

- 承認、origin/source/session検証、ACK確認、自動公開しない仕様は変更ありません。
- v0.6.6からv0.6.7へ、署名付きTomos Updateで更新できます。`config.php`、`content/`、uploads、サイト固有Theme、運用データはCore Updateの更新対象に含めません。

## v0.6.6 - 2026-09-06

### Fixed

- Tomos WriteからTomosへ戻る際、既存のPublished一覧windowが再利用されると本文受信ACKが返らない問題を修正しました。
- 再利用するTomos windowをTomos Postのupload receiverへ遷移し、receiverの起動確認後に編集済みMarkdownを渡すようにしました。
- v0.6.5で修正したChromeのポップアップ起動問題への対応を維持しています。

### Security / Compatibility

- 承認、origin/source/session検証、ACK確認、自動公開しない仕様は変更ありません。
- 編集途中の内容はブラウザ内に保持され、従来の「Markdownを取得」とMarkdown upload更新も継続して利用できます。
- v0.6.5からv0.6.6へ、署名付きTomos Updateで更新できます。`config.php`、`content/`、uploads、サイト固有Theme、運用データはCore Updateの更新対象に含めません。

## v0.6.5 - 2026-09-06

### Fixed

- 「Tomos Writeで編集」で、Chrome環境により承認後のTomos Write起動がポップアップブロックされる問題を修正しました。
- ポップアップ起動に失敗した場合は、記事本文を送信せず安全に停止するようにしました。

### Compatibility

- v0.6.4で追加したTomos Write編集フローを継続して利用できます。
- 承認、origin/session検証、自動公開しない仕様は変更ありません。
- 従来の「Markdownを取得」とMarkdown upload更新を継続して利用できます。
- Mac Chrome、Mac Safari、iPhone Safariでhandoffを確認しました。

## v0.6.4 - 2026-09-06

### Added

- 公開済み記事の一覧から「Tomos Writeで編集」を利用できるようにしました。
- ブラウザ間のhandoffで編集用MarkdownをTomos Writeへ渡し、「Tomosで更新する」からTomos Postの更新フローへ戻せるようにしました。
- 編集途中の内容をブラウザのlocalStorageへ保持し、再読み込みや再開に対応しました。
- Mac Chrome、Mac Safari、iPhone Safariでテキスト編集、画像追加、Tomosへの返送、更新を確認しました。

### Fixed

- distribution ZIPの内容検査で、`pipefail`と`grep -q`の組み合わせによる誤判定を修正しました。

### Compatibility

- 従来の「Markdownを取得」とMarkdown upload更新を継続して利用できます。
- 既存画像を保持し、新しい画像は既存のTomos Post画像追加フローを利用します。
- Tomos本体へeditorを内蔵せず、記事本文をtomoswords.orgのサーバーへ送信・保存しません。
- v0.6.3からv0.6.4へ、署名付きTomos Updateで更新できます。`config.php`、`content/`、uploads、サイト固有Theme、運用データはCore Updateの更新対象に含めません。

## v0.6.3 - 2026-09-02

### Fixed

- v0.6.1またはv0.6.2からv0.6.3へ、現在の環境に対応した署名付きBrowser Updateを選択できるようにしました。
- 同一バージョンの修復更新を通常更新と分離し、将来の緊急更新を旧クライアントの通常更新経路へ影響させないようにしました。

### Compatibility

- v0.6.1からv0.6.3、およびv0.6.2からv0.6.3へ更新できます。
- `config.php`、`content/`、uploads、サイト固有Theme、運用データはCore Updateの更新対象に含めません。
- Theme Developer Centerの公式サイトproduction公開は、このReleaseには含みません。

## v0.6.2 - 2026-09-01

### Fixed

- v0.6.1以降で追加された`docs/theme/theme-rules.json`が、Distribution ZIPとUpdate ZIPの両方へ確実に含まれるようにし、更新後のruntime整合性を強化しました。
- `allow_theme_scripts`を削除し、CSP生成をfail-closedに整理しました。Google Analytics 4を設定しない場合はscript実行を許可しません。
- Theme rulesの正本をCoreから参照し、canonical SHA-256を比較できるようにしました。
- Reserved URLの現状と実ディレクトリ衝突を回帰fixtureで検証できるようにしました。既存contentとの互換性のため、予約slugの全面禁止は行いません。

### Added

- Theme Specification、ThemeRules、ThemePackagePolicy / ThemeValidator共通rule基盤、Starter Theme source、Theme security rule基盤を追加しました。これらは今後のTheme development foundationです。

### Compatibility

- v0.6.1からv0.6.2へは、通常の署名付きTomos Updateで更新します。`from_version`は`0.6.1`、`version`は`0.6.2`です。
- `config.php`、`content/`、uploads、サイト固有Theme、運用データはCore Updateの更新対象に含めません。
- Theme Developer Centerの公式サイトproduction公開は、このReleaseには含みません。

## v0.6.1 - 2026-08-31

### Fixed

- 日本語などのUTF-8を含む公開URLを一度だけpercent-encodeし、canonical、OGP、sitemap、RSSで同じ正規URLを使うようにしました。
- 404ページではcanonicalと`og:url`を出力しないようにしました。
- mbstringがない環境でもdescriptionのUTF-8文字列を安全に切り詰めます。

### Compatibility

- v0.6.0からv0.6.1へは、通常の署名付きTomos Updateで更新します。`from_version`は`0.6.0`、`version`は`0.6.1`です。
- 既存のURL構造、Markdown、テーマ、設定、content、運用データは変更しません。

## v0.6.0 - 2026-08-31

### Added

- Markdown Compatibility 1.0を追加し、nested list、task list、strikethrough、fenced code language、HTTP(S) autolink、GFM-compatible tableに対応しました。
- SEO Foundation 1.0を追加し、Coreで正規化したtitle、description、canonical、OGP、Twitter Card、sitemap、robotsを出力できるようにしました。
- Themeの`{{{ page.seo_head_html }}}`契約を追加し、同梱6Themeと実運用custom Themeを移行しました。

### Fixed

- bold italicのHTML nestingを修正しました。
- RSS、sitemap、OGP、canonicalで公開URL生成規則を揃えました。
- sitemapの`lastmod`からfilesystem mtime fallbackを除外しました。

### Compatibility

- Tomos Write PreviewとCore公開HTMLのMarkdown意味・構造を整合させました。
- raw HTMLは標準設定で実行・適用しません。
- 既存記事ではnested list、task list、`~~...~~`、bare URL、language fenced codeの表示が変わる可能性があります。重大な既存記事破壊は確認されていません。
- v0.5.3からv0.6.0へは、通常の署名付きTomos Updateで更新します。`from_version`は`0.5.3`、`version`は`0.6.0`です。
- `config.php`、`content/`、サイト固有Theme、運用データはCore Updateの更新対象に含めません。

## v0.5.3 - 2026-08-30

### Added

- Tomos Publisher 0.2.4からの画像付き投稿を非公開stagingで受信し、全画像の受信完了後に既存の投稿処理へ引き渡すフローを追加しました。
- 自動公開に失敗したPublisher画像付き投稿を通常のTomos Post下書きへ変換し、「下書き」から確認・公開・削除できるようにしました。
- Publisher由来の未変更な失敗下書きを、完全な再送時に安全に置き換える復旧処理を追加しました。

### Fixed

- Publisherの画像chunk送信がTomos Coreで完結できず、Markdownだけが内部保存領域に残る問題を修正しました。
- PHP 8.5でdeprecatedとなった`imagedestroy()`の呼び出しを整理し、PHP 7.4以下のresourceだけを明示解放するようにしました。
- PHP 8.5でdeprecatedとなった`curl_close()`をPHP 8.5では実行しないようにしました。

### Compatibility

- PHP compatibility matrixへPHP 8.5を追加し、PHP 7.4 / 8.0 / 8.2 / 8.5をCI対象としました。
- CIへGDを追加し、`E_ALL`でのImageProcessor互換性テストを追加しました。
- v0.5.2からv0.5.3へは、通常の署名付きTomos Updateで更新します。`from_version`は`0.5.2`、`version`は`0.5.3`です。
- `config.php`、`content/`、サイト固有Theme、運用データは更新対象に含めません。

## v0.5.2 - 2026-08-30

### Fixed

- Obsidian Inboxから公開済み記事を同じ保存先・同じファイル名で再送した場合、同一内容は重複原稿として安全に整理できるようにしました。
- 内容が異なる再送は自動上書きせず、既存の競合確認・更新フローへ接続するようにしました。
- 更新承認時は再送Markdownの`date`を反映し、既存記事の初回公開日時を示す`published`を維持します。
- 保存先folderが異なる同名ファイルを別記事として判定するようにしました。

### Compatibility

- v0.5.1からv0.5.2へは、通常の署名付きTomos Updateで更新できます。`from_version`は`0.5.1`、`version`は`0.5.2`です。
- v0.4.0からは、v0.5.0、v0.5.1を経由してv0.5.2へ更新します。
- `config.php`、`content/`、サイト固有Theme、運用データは更新対象に含めません。

## v0.4.0 - 2026-08-29

### Added

- Theme Platform v1拡張を完成させ、テーマ設定、ナビゲーション、News、サイト固有資産の責務境界を整理しました。
- Navigation Settings v1に対応し、auto/manual切替、manual順序、label上書き、hidden設定を利用できるようにしました。
- Tomos PostのSite SettingsへNavigation Settings UI v1を追加しました。既存の認証、CSRF、UpdateLock境界を維持したまま、既存のHero、News、Design、Folders等の設定を保持します。
- 同一テーマIDのTheme ZIPを安全に反復更新できるようにしました。same-versionおよびhigher-version更新、active themeの選択維持、directory単位の置換、削除済みファイルのcleanup、失敗時rollbackに対応します。
- downgradeは拒否し、サイト固有の`theme-settings.php`、`theme-assets/`、`content/`、`config.php`をTheme ZIP更新の対象外として保持します。
- `tomos-lab`商用Themeの制作工程と、同一version反復更新を含むPhase 6 / Gate 6検証を追加しました。

### Compatibility

- v0.3.1からv0.4.0へは、通常の署名付きTomos Updateで更新できます。`from_version`は`0.3.1`、`version`は`0.4.0`です。
- v0.3.1の認証導線改善を継承し、サブディレクトリ設置でのTomos Post認証引き継ぎを維持します。
- `config.php`、`content/`、サイト固有Theme、運用データはCore Updateの更新対象に含めません。

### Scope

- 本節はv0.4.0 RC準備時点の変更を整理したものです。正式Release、Browser Update公開、Installer公開、mirror同期、公式サイトdeployは別工程です。
- Issue #90およびIssue #95由来のOPEN PR変更は含みません。

## v0.3.1 - 2026-08-23

### Fixed

- 新規インストール直後などRemember認証Cookieがまだないブラウザで、Tomos Postから「テーマ」「サイト設定」を開くと投稿画面へ戻されることがある問題を修正しました。
- PHP session cookieのPathをTomos Post配下へ明示し、サブディレクトリ設置でも投稿画面で成立した認証状態を設定・テーマ画面へ引き継げるようにしました。

### Compatibility

- v0.3.0の機能仕様、Markdown、テーマ、URL構造は変更しません。
- Phase 6以降の未リリースTheme Platform機能は含みません。

## v0.3.0 - 2026-08-21

### Added

- サイトの既定言語設定に対応しました。
- Markdownのfrontmatterでページごとの `language` を指定できるようにしました。
- `page.language` をTheme contextとして提供します。
- BCP 47形式に沿った言語タグの検証に対応しました。
- SetupとTomos Postのサイト設定から言語を変更できるようにしました。
- 同一サイト内で異なる言語のMarkdownページを共存できるようにしました。

### Changed

- 標準テーマが `<html lang="{{ page.language }}">` を出力します。
- 標準6テーマを1.3.0世代へ更新しました。
- `language` 未指定のページはサイトの既定言語を継承します。

### Compatibility

- 既存サイトの既定言語は `ja` です。
- 既存Markdownの変更やmigrationは必要ありません。
- URL構造は変更しません。
- RSSはサイト単位の言語を維持します。

### Not included

- 自動翻訳・翻訳API
- 翻訳workflow・翻訳関係管理
- 自動hreflang生成

## v0.2.0 - 2026-08-20

### Theme Platform v1

- `theme.json` の `requires_tomos` による最低Tomos versionの宣言に対応しました。
- ThemeSettings、theme-assets、structured Home News API、Virtual Folder Indexを公開契約として整理しました。
- Theme Platformのtemplate contextを整備しました。
- 標準6テーマを1.2.0世代へ整理しました。

### runtime / freshness

- metadata freshnessを改善しました。
- HTML cache freshnessを改善しました。
- dated filenameからの日付fallbackに対応しました。
- Virtual Folderのfreshness関連処理を改善しました。

### safety / responsibility boundary

- `theme-settings.php` にself-guardを導入しました。
- `.htaccess` はdefense in depthとして維持します。
- Tomos Updateはroot `.htaccess`を更新しません。
- ThemeSettingsへsecretsを保存しない責務を明確化しました。

### compatibility

- `requires_tomos` 未指定themeは従来どおり互換扱いです。
- v0.2.0の新APIを必須利用するthemeは最低Tomos versionを指定できます。
- theme versionとTomos core versionは独立して管理します。

## v0.1.0-beta.1 - 2026-08-17

### 概要

- alpha最終版のシステム整合性監査を完了し、最初のbeta版へ移行します。
- 新機能追加より、投稿・設定・索引・cache・Update・Passkeyの整合性とfailure時rollbackの確認を優先しました。
- alpha.19 → beta.1は通常の署名済みUpdate経路を使用します。

### 信頼性・安全性

- PostのMarkdownと管理画像のtransaction境界を揃え、途中失敗時のrollbackを強化しました。
- metadata aliasとHTML cacheで世代不一致を検出し、不整合なderived stateを利用しないようにしました。
- `config.php` の同時更新をlockとcompare-and-swapで保護しました。
- Passkey credentialの利用回数更新を直列化し、`sign_count`等の後退を防止しました。
- Update、Updater self-update、Theme、Post、Configへfailure injection回帰を追加しました。
- derived index/cacheの固定temporary pathを整理しました。

### 改善

- 画像加工が安全側へフォールバックして元画像保存に成功した場合、GDやメモリ判定等の内部事情を利用者向け警告として表示しないようにしました。
- EXIF向き補正不可など利用者に意味のある警告と、画像保存失敗のエラーは維持します。

## v0.1.0-alpha.19 - 2026-08-16

### 概要

- alpha.18で導入した公式オンライン更新経路を開始するための最小リリースです。
- Tomos本体のruntime差分は `VERSION` のみです。
- alpha.18 → alpha.19は、`from_version`を厳密に確認する通常Updateです。
- 手動の署名済みUpdate ZIPも正式な更新経路として維持します。
- alpha.17 → alpha.18で必要だったUpdater finalizeは、alpha.18 → alpha.19では不要です。

## v0.1.0-alpha.18 - 2026-08-16

### 追加

- Tomos Updateから公式catalogを確認するオンライン更新機能を追加しました。
- `UpdatePackageDownloader` と `UpdateReleaseProvider` を追加しました。
- オンライン更新と手動Update ZIPを同じ `UpdateService` へ統合しました。

### 安全性・更新方式

- Update ZIPの `from_version` を現在の `VERSION` と厳密に照合します。
- 更新は1バージョンずつ行い、自動多段更新は行いません。
- alpha.17 → alpha.18だけは、旧Updaterから新Updaterへ移行する一回限りのlegacy bridgeを使用します。
- `update/index.php` と `core/UpdateService.php` はUpdater bundleとしてatomicにfinalizeします。

## v0.1.0-alpha.17 - 2026-08-14

### 追加

- 1ファイルインストーラーを追加しました。`install.php` をサーバーへ設置し、ブラウザからTomos本体を導入できます。
- インストーラーが配布先から対象versionのmanifest、署名、ZIPを取得し、検証後にTomosを配置する仕組みを追加しました。

### 改善

- 初回セットアップ時に、アクセス中のURLから `site_url` と `base_path` を自動判定するようにしました。通常はURLや設置パスを手入力する必要がありません。
- Installer用Release候補を一定の手順で生成・検証できるビルド処理を追加しました。

### 安全性・信頼性

- manifest署名、SHA-256、ZIP内容を配置前に検証し、検証に失敗した配布物を展開しません。
- 検証済みファイルをhidden stagingへ展開してから配置し、途中失敗時は既存状態を保つか復元するようにしました。
- Installer公開用のversioned assetとlatest pointerを分離し、検証済みversionだけを最新として案内できる配布構成にしました。
- 既存の通常配布ZIP、Tomos Update、Tomos Postの利用方法は変更しません。

## v0.1.0-alpha.16 - 2026-08-13

### 追加

- Tomos Postに下書き管理を追加しました。Inboxおよびcontent内の下書きを一覧から確認し、プレビュー、Markdown取得、公開、削除ができます。
- 公開済み投稿管理を追加しました。公開済み記事を一覧表示し、検索、年別絞り込み、Markdown取得、公開ページ確認、取り下げができます。

### 改善

- Tomos Postの管理画面を「投稿」「下書き」「公開済み」「設定」の4区分へ整理しました。
- 数千件規模の記事でも公開済み投稿を探しやすいよう、ページングと検索を追加しました。
- 従来の編集用Markdown検索、手動取り下げ、ゴミ箱を高度な操作へ整理しました。
- 標準テーマの記事ページでdescriptionが本文上部へ重複表示されないようにしました。

### 互換性・安全性

- Markdownを正本とする既存仕様は変更しません。
- Tomos Postに本文編集機能やDBは追加していません。
- 公開済み投稿の取り下げは既存の取り下げ処理を利用し、Markdownは `trash/content/` へ移動します。
- 他の記事から参照されている画像は削除しない既存仕様を維持します。
- 既存の編集用Markdown取得等の内部処理は維持します。

## v0.1.0-alpha.15 - 2026-08-12

### 追加

- 外部MarkdownクライアントからTomos Inboxへ送信できるHTTPS APIを追加しました。
- Tomos Postから外部投稿用トークンを発行できるようにしました。
- `draft` の指定に応じて、Inbox保持または自動公開するフローを追加しました。

### 改善

- Inboxから手動公開するとき、`draft: true` を公開状態へ変更するようにしました。
- 初回公開時に `date` が空欄または未指定の場合、サイトのタイムゾーンに基づく公開日を補完するようにしました。
- 通常投稿、Inbox、外部投稿が共通の投稿処理を利用するよう内部構造を整理しました。

### 互換性

- 既存記事の `date` と `published` は変更しません。
- `draft: true` の原稿を自動公開しません。
- Obsidian連携はTomos本体の受信機能を利用する別配布のプラグインです。

## v0.1.0-alpha.14 - 2026-08-09

### 改善

- 同じ日に複数の記事を投稿した場合、実際の投稿順に新しい記事が上へ表示されるようにしました。
- 初回公開時刻を `published` として記録し、同一公開日内の記事順を安定して判定できるようにしました。
- 記事一覧の並び順を、公開日、初回公開時刻、パスによる共通ルールへ統一しました。
- folder一覧、トップページ、テーマの記事一覧、タグ一覧、RSSで同じ記事順を使用するようにしました。

### 互換性・信頼性

- 既存記事には `published` を一括追加せず、これまでの記事をそのまま表示できる後方互換を維持しました。
- 公開済み記事を編集しても、初回公開時刻は変更せず、同日内の記事順が入れ替わらないようにしました。
- 不正または空の `published` は未設定相当として扱い、記事一覧全体の生成を停止しないようにしました。
- `filemtime` および `updated` は投稿順の判定には使用しません。

## v0.1.0-alpha.13.1 - 2026-08-08

v0.1.0-alpha.13の修正版です。

### 修正

- Tomos Postのセキュリティ画面とパスキー管理画面で、未認証時に管理用合言葉で認証した後も同じ画面に留まり、そのままパスキーの追加・管理へ進めるようにしました。
- 通常のセキュリティUIからRP IDの表示を削除しました。
- パスキー環境の判定時にWebAuthn runtimeを必要に応じて読み込み、個別画面でruntimeが未読込の場合でも正しく判定できるようにしました。

## v0.1.0-alpha.13 - 2026-08-08

### 追加

- Tomos PostにWebAuthnパスキー認証を追加しました。管理用合言葉認証は従来どおり利用できます。
- 複数のパスキーを登録・名称変更・個別削除できる「セキュリティ」画面を追加しました。
- 登録済みパスキーで本人確認し、管理用合言葉を再設定できるようにしました。
- パスキー未登録かつ管理用合言葉を忘れた場合に、サーバー所有確認から最初のパスキーを登録して復旧できる経路を追加しました。

### 改善

- Tomos Postのナビゲーションに「セキュリティ」を追加し、パスキー認証と合言葉復旧の入口を整理しました。
- パスキー機能はPHP 8.0以上、OpenSSL、mbstring、HTTPS等の利用条件を満たす場合だけ有効化し、条件を満たさない環境では管理用合言葉認証へフォールバックします。
- パスキーcredentialを `storage/security/passkeys/` に永続保存し、Tomos Updateの更新対象から分離しました。

### 配布・互換性

- `lbuchs/WebAuthn` v2.2.0をWebAuthn runtimeとして採用しました。
- 利用者がComposerを実行しなくても利用できるよう、WebAuthn runtimeをTomosの通常配布ZIPとUpdate ZIPへ同梱する構成にしました。
- PHP 7.4では既存Tomos Postを維持し、PHP 8.0 / 8.2ではパスキー機能を含む互換CIを追加しました。
- Update後の必須ファイル検査へパスキー実装とWebAuthn runtimeを追加しました。

### セキュリティ

- WebAuthn challengeを短時間・一回限りでセッション管理し、RP IDとOriginを厳密に検証します。
- パスキー登録、管理、合言葉再設定、サーバー復旧の状態変更操作をCSRF保護します。
- 管理用合言葉の再設定時に、既存の記憶認証トークンをすべて失効するようにしました。
- サーバー所有確認用の復旧ファイルはランダム名とし、照合成功後に削除できない場合は復旧を継続しません。

## v0.1.0-alpha.12 - 2026-08-07

### 追加

- Tomos Postのテーマ管理画面から、外部配布テーマのZIPを新しいテーマとして追加できるようにしました。
- ZIPの検査結果を確認してから確定追加する二段階フローを追加しました。

### 改善

- Finderで作成したZIPに含まれる `__MACOSX`、`.DS_Store`、`._*` を、テーマ内容へ展開せず安全に無視するようにしました。
- テーマとして動作するための必須ファイルを5件に整理し、`preview.png`、`README.md`、`LICENSE` は推奨ファイルとして扱うようにしました。
- テーマ追加後は自動的に有効化せず、既存のテーマ切り替え確認画面から選択する流れを維持しました。

### セキュリティ

- テーマZIPを展開前に検査し、危険なパス、PHP、JavaScript、シンボリックリンク、特殊ファイル、未許可ファイルを拒否します。
- 検査済みファイルだけを一時領域へ個別展開し、hidden stagingで再検証してから新規テーマとして配置します。
- 既存テーマと同じテーマIDは上書きせず拒否し、失敗時は既存テーマを変更しません。

## v0.1.0-alpha.11 - 2026-08-06

### 追加

- Tomos Postの管理用合言葉を、合言葉そのものを保存せず、このブラウザで30日間省略できる記憶認証を追加しました。
- PHPセッション、記憶Cookie、対応するサーバー側トークンを削除する「このブラウザの認証を解除」を追加しました。
- 投稿操作ごとの `submission_id` とサーバー側完了記録を使い、同一投稿の二重保存を防止するようにしました。

### 改善

- 同一IPの全投稿に適用していた30秒間隔制限を廃止し、異なる記事を続けて投稿できるようにしました。
- 完了した投稿の `submission_id` は24時間再利用を拒否し、保持期間の終了後に完了記録とロックファイルを整理するようにしました。
- 合言葉の認証状態を、Tomos Post内の投稿、サイト設定、テーマ設定、Update関連画面などで共有するようにしました。
- 合言葉失敗の制限と投稿の二重実行防止を、それぞれ `PostRateLimiter` と `PostSubmissionGuard` に分離しました。
- 投稿ボタンを押した後は処理完了までボタンを無効化し、投稿中であることを表示するようにしました。

### セキュリティ

- 記憶認証ではブラウザに生のランダムトークンだけを保存し、サーバーの `cache/security/post-auth/` にはSHA-256ハッシュと作成・期限時刻だけを保存します。
- 合言葉の再発行時に、既存の記憶認証トークンをすべて無効化するようにしました。
- 10分間に合言葉を5回誤ると15分間停止するIP単位の制限と、合言葉再発行の連続実行制限は維持しています。

## v0.1.0-alpha.10 - 2026-08-02

### 追加

- 署名済みUpdate ZIPで受け取った `update/index.php` を、通常Update完了後にTomos Postの専用画面から明示的に反映できるようにしました。

### 改善

- 仮想フォルダーの記事一覧でも、テーマの `list.html` を使用するようにしました。
- テーマ選択画面にテーマの表示名と検証警告を表示するようにしました。
- テーマで必要な画像が不足している場合は、標準テーマの画像を使用して表示を継続するようにしました。
- 同梱テーマの表示名を統一しました。

### 修正

- Tomos Postの投稿・更新完了画面で、ダウンロード操作の表示が崩れる問題を修正しました。

### 信頼性

- 通常配布とUpdate ZIPの生成時に、必要なファイルが揃っていることを共通の必須ファイル一覧で検査するようにしました。
- Update適用後に必須ファイルの欠落を検出した場合は、更新前の状態へ自動復元するようにしました。
- `update/index.php` の自己更新時に、署名対象の待機ファイルとメタ情報、専用バックアップ、置換後検証、失敗時の復元、成功記録を使用するようにしました。

## v0.1.0-alpha.9 - 2026-07-29

### 修正

- 既存原稿をTomos Writeで開いた際に、相対指定された既存画像を正しくプレビューできない問題を修正しました。

## v0.1.0-alpha.8 - 2026-07-28

### 追加

- Tomos Postの記事管理から、公開記事、下書き、固定ページを検索できるようになりました。
- 既存原稿をTomos Writeで編集するためのMarkdownダウンロードに対応しました。
- 編集済みMarkdownを元の原稿へ再投稿できるようになりました。
- 公開記事の更新、下書き保存、下書きからの公開に対応しました。
- 元原稿のSHA-256を使った競合確認に対応しました。

### 改善

- Tomos Writeで、既存原稿の相対画像をプレビューできるようになりました。
- 保存先を変更した場合は、元原稿を残して新しい記事として投稿するようにしました。
- 下書き保存後の画面には、公開URLと公開ページ確認ボタンを表示しないようにしました。

## v0.1.0-alpha.7 - 2026-07-26

### 追加

- Tomos Postに「サイト設定」画面を追加しました。
- サイト名、サイト説明、タイムゾーンをブラウザから変更できるようになりました。
- RSSの有効・無効と対象パスを変更できるようになりました。
- Sitemapの有効・無効を変更できるようになりました。
- サイト設定画面からGA4設定とテーマ変更へ移動できるようになりました。

### 改善

- RSSを無効にした場合、標準テーマのRSSリンクとRSS discovery linkを表示しないようにしました。
- サイト設定の保存時に、対象外の `config.php` 設定を維持するようにしました。

## v0.1.0-alpha.6 - 2026-07-26

### 変更

- Tomos Updateを今後も安定して提供するため、署名確認に使用する信頼点を更新しました。
- 既存環境では、alpha.6への更新のみ手動操作が必要です。
- alpha.6への移行後は、新しい信頼点を使ってTomos Updateを利用できます。

### ドキュメント

- 既存利用者向けの手動移行手順を追加しました。
- 新しい公開鍵のフィンガープリント確認方法を追加しました。

## v0.1.0-alpha.5 - 2026-07-24

### 修正

- 初期サンプルの「このサイトについて」リンクが、存在する `content/about.md` ではなく `/about/` を指して404になる問題を修正。

### ドキュメント

- 単体ページとフォルダページで、URL末尾のスラッシュの有無に意味があることを記事作成ガイドへ追記。

## v0.1.0-alpha.4 - 2026-07-23

### 追加

- 管理画面から署名済み更新ZIPをアップロードし、Tomos本体を更新する「Tomos Update」を追加。
- 更新前後のバージョン、更新対象ファイル、標準テーマ変更の有無を実行前に確認できる画面を追加。
- 更新対象ファイルだけを保存するバックアップ、更新結果ログ、更新失敗時の自動復元を追加。

### セキュリティ

- manifest署名、各ファイルのSHA-256、製品名、バージョン条件、許可パス、書き込み権限を更新前に検証。
- Zip Slip、シンボリックリンク、重複パス、過大なファイル数・展開容量、manifestにないファイルを拒否。
- `config.php`、記事、画像、キャッシュ、運用データ、独自テーマを更新対象から除外。
- 更新中の多重実行をロックし、Tomos Postの変更処理も更新完了まで停止。

### ドキュメント

- Tomos Updateの利用方法と、`v0.1.0-alpha.3` からの一度限りの手動導入手順を追加。

## v0.1.0-alpha.3 - 2026-07-22

### 追加

- Tomos Postから、公開中の `index.md` と `about.md` の最新版を管理用合言葉で認証してダウンロードできる機能を追加。
- 既存のMarkdown・画像投稿機能を使い、FTP/SFTPを使わずにトップページとAboutページを継続更新できる導線を追加。

### 変更

- Tomos Postの上部操作を「投稿」「記事管理」「サイト設定」に整理。
- `index.md` と `about.md` は保存先指定にかかわらず `content/` 直下へ保存し、別名投稿、取り下げ、完全削除の対象外に変更。

### 修正

- 画像を6枚以上選択した場合に、最大5枚であることを明示するメッセージを表示。

## v0.1.0-alpha.2 - 2026-07-22

### 追加

- フォルダー直下の公開記事一覧を1ページ30件に分け、前後・ページ番号で移動できるページング機能をcoreに追加。
- 全同梱テーマでフォルダー記事一覧とページングの表示に対応。
- 大量記事時のHTML量を抑えるため、ナビゲーション内の子ページを1フォルダー30件までに制限し、ページング一覧への「すべて見る」導線を追加。

### 修正

- 数字だけの第1階層フォルダー名があると、PHP 8でプライマリナビゲーション生成時に型エラーになる不具合を修正。
- サブディレクトリ設置時、Tomos Postの投稿完了画面に表示する公開URLへ設置パスが二重に付加される不具合を修正。
- 日本語の濁点表現だけがNFC/NFD形式で異なる同名ファイルをTomos Postが別ファイルとして扱い、更新確認なしで二重公開する不具合を修正。
- 公開サイト用・試作用テーマと草稿ドキュメントが配布Zipへ混入しないよう、配布ビルドの除外確認を追加。

## v0.1.0-alpha.1 - 2026-07-20

### 修正

- Tomos Postで既存ページの競合を検出した直後でも、更新または別名投稿の確認操作を続行できるように修正。合言葉の連続失敗による一時停止は維持。

### ドキュメント

- 既存設置環境のデータを保持する、バージョン別の差分更新ガイドを追加。

## v0.1.0-alpha

初期アルファ版のリリース候補。

### 追加

- Google Analytics 4の測定IDを任意設定できる機能
- GA4未設定時はGoogleタグを出力しない公開ページ共通処理
- 全同梱テーマでのGA4共通出力

- Tomos Postで画像を1枚ずつ順番にアップロードするセッション処理（再試行、キャンセル、環境に応じた上限、全画像の完了後に公開）
- サーバーの現在のリクエスト上限を超える画像に対応する、チャンクサイズ自動調整アップロード
- Markdown段落内の単一改行を保持
- 画像の拡張子と実際のデータ形式が一致しない場合の明確な検証メッセージ
- JPEGのEXIF Orientation 1〜8を補正（IFD0フォールバック、反転を伴う回転方向の修正、診断情報を含む）
- 既存設置環境を安全に更新する案内を含む、Phase 9の配布物・ドキュメント監査
- Phase 9の実環境統合・回帰確認を完了し、リリース可能との最終判断を実施
- フォルダーの`index.md`がなくても公開中の子記事がある場合に、仮想フォルダーの索引ページを生成
- tomos-minimalのページテンプレートにフォルダー内の記事一覧を追加

- Markdownファイルをもとにしたページ表示
- フロントマター対応
- 下書きを公開対象から除外
- メタデータ索引の生成
- ナビゲーションとパンくずリスト
- フォルダーとページの一覧
- Wikiリンク
- 画像の埋め込み
- タグ
- 検索
- RSSとサイトマップ
- セットアップ画面
- セットアップ保護
- テーマ検証
- faviconとOGP対応
- インストール手順書
- 配布用buildフォルダーの生成

### 既知の制限

- HTMLキャッシュは未実装。
- Web上でのMarkdown編集は未実装。
- 画像アップロードは未実装。
- ログイン画面と管理画面は未実装。
- 配布用ZIPの生成は未実装。

### 修正

- テーマ表示後も仮想フォルダーのページ種別とcontent基準のフォルダーパスを保持し、フォルダー内の記事一覧が表示されるように修正
- フォルダー内の記事一覧を直下の記事だけに限定
- tomos-90sのタグ一覧から意図しない箇条書き記号を除去し、スタイルシートURLを更新

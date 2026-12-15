<?php

declare(strict_types=1);

namespace Tomos;

require_once __DIR__ . '/MembersAccessPolicy.php';
require_once __DIR__ . '/MembersSession.php';

final class SiteSettingsConfigWriter
{
    public static function update(array $currentConfig, array $input): array
    {
        $inputErrors = self::stringInputErrors($input);
        if ($inputErrors !== []) {
            return [$currentConfig, $inputErrors];
        }

        [$settings, $errors] = ConfigWriter::validateSiteSettings($input);
        [$rssEnabled, $rssErrors] = self::checkboxValue($input, 'feature_rss', 'RSS');
        [$sitemapEnabled, $sitemapErrors] = self::checkboxValue($input, 'feature_sitemap', 'Sitemap');
        $errors = array_merge($errors, $rssErrors, $sitemapErrors);
        $currentMembers = is_array($currentConfig['members'] ?? null) ? $currentConfig['members'] : [];
        $visibilityInput = $input['members_site_visibility'] ?? ($currentMembers['site_visibility'] ?? MembersAccessPolicy::PUBLIC);
        $ownerInput = $input['members_owner_did'] ?? ($currentMembers['owner_did'] ?? '');
        $membersVisibility = is_string($visibilityInput) ? MembersAccessPolicy::normalize($visibilityInput) : null;
        $ownerDid = is_string($ownerInput) ? trim($ownerInput) : '';
        if ($membersVisibility === null) {
            $errors[] = 'サイトの公開範囲を選択してください。';
            $membersVisibility = MembersAccessPolicy::MUTUAL;
        }
        if (!is_string($ownerInput) || ($ownerDid !== '' && !MembersSession::validDid($ownerDid))) {
            $errors[] = '判定対象Bluesky DIDを確認してください。';
        }
        if ($membersVisibility !== MembersAccessPolicy::PUBLIC && $ownerDid === '') {
            $errors[] = '限定公開を使うには判定対象のBluesky DIDが必要です。';
        }

        if ($errors !== []) {
            return [$currentConfig, $errors];
        }

        $newConfig = $currentConfig;
        if (!isset($newConfig['site']) || !is_array($newConfig['site'])) {
            $newConfig['site'] = [];
        }
        if (!isset($newConfig['features']) || !is_array($newConfig['features'])) {
            $newConfig['features'] = [];
        }
        if (!isset($newConfig['feed']) || !is_array($newConfig['feed'])) {
            $newConfig['feed'] = [];
        }

        $newConfig['site']['name'] = $settings['site_name'];
        $newConfig['site']['description'] = $settings['site_description'];
        $newConfig['site']['language'] = $settings['language'];
        $newConfig['site']['timezone'] = $settings['timezone'];
        $newConfig['features']['rss'] = $rssEnabled;
        $newConfig['features']['sitemap'] = $sitemapEnabled;
        $newConfig['feed']['path_prefix'] = $settings['rss_path_prefix'];
        $newConfig['members'] = array_merge($currentMembers, ['site_visibility' => $membersVisibility, 'owner_did' => $ownerDid]);

        return [ConfigWriter::expectUnchangedSource($currentConfig, $newConfig), []];
    }

    private static function stringInputErrors(array $input): array
    {
        $errors = [];
        foreach ([
            'site_name' => 'サイト名',
            'site_description' => 'サイト説明',
            'language' => 'サイトの言語',
            'language_custom' => 'カスタム言語コード',
            'timezone' => 'タイムゾーン',
            'rss_path_prefix' => 'RSS対象パス',
            'members_site_visibility' => 'サイトの公開範囲',
            'members_owner_did' => '判定対象Bluesky DID',
        ] as $key => $label) {
            if (isset($input[$key]) && !is_string($input[$key])) {
                $errors[] = $label . 'の入力値が正しくありません。';
            }
        }

        return $errors;
    }

    private static function checkboxValue(array $input, string $key, string $label): array
    {
        if (!array_key_exists($key, $input)) {
            return [false, []];
        }

        if (!is_string($input[$key]) || $input[$key] !== '1') {
            return [false, [$label . 'の設定値が正しくありません。']];
        }

        return [true, []];
    }
}

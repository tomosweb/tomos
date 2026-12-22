<?php

declare(strict_types=1);

namespace Tomos;

require_once __DIR__ . '/MembersAccessPolicy.php';
require_once __DIR__ . '/MembersSession.php';
require_once __DIR__ . '/BlueskyIdentityResolver.php';

final class SiteSettingsConfigWriter
{
    public static function update(array $currentConfig, array $input, ?callable $resolveOwner = null): array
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
        $membersVisibility = is_string($visibilityInput) ? MembersAccessPolicy::normalize($visibilityInput) : null;
        if ($membersVisibility === null) {
            $errors[] = 'サイトの公開範囲を選択してください。';
            $membersVisibility = MembersAccessPolicy::MUTUAL;
        }
        if ($errors !== []) {
            return [$currentConfig, $errors];
        }
        [$ownerDid, $ownerHandle, $ownerErrors] = self::ownerAccount($currentMembers, $input, $resolveOwner);
        $errors = array_merge($errors, $ownerErrors);
        if ($membersVisibility !== MembersAccessPolicy::PUBLIC && $ownerDid === '' && $ownerErrors === []) {
            $errors[] = '限定公開を使うにはBlueskyアカウントの設定が必要です。';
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
        $newConfig['members'] = array_merge($currentMembers, ['site_visibility' => $membersVisibility, 'owner_did' => $ownerDid, 'owner_handle' => $ownerHandle]);

        return [ConfigWriter::expectUnchangedSource($currentConfig, $newConfig), []];
    }

    private static function ownerAccount(array $members, array $input, ?callable $resolveOwner): array
    {
        $did = is_string($members['owner_did'] ?? null) ? trim($members['owner_did']) : '';
        $handle = is_string($members['owner_handle'] ?? null) ? $members['owner_handle'] : '';
        if (!array_key_exists('members_owner_account', $input)) {
            // Compatibility with the preceding settings form and existing configurations.
            $legacy = $input['members_owner_did'] ?? $did;
            if (!is_string($legacy) || (trim($legacy) !== '' && !MembersSession::validDid(trim($legacy)))) {
                return [$did, $handle, ['Blueskyアカウントの設定を確認してください。']];
            }
            $legacy = trim($legacy);
            return [$legacy, $legacy === $did ? $handle : '', []];
        }

        if (!is_string($input['members_owner_account'])) {
            return [$did, $handle, ['Blueskyアカウントの入力値が正しくありません。']];
        }
        $account = trim($input['members_owner_account']);
        if ($account === '') {
            return ['', '', []];
        }
        // Keep an existing DID stable; allow a legacy DID-only configuration to be saved unchanged.
        if ($handle === '' && $account === $did && MembersSession::validDid($did)) {
            return [$did, '', []];
        }
        $account = strtolower($account[0] === '@' ? substr($account, 1) : $account);
        if (preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $account) !== 1) {
            return [$did, $handle, ['Blueskyアカウントをハンドル名（例：example.bsky.social）で入力してください。']];
        }
        if ($account === $handle && MembersSession::validDid($did)) {
            return [$did, $handle, []];
        }

        try {
            $identity = $resolveOwner !== null ? $resolveOwner($account) : (new BlueskyIdentityResolver())->resolve($account);
            if ($identity instanceof BlueskyIdentity && $identity->handle === $account && MembersSession::validDid($identity->did)) {
                return [$identity->did, $account, []];
            }
        } catch (\Throwable $exception) {
            // A lookup failure must not replace the existing authorization target.
        }
        return [$did, $handle, ['Blueskyアカウントを確認できませんでした。ハンドル名を確認して、もう一度お試しください。']];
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
            'members_owner_account' => 'Blueskyアカウント',
            'members_owner_did' => 'Blueskyアカウント',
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

<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library;

\defined('_JEXEC') or die;

/**
 * The FastComments plugin settings, with defaults applied.
 *
 * Built from the content plugin's params so the modules share one Tenant ID,
 * region and SSO setup with the plugin.
 */
final class Settings
{
    public const REGION_US = 'us';
    public const REGION_EU = 'eu';
    public const REGION_CUSTOM = 'custom';

    private const REGION_URLS = [
        self::REGION_US => ['cdn' => 'https://cdn.fastcomments.com', 'site' => 'https://fastcomments.com'],
        self::REGION_EU => ['cdn' => 'https://cdn-eu.fastcomments.com', 'site' => 'https://eu.fastcomments.com'],
    ];

    public const SSO_SECURE = 'secure';
    public const SSO_SIMPLE = 'simple';
    public const SSO_NONE = 'none';

    /**
     * @var array<string, mixed>
     */
    private array $params;

    /**
     * @param  array<string, mixed>  $params  Raw plugin params.
     */
    public function __construct(array $params)
    {
        $this->params = $params;
    }

    /**
     * A copy that uses another Tenant ID, for a module with its own.
     */
    public function withTenantId(string $tenantId): self
    {
        $tenantId = trim($tenantId);
        if ($tenantId === '') {
            return $this;
        }

        return new self(['tenant_id' => $tenantId] + $this->params);
    }

    public function tenantId(): string
    {
        return $this->string('tenant_id');
    }

    public function apiSecret(): string
    {
        return $this->string('api_secret');
    }

    public function region(): string
    {
        $region = $this->string('region');

        return \in_array($region, [self::REGION_US, self::REGION_EU, self::REGION_CUSTOM], true) ? $region : self::REGION_US;
    }

    public function cdnUrl(): string
    {
        return $this->regionUrl('cdn', 'cdn_url');
    }

    public function siteUrl(): string
    {
        return $this->regionUrl('site', 'site_url');
    }

    /**
     * The SSO mode in effect. Secure SSO without an API Secret cannot sign anyone
     * in, and the widget would ask every visitor to log in instead of showing the
     * comment form, so it counts as none.
     */
    public function ssoMode(): string
    {
        $mode = $this->string('sso_mode');
        if (!\in_array($mode, [self::SSO_SECURE, self::SSO_SIMPLE, self::SSO_NONE], true)) {
            return self::SSO_NONE;
        }

        return $mode === self::SSO_SECURE && $this->apiSecret() === '' ? self::SSO_NONE : $mode;
    }

    /**
     * Which Joomla user field becomes the commenter's display name: name or username.
     */
    public function ssoDisplayName(): string
    {
        return $this->string('sso_display_name') === 'username' ? 'username' : 'name';
    }

    public function gravatarEnabled(): bool
    {
        return $this->bool('sso_gravatar', true);
    }

    public function commentStyle(): string
    {
        $style = $this->string('comment_style');

        return \in_array($style, Widget\Styles::ARTICLE_STYLES, true) ? $style : Widget\Styles::COMMENTS;
    }

    public function showCounts(): bool
    {
        return $this->bool('show_counts', false);
    }

    /**
     * The view access level a visitor needs to see the widget.
     */
    public function accessLevel(): int
    {
        $level = (int) ($this->params['access'] ?? 1);

        return $level > 0 ? $level : 1;
    }

    /**
     * all, include or exclude.
     */
    public function categoryMode(): string
    {
        $mode = $this->string('category_mode');

        return \in_array($mode, ['include', 'exclude'], true) ? $mode : 'all';
    }

    /**
     * @return int[]
     */
    public function categories(): array
    {
        $ids = $this->params['categories'] ?? [];
        if (!\is_array($ids)) {
            $ids = $ids === '' || $ids === null ? [] : [$ids];
        }

        return array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
    }

    public function syncPages(): bool
    {
        return $this->bool('sync_pages', true);
    }

    public function emailNotifications(): bool
    {
        return $this->bool('email_notifications', false);
    }

    private function regionUrl(string $kind, string $customKey): string
    {
        $region = $this->region();
        if ($region === self::REGION_CUSTOM) {
            $custom = rtrim($this->string($customKey), '/');
            if (preg_match('#^https?://#i', $custom)) {
                return $custom;
            }
            $region = self::REGION_US;
        }

        return self::REGION_URLS[$region][$kind];
    }

    private function string(string $key): string
    {
        $value = $this->params[$key] ?? '';

        return \is_scalar($value) ? trim((string) $value) : '';
    }

    private function bool(string $key, bool $default): bool
    {
        if (!\array_key_exists($key, $this->params) || $this->params[$key] === '' || $this->params[$key] === null) {
            return $default;
        }

        return (bool) (int) $this->params[$key];
    }
}

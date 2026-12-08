<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Widget;

\defined('_JEXEC') or die;

use FastComments\Library\Settings;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\WebAsset\WebAssetManager;

/**
 * Renders widget containers and loads their scripts through the Web Asset Manager.
 *
 * The widget config travels in an HTML-escaped data attribute and is mounted by
 * media/lib_fastcomments/js/fastcomments.js, so pages need no inline script and
 * work under a strict Content Security Policy.
 */
final class WidgetRenderer
{
    /**
     * Content elements tried in order when a style mounts into the page content.
     */
    public const ARTICLE_CONTENT_SELECTOR = '[itemprop="articleBody"], .com-content-article__body, .com-content-article, main, [role="main"]';

    private static int $counter = 0;

    /**
     * @var array<string, array<string, true>>  For each thread (urlId), the widget init functions mounted on this page.
     */
    private static array $renderedThreads = [];

    /**
     * @var array<string, true>  Threads with a noscript fallback on this page.
     */
    private static array $noscriptThreads = [];

    /**
     * Whether rendering this style would mount a widget the page already has for
     * the thread. Different widgets on one thread, such as a live chat beside the
     * comments, are fine; the same one twice is not.
     */
    public static function hasRendered(string $style, string $urlId): bool
    {
        foreach (Styles::steps($style) as $step) {
            if (isset(self::$renderedThreads[$urlId][$step['fn']])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $config           The widget config (tenantId, urlId, url, sso...).
     * @param  string                $contentSelector  CSS selector of the element collab and image chat attach to.
     *
     * @return string  The widget HTML, or an empty string when the page cannot load scripts.
     */
    public static function render(Settings $settings, CMSApplication $app, string $style, array $config, string $contentSelector = self::ARTICLE_CONTENT_SELECTOR): string
    {
        $wa = self::assetManager($app);
        if ($wa === null) {
            return '';
        }

        $steps = Styles::steps($style);
        foreach ($steps as $step) {
            self::useCdnScript($wa, $settings, $step['script']);
        }
        $wa->useScript('lib_fastcomments.widgets');

        $widget = [
            'steps'   => array_map(static fn (array $step): array => ['fn' => $step['fn'], 'mode' => $step['mode']], $steps),
            'config'  => $config,
            'content' => $contentSelector,
        ];

        if (isset($config['urlId']) && \is_string($config['urlId'])) {
            foreach ($steps as $step) {
                self::$renderedThreads[$config['urlId']][$step['fn']] = true;
            }
        }

        $id = 'fastcomments-widget-' . ++self::$counter;

        return '<div id="' . $id . '" class="fastcomments-widget" data-fastcomments-widget="'
            . self::attr(json_encode($widget, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))
            . '"></div>';
    }

    /**
     * The server-rendered comment list for visitors without JavaScript.
     *
     * @param  array<string, mixed>|null  $sso  The secure SSO config, so logged-in users see their own view.
     */
    public static function noscript(Settings $settings, string $urlId, string $pageUrl, ?array $sso = null): string
    {
        // Comments and a live chat on one thread share one server-rendered list.
        if (isset(self::$noscriptThreads[$urlId])) {
            return '';
        }
        self::$noscriptThreads[$urlId] = true;

        $query = [
            'tenantId' => $settings->tenantId(),
            'urlId'    => $urlId,
            'url'      => $pageUrl,
        ];
        if ($sso !== null) {
            $query['sso'] = json_encode($sso, JSON_UNESCAPED_SLASHES);
        }
        $src = $settings->siteUrl() . '/ssr/comments?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return '<noscript><iframe src="' . self::attr($src) . '" title="FastComments" width="100%" height="1500"'
            . ' style="width: 1px; min-width: 100%; border: none; overflow: hidden;"></iframe></noscript>';
    }

    /**
     * A comment count badge for a list view, filled in by the bulk count script.
     */
    public static function countBadge(Settings $settings, CMSApplication $app, string $urlId): string
    {
        $wa = self::assetManager($app);
        if ($wa === null) {
            return '';
        }

        self::useCdnScript($wa, $settings, 'embed-widget-comment-count-bulk.min.js');
        $wa->useScript('lib_fastcomments.widgets');

        return '<span class="fast-comments-count" data-fast-comments-url-id="' . self::attr($urlId)
            . '" data-fastcomments-tenant="' . self::attr($settings->tenantId()) . '"></span>';
    }

    private static function assetManager(CMSApplication $app): ?WebAssetManager
    {
        $document = $app->getDocument();
        if (!$document instanceof HtmlDocument) {
            return null;
        }

        $wa = $document->getWebAssetManager();
        if (!$wa->assetExists('script', 'lib_fastcomments.widgets')) {
            $wa->getRegistry()->addExtensionRegistryFile('lib_fastcomments');
        }

        return $wa;
    }

    private static function useCdnScript(WebAssetManager $wa, Settings $settings, string $file): void
    {
        $name = 'lib_fastcomments.cdn.' . basename($file, '.min.js');
        if ($wa->assetExists('script', $name)) {
            $wa->useScript($name);
            return;
        }

        // The CDN versions its own files, so no Joomla version query is appended.
        $wa->registerAndUseScript($name, $settings->cdnUrl() . '/js/' . $file, ['version' => ''], ['defer' => true]);
    }

    private static function attr(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

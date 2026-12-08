<?php

/**
 * @package     FastComments\Plugin\Content\FastComments
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Plugin\Content\FastComments\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;

final class FastComments extends CMSPlugin implements SubscriberInterface
{
    /**
     * Whether the bulk comment-count script has already been emitted this request.
     */
    private bool $bulkCountLoaded = false;

    /**
     * Article ids the full widget has already rendered for this request (avoids duplicate markup).
     *
     * @var array<int, true>
     */
    private array $renderedWidgetIds = [];

    public static function getSubscribedEvents(): array
    {
        return [
            'onContentAfterDisplay'  => 'onContentAfterDisplay',
            'onContentBeforeDisplay' => 'onContentBeforeDisplay',
        ];
    }

    /**
     * Inject the FastComments widget after single-article content.
     */
    public function onContentAfterDisplay(Event $event): void
    {
        $app = $this->getApplication();
        if (!$app->isClient('site')) {
            return;
        }

        if ($event->getArgument('context', '') !== 'com_content.article') {
            return;
        }

        $tenantId = $this->params->get('tenant_id', '');
        if (empty($tenantId)) {
            return;
        }

        $item = $event->getArgument('subject', null);
        if (!is_object($item) || empty($item->id)) {
            return;
        }

        // The full widget must only render on the single-article view. The
        // com_content.article context also fires for every teaser in category,
        // blog and featured list views, so guard against those here.
        if (!$this->isSingleArticleView($item)) {
            return;
        }

        if (isset($this->renderedWidgetIds[(int) $item->id])) {
            return;
        }
        $this->renderedWidgetIds[(int) $item->id] = true;

        $this->appendResult($event, $this->buildWidgetHtml($tenantId, $item));
    }

    /**
     * Render a comment-count badge on each article teaser in list views.
     *
     * Uses onContentBeforeDisplay (not onContentAfterTitle) because the default
     * category/blog layout only echoes the after-title slot when the intro text
     * is hidden, whereas the before-display slot always renders.
     */
    public function onContentBeforeDisplay(Event $event): void
    {
        $app = $this->getApplication();
        if (!$app->isClient('site')) {
            return;
        }

        // Category, blog, featured and archive list views fire this event with a
        // list context (not com_content.article), which is exactly where a count
        // badge belongs. The single-article view (com_content.article) is skipped
        // because it already shows the full widget with its own count.
        $listContexts = ['com_content.category', 'com_content.featured', 'com_content.archive'];
        if (!in_array($event->getArgument('context', ''), $listContexts, true)) {
            return;
        }

        if (!$this->params->get('show_counts', 0)) {
            return;
        }

        $tenantId = $this->params->get('tenant_id', '');
        if (empty($tenantId)) {
            return;
        }

        $item = $event->getArgument('subject', null);
        if (!is_object($item) || empty($item->id)) {
            return;
        }

        $this->appendResult($event, $this->buildCountHtml($tenantId, (int) $item->id));
    }

    /**
     * True when the current request is the single-article view for this item.
     */
    private function isSingleArticleView(object $item): bool
    {
        $input = $this->getApplication()->getInput();

        return $input->getCmd('option') === 'com_content'
            && $input->getCmd('view') === 'article'
            && (int) $input->getInt('id') === (int) ($item->id ?? 0);
    }

    /**
     * Append HTML to the content event result, compatible with Joomla 4 and 5.
     */
    private function appendResult(Event $event, string $html): void
    {
        if (method_exists($event, 'addResult')) {
            // Joomla 5.x typed events.
            $event->addResult($html);
            return;
        }

        // Joomla 4.x generic events.
        $currentResult = $event->getArgument('result', []);
        if (!is_array($currentResult)) {
            $currentResult = [$currentResult];
        }
        $currentResult[] = $html;
        $event->setArgument('result', $currentResult);
    }

    /**
     * Build the full widget HTML (scripts, container, init JS, noscript fallback).
     */
    private function buildWidgetHtml(string $tenantId, object $item): string
    {
        $cdnUrl = rtrim($this->params->get('cdn_url', 'https://cdn.fastcomments.com'), '/');
        $siteUrl = rtrim($this->params->get('site_url', 'https://fastcomments.com'), '/');
        $ssoMode = $this->params->get('sso_mode', 'secure');
        $commentStyle = $this->params->get('comment_style', 'comments');

        $style = $this->getStyleDefinition($commentStyle);

        $urlId = 'joomla-article-' . (int) $item->id;
        $pageUrl = Uri::getInstance()->toString();

        // Build widget config.
        $config = [
            'tenantId' => $tenantId,
            'urlId'    => $urlId,
            'url'      => $pageUrl,
            'locale'   => $this->getApplication()->getLanguage()->getTag(),
        ];
        if (!empty($item->title)) {
            $config['pageTitle'] = $item->title;
        }

        // Build SSO config.
        /** @var User $user */
        $user = $this->getApplication()->getIdentity();
        $isLoggedIn = !$user->guest;
        $loginUrl = Route::_('index.php?option=com_users&view=login', false);
        $logoutUrl = Route::_('index.php?task=user.logout&' . Session::getFormToken() . '=1', false);

        if ($ssoMode === 'secure') {
            $config['sso'] = $this->buildSecureSso($user, $isLoggedIn, $loginUrl, $logoutUrl);
        } elseif ($ssoMode === 'simple') {
            $config['simpleSSO'] = $this->buildSimpleSso($user, $isLoggedIn, $loginUrl);
        }

        $jsonConfig = json_encode($config, JSON_UNESCAPED_SLASHES);
        $cdnUrlEscaped = htmlspecialchars($cdnUrl, ENT_QUOTES, 'UTF-8');

        // Script tags (de-duplicated across the style's steps).
        $scripts = '';
        $emitted = [];
        foreach ($style['steps'] as $step) {
            if (isset($emitted[$step['script']])) {
                continue;
            }
            $emitted[$step['script']] = true;
            $scripts .= '<script defer src="' . $cdnUrlEscaped . '/js/' . $step['script'] . '"></script>' . "\n";
        }

        // Widget container (only styles that mount into #fastcomments-widget need it).
        $widgetHtml = $style['hasWidget'] ? '<div id="fastcomments-widget"></div>' : '';

        // Init JS: a generic runner over the style's steps.
        $stepsForJs = [];
        foreach ($style['steps'] as $step) {
            $stepsForJs[] = ['fn' => $step['fn'], 'mode' => $step['mode']];
        }
        $stepsJson = json_encode($stepsForJs, JSON_UNESCAPED_SLASHES);
        $styleJs = json_encode($commentStyle);
        $urlIdJs = json_encode($urlId);

        $initJs = <<<JS
<script>
(function() {
    if (!window.fcInitializedById) { window.fcInitializedById = {}; }
    var dedupKey = {$styleJs} + ':' + {$urlIdJs};
    if (window.fcInitializedById[dedupKey]) { return; }
    var steps = {$stepsJson};
    var config = {$jsonConfig};
    function findContent() {
        return document.querySelector('.com-content-article')
            || document.querySelector('[itemprop="articleBody"]')
            || document.querySelector('main')
            || document.querySelector('[role="main"]');
    }
    function freshImages(content) {
        return content ? content.querySelectorAll('img:not([data-fc-image-chat])') : [];
    }
    function ready() {
        var widget = document.getElementById('fastcomments-widget');
        var content = findContent();
        for (var i = 0; i < steps.length; i++) {
            var s = steps[i];
            if (!window[s.fn]) { return false; }
            if (s.mode === 'widget' && !widget) { return false; }
            if (s.mode === 'content' && !content) { return false; }
            if (s.mode === 'images' && freshImages(content).length === 0) { return false; }
        }
        return true;
    }
    var attempts = 0;
    function run() {
        attempts++;
        if (attempts > 200) { return; }
        if (!ready()) { setTimeout(run, attempts > 50 ? 500 : 50); return; }
        window.fcInitializedById[dedupKey] = true;
        var widget = document.getElementById('fastcomments-widget');
        var content = findContent();
        for (var i = 0; i < steps.length; i++) {
            var s = steps[i];
            if (s.mode === 'widget') {
                window[s.fn](widget, config);
            } else if (s.mode === 'content') {
                window[s.fn](content, config);
            } else if (s.mode === 'images') {
                var imgs = freshImages(content);
                for (var j = 0; j < imgs.length; j++) {
                    imgs[j].setAttribute('data-fc-image-chat', 'true');
                    window[s.fn](imgs[j], config);
                }
            }
        }
    }
    run();
})();
</script>
JS;

        // Noscript SSR fallback (comments/livechat only).
        $noscript = '';
        if ($style['noscript']) {
            $tenantIdEncoded = rawurlencode($tenantId);
            $urlIdEncoded = rawurlencode($urlId);
            $urlEncoded = rawurlencode($pageUrl);
            $ssrUrl = "{$siteUrl}/ssr/comments?tenantId={$tenantIdEncoded}&urlId={$urlIdEncoded}&url={$urlEncoded}";
            if (isset($config['sso'])) {
                $ssrUrl .= '&sso=' . rawurlencode(json_encode($config['sso']));
            }
            $ssrUrlEscaped = htmlspecialchars($ssrUrl, ENT_QUOTES, 'UTF-8');

            $noscript = <<<HTML
<noscript>
    <iframe
        src="{$ssrUrlEscaped}"
        horizontalscrolling="no"
        allowtransparency="true"
        frameborder="0"
        title="FastComments"
        width="100%"
        height="1500px"
        style="width: 1px !important; min-width: 100% !important; border: none !important; overflow: hidden !important;"
    ></iframe>
</noscript>
HTML;
        }

        return $scripts . $widgetHtml . $initJs . "\n" . $noscript;
    }

    /**
     * Build the comment-count badge for a list-view teaser, plus the bulk-count
     * script the first time it is needed this request.
     */
    private function buildCountHtml(string $tenantId, int $itemId): string
    {
        $urlId = 'joomla-article-' . $itemId;
        $urlIdEscaped = htmlspecialchars($urlId, ENT_QUOTES, 'UTF-8');
        $span = '<span class="fast-comments-count" data-fast-comments-url-id="' . $urlIdEscaped . '"></span>';

        if ($this->bulkCountLoaded) {
            return $span;
        }
        $this->bulkCountLoaded = true;

        $cdnUrl = rtrim($this->params->get('cdn_url', 'https://cdn.fastcomments.com'), '/');
        $cdnUrlEscaped = htmlspecialchars($cdnUrl, ENT_QUOTES, 'UTF-8');
        $tenantJs = json_encode($tenantId);

        $script = '<script>window.FastCommentsBulkCountConfig = window.FastCommentsBulkCountConfig || { tenantId: ' . $tenantJs . ' };</script>'
            . '<script defer src="' . $cdnUrlEscaped . '/js/embed-widget-comment-count-bulk.min.js"></script>';

        return $span . $script;
    }

    /**
     * Map a commenting style to its CDN scripts, init globals and mount modes.
     *
     * Each step's mode is one of: 'widget' (#fastcomments-widget), 'content'
     * (article container) or 'images' (each <img> in the article container).
     *
     * @return array{steps: array<int, array{script: string, fn: string, mode: string}>, hasWidget: bool, noscript: bool}
     */
    private function getStyleDefinition(string $commentStyle): array
    {
        switch ($commentStyle) {
            case 'livechat':
                return [
                    'steps'     => [['script' => 'embed-live-chat.min.js', 'fn' => 'FastCommentsLiveChat', 'mode' => 'widget']],
                    'hasWidget' => true,
                    'noscript'  => true,
                ];
            case 'collabchat':
                return [
                    'steps'     => [['script' => 'embed-collab-chat.min.js', 'fn' => 'FastCommentsCollabChat', 'mode' => 'content']],
                    'hasWidget' => false,
                    'noscript'  => false,
                ];
            case 'imagechat':
                return [
                    'steps'     => [['script' => 'embed-image-chat.min.js', 'fn' => 'FastCommentsImageChat', 'mode' => 'images']],
                    'hasWidget' => false,
                    'noscript'  => false,
                ];
            case 'collabchat_comments':
                return [
                    'steps'     => [
                        ['script' => 'embed-collab-chat.min.js', 'fn' => 'FastCommentsCollabChat', 'mode' => 'content'],
                        ['script' => 'embed-v2.min.js', 'fn' => 'FastCommentsUI', 'mode' => 'widget'],
                    ],
                    'hasWidget' => true,
                    'noscript'  => true,
                ];
            case 'comments':
            default:
                return [
                    'steps'     => [['script' => 'embed-v2.min.js', 'fn' => 'FastCommentsUI', 'mode' => 'widget']],
                    'hasWidget' => true,
                    'noscript'  => true,
                ];
        }
    }

    /**
     * Build Secure SSO config using HMAC-SHA256.
     */
    private function buildSecureSso(User $user, bool $isLoggedIn, string $loginUrl, string $logoutUrl): array
    {
        $apiSecret = $this->params->get('api_secret', '');
        $timestamp = time() * 1000;

        $result = [
            'timestamp' => $timestamp,
            'loginURL'  => $loginUrl,
            'logoutURL' => $logoutUrl,
        ];

        if ($isLoggedIn && !empty($apiSecret)) {
            $ssoUser = [
                'id'                   => (string) $user->id,
                'email'                => $user->email,
                'username'             => $user->name,
                'isAdmin'              => $user->authorise('core.admin'),
                'optedInNotifications' => true,
            ];

            $avatarUrl = $this->getGravatarUrl($user->email);
            if (!empty($avatarUrl)) {
                $ssoUser['avatar'] = $avatarUrl;
            }

            $userDataJsonBase64 = base64_encode(json_encode($ssoUser));
            $verificationHash = hash_hmac('sha256', $timestamp . $userDataJsonBase64, $apiSecret);

            $result['userDataJSONBase64'] = $userDataJsonBase64;
            $result['verificationHash'] = $verificationHash;
        }

        return $result;
    }

    /**
     * Build Simple SSO config (client-side user data, no HMAC).
     */
    private function buildSimpleSso(User $user, bool $isLoggedIn, string $loginUrl): array
    {
        if (!$isLoggedIn) {
            return [
                'loginURL' => $loginUrl,
            ];
        }

        $sso = [
            'username' => $user->name,
            'email'    => $user->email,
        ];

        $avatarUrl = $this->getGravatarUrl($user->email);
        if (!empty($avatarUrl)) {
            $sso['avatar'] = $avatarUrl;
        }

        return $sso;
    }

    /**
     * Get Gravatar URL for an email address.
     */
    private function getGravatarUrl(string $email): string
    {
        if (empty($email)) {
            return '';
        }

        $hash = md5(strtolower(trim($email)));
        return 'https://www.gravatar.com/avatar/' . $hash . '?s=95&d=mm';
    }
}

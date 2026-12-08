<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Widget;

\defined('_JEXEC') or die;

/**
 * Maps each widget style to its CDN scripts, init functions and mount targets.
 *
 * A step's mode is one of: widget (the widget's own container), content (the
 * page's content element) or images (each image inside the content element).
 */
final class Styles
{
    public const COMMENTS = 'comments';
    public const LIVE_CHAT = 'livechat';
    public const COLLAB_CHAT = 'collabchat';
    public const COLLAB_CHAT_COMMENTS = 'collabchat_comments';
    public const IMAGE_CHAT = 'imagechat';
    public const RECENT_COMMENTS = 'recent_comments';
    public const RECENT_DISCUSSIONS = 'recent_discussions';
    public const TOP_PAGES = 'top_pages';

    /**
     * The styles that attach to one page's thread, as opposed to the site-wide lists.
     */
    public const ARTICLE_STYLES = [self::COMMENTS, self::LIVE_CHAT, self::COLLAB_CHAT, self::COLLAB_CHAT_COMMENTS, self::IMAGE_CHAT];

    private const COMMENTS_STEP = ['script' => 'embed-v2.min.js', 'fn' => 'FastCommentsUI', 'mode' => 'widget'];
    private const COLLAB_STEP = ['script' => 'embed-collab-chat.min.js', 'fn' => 'FastCommentsCollabChat', 'mode' => 'content'];

    private const STYLES = [
        self::COMMENTS => [
            'steps'    => [self::COMMENTS_STEP],
            'noscript' => true,
        ],
        self::LIVE_CHAT => [
            'steps'    => [['script' => 'embed-live-chat.min.js', 'fn' => 'FastCommentsLiveChat', 'mode' => 'widget']],
            'noscript' => true,
        ],
        self::COLLAB_CHAT => [
            'steps'    => [self::COLLAB_STEP],
            'noscript' => false,
        ],
        self::COLLAB_CHAT_COMMENTS => [
            'steps'    => [self::COLLAB_STEP, self::COMMENTS_STEP],
            'noscript' => true,
        ],
        self::IMAGE_CHAT => [
            'steps'    => [['script' => 'embed-image-chat.min.js', 'fn' => 'FastCommentsImageChat', 'mode' => 'images']],
            'noscript' => false,
        ],
        self::RECENT_COMMENTS => [
            'steps'    => [['script' => 'widget-recent-comments-v2.min.js', 'fn' => 'FastCommentsRecentCommentsV2', 'mode' => 'widget']],
            'noscript' => false,
        ],
        self::RECENT_DISCUSSIONS => [
            'steps'    => [['script' => 'widget-recent-discussions-v2.min.js', 'fn' => 'FastCommentsRecentDiscussionsV2', 'mode' => 'widget']],
            'noscript' => false,
        ],
        self::TOP_PAGES => [
            'steps'    => [['script' => 'widget-top-pages-v2.min.js', 'fn' => 'FastCommentsTopPagesV2', 'mode' => 'widget']],
            'noscript' => false,
        ],
    ];

    public static function exists(string $style): bool
    {
        return isset(self::STYLES[$style]);
    }

    /**
     * @return array<int, array{script: string, fn: string, mode: string}>
     */
    public static function steps(string $style): array
    {
        return self::STYLES[$style]['steps'] ?? self::STYLES[self::COMMENTS]['steps'];
    }

    /**
     * Whether the style can fall back to server-rendered comments without JavaScript.
     */
    public static function hasNoscript(string $style): bool
    {
        return self::STYLES[$style]['noscript'] ?? false;
    }

    /**
     * Whether the style needs the page's content element to mount into.
     */
    public static function needsContent(string $style): bool
    {
        foreach (self::steps($style) as $step) {
            if ($step['mode'] !== 'widget') {
                return true;
            }
        }

        return false;
    }
}

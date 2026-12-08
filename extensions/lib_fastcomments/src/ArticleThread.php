<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library;

\defined('_JEXEC') or die;

/**
 * Which articles get a comment thread, and the thread's identifier (urlId).
 *
 * Per-article choices live in the article's attribs, under the keys below.
 */
final class ArticleThread
{
    public const ATTRIB_ENABLED = 'fastcomments_enabled';
    public const ATTRIB_IDENTIFIER = 'fastcomments_identifier';

    private const PREFIX = 'joomla-article-';

    /**
     * @param  array<string, mixed>  $attribs  The article's attribs.
     */
    public static function urlId(int $articleId, array $attribs = []): string
    {
        $custom = $attribs[self::ATTRIB_IDENTIFIER] ?? '';
        if (\is_string($custom) && trim($custom) !== '') {
            return trim($custom);
        }

        return self::PREFIX . $articleId;
    }

    /**
     * The article id in a default identifier, or null for a custom one.
     */
    public static function articleIdFromUrlId(string $urlId): ?int
    {
        if (!preg_match('/^' . preg_quote(self::PREFIX, '/') . '([1-9][0-9]*)$/', $urlId, $m)) {
            return null;
        }

        return (int) $m[1];
    }

    /**
     * An explicit per-article choice wins; otherwise the category rule decides.
     *
     * @param  array<string, mixed>  $attribs
     */
    public static function isEnabled(Settings $settings, int $categoryId, array $attribs = []): bool
    {
        $override = $attribs[self::ATTRIB_ENABLED] ?? '';
        if ($override === '1' || $override === 1) {
            return true;
        }
        if ($override === '0' || $override === 0) {
            return false;
        }

        $mode = $settings->categoryMode();
        if ($mode === 'all') {
            return true;
        }

        $listed = \in_array($categoryId, $settings->categories(), true);

        return $mode === 'include' ? $listed : !$listed;
    }
}

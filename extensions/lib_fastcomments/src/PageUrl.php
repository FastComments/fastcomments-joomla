<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library;

\defined('_JEXEC') or die;

/**
 * The page URL a thread is stored under, without tracking parameters, so a link
 * shared with ?utm_source=... still opens the page's own thread.
 */
final class PageUrl
{
    private const TRACKING = '/^(utm_.*|fbclid|gclid|gbraid|wbraid|dclid|msclkid|yclid|igshid|twclid|mc_cid|mc_eid|_ga|_gl|_hsenc|_hsmi|mkt_tok)$/i';

    public static function clean(string $url): string
    {
        $url = explode('#', $url, 2)[0];

        $parts = explode('?', $url, 2);
        if (\count($parts) === 1) {
            return $url;
        }

        $kept = [];
        foreach (explode('&', $parts[1]) as $pair) {
            $name = urldecode(explode('=', $pair, 2)[0]);
            if ($pair !== '' && !preg_match(self::TRACKING, $name)) {
                $kept[] = $pair;
            }
        }

        return $kept === [] ? $parts[0] : $parts[0] . '?' . implode('&', $kept);
    }
}

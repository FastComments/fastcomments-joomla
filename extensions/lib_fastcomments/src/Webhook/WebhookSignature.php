<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Webhook;

\defined('_JEXEC') or die;

/**
 * Verifies the HMAC-SHA256 signature FastComments puts on every webhook.
 */
final class WebhookSignature
{
    public static function sign(string $apiSecret, string $timestamp, string $body): string
    {
        return 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $apiSecret);
    }

    public static function isValid(string $apiSecret, ?string $timestamp, ?string $signature, string $body): bool
    {
        if ($apiSecret === '' || $timestamp === null || $timestamp === '' || $signature === null || $signature === '') {
            return false;
        }

        return hash_equals(self::sign($apiSecret, $timestamp, $body), $signature);
    }
}

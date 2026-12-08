<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Sso;

\defined('_JEXEC') or die;

/**
 * Builds the sso and simpleSSO widget config values.
 */
final class SsoPayload
{
    /**
     * Secure SSO: the user data is signed with HMAC-SHA256 so FastComments can trust it.
     *
     * @param  array<string, mixed>|null  $userData  Null for a guest.
     *
     * @return array<string, mixed>
     */
    public static function secure(?array $userData, string $apiSecret, string $loginUrl, string $logoutUrl, int $timestampMs): array
    {
        $result = [
            'timestamp' => $timestampMs,
            'loginURL'  => $loginUrl,
            'logoutURL' => $logoutUrl,
        ];

        if ($userData !== null && $apiSecret !== '') {
            $userDataJsonBase64 = base64_encode(json_encode($userData, JSON_THROW_ON_ERROR));

            $result['userDataJSONBase64'] = $userDataJsonBase64;
            $result['verificationHash']   = hash_hmac('sha256', $timestampMs . $userDataJsonBase64, $apiSecret);
        }

        return $result;
    }

    /**
     * Simple SSO: unsigned user data for a logged-in user, a login link for a guest.
     *
     * @param  array<string, mixed>|null  $userData  Null for a guest.
     *
     * @return array<string, mixed>
     */
    public static function simple(?array $userData, string $loginUrl): array
    {
        if ($userData === null) {
            return ['loginURL' => $loginUrl];
        }

        $simple = [
            'username' => $userData['username'] ?? '',
            'email'    => $userData['email'] ?? '',
        ];
        if (!empty($userData['avatar'])) {
            $simple['avatar'] = $userData['avatar'];
        }

        return $simple;
    }

    public static function gravatarUrl(string $email): string
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return '';
        }

        return 'https://www.gravatar.com/avatar/' . md5($email) . '?s=95&d=mm';
    }
}

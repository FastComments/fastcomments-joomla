<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Sso;

\defined('_JEXEC') or die;

use FastComments\Library\Settings;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Event\Event;

/**
 * Builds the SSO part of a widget config for the current Joomla user.
 */
final class SsoBuilder
{
    /**
     * Dispatched before the user data is signed, so other extensions can change it.
     *
     * Arguments: subject (the Joomla User), userData (array, writable via
     * setArgument), mode (secure or simple).
     */
    public const USER_DATA_EVENT = 'onFastCommentsUserData';

    /**
     * @param  string  $returnUrl  Where login and logout send the user back to.
     *
     * @return array{0: string, 1: array<string, mixed>}|null  The config key (sso or simpleSSO) and its value, or null without SSO.
     */
    public static function build(Settings $settings, CMSApplication $app, string $returnUrl): ?array
    {
        $mode = $settings->ssoMode();
        if ($mode === Settings::SSO_NONE) {
            return null;
        }

        $user     = $app->getIdentity();
        $userData = $user instanceof User && !$user->guest ? self::userData($settings, $user, $app, $mode) : null;
        $loginUrl = self::loginUrl($returnUrl);

        if ($mode === Settings::SSO_SIMPLE) {
            return ['simpleSSO', SsoPayload::simple($userData, $loginUrl)];
        }

        return ['sso', SsoPayload::secure($userData, $settings->apiSecret(), $loginUrl, self::logoutUrl($returnUrl), time() * 1000)];
    }

    public static function loginUrl(string $returnUrl): string
    {
        return Route::_(
            'index.php?option=com_users&view=login&return=' . urlencode(base64_encode($returnUrl)),
            false,
            Route::TLS_IGNORE,
            true
        );
    }

    public static function logoutUrl(string $returnUrl): string
    {
        return Route::_(
            'index.php?option=com_users&task=user.logout&' . Session::getFormToken() . '=1&return=' . urlencode(base64_encode($returnUrl)),
            false,
            Route::TLS_IGNORE,
            true
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function userData(Settings $settings, User $user, CMSApplication $app, string $mode): array
    {
        $displayName = $settings->ssoDisplayName() === 'username' ? $user->username : $user->name;

        $userData = [
            'id'                   => (string) $user->id,
            'email'                => (string) $user->email,
            'username'             => (string) $displayName,
            'isAdmin'              => (bool) $user->authorise('core.admin'),
            'optedInNotifications' => true,
        ];

        if ($settings->gravatarEnabled()) {
            $avatar = SsoPayload::gravatarUrl((string) $user->email);
            if ($avatar !== '') {
                $userData['avatar'] = $avatar;
            }
        }

        $dispatcher = $app->getDispatcher();
        PluginHelper::importPlugin('fastcomments', null, true, $dispatcher);
        $event = new Event(self::USER_DATA_EVENT, ['subject' => $user, 'userData' => $userData, 'mode' => $mode]);
        $dispatcher->dispatch(self::USER_DATA_EVENT, $event);
        $altered = $event->getArgument('userData');

        return \is_array($altered) ? $altered : $userData;
    }
}

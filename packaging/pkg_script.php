<?php

/**
 * @package     FastComments
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;

/**
 * Package installer script.
 *
 * Class name must match the package element ("pkg_fastcomments") + "InstallerScript"
 * (PHP class names are case-insensitive, so pkg_fastcommentsInstallerScript matches).
 */
class Pkg_FastcommentsInstallerScript
{
    /**
     * Runs after install/update. Nudge the admin toward enabling the plugin.
     *
     * @param  string  $type    install|update|discover_install|uninstall
     * @param  mixed   $parent  The installer adapter.
     */
    public function postflight($type, $parent): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        Factory::getApplication()->enqueueMessage(
            'FastComments installed. Enable the "FastComments" content plugin under System → Manage → Plugins and set your Tenant ID to start showing comments. Optionally place the FastComments modules (Recent Comments, Recent Discussions, Top Pages) in a site position.',
            'notice'
        );

        return true;
    }
}

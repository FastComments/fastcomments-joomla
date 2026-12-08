<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/**
 * Loads the content plugin's settings for the modules.
 */
final class PluginSettings
{
    private static ?Settings $settings = null;

    public static function load(): Settings
    {
        if (self::$settings !== null) {
            return self::$settings;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('content'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('fastcomments'));

        $params = (string) $db->setQuery($query)->loadResult();

        return self::$settings = new Settings($params === '' ? [] : (new Registry($params))->toArray());
    }
}

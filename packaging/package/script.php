<?php

/**
 * @package     FastComments
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/**
 * Package install script. The class name is the package element plus "InstallerScript".
 */
class Pkg_FastcommentsInstallerScript extends InstallerScript
{
    /**
     * The preflight check refuses older versions before anything is copied.
     */
    protected $minimumJoomla = '4.4.0';

    protected $minimumPhp = '7.4.0';

    /**
     * @param  string            $type    install, update, discover_install or uninstall
     * @param  InstallerAdapter  $parent
     */
    public function postflight($type, $parent): bool
    {
        if ($type !== 'install' && $type !== 'discover_install' && $type !== 'update') {
            return true;
        }

        $app = Factory::getApplication();
        $app->getLanguage()->load('pkg_fastcomments.sys', $parent->getParent()->getPath('source'))
            || $app->getLanguage()->load('pkg_fastcomments.sys', JPATH_ADMINISTRATOR);

        $pluginId = $this->pluginId();
        if ($pluginId === 0) {
            return true;
        }

        if ($type === 'update') {
            $this->migrateRegion($pluginId);
            $app->enqueueMessage(Text::sprintf('PKG_FASTCOMMENTS_POSTUPDATE', (string) $parent->getManifest()->version), 'message');

            return true;
        }

        // The plugin renders nothing until a Tenant ID is set, so enabling it is safe.
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = 1')
                ->where($db->quoteName('extension_id') . ' = ' . $pluginId)
        )->execute();

        $app->enqueueMessage(
            Text::sprintf('PKG_FASTCOMMENTS_POSTINSTALL', 'index.php?option=com_plugins&task=plugin.edit&extension_id=' . $pluginId),
            'message'
        );

        return true;
    }

    private function pluginId(): int
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('content'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('fastcomments'))
        )->loadResult();
    }

    /**
     * Builds from before the first release stored CDN and site URLs instead of a region.
     */
    private function migrateRegion(int $pluginId): void
    {
        $db     = Factory::getContainer()->get(DatabaseInterface::class);
        $params = new Registry((string) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('extension_id') . ' = ' . $pluginId)
        )->loadResult());

        if ($params->exists('region')) {
            return;
        }

        $cdn  = rtrim((string) $params->get('cdn_url', ''), '/');
        $site = rtrim((string) $params->get('site_url', ''), '/');
        if (\in_array($cdn, ['', 'https://cdn.fastcomments.com'], true) && \in_array($site, ['', 'https://fastcomments.com'], true)) {
            $region = 'us';
        } elseif ($cdn === 'https://cdn-eu.fastcomments.com' && $site === 'https://eu.fastcomments.com') {
            $region = 'eu';
        } else {
            $region = 'custom';
        }
        $params->set('region', $region);

        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = ' . $db->quote($params->toString()))
                ->where($db->quoteName('extension_id') . ' = ' . $pluginId)
        )->execute();
    }
}

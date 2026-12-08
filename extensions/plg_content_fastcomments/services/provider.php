<?php

/**
 * @package     FastComments\Plugin\Content\FastComments
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use FastComments\Plugin\Content\FastComments\Extension\FastComments;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            function (Container $container) {
                $config = (array) PluginHelper::getPlugin('content', 'fastcomments');

                // Joomla 5.3 made the dispatcher argument optional and 7.0 removes it.
                $plugin = version_compare(JVERSION, '5.3.0', '>=')
                    ? new FastComments($config)
                    : new FastComments($container->get(DispatcherInterface::class), $config);

                $plugin->setApplication(Factory::getApplication());
                $plugin->setDatabase($container->get(DatabaseInterface::class));

                return $plugin;
            }
        );
    }
};

<?php

/**
 * @package     FastComments\Module\RecentComments
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Extension\Service\Provider\HelperFactory;
use Joomla\CMS\Extension\Service\Provider\Module;
use Joomla\CMS\Extension\Service\Provider\ModuleDispatcherFactory;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new ModuleDispatcherFactory('\\FastComments\\Module\\RecentComments'));
        $container->registerServiceProvider(new HelperFactory('\\FastComments\\Module\\RecentComments\\Site\\Helper'));
        $container->registerServiceProvider(new Module());
    }
};

<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Widget;

\defined('_JEXEC') or die;

use FastComments\Library\PluginSettings;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\SiteApplication;
use Joomla\Registry\Registry;

/**
 * The site-wide widgets behind the Recent Comments, Recent Discussions and Top Pages modules.
 */
final class SiteWidget
{
    /**
     * @param  Registry  $params  The module params: tenant_id (optional) and count.
     */
    public static function render(Registry $params, CMSApplicationInterface $app, string $style, bool $withCount): string
    {
        if (!$app instanceof SiteApplication) {
            return '';
        }

        $settings = PluginSettings::load()->withTenantId((string) $params->get('tenant_id', ''));
        if ($settings->tenantId() === '') {
            return '';
        }

        $config = [
            'tenantId' => $settings->tenantId(),
            'locale'   => $app->getLanguage()->getTag(),
        ];
        if ($withCount) {
            $config['count'] = max(1, min(50, (int) $params->get('count', 5)));
        }

        return WidgetRenderer::render($settings, $app, $style, $config);
    }
}

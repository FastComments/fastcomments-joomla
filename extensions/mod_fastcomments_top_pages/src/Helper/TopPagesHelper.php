<?php

/**
 * @package     FastComments\Module\TopPages
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Module\TopPages\Site\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\Registry\Registry;

final class TopPagesHelper
{
    /**
     * Build the render data for the Top Pages widget.
     *
     * @return array<string, string>  Empty when no Tenant ID is configured.
     */
    public function getWidgetData(Registry $params, CMSApplicationInterface $app): array
    {
        $tenantId = trim((string) $params->get('tenant_id', ''));
        if ($tenantId === '') {
            return [];
        }

        $cdnUrl = rtrim((string) $params->get('cdn_url', 'https://cdn.fastcomments.com'), '/');

        $config = [
            'tenantId' => $tenantId,
            'locale'   => $app->getLanguage()->getTag(),
        ];

        return [
            'cdnUrl'     => $cdnUrl,
            'file'       => 'widget-top-pages-v2.min.js',
            'initFn'     => 'FastCommentsTopPagesV2',
            'elementId'  => uniqid('fc-top-pages-'),
            'configJson' => json_encode($config, JSON_UNESCAPED_SLASHES),
        ];
    }
}

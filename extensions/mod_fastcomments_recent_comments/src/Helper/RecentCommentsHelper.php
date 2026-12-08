<?php

/**
 * @package     FastComments\Module\RecentComments
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Module\RecentComments\Site\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\Registry\Registry;

final class RecentCommentsHelper
{
    /**
     * Build the render data for the Recent Comments widget.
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

        $count = (int) $params->get('count', 5);
        $count = max(1, min(50, $count));

        $config = [
            'tenantId' => $tenantId,
            'count'    => $count,
            'locale'   => $app->getLanguage()->getTag(),
        ];

        return [
            'cdnUrl'     => $cdnUrl,
            'file'       => 'widget-recent-comments-v2.min.js',
            'initFn'     => 'FastCommentsRecentCommentsV2',
            'elementId'  => uniqid('fc-recent-comments-'),
            'configJson' => json_encode($config, JSON_UNESCAPED_SLASHES),
        ];
    }
}

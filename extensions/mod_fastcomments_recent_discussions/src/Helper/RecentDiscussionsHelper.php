<?php

/**
 * @package     FastComments\Module\RecentDiscussions
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Module\RecentDiscussions\Site\Helper;

\defined('_JEXEC') or die;

use FastComments\Library\Widget\SiteWidget;
use FastComments\Library\Widget\Styles;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\Registry\Registry;

final class RecentDiscussionsHelper
{
    /**
     * @return string  The widget HTML, empty when no Tenant ID is set.
     */
    public function getWidgetHtml(Registry $params, CMSApplicationInterface $app): string
    {
        return SiteWidget::render($params, $app, Styles::RECENT_DISCUSSIONS, true);
    }
}

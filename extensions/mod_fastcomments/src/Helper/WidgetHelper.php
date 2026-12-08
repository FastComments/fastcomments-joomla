<?php

/**
 * @package     FastComments\Module\Widget
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Module\Widget\Site\Helper;

\defined('_JEXEC') or die;

use FastComments\Library\ArticleThread;
use FastComments\Library\PageUrl;
use FastComments\Library\PluginSettings;
use FastComments\Library\Sso\SsoBuilder;
use FastComments\Library\Widget\Styles;
use FastComments\Library\Widget\WidgetRenderer;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

final class WidgetHelper
{
    /**
     * @return string  The widget HTML, empty when no Tenant ID is set.
     */
    public function getWidgetHtml(Registry $params, CMSApplicationInterface $app): string
    {
        if (!$app instanceof SiteApplication) {
            return '';
        }

        $settings = PluginSettings::load();
        if ($settings->tenantId() === '') {
            return '';
        }

        // Not "style": Joomla reads that module param as the module chrome.
        $style = (string) $params->get('widget_style', Styles::COMMENTS);
        if (!\in_array($style, Styles::ARTICLE_STYLES, true)) {
            $style = Styles::COMMENTS;
        }

        $pageUrl = PageUrl::clean(Uri::getInstance()->toString());
        $urlId   = trim((string) $params->get('identifier', ''));
        if ($urlId === '') {
            $urlId = $this->currentArticleUrlId($app) ?? $pageUrl;
        }
        if (WidgetRenderer::hasRendered($style, $urlId)) {
            // The plugin already mounts this widget on this thread below the article.
            return '';
        }

        $config = [
            'tenantId' => $settings->tenantId(),
            'urlId'    => $urlId,
            'url'      => $pageUrl,
            'locale'   => $app->getLanguage()->getTag(),
        ];
        $title = $app->getDocument()->getTitle();
        if ($title !== '') {
            $config['pageTitle'] = $title;
        }

        $sso = SsoBuilder::build($settings, $app, $pageUrl);
        if ($sso !== null) {
            $config[$sso[0]] = $sso[1];
        }

        $selector = trim((string) $params->get('content_selector', ''));
        $html     = WidgetRenderer::render($settings, $app, $style, $config, $selector !== '' ? $selector : WidgetRenderer::ARTICLE_CONTENT_SELECTOR);
        if ($html !== '' && Styles::hasNoscript($style)) {
            $html .= WidgetRenderer::noscript($settings, $urlId, $pageUrl, $sso !== null && $sso[0] === 'sso' ? $sso[1] : null);
        }

        return $html;
    }

    /**
     * On an article's page, the article's own thread, so the module and the plugin agree.
     */
    private function currentArticleUrlId(SiteApplication $app): ?string
    {
        $input = $app->getInput();
        if ($input->getCmd('option') !== 'com_content' || $input->getCmd('view') !== 'article' || $input->getInt('id') <= 0) {
            return null;
        }

        $id    = $input->getInt('id');
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('attribs'))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        $attribs = (string) $db->setQuery($query)->loadResult();

        return ArticleThread::urlId($id, $attribs === '' ? [] : (new Registry($attribs))->toArray());
    }
}

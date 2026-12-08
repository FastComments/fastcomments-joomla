<?php

/**
 * @package     FastComments\Plugin\Content\FastComments
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Plugin\Content\FastComments\Extension;

\defined('_JEXEC') or die;

use FastComments\Library\Api\PagesApi;
use FastComments\Library\Api\PagesApiException;
use FastComments\Library\ArticleThread;
use FastComments\Library\Settings;
use FastComments\Library\Sso\SsoBuilder;
use FastComments\Library\Webhook\CommentNotification;
use FastComments\Library\Webhook\WebhookSignature;
use FastComments\Library\Widget\Styles;
use FastComments\Library\Widget\WidgetRenderer;
use Joomla\CMS\Event\Content\AfterDisplayEvent;
use Joomla\CMS\Event\Content\BeforeDisplayEvent;
use Joomla\CMS\Event\Model\AfterDeleteEvent;
use Joomla\CMS\Event\Model\AfterSaveEvent;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Event\Result\ResultAwareInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\User\User;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;

final class FastComments extends CMSPlugin implements SubscriberInterface, DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    protected $autoloadLanguage = true;

    /**
     * Contexts of the list views (category, blog, featured, archive) that show count badges.
     */
    private const LIST_CONTEXTS = ['com_content.category', 'com_content.featured', 'com_content.archive'];

    /**
     * Contexts an article is saved or deleted in, from the backend and the frontend editor.
     */
    private const SAVE_CONTEXTS = ['com_content.article', 'com_content.form'];

    private const NOTIFIED_TABLE = '#__fastcomments_notified';

    /**
     * @var array<int, true>  Articles whose widget was rendered this request.
     */
    private array $renderedArticles = [];

    public static function getSubscribedEvents(): array
    {
        return [
            'onContentAfterDisplay'  => 'onContentAfterDisplay',
            'onContentBeforeDisplay' => 'onContentBeforeDisplay',
            'onContentPrepareForm'   => 'onContentPrepareForm',
            'onContentAfterSave'     => 'onContentAfterSave',
            'onContentAfterDelete'   => 'onContentAfterDelete',
            'onAjaxFastcomments'     => 'onAjaxFastcomments',
        ];
    }

    /**
     * The comment widget below a single article.
     */
    public function onContentAfterDisplay(Event $event): void
    {
        $args = self::contextAndItem($event, AfterDisplayEvent::class);
        if ($args === null || $args[0] !== 'com_content.article') {
            return;
        }

        $app = $this->getApplication();
        if (!$app->isClient('site')) {
            return;
        }

        $settings = $this->settings();
        $item     = $args[1];
        if ($settings->tenantId() === '' || empty($item->id) || !$this->canView($settings)) {
            return;
        }

        // The com_content.article context also fires for every teaser in some
        // list layouts, so only the article's own page gets the widget.
        if (!$this->isSingleArticleView((int) $item->id) || isset($this->renderedArticles[(int) $item->id])) {
            return;
        }

        $attribs = $this->attribs($item);
        if (!ArticleThread::isEnabled($settings, (int) ($item->catid ?? 0), $attribs)) {
            return;
        }
        $this->renderedArticles[(int) $item->id] = true;

        $urlId = ArticleThread::urlId((int) $item->id, $attribs);
        $style = $settings->commentStyle();
        if (WidgetRenderer::hasRendered($style, $urlId)) {
            // A FastComments - Widget module loaded into the article text already mounts this widget on this thread.
            return;
        }
        $pageUrl = $this->articleUrl($item);

        $config = [
            'tenantId' => $settings->tenantId(),
            'urlId'    => $urlId,
            'url'      => $pageUrl,
            'locale'   => $app->getLanguage()->getTag(),
        ];
        if (!empty($item->title)) {
            $config['pageTitle'] = (string) $item->title;
        }

        $sso = SsoBuilder::build($settings, $app, $pageUrl);
        if ($sso !== null) {
            $config[$sso[0]] = $sso[1];
        }

        $html = WidgetRenderer::render($settings, $app, $style, $config);
        if ($html !== '' && Styles::hasNoscript($style)) {
            $html .= WidgetRenderer::noscript($settings, $urlId, $pageUrl, $sso !== null && $sso[0] === 'sso' ? $sso[1] : null);
        }

        self::addResult($event, $html);
    }

    /**
     * A comment count badge on each article teaser in list views.
     *
     * Uses the before-display slot because the default blog layout only shows the
     * after-title slot when the intro text is hidden.
     */
    public function onContentBeforeDisplay(Event $event): void
    {
        $args = self::contextAndItem($event, BeforeDisplayEvent::class);
        if ($args === null || !\in_array($args[0], self::LIST_CONTEXTS, true)) {
            return;
        }

        $app = $this->getApplication();
        if (!$app->isClient('site')) {
            return;
        }

        $settings = $this->settings();
        $item     = $args[1];
        if (!$settings->showCounts() || $settings->tenantId() === '' || empty($item->id) || !$this->canView($settings)) {
            return;
        }

        $attribs = $this->attribs($item);
        if (!ArticleThread::isEnabled($settings, (int) ($item->catid ?? 0), $attribs)) {
            return;
        }

        self::addResult($event, WidgetRenderer::countBadge($settings, $app, ArticleThread::urlId((int) $item->id, $attribs)));
    }

    /**
     * Adds the per-article FastComments options to the article editor.
     */
    public function onContentPrepareForm(Event $event): void
    {
        $form = $event instanceof PrepareFormEvent ? $event->getForm() : $event->getArgument(0);
        if (!$form instanceof Form || $form->getName() !== 'com_content.article') {
            return;
        }

        Form::addFormPath(JPATH_PLUGINS . '/content/fastcomments/forms');
        $form->loadFile('article', false);
    }

    /**
     * Keeps the FastComments page title and URL in step with the article.
     */
    public function onContentAfterSave(Event $event): void
    {
        $args  = self::contextAndItem($event, AfterSaveEvent::class);
        $isNew = $event instanceof AfterSaveEvent ? $event->getIsNew() : (bool) $event->getArgument(2);
        if ($args === null || $isNew || !\in_array($args[0], self::SAVE_CONTEXTS, true)) {
            return;
        }

        $item = $args[1];
        $api  = $this->pagesApi();
        if ($api === null || empty($item->id)) {
            return;
        }

        $urlId = ArticleThread::urlId((int) $item->id, $this->attribs($item));
        $data  = ['title' => (string) $item->title, 'url' => $this->articleUrl($item)];

        // A save must never fail because FastComments is unreachable.
        try {
            $page = $api->getPageByUrlId($urlId);
            if ($page !== null) {
                $api->updatePage((string) $page['id'], $data);
            }
        } catch (PagesApiException $e) {
            Log::add('FastComments: could not sync article ' . (int) $item->id . ': ' . $e->getMessage(), Log::WARNING, 'fastcomments');
        }
    }

    /**
     * Removes the FastComments page, with its comments, when the article is deleted.
     */
    public function onContentAfterDelete(Event $event): void
    {
        $args = self::contextAndItem($event, AfterDeleteEvent::class);
        if ($args === null || !\in_array($args[0], self::SAVE_CONTEXTS, true)) {
            return;
        }

        $item = $args[1];
        $api  = $this->pagesApi();
        if ($api === null || empty($item->id)) {
            return;
        }

        // A thread other articles still show, through a shared identifier, keeps its comments.
        $urlId = ArticleThread::urlId((int) $item->id, $this->attribs($item));
        foreach ($this->articlesUsing($urlId) as $article) {
            if ((int) $article->id !== (int) $item->id) {
                return;
            }
        }

        try {
            $page = $api->getPageByUrlId($urlId);
            if ($page !== null) {
                $api->deletePage((string) $page['id']);
            }
        } catch (PagesApiException $e) {
            Log::add('FastComments: could not delete the page of article ' . (int) $item->id . ': ' . $e->getMessage(), Log::WARNING, 'fastcomments');
        }
    }

    /**
     * The webhook endpoint:
     * index.php?option=com_ajax&group=content&plugin=fastcomments&format=raw
     *
     * Emails an article's author when a new comment is posted on it.
     */
    public function onAjaxFastcomments(Event $event): void
    {
        [$status, $body] = $this->handleWebhook();

        $app = $this->getApplication();
        $app->setHeader('status', (string) $status, true);
        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);

        if ($event instanceof AjaxEvent) {
            $event->updateEventResult(json_encode($body));
        } else {
            self::addResult($event, json_encode($body));
        }
    }

    /**
     * The context and item of a content or model event. Joomla 5 and later
     * dispatch typed events; Joomla 4.4 dispatches generic ones that carry the
     * same values by position.
     *
     * @param  class-string  $typedClass  The event class Joomla 5 and later use.
     *
     * @return array{0: string, 1: object}|null
     */
    private static function contextAndItem(Event $event, string $typedClass): ?array
    {
        if ($event instanceof $typedClass) {
            return [$event->getContext(), $event->getItem()];
        }
        if (class_exists($typedClass)) {
            return null;
        }

        $context = $event->getArgument(0);
        $item    = $event->getArgument(1);

        return \is_string($context) && \is_object($item) ? [$context, $item] : null;
    }

    /**
     * Joomla 4.4 collects plugin output in the event's "result" argument.
     *
     * @param  mixed  $value
     */
    private static function addResult(Event $event, $value): void
    {
        if ($event instanceof ResultAwareInterface) {
            $event->addResult($value);
            return;
        }

        $result   = $event->getArgument('result', []);
        $result   = \is_array($result) ? $result : [];
        $result[] = $value;
        $event->setArgument('result', $result);
    }

    /**
     * @return array{0: int, 1: array<string, string>}
     */
    private function handleWebhook(): array
    {
        $settings = $this->settings();
        if ($settings->apiSecret() === '') {
            return [500, ['error' => 'Not configured']];
        }

        $server = $this->getApplication()->getInput()->server;
        $body   = (string) file_get_contents('php://input');
        if (!WebhookSignature::isValid(
            $settings->apiSecret(),
            $server->getString('HTTP_X_FASTCOMMENTS_TIMESTAMP', ''),
            $server->getString('HTTP_X_FASTCOMMENTS_SIGNATURE', ''),
            $body
        )) {
            return [403, ['error' => 'Invalid signature']];
        }

        if (strtoupper($server->getString('REQUEST_METHOD', '')) === 'DELETE' || !$settings->emailNotifications()) {
            return [200, ['status' => 'ok']];
        }

        $payload = json_decode($body, true);
        if (!\is_array($payload) || !isset($payload['urlId']) || !\is_string($payload['urlId']) || $payload['urlId'] === '') {
            return [400, ['error' => 'Invalid payload']];
        }

        $article = $this->findArticle($payload['urlId']);
        if ($article === null) {
            return [200, ['status' => 'ok']];
        }

        $author = new User((int) $article->created_by);
        if (empty($author->id) || $author->block || empty($author->email)) {
            return [200, ['status' => 'ok']];
        }

        $commentId = CommentNotification::commentToNotify($payload, time(), (string) $author->email);
        if ($commentId === null || !$this->claimNotification($commentId)) {
            return [200, ['status' => 'ok']];
        }

        $this->sendNotification($author, $article, $payload);

        return [200, ['status' => 'ok']];
    }

    /**
     * The article a thread belongs to: the one whose default identifier it is,
     * otherwise the first one that set it as its custom identifier.
     */
    private function findArticle(string $urlId): ?object
    {
        return $this->articlesUsing($urlId)[0] ?? null;
    }

    /**
     * Every article whose thread is $urlId, the identifier's owner first.
     *
     * @return object[]
     */
    private function articlesUsing(string $urlId): array
    {
        $db         = $this->getDatabase();
        $conditions = [];
        $query      = $db->getQuery(true)
            ->select($db->quoteName(['id', 'title', 'alias', 'catid', 'language', 'created_by', 'attribs']))
            ->from($db->quoteName('#__content'))
            ->order($db->quoteName('id') . ' ASC');

        $ownerId = ArticleThread::articleIdFromUrlId($urlId);
        if ($ownerId !== null) {
            $conditions[] = $db->quoteName('id') . ' = :ownerId';
            $query->bind(':ownerId', $ownerId, ParameterType::INTEGER);
        }

        // Joomla stores attribs with escaped slashes and Unicode; other code may
        // not, so both spellings are searched and each match is checked below.
        $patterns = [];
        foreach (array_unique([
            json_encode([ArticleThread::ATTRIB_IDENTIFIER => $urlId]),
            json_encode([ArticleThread::ATTRIB_IDENTIFIER => $urlId], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]) as $json) {
            // Backslash is the LIKE escape character, so the backslashes in the JSON need escaping too.
            $patterns[] = '%' . addcslashes(substr($json, 1, -1), '\\%_') . '%';
        }
        foreach (array_keys($patterns) as $i) {
            $conditions[] = $db->quoteName('attribs') . ' LIKE :pattern' . $i;
            $query->bind(':pattern' . $i, $patterns[$i]);
        }
        $query->where('(' . implode(' OR ', $conditions) . ')');

        $articles = array_values(array_filter(
            $db->setQuery($query, 0, 50)->loadObjectList(),
            fn (object $article): bool => ArticleThread::urlId((int) $article->id, $this->attribs($article)) === $urlId
        ));

        usort($articles, static fn (object $a, object $b): int => ((int) $b->id === $ownerId) <=> ((int) $a->id === $ownerId));

        return $articles;
    }

    /**
     * Records that a comment was notified. False when it already was, so each comment emails once.
     */
    private function claimNotification(string $commentId): bool
    {
        $db  = $this->getDatabase();
        $now = time();

        $cutoff = gmdate('Y-m-d H:i:s', $now - 2 * CommentNotification::MAX_AGE);
        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName(self::NOTIFIED_TABLE))
                ->where($db->quoteName('created') . ' < :cutoff')
                ->bind(':cutoff', $cutoff)
        )->execute();

        $created = gmdate('Y-m-d H:i:s', $now);
        try {
            $db->setQuery(
                $db->getQuery(true)
                    ->insert($db->quoteName(self::NOTIFIED_TABLE))
                    ->columns($db->quoteName(['comment_id', 'created']))
                    ->values(':id, :created')
                    ->bind(':id', $commentId)
                    ->bind(':created', $created)
            )->execute();
        } catch (\RuntimeException $e) {
            // Duplicate key: another delivery of this comment got here first.
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendNotification(User $author, object $article, array $payload): void
    {
        $commenter = \is_string($payload['commenterName'] ?? null) && $payload['commenterName'] !== '' ? $payload['commenterName'] : Text::_('PLG_CONTENT_FASTCOMMENTS_EMAIL_SOMEONE');
        $comment   = \is_string($payload['comment'] ?? null) ? $payload['comment'] : strip_tags((string) ($payload['commentHTML'] ?? ''));

        $body = Text::sprintf('PLG_CONTENT_FASTCOMMENTS_EMAIL_BODY', $commenter, $article->title)
            . "\n\n" . $comment
            . "\n\n" . Text::sprintf('PLG_CONTENT_FASTCOMMENTS_EMAIL_VIEW', $this->articleUrl($article));

        try {
            $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $mailer->addRecipient((string) $author->email, (string) $author->name);
            $mailer->setSubject(Text::sprintf('PLG_CONTENT_FASTCOMMENTS_EMAIL_SUBJECT', $article->title));
            $mailer->isHtml(false);
            $mailer->setBody($body);
            $mailer->Send();
        } catch (\Throwable $e) {
            Log::add('FastComments: could not email the author of article ' . (int) $article->id . ': ' . $e->getMessage(), Log::WARNING, 'fastcomments');
        }
    }

    private function settings(): Settings
    {
        return new Settings($this->params->toArray());
    }

    private function pagesApi(): ?PagesApi
    {
        $settings = $this->settings();
        if (!$settings->syncPages()) {
            return null;
        }

        $api = new PagesApi($settings, HttpFactory::getHttp());

        return $api->isConfigured() ? $api : null;
    }

    private function canView(Settings $settings): bool
    {
        $user = $this->getApplication()->getIdentity();

        return $user instanceof User && \in_array($settings->accessLevel(), $user->getAuthorisedViewLevels(), false);
    }

    private function isSingleArticleView(int $itemId): bool
    {
        $input = $this->getApplication()->getInput();

        return $input->getCmd('option') === 'com_content'
            && $input->getCmd('view') === 'article'
            && $input->getInt('id') === $itemId;
    }

    /**
     * The article's canonical, absolute URL, so tracking parameters never become the page URL.
     */
    private function articleUrl(object $item): string
    {
        $slug  = (int) $item->id . (empty($item->alias) ? '' : ':' . $item->alias);
        $route = RouteHelper::getArticleRoute($slug, (int) ($item->catid ?? 0), (string) ($item->language ?? '*'));

        return Route::link('site', $route, false, Route::TLS_IGNORE, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function attribs(object $item): array
    {
        $attribs = $item->attribs ?? '';
        if ($attribs instanceof Registry) {
            return $attribs->toArray();
        }
        if (\is_array($attribs)) {
            return $attribs;
        }

        return \is_string($attribs) && $attribs !== '' ? (new Registry($attribs))->toArray() : [];
    }
}

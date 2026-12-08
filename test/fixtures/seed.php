<?php

/**
 * Seeds the test site and prints what it made as JSON. Idempotent.
 *
 *   php /opt/fixtures/seed.php
 *
 * Makes two categories (FC Blog, FC Other), four articles, the plugin config
 * (FC Other excluded) and two modules on every page: Recent Comments and a
 * site-wide Live Chat.
 */

use Joomla\CMS\Factory;
use Joomla\CMS\Table\Category;
use Joomla\CMS\Table\Content;
use Joomla\CMS\Table\Module;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/** @var DatabaseInterface $db */
$db = require __DIR__ . '/bootstrap.php';

$adminId = (int) $db->setQuery(
    $db->getQuery(true)->select('id')->from('#__users')->where('username = ' . $db->quote('admin'))
)->loadResult();

function category(DatabaseInterface $db, string $alias, string $title): int
{
    $category = new Category($db);
    $category->load(['extension' => 'com_content', 'alias' => $alias]);
    if (!$category->id) {
        $category->extension   = 'com_content';
        $category->title       = $title;
        $category->alias       = $alias;
        $category->description = '';
        $category->published   = 1;
        $category->access      = 1;
        $category->params      = '{"category_layout":"","image":""}';
        $category->metadata    = '{}';
        $category->language    = '*';
        $category->setLocation(1, 'last-child');
        if (!$category->check() || !$category->store()) {
            throw new RuntimeException('category: ' . $category->getError());
        }
        $category->rebuildPath($category->id);
    }

    return (int) $category->id;
}

function article(DatabaseInterface $db, int $catid, int $userId, string $alias, string $title, array $attribs): int
{
    $article = new Content($db);
    $article->load(['alias' => $alias, 'catid' => $catid]);
    $isNew = !$article->id;

    $article->title      = $title;
    $article->alias      = $alias;
    $article->introtext  = '<p>Intro text for ' . $title . '.</p>';
    $article->fulltext   = '<p>Full body for ' . $title . '.</p>';
    $article->state      = 1;
    $article->catid      = $catid;
    $article->created    = $article->created ?: Factory::getDate()->toSql();
    $article->created_by = $userId;
    $article->access     = 1;
    $article->language   = '*';
    $article->metadata   = '{}';
    $article->images     = '{}';
    $article->urls       = '{}';
    // Stored the way Joomla stores it, with escaped slashes and Unicode.
    $article->attribs    = (string) new Registry($attribs);
    if (!$article->check() || !$article->store()) {
        throw new RuntimeException('article: ' . $article->getError());
    }

    if ($isNew) {
        $db->setQuery(
            'INSERT INTO #__workflow_associations (item_id, stage_id, extension) VALUES ('
            . (int) $article->id . ', 1, ' . $db->quote('com_content.article') . ')'
        )->execute();
    }

    return (int) $article->id;
}

function module(DatabaseInterface $db, string $element, string $title, array $params): int
{
    $module = new Module($db);
    $module->load(['module' => $element, 'title' => $title]);
    $module->title     = $title;
    $module->module    = $element;
    $module->position  = 'sidebar-right';
    $module->published = 1;
    $module->access    = 1;
    $module->showtitle = 1;
    $module->client_id = 0;
    $module->language  = '*';
    $module->params    = json_encode($params);
    if (!$module->check() || !$module->store()) {
        throw new RuntimeException('module: ' . $module->getError());
    }
    $db->setQuery('DELETE FROM #__modules_menu WHERE moduleid = ' . (int) $module->id)->execute();
    $db->setQuery('INSERT INTO #__modules_menu (moduleid, menuid) VALUES (' . (int) $module->id . ', 0)')->execute();

    return (int) $module->id;
}

const IMPORTED_THREAD = 'https://old.example.com/2019/café-review';

$blog  = category($db, 'fc-blog', 'FC Blog');
$other = category($db, 'fc-other', 'FC Other');

$articles = [
    'plain'    => article($db, $blog, $adminId, 'fc-test-article-1', 'FC Test Article 1', []),
    'hidden'   => article($db, $blog, $adminId, 'fc-test-article-2', 'FC Test Article 2', ['fastcomments_enabled' => '0']),
    'custom'   => article($db, $blog, $adminId, 'fc-test-article-3', 'FC Test Article 3', ['fastcomments_identifier' => 'legacy-thread-3']),
    'excluded' => article($db, $other, $adminId, 'fc-test-article-4', 'FC Test Article 4', []),
    'forced'   => article($db, $other, $adminId, 'fc-test-article-5', 'FC Test Article 5', ['fastcomments_enabled' => '1']),
    'imported' => article($db, $other, $adminId, 'fc-test-article-6', 'FC Test Article 6', ['fastcomments_identifier' => IMPORTED_THREAD]),
];
// Shares article 1's thread.
$articles['shared'] = article($db, $other, $adminId, 'fc-test-article-7', 'FC Test Article 7', ['fastcomments_identifier' => 'joomla-article-' . $articles['plain']]);

$plugin = [
    'tenant_id'           => 'demo',
    'api_secret'          => 'test-secret',
    'region'              => 'custom',
    'cdn_url'             => 'https://cdn.fastcomments.com',
    'site_url'            => 'http://mockapi:9000',
    'comment_style'       => 'comments',
    'show_counts'         => 1,
    'access'              => 1,
    'category_mode'       => 'exclude',
    'categories'          => [$other],
    'sso_mode'            => 'secure',
    'sso_display_name'    => 'name',
    'sso_gravatar'        => 1,
    'sync_pages'          => 1,
    'email_notifications' => 1,
];
$db->setQuery(
    $db->getQuery(true)
        ->update('#__extensions')
        ->set('enabled = 1')
        ->set('params = ' . $db->quote(json_encode($plugin)))
        ->where('type = ' . $db->quote('plugin'))
        ->where('element = ' . $db->quote('fastcomments'))
        ->where('folder = ' . $db->quote('content'))
)->execute();

$modules = [
    'recentComments' => module($db, 'mod_fastcomments_recent_comments', 'Recent Comments', ['count' => 7, 'cache' => 0]),
    'siteChat'       => module($db, 'mod_fastcomments', 'Site Chat', ['widget_style' => 'livechat', 'identifier' => 'site-chat']),
];

echo json_encode([
    'adminId'    => $adminId,
    'categories' => ['blog' => $blog, 'other' => $other],
    'articles'   => $articles,
    'importedThread' => IMPORTED_THREAD,
    'plugin'     => $plugin,
    'modules'    => $modules,
]), "\n";

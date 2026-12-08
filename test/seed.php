<?php

/**
 * Seed the test Joomla site with content + FastComments config so the extension
 * can be verified end-to-end. Intended to be run inside the test container:
 *
 *   docker compose -f test/docker-compose.yml exec joomla php /opt/extensions/seed.php
 *
 * (Copy this file where the container can read it, e.g. into dist/ which is
 * mounted at /opt/extensions.) It is idempotent - re-running reuses existing rows.
 */

const _JEXEC = 1;
define('JPATH_BASE', '/var/www/html');
require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Joomla\CMS\Factory;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;

error_reporting(E_ALL);
ini_set('display_errors', '1');

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\Console\Application::class);
Factory::$application = $app;

$db = $container->get(DatabaseInterface::class);

$userId = (int) $db->setQuery($db->getQuery(true)->select('id')->from('#__users')->order('id ASC'))->loadResult();
echo "admin userId=$userId\n";

// 1. Enable + configure the FastComments content plugin.
$params = json_encode([
    'tenant_id'     => 'demo',
    'api_secret'    => '',
    'sso_mode'      => 'none',
    'comment_style' => 'comments',
    'show_counts'   => '1',
    'cdn_url'       => 'https://cdn.fastcomments.com',
    'site_url'      => 'https://fastcomments.com',
]);
$q = $db->getQuery(true)
    ->update('#__extensions')
    ->set('enabled = 1')
    ->set('params = ' . $db->quote($params))
    ->where('element = ' . $db->quote('fastcomments'))
    ->where('folder = ' . $db->quote('content'));
$db->setQuery($q)->execute();
echo "plugin enabled + configured\n";

// 2. Category.
$category = Table::getInstance('Category');
$category->load(['extension' => 'com_content', 'alias' => 'fc-blog']);
if (!$category->id) {
    $category->extension  = 'com_content';
    $category->title      = 'FC Blog';
    $category->alias      = 'fc-blog';
    $category->description = '';
    $category->published  = 1;
    $category->access     = 1;
    $category->params     = '{}';
    $category->metadata   = '{}';
    $category->language   = '*';
    $category->setLocation(1, 'last-child');
    if (!$category->check() || !$category->store()) {
        echo 'CATEGORY ERROR: ' . $category->getError() . "\n";
    }
}
$catid = (int) $category->id;
echo "catid=$catid\n";

// 3. Three articles.
$articleIds = [];
for ($i = 1; $i <= 3; $i++) {
    $alias   = 'fc-test-article-' . $i;
    $article = Table::getInstance('Content');
    $article->load(['alias' => $alias, 'catid' => $catid]);
    if (!$article->id) {
        $article->title     = 'FC Test Article ' . $i;
        $article->alias     = $alias;
        $article->introtext = '<p>Intro text for FastComments test article ' . $i . '.</p>';
        $article->fulltext  = '<p>Full body for FastComments test article ' . $i . '.</p>';
        $article->state     = 1;
        $article->catid     = $catid;
        $article->created   = Factory::getDate()->toSql();
        $article->created_by = $userId;
        $article->access    = 1;
        $article->language  = '*';
        $article->params    = '{}';
        $article->metadata  = '{}';
        $article->images    = '{}';
        $article->urls      = '{}';
        $article->attribs   = '{}';
        if (!$article->check() || !$article->store()) {
            echo "ARTICLE $i ERROR: " . $article->getError() . "\n";
            continue;
        }
    }
    $articleIds[] = (int) $article->id;
}
echo 'articleIds=' . implode(',', $articleIds) . "\n";

// 4. Publish a Recent Comments module into sidebar-right, assigned to all pages.
$module = Table::getInstance('Module');
$module->load(['module' => 'mod_fastcomments_recent_comments', 'position' => 'sidebar-right']);
if (!$module->id) {
    $module->title     = 'Recent Comments';
    $module->module    = 'mod_fastcomments_recent_comments';
    $module->position  = 'sidebar-right';
    $module->published = 1;
    $module->access    = 1;
    $module->showtitle = 1;
    $module->client_id = 0;
    $module->language  = '*';
    $module->params    = json_encode([
        'tenant_id' => 'demo',
        'count'     => 5,
        'cdn_url'   => 'https://cdn.fastcomments.com',
    ]);
    if (!$module->check() || !$module->store()) {
        echo 'MODULE ERROR: ' . $module->getError() . "\n";
    } else {
        // Assign to all menu items.
        $db->setQuery('DELETE FROM #__modules_menu WHERE moduleid = ' . (int) $module->id)->execute();
        $db->setQuery('INSERT INTO #__modules_menu (moduleid, menuid) VALUES (' . (int) $module->id . ', 0)')->execute();
    }
}
echo "moduleId=" . (int) $module->id . "\n";

echo "DONE\n";

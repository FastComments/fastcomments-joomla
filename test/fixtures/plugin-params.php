<?php

/**
 * Merges JSON into the FastComments plugin's params.
 *
 *   php /opt/fixtures/plugin-params.php '{"access": 2}'
 */

use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/** @var DatabaseInterface $db */
$db = require __DIR__ . '/bootstrap.php';

$changes = json_decode($argv[1] ?? '', true);
if (!\is_array($changes)) {
    fwrite(STDERR, "usage: plugin-params.php '<json object>'\n");
    exit(1);
}

$where = fn ($query) => $query
    ->where('type = ' . $db->quote('plugin'))
    ->where('element = ' . $db->quote('fastcomments'))
    ->where('folder = ' . $db->quote('content'));

$params = new Registry((string) $db->setQuery($where($db->getQuery(true)->select('params')->from('#__extensions')))->loadResult());
foreach ($changes as $key => $value) {
    $params->set($key, $value);
}
$db->setQuery($where($db->getQuery(true)->update('#__extensions')->set('params = ' . $db->quote($params->toString()))))->execute();

echo $params->toString(), "\n";

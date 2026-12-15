<?php
/**
 * Verifies the MODX 3 spike install gate (#262 Phase A increment 1):
 * namespace registered, snippets/settings/media source installed,
 * and tickets tables created by the tables resolver. Runtime
 * features are ported in later increments; this script only proves
 * the package built and installed.
 */

use MODX\Revolution\modNamespace;
use MODX\Revolution\modSnippet;
use MODX\Revolution\modSystemSetting;
use MODX\Revolution\Sources\modMediaSource;

$base = getenv('MODX_TEST_BASE');
if (!is_string($base) || $base === '') {
    fwrite(STDERR, "MODX_TEST_BASE is not set\n");
    exit(2);
}
$base = rtrim($base, '/') . '/';
require $base . 'config.core.php';
require_once MODX_CORE_PATH . 'vendor/autoload.php';

/** @var \MODX\Revolution\modX $modx */
$modx = new \MODX\Revolution\modX();
$modx->initialize('mgr');
$modx->getService('error', 'error.modError');

$failures = array();
$check = function (bool $ok, string $label) use (&$failures) {
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . "\n";
    if (!$ok) {
        $failures[] = $label;
    }
};

$check((bool)$modx->getObject(modNamespace::class, array('name' => 'tickets')), 'namespace "tickets" registered');
$check((bool)$modx->getObject(modSnippet::class, array('name' => 'TicketComments')), 'snippet TicketComments installed');
$check(
    $modx->getCount(modSnippet::class, array('name:IN' => array(
        'TicketComments', 'TicketForm', 'TicketMeta', 'getTickets', 'TicketLatest',
    ))) >= 5,
    'core Tickets snippets installed'
);
$check(
    (bool)$modx->getObject(modSystemSetting::class, array('key' => 'tickets.frontend_js')),
    'system setting tickets.frontend_js installed'
);
$check(
    (bool)$modx->getObject(modMediaSource::class, array('name' => 'Tickets Files')),
    'media source "Tickets Files" installed'
);

$prefix = $modx->getOption('table_prefix', null, 'modx_');
$stmt = $modx->query("SHOW TABLES LIKE '" . $prefix . "tickets_%'");
$tables = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : array();
sort($tables);
echo 'Tables: ' . implode(', ', $tables) . "\n";
$check(count($tables) >= 10, 'tickets tables created (' . count($tables) . ')');

if (!empty($failures)) {
    fwrite(STDERR, 'MODX3_VERIFY_FAIL: ' . implode('; ', $failures) . "\n");
    exit(1);
}
echo "MODX3_VERIFY_OK\n";

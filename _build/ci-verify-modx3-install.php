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

// CRUD smoke on the merged tickets\\Model classes (increment 2):
// create + reload + remove a thread and a queue letter.
$modx->addPackage('tickets\\Model', MODX_CORE_PATH . 'components/tickets/model/', null);

$thread = $modx->newObject('tickets\\Model\\TicketThread');
$thread->fromArray(array(
    'name' => 'spike-verify-thread',
    'resource' => 0,
    'createdon' => date('Y-m-d H:i:s'),
));
$threadSaved = $thread->save();
$loadedThread = $threadSaved
    ? $modx->getObject('tickets\\Model\\TicketThread', array('name' => 'spike-verify-thread'))
    : null;
$check(
    $loadedThread !== null && (int)$loadedThread->get('id') === (int)$thread->get('id'),
    'TicketThread CRUD roundtrip'
);
if ($loadedThread) {
    $loadedThread->remove();
}

$letter = $modx->newObject('tickets\\Model\\TicketQueue');
$letter->fromArray(array(
    'uid' => 0,
    'subject' => 'spike-verify-letter',
    'body' => 'probe',
    'email' => 'probe@example.com',
));
$letterSaved = $letter->save();
$loadedLetter = $letterSaved
    ? $modx->getObject('tickets\\Model\\TicketQueue', array('subject' => 'spike-verify-letter'))
    : null;
$check(
    $loadedLetter !== null && (int)$loadedLetter->get('id') === (int)$letter->get('id'),
    'TicketQueue CRUD roundtrip'
);
if ($loadedLetter) {
    $loadedLetter->remove();
}

// Service smoke (increment 3): instantiate the ported Tickets
// service, initialize the web context and render a comment node
// through templateNode + pdoTools3 getChunk.
try {
    $tickets = new \Tickets\Tickets($modx, array('allowGuest' => true, 'json_response' => false));
    $tickets->initialize('web');
    $row = array(
        'id' => 999001,
        'thread' => 0,
        'parent' => 0,
        'text' => 'SpikeTemplateNodeMarker',
        'name' => 'Spike Tester',
        'email' => 'spike@example.com',
        'ip' => '127.0.0.1',
        'rating' => 0,
        'rating_plus' => 0,
        'rating_minus' => 0,
        'createdon' => date('Y-m-d H:i:s'),
        'createdby' => 0,
        'editedon' => null,
        'editedby' => 0,
        'published' => 1,
        'deleted' => 0,
        'resource' => 0,
        'user_email' => '',
        'fullname' => 'Spike Tester',
        'username' => '',
        'ratings' => array(),
    );
    $html = $tickets->templateNode($row, 'tpl.Tickets.comment.one.guest');
    $check(strpos($html, 'SpikeTemplateNodeMarker') !== false, 'Tickets::templateNode renders marker text');
    if (strpos($html, 'SpikeTemplateNodeMarker') === false) {
        echo 'templateNode output: ' . substr(preg_replace('/\s+/', ' ', strip_tags($html)), 0, 300) . "\n";
    }
} catch (Throwable $throwable) {
    $check(false, 'Tickets service smoke threw ' . get_class($throwable) . ': ' . $throwable->getMessage());
}

if (!empty($failures)) {
    fwrite(STDERR, 'MODX3_VERIFY_FAIL: ' . implode('; ', $failures) . "\n");
    exit(1);
}
echo "MODX3_VERIFY_OK\n";

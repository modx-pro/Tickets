<?php
/**
 * Real-dump data-upgrade smoke (#262 gate condition): imports
 * _build/fixtures/legacy-1.15-dump.sql (generated from a real
 * MODX 2.8 + Tickets 1.15.0 install by
 * _build/local-ci/generate-legacy-dump.sh), runs the
 * resolve.upgrade class migration, and verifies the legacy
 * rows are visible through tickets\Model queries and snippets.
 */

use MODX\Revolution\modX;

$base = getenv('MODX_TEST_BASE');
if (!is_string($base) || $base === '') {
    fwrite(STDERR, "MODX_TEST_BASE is not set\n");
    exit(2);
}
$base = rtrim($base, '/') . '/';
require $base . 'config.core.php';
require_once MODX_CORE_PATH . 'vendor/autoload.php';

$modx = new modX();
$modx->initialize('mgr');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$fail = function ($message) {
    $errorLog = MODX_CORE_PATH . 'cache/logs/error.log';
    if (is_file($errorLog)) {
        $tail = substr(preg_replace('/\s+/', ' ', (string)file_get_contents($errorLog)), -3000);
        if ($tail !== '') {
            fwrite(STDERR, "SMOKE3UD_ERRORLOG: {$tail}\n");
        }
    }
    fwrite(STDERR, "SMOKE3UD_FAIL: {$message}\n");
    exit(1);
};

$admin = $modx->getObject('MODX\Revolution\modUser', 1);
if (!$admin) {
    $fail('admin user #1 not found');
}
$modx->user = $admin;
$_SESSION['modx.user.contextTokens'] = array('web' => 1, 'mgr' => 1);
$_SESSION['webValidated'] = 1;
$_SESSION['mgrValidated'] = 1;

$modx->addPackage('tickets\Model', MODX_CORE_PATH . 'components/tickets/model/', null);

$fixture = __DIR__ . '/fixtures/legacy-1.15-dump.sql';
if (!is_file($fixture)) {
    $fail('legacy dump fixture missing at ' . $fixture);
}

// Clean slate for imported tables/rows (stand DBs are fresh, but
// be explicit so reruns in a dirty DB stay deterministic).
$prefix = $modx->getOption('table_prefix', null, 'modx_');
foreach (array(
    'tickets_votes', 'tickets_stars', 'tickets_files', 'tickets_comments',
    'tickets_threads', 'tickets_views', 'tickets_totals', 'tickets_authors',
    'tickets_author_actions', 'tickets_mail_queues',
) as $table) {
    $modx->query("DELETE FROM {$prefix}{$table}");
}
$modx->query("DELETE FROM {$prefix}site_content WHERE id IN (9001, 9002)");
$modx->cacheManager->refresh();

// Import fixture statements (single-row INSERTs, no procedures).
$sql = (string)file_get_contents($fixture);
$imported = 0;
foreach (explode(";\n", $sql) as $statement) {
    $statement = trim($statement);
    // mysqldump prefixes some statements with sandbox/conditional
    // comments (/*M!999999...*/); strip leading comment blocks.
    while (strpos($statement, '/*') === 0 || strpos($statement, '--') === 0) {
        $nl = strpos($statement, "\n");
        if ($nl === false) {
            $statement = '';
            break;
        }
        $statement = trim(substr($statement, $nl + 1));
    }
    if ($statement === '' || stripos($statement, 'INSERT INTO') !== 0) {
        continue;
    }
    if (!$modx->query($statement)) {
        $fail('fixture import failed: ' . substr($statement, 0, 200));
    }
    $imported++;
}
if ($imported < 5) {
    $fail('too few fixture statements imported: ' . $imported);
}
echo "SMOKE3UD imported {$imported} legacy statements\n";
$modx->cacheManager->refresh(array('resource' => array('contexts' => array('web', 'mgr'))));

// Legacy rows must be invisible to FQCN criteria before upgrade.
$before = $modx->getCount('tickets\Model\Ticket', array('class_key' => 'tickets\Model\Ticket', 'id' => 9002));
if ($before !== 0) {
    $fail('pre-upgrade sanity failed: legacy ticket unexpectedly visible (count=' . $before . ')');
}
echo "SMOKE3UD legacy rows invisible before upgrade\n";

// Run the upgrade resolver in a transport-like scope.
$transport = new class {
    public $xpdo;
};
$transport->xpdo = $modx;
$options = array(\xPDO\Transport\xPDOTransport::PACKAGE_ACTION => \xPDO\Transport\xPDOTransport::ACTION_UPGRADE);
$resolverOk = include __DIR__ . '/resolvers/resolve.upgrade.php';
if ($resolverOk !== true) {
    $fail('resolve.upgrade did not return true');
}
echo "SMOKE3UD resolve.upgrade ACTION_UPGRADE ran\n";
$modx->cacheManager->refresh(array('resource' => array('contexts' => array('web', 'mgr'))));

// Post-upgrade visibility through the MODX 3 model + snippet.
$ticket = $modx->getObject('tickets\Model\Ticket', array('class_key' => 'tickets\Model\Ticket', 'id' => 9002));
if (!$ticket || $ticket->get('pagetitle') !== 'LegacyDumpTicket') {
    $fail('legacy ticket not visible after upgrade');
}
$section = $modx->getObject('tickets\Model\TicketsSection', array('class_key' => 'tickets\Model\TicketsSection', 'id' => 9001));
if (!$section) {
    $fail('legacy section not visible after upgrade');
}
if ($modx->getCount('tickets\Model\TicketVote', array('id' => 9002, 'class' => 'tickets\Model\Ticket')) !== 1) {
    $fail('legacy vote class not migrated');
}
if ($modx->getCount('tickets\Model\TicketStar', array('id' => 9002, 'class' => 'tickets\Model\Ticket')) !== 1) {
    $fail('legacy star class not migrated');
}
if ($modx->getCount('tickets\Model\TicketFile', array('parent' => 9002, 'class' => 'tickets\Model\Ticket')) !== 1) {
    $fail('legacy file class not migrated');
}
$comment = $modx->getObject('tickets\Model\TicketComment', array('raw' => 'LegacyDumpComment'));
if (!$comment) {
    $fail('legacy comment not found after upgrade');
}
echo "SMOKE3UD legacy rows migrated and visible\n";

$modx->switchContext('web');
$modx->resource = $section;
$out = (string)$modx->runSnippet('getTickets', array('parents' => 9001));
if (strpos($out, 'LegacyDumpTicket') === false) {
    $fail('getTickets snippet does not render legacy ticket after upgrade: ' . substr(preg_replace('/\s+/', ' ', strip_tags($out)), 0, 300));
}
echo "SMOKE3UD getTickets renders legacy ticket\n";

// Cleanup imported rows/objects.
$threadIds = array();
if ($rows = $modx->getCollection('tickets\Model\TicketThread', array('resource' => 9002))) {
    foreach ($rows as $row) {
        $threadIds[] = (int)$row->get('id');
    }
}
foreach (array('tickets_votes', 'tickets_stars') as $table) {
    $modx->query("DELETE FROM {$prefix}{$table} WHERE id = 9002");
}
$modx->query("DELETE FROM {$prefix}tickets_files WHERE parent = 9002");
if (!empty($threadIds)) {
    $modx->query("DELETE FROM {$prefix}tickets_comments WHERE thread IN (" . implode(',', $threadIds) . ")");
    $modx->query("DELETE FROM {$prefix}tickets_threads WHERE id IN (" . implode(',', $threadIds) . ")");
}
if ($obj = $modx->getObject('tickets\Model\Ticket', 9002)) {
    $obj->remove();
}
if ($obj = $modx->getObject('tickets\Model\TicketsSection', 9001)) {
    $obj->remove();
}
foreach (array('tickets_authors', 'tickets_author_actions') as $table) {
    $modx->query("DELETE FROM {$prefix}{$table} WHERE id = 1");
}
$modx->cacheManager->refresh();

echo "SMOKE3_UPGRADE_DUMP_OK\n";
exit(0);

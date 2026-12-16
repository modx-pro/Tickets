<?php
/**
 * Data-upgrade smoke for the MODX 3 spike (#262 gate condition):
 * seeds legacy (MODX 2) class_key/class values, runs the
 * resolve.upgrade ACTION_UPGRADE migration, and verifies the
 * rows are visible through tickets\Model queries afterwards.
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
            fwrite(STDERR, "SMOKE3UP_ERRORLOG: {$tail}\n");
        }
    }
    fwrite(STDERR, "SMOKE3UP_FAIL: {$message}\n");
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

$ticketMarker = 'Modx3UpgradeTicket' . bin2hex(random_bytes(3));
$now = date('Y-m-d H:i:s');

// Seed FQCN objects, then downgrade stored class values to the
// legacy MODX 2 spellings a 1.x database would contain.
$section = $modx->newObject('tickets\Model\TicketsSection');
$section->fromArray(array(
    'pagetitle' => 'Modx3UpgradeSection',
    'alias' => 'modx3-upgrade-section-' . bin2hex(random_bytes(4)),
    'published' => 1,
    'parent' => 0,
    'context_key' => 'web',
    'content' => 'legacy section',
    'content_type' => 1,
    'createdby' => 1,
    'createdon' => $now,
    'publishedon' => $now,
    'hidemenu' => 0,
    'deleted' => 0,
));
if (!$section->save()) {
    $fail('section fixture save failed');
}
$sectionId = (int)$section->get('id');

$ticket = $modx->newObject('tickets\Model\Ticket');
$ticket->fromArray(array(
    'pagetitle' => $ticketMarker,
    'alias' => 'modx3-upgrade-ticket-' . bin2hex(random_bytes(4)),
    'published' => 1,
    'parent' => $sectionId,
    'context_key' => 'web',
    'content' => 'legacy ticket body',
    'content_type' => 1,
    'createdby' => 1,
    'createdon' => $now,
    'publishedon' => $now,
    'hidemenu' => 0,
    'deleted' => 0,
));
if (!$ticket->save()) {
    $fail('ticket fixture save failed');
}
$ticketId = (int)$ticket->get('id');

$vote = $modx->newObject('tickets\Model\TicketVote');
$vote->fromArray(array(
    'id' => $ticketId,
    'class' => 'tickets\Model\Ticket',
    'value' => 1,
    'owner' => 1,
    'createdby' => 1,
    'createdon' => $now,
    'ip' => '127.0.0.1',
), '', true);
if (!$vote->save()) {
    $fail('vote fixture save failed');
}

$prefix = $modx->getOption('table_prefix', null, 'modx_');
$modx->query("UPDATE {$prefix}site_content SET class_key = 'Ticket' WHERE id = {$ticketId}");
$modx->query("UPDATE {$prefix}site_content SET class_key = 'TicketsSection' WHERE id = {$sectionId}");
$modx->query("UPDATE {$prefix}tickets_votes SET class = 'Ticket' WHERE id = {$ticketId}");
$modx->cacheManager->refresh(array('resource' => array('contexts' => array('web', 'mgr'))));

// Sanity: legacy rows are invisible to FQCN criteria before upgrade.
$before = $modx->getCount('tickets\Model\Ticket', array('class_key' => 'tickets\Model\Ticket', 'id' => $ticketId));
if ($before !== 0) {
    $fail('pre-upgrade sanity failed: legacy ticket unexpectedly visible (count=' . $before . ')');
}
echo "SMOKE3UP legacy rows invisible before upgrade\n";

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
echo "SMOKE3UP resolve.upgrade ACTION_UPGRADE ran\n";

// Post-upgrade visibility through the MODX 3 model.
$modx->cacheManager->refresh(array('resource' => array('contexts' => array('web', 'mgr'))));
$migratedTicket = $modx->getObject('tickets\Model\Ticket', array('class_key' => 'tickets\Model\Ticket', 'id' => $ticketId));
if (!$migratedTicket || $migratedTicket->get('pagetitle') !== $ticketMarker) {
    $fail('legacy ticket not visible after upgrade');
}
$migratedSection = $modx->getObject('tickets\Model\TicketsSection', array('class_key' => 'tickets\Model\TicketsSection', 'id' => $sectionId));
if (!$migratedSection) {
    $fail('legacy section not visible after upgrade');
}
$voteCount = $modx->getCount('tickets\Model\TicketVote', array('id' => $ticketId, 'class' => 'tickets\Model\Ticket'));
if ($voteCount !== 1) {
    $fail('legacy vote class not migrated (count=' . $voteCount . ')');
}
echo "SMOKE3UP legacy rows migrated and visible\n";

// Cleanup fixtures.
if ($obj = $modx->getObject('tickets\Model\TicketVote', array('id' => $ticketId))) {
    $obj->remove();
}
if ($obj = $modx->getObject('tickets\Model\Ticket', $ticketId)) {
    $obj->remove();
}
if ($obj = $modx->getObject('tickets\Model\TicketsSection', $sectionId)) {
    $obj->remove();
}
$modx->cacheManager->refresh();

echo "SMOKE3_UPGRADE_OK\n";
exit(0);

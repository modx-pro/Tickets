<?php
/**
 * In-process smoke for the MODX 3 web increment (#262 Phase A
 * increment 5): seeds section/ticket/thread/comment/file through
 * the tickets\Model classes, renders the remaining snippets and
 * runs the ported web processors by FQCN as the admin user.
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

$failures = array();
$check = function (bool $ok, string $label) use (&$failures) {
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . "\n";
    if (!$ok) {
        $failures[] = $label;
    }
};
$excerpt = function ($label, $out) {
    $text = trim(preg_replace('/\s+/', ' ', strip_tags((string)$out)));
    echo 'DEBUG ' . $label . ' len=' . strlen((string)$out) . ': ' . substr($text, 0, 400) . "\n";
};
$fail = function ($message) {
    $errorLog = MODX_CORE_PATH . 'cache/logs/error.log';
    if (is_file($errorLog)) {
        $tail = substr(preg_replace('/\s+/', ' ', (string)file_get_contents($errorLog)), -3000);
        if ($tail !== '') {
            fwrite(STDERR, "SMOKE3W_ERRORLOG: {$tail}\n");
        }
    }
    fwrite(STDERR, "SMOKE3W_FAIL: {$message}\n");
    exit(1);
};

// Act as the installer admin (same pattern as the comments smoke).
$admin = $modx->getObject('MODX\Revolution\modUser', 1);
if (!$admin) {
    $fail('admin user #1 not found');
}
$modx->user = $admin;
$_SESSION['modx.user.contextTokens'] = array('web' => 1, 'mgr' => 1);
$_SESSION['webValidated'] = 1;
$_SESSION['mgrValidated'] = 1;

$modx->addPackage('tickets\Model', MODX_CORE_PATH . 'components/tickets/model/', null);

$created = array('file' => null, 'comment' => null, 'thread' => null, 'ticket' => null, 'section' => null);
$cleanup = function () use ($modx, &$created) {
    foreach (array('file', 'comment', 'thread', 'ticket', 'section') as $key) {
        if ($created[$key] && $obj = $modx->getObject($created[$key]['class'], $created[$key]['id'])) {
            $obj->remove();
        }
    }
    $modx->cacheManager->refresh();
};

// --- Seed section + ticket + thread + comment + file ---
$sectionMarker = 'Modx3WebSection' . bin2hex(random_bytes(3));
$ticketMarker = 'Modx3WebTicket' . bin2hex(random_bytes(3));
$commentMarker = 'Modx3WebComment' . bin2hex(random_bytes(3));
$now = date('Y-m-d H:i:s');

$section = $modx->newObject('tickets\Model\TicketsSection');
$section->fromArray(array(
    'pagetitle' => $sectionMarker,
    'alias' => 'modx3-web-section-' . bin2hex(random_bytes(4)),
    'published' => 1,
    'parent' => 0,
    'context_key' => 'web',
    'content' => $sectionMarker,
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
$created['section'] = array('class' => 'tickets\Model\TicketsSection', 'id' => (int)$section->get('id'));

$ticket = $modx->newObject('tickets\Model\Ticket');
$ticket->fromArray(array(
    'pagetitle' => $ticketMarker,
    'alias' => 'modx3-web-ticket-' . bin2hex(random_bytes(4)),
    'published' => 1,
    'parent' => (int)$section->get('id'),
    'context_key' => 'web',
    'content' => $ticketMarker . ' body',
    'introtext' => $ticketMarker . ' intro',
    'content_type' => 1,
    // createdby=0 (guest-authored fixture) so the admin can vote
    // and star it without hitting the own-content checks.
    'createdby' => 0,
    'createdon' => $now,
    'publishedon' => $now,
    'hidemenu' => 0,
    'deleted' => 0,
));
if (!$ticket->save()) {
    $cleanup();
    $fail('ticket fixture save failed');
}
$created['ticket'] = array('class' => 'tickets\Model\Ticket', 'id' => (int)$ticket->get('id'));

$threadName = 'resource-' . (int)$ticket->get('id');
$thread = $modx->newObject('tickets\Model\TicketThread');
$thread->fromArray(array(
    'name' => $threadName,
    'resource' => (int)$ticket->get('id'),
    'createdby' => 1,
    'createdon' => $now,
    'deleted' => 0,
    'closed' => 0,
    'properties' => array('allowGuest' => 1),
));
if (!$thread->save()) {
    $cleanup();
    $fail('thread fixture save failed');
}
$created['thread'] = array('class' => 'tickets\Model\TicketThread', 'id' => (int)$thread->get('id'));

$comment = $modx->newObject('tickets\Model\TicketComment');
$comment->fromArray(array(
    'thread' => (int)$thread->get('id'),
    'parent' => 0,
    'text' => $commentMarker,
    'raw' => $commentMarker,
    'name' => 'Smoke Guest',
    'email' => 'smoke@example.com',
    'ip' => '127.0.0.1',
    'createdby' => 0,
    'createdon' => $now,
    'published' => 1,
    'deleted' => 0,
));
if (!$comment->save()) {
    $cleanup();
    $fail('comment fixture save failed');
}
$created['comment'] = array('class' => 'tickets\Model\TicketComment', 'id' => (int)$comment->get('id'));
$thread->updateLastComment();

$file = $modx->newObject('tickets\Model\TicketFile');
$file->fromArray(array(
    'class' => 'tickets\Model\Ticket',
    'parent' => (int)$ticket->get('id'),
    'name' => 'modx3-web-file.txt',
    'file' => 'modx3-web-file.txt',
    'path' => '0/',
    'url' => '',
    'source' => 1,
    'type' => 'txt',
    'thumb' => '',
    'hash' => sha1($commentMarker),
    'size' => 10,
    'createdon' => $now,
    'createdby' => 1,
    'deleted' => 0,
    'rank' => 0,
));
if (!$file->save()) {
    $cleanup();
    $fail('file fixture save failed');
}
$created['file'] = array('class' => 'tickets\Model\TicketFile', 'id' => (int)$file->get('id'));

$modx->cacheManager->refresh();
$dbTicket = $modx->getObject('tickets\Model\Ticket', (int)$ticket->get('id'));
echo 'DEBUG ticket db: ' . json_encode($dbTicket ? array(
    'pagetitle' => $dbTicket->get('pagetitle'),
    'parent' => $dbTicket->get('parent'),
    'published' => $dbTicket->get('published'),
    'deleted' => $dbTicket->get('deleted'),
    'class_key' => $dbTicket->get('class_key'),
    'createdby' => $dbTicket->get('createdby'),
) : null) . "\n";
$dbSection = $modx->getObject('tickets\Model\TicketsSection', (int)$section->get('id'));
echo 'DEBUG section db: ' . json_encode($dbSection ? array(
    'pagetitle' => $dbSection->get('pagetitle'),
    'parent' => $dbSection->get('parent'),
    'published' => $dbSection->get('published'),
    'class_key' => $dbSection->get('class_key'),
) : null) . "\n";
$modx->switchContext('web');
$modx->resource = $modx->getObject('tickets\Model\Ticket', (int)$ticket->get('id'));

// --- Snippet renders ---
$out = (string)$modx->runSnippet('getTicketsSections', array('parents' => 0));
$excerpt('getTicketsSections', $out);
$check(strpos($out, $sectionMarker) !== false, 'getTicketsSections renders seeded section');

$out = (string)$modx->runSnippet('getTickets', array('parents' => (int)$section->get('id')));
$excerpt('getTickets', $out);
$check(strpos($out, $ticketMarker) !== false, 'getTickets renders seeded ticket');

$out = (string)$modx->runSnippet('getComments', array('threads' => (int)$thread->get('id')));
$excerpt('getComments', $out);
$check(strpos($out, $commentMarker) !== false, 'getComments renders seeded comment');


$out = (string)$modx->runSnippet('TicketMeta', array('id' => (int)$ticket->get('id')));
$excerpt('TicketMeta', $out);
$check(strpos($out, $sectionMarker) !== false, 'TicketMeta renders seeded ticket meta');

$out = (string)$modx->runSnippet('TicketLatest', array('action' => 'tickets'));
$check(strpos($out, $ticketMarker) !== false, 'TicketLatest(tickets) renders seeded ticket');

$out = (string)$modx->runSnippet('TicketLatest', array('action' => 'comments'));
$excerpt('TicketLatestComments', $out);
$check(strpos($out, $ticketMarker) !== false && strpos($out, 'Smoke Guest') !== false, 'TicketLatest(comments) renders seeded comment');

$out = (string)$modx->runSnippet('TicketForm', array(
    'parents' => 0,
    'resources' => '',
    'allowedFields' => 'pagetitle,content',
));
$excerpt('TicketForm', $out);
$check(strpos($out, $sectionMarker) !== false, 'TicketForm renders section options');

$out = (string)$modx->runSnippet('subscribeAuthor', array('createdby' => 1));
$check($out !== '' && strpos($out, '1') !== false, 'subscribeAuthor renders for admin');

$out = (string)$modx->runSnippet('getStars', array('class' => 'Ticket', 'user' => 1));
$check($out === false || $out === '', 'getStars empty before starring');

// --- Processors by FQCN ---
$run = function ($fqcn, $props) use ($modx) {
    return $modx->runProcessor($fqcn, $props, array(
        'processors_path' => MODX_CORE_PATH . 'components/tickets/processors/',
    ));
};

$response = $run('Tickets\Processors\Web\Section\GetList', array(
    'context' => 'web', 'limit' => 0, 'parents' => 0,
));
$check(!$response->isError(), 'Section GetList processor runs: ' . $response->getMessage());
$excerpt('SectionGetList', $response->getResponse());
$check(strpos($response->getResponse(), $sectionMarker) !== false, 'Section GetList returns seeded section');

$response = $run('Tickets\Processors\Web\Ticket\GetList', array(
    'parents' => (int)$section->get('id'), 'limit' => 0,
));
$check(!$response->isError(), 'Ticket GetList processor runs: ' . $response->getMessage());
$excerpt('TicketGetList', $response->getResponse());
$check(strpos($response->getResponse(), $ticketMarker) !== false, 'Ticket GetList returns seeded ticket');

$response = $run('Tickets\Processors\Web\Thread\Get', array('thread' => $threadName));
$check(!$response->isError(), 'Thread Get processor runs: ' . $response->getMessage());
$excerpt('ThreadGet', $response->getResponse());
$check(strpos($response->getResponse(), $commentMarker) !== false, 'Thread Get returns seeded comment');

$response = $run('Tickets\Processors\Web\Comment\Vote', array('id' => (int)$comment->get('id'), 'value' => 1));
$check(!$response->isError(), 'Comment Vote processor runs: ' . $response->getMessage());

// modResource::beforeSave forces createdby to the current user
// on insert; flip the fixture to a guest author so the admin's
// vote is not rejected as voting for one's own ticket.
$ticketRow = $modx->getObject('tickets\Model\Ticket', (int)$ticket->get('id'));
$ticketRow->set('createdby', 0);
$ticketRow->save();

$response = $run('Tickets\Processors\Web\Ticket\Vote', array('id' => (int)$ticket->get('id'), 'value' => 1));
$check(!$response->isError(), 'Ticket Vote processor runs: ' . $response->getMessage());

$response = $run('Tickets\Processors\Web\Comment\Star', array('id' => (int)$comment->get('id')));
$check(!$response->isError(), 'Comment Star processor runs: ' . $response->getMessage());

$response = $run('Tickets\Processors\Web\Ticket\Star', array('id' => (int)$ticket->get('id')));
$check(!$response->isError(), 'Ticket Star processor runs: ' . $response->getMessage());


$out = (string)$modx->runSnippet('getStars', array('class' => 'Ticket', 'user' => 1));
$check(strpos($out, $ticketMarker) !== false, 'getStars renders starred ticket after Ticket Star');

$response = $run('Tickets\Processors\Web\File\Desc', array('id' => (int)$file->get('id'), 'description' => 'Smoke desc'));
$check(!$response->isError(), 'File Desc processor runs: ' . $response->getMessage());
$check($modx->getObject('tickets\Model\TicketFile', (int)$file->get('id'))->get('description') === 'Smoke desc', 'File Desc persisted');

$response = $run('Tickets\Processors\Web\File\Sort', array('rank' => array(5 => (int)$file->get('id'))));
$check(!$response->isError(), 'File Sort processor runs: ' . $response->getMessage());
$check((int)$modx->getObject('tickets\Model\TicketFile', (int)$file->get('id'))->get('rank') === 5, 'File Sort persisted');

$response = $run('Tickets\Processors\Web\File\Delete', array('id' => (int)$file->get('id')));
$check(!$response->isError(), 'File Delete processor runs: ' . $response->getMessage());
$check((int)$modx->getObject('tickets\Model\TicketFile', (int)$file->get('id'))->get('deleted') === 1, 'File Delete toggled deleted');

// Delete/Undelete are owner-only: reassign authorship to the
// admin after the vote/star checks above used createdby=0.
$ticketRow = $modx->getObject('tickets\Model\Ticket', (int)$ticket->get('id'));
$ticketRow->set('createdby', 1);
$ticketRow->save();

$response = $run('Tickets\Processors\Web\Ticket\Delete', array('id' => (int)$ticket->get('id')));
$check(!$response->isError(), 'Ticket Delete processor runs: ' . $response->getMessage());
$check((int)$modx->getObject('MODX\Revolution\modResource', (int)$ticket->get('id'))->get('deleted') === 1, 'Ticket Delete soft-deleted the ticket');

$response = $run('Tickets\Processors\Web\Ticket\Undelete', array('id' => (int)$ticket->get('id')));
$check(!$response->isError(), 'Ticket Undelete processor runs: ' . $response->getMessage());
$check((int)$modx->getObject('MODX\Revolution\modResource', (int)$ticket->get('id'))->get('deleted') === 0, 'Ticket Undelete restored the ticket');

$cleanup();

if (!empty($failures)) {
    $errorLog = MODX_CORE_PATH . 'cache/logs/error.log';
    if (is_file($errorLog)) {
        echo 'DEBUG MODX errorlog tail: ' . substr(preg_replace('/\s+/', ' ', (string)file_get_contents($errorLog)), -4000) . "\n";
    }
    fwrite(STDERR, 'SMOKE3W_FAIL: ' . implode('; ', $failures) . "\n");
    exit(1);
}
echo "SMOKE3_WEB_OK\n";
exit(0);

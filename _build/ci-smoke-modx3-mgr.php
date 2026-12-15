<?php
/**
 * In-process smoke for the MODX 3 mgr increment (#262 Phase A
 * increment 6): runs the ported mgr processors by FQCN as the
 * admin user in the mgr context, asserting DB state transitions.
 * Seeds fixtures through the tickets\Model classes where a
 * processor test needs a pre-existing object.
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
            fwrite(STDERR, "SMOKE3M_ERRORLOG: {$tail}\n");
        }
    }
    fwrite(STDERR, "SMOKE3M_FAIL: {$message}\n");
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

$run = function ($fqcn, $props = array()) use ($modx) {
    return $modx->runProcessor($fqcn, $props, array(
        'processors_path' => MODX_CORE_PATH . 'components/tickets/processors/',
    ));
};
$runOk = function ($fqcn, $props, $label) use ($run, $check, $excerpt) {
    $response = $run($fqcn, $props);
    $check(!$response->isError(), $label . ' runs: ' . $response->getMessage());
    if ($response->isError()) {
        $excerpt($label, $response->getResponse());
    }

    return $response;
};

$now = date('Y-m-d H:i:s');
$sectionMarker = 'Modx3MgrSection' . bin2hex(random_bytes(3));
$ticketMarker = 'Modx3MgrTicket' . bin2hex(random_bytes(3));
$commentMarker = 'Modx3MgrComment' . bin2hex(random_bytes(3));

// --- Seed section/ticket/thread/comment/author via model ---
$section = $modx->newObject('tickets\Model\TicketsSection');
$section->fromArray(array(
    'pagetitle' => $sectionMarker,
    'alias' => 'modx3-mgr-section-' . bin2hex(random_bytes(4)),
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
    'properties' => array('subscribers' => array(1)),
));
if (!$section->save()) {
    $fail('section fixture save failed');
}
$sectionId = (int)$section->get('id');

$ticket = $modx->newObject('tickets\Model\Ticket');
$ticket->fromArray(array(
    'pagetitle' => $ticketMarker,
    'alias' => 'modx3-mgr-ticket-' . bin2hex(random_bytes(4)),
    'published' => 1,
    'parent' => $sectionId,
    'context_key' => 'web',
    'content' => $ticketMarker . ' body',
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

$thread = $modx->newObject('tickets\Model\TicketThread');
$thread->fromArray(array(
    'name' => 'resource-' . $ticketId,
    'resource' => $ticketId,
    'createdby' => 1,
    'createdon' => $now,
    'deleted' => 0,
    'closed' => 0,
));
if (!$thread->save()) {
    $fail('thread fixture save failed');
}
$threadId = (int)$thread->get('id');

$comment = $modx->newObject('tickets\Model\TicketComment');
$comment->fromArray(array(
    'thread' => $threadId,
    'parent' => 0,
    'text' => $commentMarker,
    'raw' => $commentMarker,
    'name' => 'Mgr Admin',
    'email' => 'admin@example.com',
    'ip' => '127.0.0.1',
    'createdby' => 1,
    'createdon' => $now,
    'published' => 1,
    'deleted' => 0,
));
if (!$comment->save()) {
    $fail('comment fixture save failed');
}
$commentId = (int)$comment->get('id');
$thread->updateLastComment();

$author = $modx->newObject('tickets\Model\TicketAuthor');
$author->fromArray(array('id' => 1, 'rating' => 5), '', true);
if (!$author->save()) {
    $fail('author fixture save failed');
}

$modx->cacheManager->refresh();

// --- Section processors ---
$response = $runOk('Tickets\Processors\Mgr\Section\Create', array(
    'pagetitle' => $sectionMarker . 'Created',
    'parent' => 0,
    'context_key' => 'web',
    'published' => 1,
    'template' => 0,
), 'Section Create');
$createdSection = $modx->getObject('tickets\Model\TicketsSection', array('pagetitle' => $sectionMarker . 'Created'));
$check($createdSection !== null, 'Section Create persisted section');
$check($createdSection && $createdSection->get('class_key') === 'tickets\Model\TicketsSection', 'Section Create stored FQCN class_key');
$createdSectionId = $createdSection ? (int)$createdSection->get('id') : 0;

if ($createdSectionId) {
    $response = $runOk('Tickets\Processors\Mgr\Section\Update', array(
        'class_key' => 'tickets\Model\TicketsSection',
        'id' => $createdSectionId,
        'pagetitle' => $sectionMarker . 'Updated',
        'parent' => 0,
        'context_key' => 'web',
    ), 'Section Update');
    $reloaded = $modx->getObject('tickets\Model\TicketsSection', $createdSectionId);
    $check($reloaded && $reloaded->get('pagetitle') === $sectionMarker . 'Updated', 'Section Update persisted pagetitle');
}

$response = $runOk('Tickets\Processors\Mgr\Section\GetList', array(
    'query' => $sectionMarker, 'limit' => 0,
), 'Section GetList');
$check(strpos($response->getResponse(), $sectionMarker) !== false, 'Section GetList returns seeded section');

// --- Ticket processors ---
$response = $runOk('Tickets\Processors\Mgr\Ticket\Create', array(
    'parent' => $sectionId,
    'pagetitle' => $ticketMarker . 'Created',
    'content' => $ticketMarker . ' created content',
    'context_key' => 'web',
    'published' => 0,
    'template' => 0,
), 'Ticket Create');
$createdTicket = $modx->getObject('tickets\Model\Ticket', array('pagetitle' => $ticketMarker . 'Created'));
$check($createdTicket !== null, 'Ticket Create persisted ticket');
$check($createdTicket && $createdTicket->get('class_key') === 'tickets\Model\Ticket', 'Ticket Create stored FQCN class_key');
$createdTicketId = $createdTicket ? (int)$createdTicket->get('id') : 0;

if ($createdTicketId) {
    $response = $runOk('Tickets\Processors\Mgr\Ticket\Update', array(
        'class_key' => 'tickets\Model\Ticket',
        'id' => $createdTicketId,
        'parent' => $sectionId,
        'pagetitle' => $ticketMarker . 'Updated',
        'content' => $ticketMarker . ' updated content',
        'context_key' => 'web',
    ), 'Ticket Update');
    $reloaded = $modx->getObject('tickets\Model\Ticket', $createdTicketId);
    $check($reloaded && $reloaded->get('pagetitle') === $ticketMarker . 'Updated', 'Ticket Update persisted pagetitle');

    $runOk('Tickets\Processors\Mgr\Ticket\Publish', array('id' => $createdTicketId), 'Ticket Publish');
    $check((int)$modx->getObject('tickets\Model\Ticket', $createdTicketId)->get('published') === 1, 'Ticket Publish set published=1');

    $runOk('Tickets\Processors\Mgr\Ticket\Unpublish', array('id' => $createdTicketId), 'Ticket Unpublish');
    $check((int)$modx->getObject('tickets\Model\Ticket', $createdTicketId)->get('published') === 0, 'Ticket Unpublish set published=0');

    $runOk('Tickets\Processors\Mgr\Ticket\Multiple', array(
        'method' => 'publish', 'ids' => json_encode(array($createdTicketId)),
    ), 'Ticket Multiple publish');
    $check((int)$modx->getObject('tickets\Model\Ticket', $createdTicketId)->get('published') === 1, 'Ticket Multiple published');

    $runOk('Tickets\Processors\Mgr\Ticket\Delete', array('id' => $createdTicketId), 'Ticket Delete');
    $check((int)$modx->getObject('MODX\Revolution\modResource', $createdTicketId)->get('deleted') === 1, 'Ticket Delete soft-deleted');

    $runOk('Tickets\Processors\Mgr\Ticket\Undelete', array('id' => $createdTicketId), 'Ticket Undelete');
    $check((int)$modx->getObject('MODX\Revolution\modResource', $createdTicketId)->get('deleted') === 0, 'Ticket Undelete restored');
}

$response = $runOk('Tickets\Processors\Mgr\Ticket\GetList', array(
    'parent' => $sectionId, 'limit' => 0,
), 'Ticket GetList');
$check(strpos($response->getResponse(), $ticketMarker) !== false, 'Ticket GetList returns seeded ticket');

// --- Comment processors ---
$response = $runOk('Tickets\Processors\Mgr\Comment\Create', array(
    'thread' => $threadId, 'parent' => 0, 'text' => $commentMarker . 'Created',
), 'Comment Create');
$createdComment = $modx->getObject('tickets\Model\TicketComment', array('raw' => $commentMarker . 'Created'));
$check($createdComment !== null, 'Comment Create persisted comment');
$createdCommentId = $createdComment ? (int)$createdComment->get('id') : 0;

$response = $runOk('Tickets\Processors\Mgr\Comment\Get', array('id' => $createdCommentId), 'Comment Get');
$check(!empty($response->getObject()['id']), 'Comment Get returned comment');

if ($createdCommentId) {
    $runOk('Tickets\Processors\Mgr\Comment\Update', array(
        'id' => $createdCommentId, 'text' => $commentMarker . 'Updated',
        'name' => 'Mgr Admin', 'email' => 'admin@example.com',
    ), 'Comment Update');
    $reloaded = $modx->getObject('tickets\Model\TicketComment', $createdCommentId);
    $check($reloaded && $reloaded->get('raw') === $commentMarker . 'Updated', 'Comment Update persisted raw text');

    $runOk('Tickets\Processors\Mgr\Comment\Multiple', array(
        'method' => 'unpublish', 'ids' => json_encode(array($createdCommentId)),
    ), 'Comment Multiple unpublish');
    $check((int)$modx->getObject('tickets\Model\TicketComment', $createdCommentId)->get('published') === 0, 'Comment Multiple unpublished');
}

$runOk('Tickets\Processors\Mgr\Comment\Unpublish', array('id' => $commentId), 'Comment Unpublish');
$check((int)$modx->getObject('tickets\Model\TicketComment', $commentId)->get('published') === 0, 'Comment Unpublish set published=0');

$response = $runOk('Tickets\Processors\Mgr\Comment\GetUnpublishedCount', array('parents' => $ticketId), 'Comment GetUnpublishedCount');
$check(!empty($response->getObject()['count']), 'Comment GetUnpublishedCount counted unpublished');

$runOk('Tickets\Processors\Mgr\Comment\Publish', array('id' => $commentId), 'Comment Publish');
$check((int)$modx->getObject('tickets\Model\TicketComment', $commentId)->get('published') === 1, 'Comment Publish set published=1');

$response = $runOk('Tickets\Processors\Mgr\Comment\GetList', array(
    'threads' => $threadId, 'limit' => 0,
), 'Comment GetList');
$check(strpos($response->getResponse(), $commentMarker) !== false, 'Comment GetList returns seeded comment');

$runOk('Tickets\Processors\Mgr\Comment\Delete', array('id' => $commentId), 'Comment Delete');
$check((int)$modx->getObject('tickets\Model\TicketComment', $commentId)->get('deleted') === 1, 'Comment Delete set deleted=1');

$runOk('Tickets\Processors\Mgr\Comment\Undelete', array('id' => $commentId), 'Comment Undelete');
$check((int)$modx->getObject('tickets\Model\TicketComment', $commentId)->get('deleted') === 0, 'Comment Undelete restored comment');

if ($createdCommentId) {
    $runOk('Tickets\Processors\Mgr\Comment\Remove', array('id' => $createdCommentId), 'Comment Remove');
    $check(!$modx->getObject('tickets\Model\TicketComment', $createdCommentId), 'Comment Remove deleted the row');
}

// --- Thread processors ---
$response = $runOk('Tickets\Processors\Mgr\Thread\Get', array('id' => $threadId), 'Thread Get');
$check(!empty($response->getObject()['id']), 'Thread Get returned thread');

$response = $runOk('Tickets\Processors\Mgr\Thread\GetList', array(
    'query' => $ticketMarker, 'limit' => 0,
), 'Thread GetList');
$check(strpos($response->getResponse(), 'resource-' . $ticketId) !== false, 'Thread GetList returns seeded thread');

$runOk('Tickets\Processors\Mgr\Thread\Close', array('id' => $threadId), 'Thread Close');
$check((int)$modx->getObject('tickets\Model\TicketThread', $threadId)->get('closed') === 1, 'Thread Close set closed=1');

$runOk('Tickets\Processors\Mgr\Thread\Open', array('id' => $threadId), 'Thread Open');
$check((int)$modx->getObject('tickets\Model\TicketThread', $threadId)->get('closed') === 0, 'Thread Open set closed=0');

$runOk('Tickets\Processors\Mgr\Thread\Multiple', array(
    'method' => 'close', 'ids' => json_encode(array($threadId)),
), 'Thread Multiple close');
$check((int)$modx->getObject('tickets\Model\TicketThread', $threadId)->get('closed') === 1, 'Thread Multiple closed');

$runOk('Tickets\Processors\Mgr\Thread\Delete', array('id' => $threadId), 'Thread Delete');
$check((int)$modx->getObject('tickets\Model\TicketThread', $threadId)->get('deleted') === 1, 'Thread Delete set deleted=1');

$runOk('Tickets\Processors\Mgr\Thread\Undelete', array('id' => $threadId), 'Thread Undelete');
$check((int)$modx->getObject('tickets\Model\TicketThread', $threadId)->get('deleted') === 0, 'Thread Undelete restored thread');

// Thread remove cascades comments: separate fixture thread.
$thread2 = $modx->newObject('tickets\Model\TicketThread');
$thread2->fromArray(array(
    'name' => 'resource-' . $ticketId . '-remove', 'resource' => $ticketId,
    'createdby' => 1, 'createdon' => $now, 'deleted' => 0, 'closed' => 0,
));
$thread2->save();
$comment2 = $modx->newObject('tickets\Model\TicketComment');
$comment2->fromArray(array(
    'thread' => (int)$thread2->get('id'), 'parent' => 0,
    'text' => $commentMarker . 'Cascade', 'raw' => $commentMarker . 'Cascade',
    'name' => 'Mgr Admin', 'email' => 'admin@example.com', 'ip' => '127.0.0.1',
    'createdby' => 1, 'createdon' => $now, 'published' => 1, 'deleted' => 0,
));
$comment2->save();
$runOk('Tickets\Processors\Mgr\Thread\Remove', array('id' => (int)$thread2->get('id')), 'Thread Remove');
$check(!$modx->getObject('tickets\Model\TicketThread', (int)$thread2->get('id')), 'Thread Remove deleted the thread');
$check(!$modx->getObject('tickets\Model\TicketComment', (int)$comment2->get('id')), 'Thread Remove cascaded to comments');

// --- Author processors ---
$response = $runOk('Tickets\Processors\Mgr\Author\GetList', array(
    'query' => 'admin', 'limit' => 0,
), 'Author GetList');
$check(strpos($response->getResponse(), 'admin') !== false, 'Author GetList returns seeded author');

$response = $runOk('Tickets\Processors\Mgr\Author\Rebuild', array('start' => 0), 'Author Rebuild');
$check(!empty($response->getObject()['processed']), 'Author Rebuild processed users');

// --- Subscribe processors ---
$response = $runOk('Tickets\Processors\Mgr\Subscribe\GetList', array(
    'parents' => $sectionId, 'limit' => 0,
), 'Subscribe GetList');
$check(strpos($response->getResponse(), 'admin') !== false, 'Subscribe GetList returns subscriber');

$runOk('Tickets\Processors\Mgr\Subscribe\Unsubscribe', array(
    'ids' => array(1), 'parents' => $sectionId,
), 'Subscribe Unsubscribe');
$props = $modx->getObject('tickets\Model\TicketsSection', $sectionId)->get('properties');
$check(empty($props['subscribers']), 'Subscribe Unsubscribe removed subscriber');

$sectionRow = $modx->getObject('tickets\Model\TicketsSection', $sectionId);
$sectionRow->set('properties', array('subscribers' => array(1)));
$sectionRow->save();
$runOk('Tickets\Processors\Mgr\Subscribe\Multiple', array(
    'method' => 'unsubscribe', 'ids' => json_encode(array(1)), 'parents' => $sectionId,
), 'Subscribe Multiple unsubscribe');
$props = $modx->getObject('tickets\Model\TicketsSection', $sectionId)->get('properties');
$check(empty($props['subscribers']), 'Subscribe Multiple removed subscriber');

if (!empty($failures)) {
    $errorLog = MODX_CORE_PATH . 'cache/logs/error.log';
    if (is_file($errorLog)) {
        echo 'DEBUG MODX errorlog tail: ' . substr(preg_replace('/\s+/', ' ', (string)file_get_contents($errorLog)), -4000) . "\n";
    }
    fwrite(STDERR, 'SMOKE3M_FAIL: ' . implode('; ', $failures) . "\n");
    exit(1);
}
echo "SMOKE3_MGR_OK\n";
exit(0);

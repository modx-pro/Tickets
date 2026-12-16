<?php

define('MODX_API_MODE', true);

/** @noinspection PhpIncludeInspection */
require_once dirname(dirname(dirname(dirname(dirname(__FILE__))))) . '/index.php';
/** @var modX $modx */
$modx->services->add('error', new \MODX\Revolution\Error\modError($modx));
$modx->error = $modx->services->get('error');
$modx->getRequest();
$modx->setLogLevel(\MODX\Revolution\modX::LOG_LEVEL_ERROR);
$modx->setLogTarget('FILE');
$modx->error->message = null;

$time = time();

$sections = $modx->getIterator('tickets\\Model\\TicketsSection', array('class_key' => 'tickets\\Model\\TicketsSection'));
/** @var TicketsSection $section */
foreach ($sections as $section) {
    $ratings = $section->getProperties('ratings');
    if (isset($ratings['days_ticket_vote']) && $ratings['days_ticket_vote'] != '') {
        $max = (float)$ratings['days_ticket_vote'] * 86400;
        $sql = "
            DELETE Vote FROM {$modx->getTableName('tickets\\Model\\TicketVote')} Vote
            JOIN {$modx->getTableName('tickets\\Model\\Ticket')} Ticket
            ON (Ticket.id = Vote.id AND Vote.class = 'tickets\\Model\\Ticket')
            WHERE Ticket.parent = {$section->id} AND UNIX_TIMESTAMP(Vote.createdon) > (Ticket.createdon + {$max});
        ";
        $c = $modx->prepare($sql);
        $c->execute();
    }
    if (isset($ratings['days_comment_vote']) && $ratings['days_comment_vote'] != '') {
        $max = (float)$ratings['days_comment_vote'] * 86400;
        $sql = "
            DELETE Vote FROM {$modx->getTableName('tickets\\Model\\TicketVote')} Vote
            JOIN {$modx->getTableName('tickets\\Model\\TicketComment')} Comment
            ON (Comment.id = Vote.id AND Vote.class = 'tickets\\Model\\TicketComment')
            JOIN {$modx->getTableName('tickets\\Model\\TicketThread')} Thread
            ON (Thread.id = Comment.thread)
            JOIN {$modx->getTableName('tickets\\Model\\Ticket')} Ticket
            ON (Ticket.id = Thread.resource)
            WHERE Ticket.parent = {$section->id} AND UNIX_TIMESTAMP(Vote.createdon) > (UNIX_TIMESTAMP(Comment.createdon) + {$max});
        ";
        $c = $modx->prepare($sql);
        $c->execute();
    }
}

$comments = $modx->getIterator('tickets\\Model\\TicketComment');
/** @var TicketComment $comment */
foreach ($comments as $comment) {
    $comment->updateRating();
}

echo "Done in " . (time() - $time) . " sec.\n\n";
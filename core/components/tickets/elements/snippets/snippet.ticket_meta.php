<?php
/** @var array $scriptProperties */
/** @var Tickets $Tickets */
$Tickets = new \Tickets\Tickets($modx, $scriptProperties);
$Tickets->initialize($modx->context->key, $scriptProperties);

$scriptProperties['nestedChunkPrefix'] = 'tickets_';
/** @var pdoFetch $pdoFetch */
$pdoFetch = $modx->getService('pdoFetch');
$pdoFetch->setConfig($scriptProperties);
$pdoFetch->addTime('pdoTools loaded');

if (empty($id)) {
    $id = $modx->resource->id;
}
/** @var \tickets\Model\Ticket|\MODX\Revolution\modResource $ticket */
if (!$ticket = $modx->getObject('MODX\Revolution\modResource', array('id' => $id))) {
    return 'Could not load resource with id = ' . $id;
}

// Short $class stays the legacy discriminator for the branches
// below; DB criteria use the FQCN class names.
$class = $ticket instanceof \tickets\Model\Ticket
    ? 'tickets\Model\Ticket'
    : 'MODX\Revolution\modResource';

/** @var \tickets\Model\TicketTotal $total */
if ($class == 'tickets\Model\Ticket' && $total = $ticket->getOne('Total')) {
    $total->fetchValues();
    $total->save();
}
$data = $ticket->toArray();
$data['date_ago'] = $Tickets->dateFormat($data['createdon']);

$vote = $pdoFetch->getObject('tickets\Model\TicketVote',
    array(
        'id' => $ticket->id,
        'class' => 'tickets\Model\Ticket',
        'createdby' => $modx->user->id,
    ),
    array(
        'select' => 'value',
        'sortby' => 'id',
    )
);
if (!empty($vote)) {
    $data['vote'] = $vote['value'];
}

$star = $modx->getCount('tickets\Model\TicketStar', array('id' => $ticket->id, 'class' => 'tickets\Model\Ticket', 'createdby' => $modx->user->id));
$data['stared'] = !empty($star);
$data['unstared'] = empty($star);

if ($class != 'tickets\Model\Ticket') {
    // Rating
    if (!$modx->user->id || $modx->user->id == $ticket->createdby) {
        $data['voted'] = 0;
    } else {
        $q = $modx->newQuery('tickets\Model\TicketVote');
        $q->where(array('id' => $ticket->id, 'createdby' => $modx->user->id, 'class' => 'tickets\Model\Ticket'));
        $q->select('`value`');
        $tstart = microtime(true);
        if ($q->prepare() && $q->stmt->execute()) {
            $modx->startTime += microtime(true) - $tstart;
            $modx->executedQueries++;
            $voted = $q->stmt->fetchColumn();
            if ($voted > 0) {
                $voted = 1;
            } elseif ($voted < 0) {
                $voted = -1;
            }
            $data['voted'] = $voted;
        }
    }
    $data['can_vote'] = $data['voted'] === false && $Tickets->authenticated && $modx->user->id != $ticket->createdby;
    $data = array_merge($ticket->getProperties('tickets'), $data);
    if (!isset($data['rating'])) {
        $data['rating'] = $data['rating_total'] = $data['rating_plus'] = $data['rating_minus'] = 0;
    }

    // Views
    $data['views'] = $modx->getCount('tickets\Model\TicketView', array('parent' => $ticket->id));

    // Comments
    $data['comments'] = 0;
    $thread = empty($thread)
        ? 'resource-' . $ticket->id
        : $thread;
    $q = $modx->newQuery('tickets\Model\TicketThread', array('name' => $thread));
    $q->leftJoin('tickets\Model\TicketComment', 'TicketComment',
        "TicketThread.id = TicketComment.thread AND TicketComment.published = 1"
    );
    $q->select('COUNT(`TicketComment`.`id`) as `comments`');
    $tstart = microtime(true);
    if ($q->prepare() && $q->stmt->execute()) {
        $modx->startTime += microtime(true) - $tstart;
        $modx->executedQueries++;
        $data['comments'] = (int)$q->stmt->fetchColumn();
    }

    // Stars
    $data['stars'] = $modx->getCount('tickets\Model\TicketStar', array('id' => $ticket->id, 'class' => 'tickets\Model\Ticket'));
}

if ($data['rating'] > 0) {
    $data['rating'] = '+' . $data['rating'];
    $data['rating_positive'] = 1;
} elseif ($data['rating'] < 0) {
    $data['rating_negative'] = 1;
}
$data['rating_total'] = abs((int)$data['rating_plus']) + abs((int)$data['rating_minus']);

/** @var \tickets\Model\TicketsSection $section */
if ($section = $modx->getObject('tickets\Model\TicketsSection', array('id' => $ticket->parent))) {
    $data = array_merge($data, $section->toArray('section.'));
}
if (isset($data['section.properties']['ratings']['days_ticket_vote'])) {
    if ($data['section.properties']['ratings']['days_ticket_vote'] !== '') {
        $max = strtotime($data['createdon']) + ((float)$data['section.properties']['ratings']['days_ticket_vote'] * 86400);
        if (time() > $max) {
            $data['cant_vote'] = 1;
        }
    }
}
if (!isset($data['cant_vote'])) {
    if (!$Tickets->authenticated || $modx->user->id == $ticket->createdby) {
        $data['cant_vote'] = 1;

    } elseif (array_key_exists('vote', $data)) {
        if ($data['vote'] == '') {
            $data['can_vote'] = 1;
        } elseif ($data['vote'] > 0) {
            $data['voted_plus'] = 1;
            $data['cant_vote'] = 1;
        } elseif ($data['vote'] < 0) {
            $data['voted_minus'] = 1;
            $data['cant_vote'] = 1;
        } else {
            $data['voted_none'] = 1;
            $data['cant_vote'] = 1;
        }
    } else {
        $data['can_vote'] = 1;
    }
}

$data['active'] = (int)!empty($data['can_vote']);
$data['inactive'] = (int)!empty($data['cant_vote']);
$data['can_star'] = $Tickets->authenticated;

if (!empty($getUser)) {
    $fields = $modx->getFieldMeta('MODX\Revolution\modUserProfile');
    // sessionid excluded: pdoTools3 rejects sensitive user columns.
    unset($fields['sessionid']);
    $user = $pdoFetch->getObject('MODX\Revolution\modUserProfile', array('internalKey' => $ticket->createdby), array(
        'innerJoin' => array(
            'modUser' => array('class' => 'MODX\Revolution\modUser', 'on' => 'modUserProfile.internalKey = modUser.id'),
        ),
        'select' => array(
            'modUserProfile' => implode(',', array_keys($fields)),
            'modUser' => 'username',
        ),
    ));
    if ($user) {
        $data = array_merge($data, $user);
    }
}

if (!empty($getFiles)) {
    $where = array('deleted' => 0, 'class' => 'tickets\Model\Ticket', 'parent' => $ticket->id);
    $collection = $pdoFetch->getCollection('tickets\Model\TicketFile', $where, array('sortby' => 'createdon', 'sortdir' => 'ASC'));
    $data['files'] = $content = '';
    if (!empty($unusedFiles)) {
        $content = $ticket->getContent();
    }
    foreach ($collection as $item) {
        if ($content && strpos($content, $item['url']) !== false) {
            continue;
        }
        $item['size'] = round($item['size'] / 1024, 2);
        $data['files'] .= !empty($tplFile)
            ? $Tickets->getChunk($tplFile, $item)
            : $Tickets->getChunk('', $item);
    }
    $data['has_files'] = !empty($data['files']);
}
$data['id'] = $ticket->get('id');

return !empty($tpl)
    ? $Tickets->getChunk($tpl, $data)
    : $Tickets->getChunk('', $data);

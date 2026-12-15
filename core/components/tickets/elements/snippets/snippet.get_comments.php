<?php
/** @var array $scriptProperties */
/** @var Tickets $Tickets */
$Tickets = new \Tickets\Tickets($modx, $scriptProperties);
$Tickets->initialize($modx->context->key, $scriptProperties);

/** @var pdoFetch $pdoFetch */
$pdoFetch = $modx->getService('pdoFetch');
// pdoTools3 fast mode renders via Fenom, which does not process
// MODX 2 [[+placeholder]] chunk syntax; force the parser path.
$scriptProperties['fastMode'] = false;
$pdoFetch->setConfig($scriptProperties);
$pdoFetch->addTime('pdoTools loaded');

$tpl = $modx->getOption('tpl', $scriptProperties, 'tpl.Tickets.comment.list.row');
$outputSeparator = $modx->getOption('outputSeparator', $scriptProperties, "\n");

// Define threads of comments
if (!empty($parents) || !empty($resources) || !empty($threads)) {
    $where = array();
    $options = array(
        'innerJoin' => array(
            'Thread' => array(
                'class' => 'tickets\Model\TicketThread',
                'on' => '`Ticket`.`id` = `Thread`.`resource`',
            ),
        ),
        // All threads per ticket, not an arbitrary one (also
        // satisfies MySQL 8 ONLY_FULL_GROUP_BY, #263).
        'groupby' => '`Ticket`.`id`, `Thread`.`id`',
        'select' => array('Thread' => '`Thread`.`id`'),
        'showUnpublished' => !empty($showUnpublished),
        'showDeleted' => !empty($showDeleted),
        'depth' => isset($depth)
            ? (int)$depth
            : 10,
    );
    if (!empty($parents)) {
        $options['parents'] = $parents;
    }
    if (!empty($resources)) {
        $options['resources'] = $resources;
    }
    if (!empty($threads)) {
        $threads = array_map('trim', explode(',', $threads));
        $threads_in = $threads_out = array();
        foreach ($threads as $v) {
            if (!is_numeric($v)) {
                continue;
            }
            if ($v[0] == '-') {
                $threads_out[] = abs($v);
            } else {
                $threads_in[] = abs($v);
            }
        }
        if (!empty($threads_in)) {
            $where['Thread.id:IN'] = $threads_in;
        }
        if (!empty($threads_out)) {
            $where['Thread.id:NOT IN'] = $threads_out;
        }
    }

    $rows = $pdoFetch->getCollection('tickets\Model\Ticket', $where, $options);
    $threads = array();
    foreach ($rows as $item) {
        $threads[] = $item['id'];
    }
    if (!count($threads)) {
        return;
    };
}

// Prepare query to db
$class = 'tickets\Model\TicketComment';
$where = array();
if (empty($showUnpublished)) {
    $where['published'] = 1;
}
if (empty($showDeleted)) {
    $where['deleted'] = 0;
}

// Filter by user
if (!empty($user)) {
    $user = array_map('trim', explode(',', $user));
    $user_id = $user_username = array();
    foreach ($user as $v) {
        if (is_numeric($v)) {
            $user_id[] = $v;
        } else {
            $user_username[] = $v;
        }
    }
    if (!empty($user_id) && !empty($user_username)) {
        // Parameterized OR group instead of interpolating usernames
        // into a raw SQL fragment (#238).
        $where[] = array('User.id:IN' => $user_id, 'OR:User.username:IN' => $user_username);
    } elseif (!empty($user_id)) {
        $where['User.id:IN'] = $user_id;
    } elseif (!empty($user_username)) {
        $where['User.username:IN'] = $user_username;
    }
}
// Filter by threads
if (!empty($threads)) {
    $where['thread:IN'] = $threads;
}
// Filter by comments
if (!empty($comments)) {
    $comments = array_map('trim', explode(',', $comments));
    $comments_in = $comments_out = array();
    foreach ($comments as $v) {
        if (!is_numeric($v)) {
            continue;
        }
        if ($v[0] == '-') {
            $comments_out[] = abs($v);
        } else {
            $comments_in[] = abs($v);
        }
    }
    if (!empty($comments_in)) {
        $where['id:IN'] = $comments_in;
    }
    if (!empty($comments_out)) {
        $where['id:NOT IN'] = $comments_out;
    }
}

// Joining tables
$innerJoin = array(
    'Thread' => array(
        'class' => 'tickets\Model\TicketThread',
        'on' => '`Thread`.`id` = `TicketComment`.`thread`',
    ),
);
$leftJoin = array(
    'User' => array('class' => 'MODX\Revolution\modUser', 'on' => '`User`.`id` = `TicketComment`.`createdby`'),
    'Profile' => array('class' => 'MODX\Revolution\modUserProfile', 'on' => '`Profile`.`internalKey` = `TicketComment`.`createdby`'),
    'Ticket' => array('class' => 'tickets\Model\Ticket', 'on' => '`Ticket`.`id` = `Thread`.`resource`'),
    'Section' => array('class' => 'tickets\Model\TicketsSection', 'on' => '`Section`.`id` = `Ticket`.`parent`'),
);
if ($Tickets->authenticated) {
    $leftJoin['Vote'] = array(
        'class' => 'tickets\Model\TicketVote',
        'on' => '`Vote`.`id` = `TicketComment`.`id` AND `Vote`.`class` = "tickets\Model\TicketComment" AND `Vote`.`createdby` = ' . $modx->user->id,
    );
    $leftJoin['Star'] = array(
        'class' => 'tickets\Model\TicketStar',
        'on' => '`Star`.`id` = `TicketComment`.`id` AND `Star`.`class` = "tickets\Model\TicketComment" AND `Star`.`createdby` = ' . $modx->user->id,
    );
}
// Fields to select
$select = array(
    'TicketComment' => $modx->getSelectColumns('tickets\Model\TicketComment', 'TicketComment', '', array('raw'), true),
    'Thread' => '`Thread`.`resource`, `Thread`.`comments`',
    'User' => '`User`.`username`',
    // sessionid excluded: pdoTools3 rejects sensitive user columns.
    'Profile' => $modx->getSelectColumns('MODX\Revolution\modUserProfile', 'Profile', '', array('id', 'email', 'sessionid'),
            true) . ',`Profile`.`email` as `user_email`',
    'Ticket' => !empty($includeContent)
        ? $modx->getSelectColumns('tickets\Model\Ticket', 'Ticket', 'ticket.')
        : $modx->getSelectColumns('tickets\Model\Ticket', 'Ticket', 'ticket.', array('content'), true),
    'Section' => !empty($includeContent)
        ? $modx->getSelectColumns('tickets\Model\TicketsSection', 'Section', 'section.')
        : $modx->getSelectColumns('tickets\Model\TicketsSection', 'Section', 'section.', array('content'), true),
);
if ($Tickets->authenticated) {
    $select['Vote'] = '`Vote`.`value` as `vote`';
    // Star join is unique per (comment, user): MAX replaces COUNT.
    // The aggregate still requires GROUP BY on the comment PK
    // under MySQL 8 ONLY_FULL_GROUP_BY (same fix as TicketComments).
    $select['Star'] = 'MAX(`Star`.`id`) as `star`';
    $scriptProperties['groupby'] = 'TicketComment.id';
}

// Add custom parameters
foreach (array('where', 'select', 'leftJoin', 'innerJoin') as $v) {
    if (!empty($scriptProperties[$v])) {
        $tmp = $scriptProperties[$v];
        if (!is_array($tmp)) {
            $tmp = json_decode($tmp, true);
        }
        if (is_array($tmp)) {
            $$v = array_merge($$v, $tmp);
        }
    }
    unset($scriptProperties[$v]);
}
$pdoFetch->addTime('Conditions prepared');

$default = array(
    'class' => $class,
    'where' => json_encode($where),
    'innerJoin' => json_encode($innerJoin),
    'leftJoin' => json_encode($leftJoin),
    'select' => json_encode($select),
    'sortby' => $class . '.createdon',
    'sortdir' => 'DESC',
    // No GROUP BY for guests: every join is many-to-one.
    // Authenticated requests group by the comment PK for the
    // MAX(Star.id) aggregate (see above).
    'groupby' => '',
    'fastMode' => true,
    'return' => 'data',
    'nestedChunkPrefix' => 'tickets_',
);

// Merge all properties and run!
$pdoFetch->setConfig(array_merge($default, $scriptProperties), false);
$pdoFetch->addTime('Query parameters prepared.');
$rows = $pdoFetch->run();

$output = array();
if (!empty($rows)) {
    foreach ($rows as $row) {
        $row['ratings'] = !empty($row['section.properties']['ratings'])
            ? $row['section.properties']['ratings']
            : array();
        $output[] = $Tickets->templateNode($row, $tpl);
    }
}
$pdoFetch->addTime('Returning processed chunks');
$log = '';
if ($modx->user->hasSessionContext('mgr') && !empty($showLog)) {
    $log .= '<pre class="getCommentsLog">' . print_r($pdoFetch->getTime(), 1) . '</pre>';
}

// Return output
if (!empty($toSeparatePlaceholders)) {
    $modx->setPlaceholders(array('output' => implode($outputSeparator, $output), 'log' => $log), $toSeparatePlaceholders);
} else {
    $output = implode($outputSeparator, $output);
    $output .= $log;

    if (!empty($tplWrapper) && (!empty($wrapIfEmpty) || !empty($output))) {
        $output = $pdoFetch->getChunk($tplWrapper, array('output' => $output), $pdoFetch->config['fastMode']);
    }

    if (!empty($toPlaceholder)) {
        $modx->setPlaceholder($toPlaceholder, $output);
    } else {
        return $output;
    }
}

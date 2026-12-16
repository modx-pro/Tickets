<?php
/** @var array $scriptProperties */
/** @var Tickets $Tickets */
$Tickets = new \Tickets\Tickets($modx, $scriptProperties);
$Tickets->initialize($modx->context->key, $scriptProperties);

/** @var pdoFetch $pdoFetch */
$pdoFetch = $modx->getService('pdoFetch');
// Fenom-first pipeline (pdoTools3): converted {$field} tags render
// via Fenom; remaining MODX tags resolve via fastProcess.
$scriptProperties['fastMode'] = true;
$pdoFetch->setConfig($scriptProperties);
$pdoFetch->addTime('pdoTools loaded');

if (isset($parents) && $parents === '') {
    $scriptProperties['parents'] = $modx->resource->id;
}

$class = 'tickets\Model\Ticket';
$where = array('class_key' => $class);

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
    } else {
        if (!empty($user_id)) {
            $where['User.id:IN'] = $user_id;
        } else {
            if (!empty($user_username)) {
                $where['User.username:IN'] = $user_username;
            }
        }
    }
}

// Joining tables
$leftJoin = array(
    'Section' => array('class' => 'tickets\Model\TicketsSection', 'on' => '`Section`.`id` = `Ticket`.`parent`'),
    'User' => array('class' => 'MODX\Revolution\modUser', 'on' => '`User`.`id` = `Ticket`.`createdby`'),
    'Profile' => array('class' => 'MODX\Revolution\modUserProfile', 'on' => '`Profile`.`internalKey` = `User`.`id`'),
    'Total' => array('class' => 'tickets\Model\TicketTotal', 'on' => '`Total`.`id` = `Ticket`.`id` AND `Total`.`class` = "tickets\Model\Ticket"'),
);
if ($Tickets->authenticated) {
    $leftJoin['Vote'] = array(
        'class' => 'tickets\Model\TicketVote',
        'on' => '`Vote`.`id` = `Ticket`.`id` AND `Vote`.`class` = "tickets\Model\Ticket" AND `Vote`.`createdby` = ' . $modx->user->id,
    );
    $leftJoin['Star'] = array(
        'class' => 'tickets\Model\TicketStar',
        'on' => '`Star`.`id` = `Ticket`.`id` AND `Star`.`class` = "tickets\Model\Ticket" AND `Star`.`createdby` = ' . $modx->user->id,
    );
    $leftJoin['Thread'] = array(
        'class' => 'tickets\Model\TicketThread',
        // Canonical thread only: keeps the join many-to-one so the
        // listing needs no GROUP BY (MySQL 8 ONLY_FULL_GROUP_BY, #263).
        'on' => '`Thread`.`resource` = `Ticket`.`id` AND `Thread`.`name` = CONCAT(\'resource-\', `Ticket`.`id`) AND `Thread`.`deleted` = 0',
    );
}

// Fields to select
$select = array(
    'Section' => $modx->getSelectColumns('tickets\Model\TicketsSection', 'Section', 'section.', array('content'), true),
    'User' => $modx->getSelectColumns('MODX\Revolution\modUser', 'User', '', array('username')),
    // sessionid excluded: pdoTools3 rejects sensitive user columns.
    'Profile' => $modx->getSelectColumns('MODX\Revolution\modUserProfile', 'Profile', '', array('id', 'sessionid'), true),
    'Ticket' => !empty($includeContent)
        ? $modx->getSelectColumns($class, 'Ticket')
        : $modx->getSelectColumns($class, 'Ticket', '', array('content'), true),
    'Total' => 'comments, views, stars, rating, rating_plus, rating_minus',
);
if ($Tickets->authenticated) {
    $select['Vote'] = '`Vote`.`value` as `vote`';
    // Star join is unique per (ticket, user): MAX replaces COUNT.
    // The aggregate still requires GROUP BY on the main PK under
    // MySQL 8 ONLY_FULL_GROUP_BY (same fix as TicketComments).
    $select['Star'] = 'MAX(`Star`.`id`) as `star`';
    // Thread is joined by resource, not PK: wrap in MAX() so the
    // select satisfies ONLY_FULL_GROUP_BY under GROUP BY Ticket.id.
    $select['Thread'] = 'MAX(`Thread`.`id`) as `thread`';
    $scriptProperties['groupby'] = 'Ticket.id';
}
$pdoFetch->addTime('Conditions prepared');

// Add custom parameters
foreach (array('where', 'select', 'leftJoin') as $v) {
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

$default = array(
    'class' => $class,
    'where' => json_encode($where),
    'leftJoin' => json_encode($leftJoin),
    'select' => json_encode($select),
    'sortby' => 'createdon',
    'sortdir' => 'DESC',
    // No GROUP BY for guests: every join above is many-to-one
    // after the class criteria on Total/Thread. Authenticated
    // requests group by Ticket.id for the MAX(Star.id) aggregate
    // (see the authenticated select block above).
    'groupby' => '',
    'fastMode' => true,
    'return' => !empty($returnIds)
        ? 'ids'
        : 'data',
    'nestedChunkPrefix' => 'tickets_',
);

// Merge all properties and run!
$pdoFetch->setConfig(array_merge($default, $scriptProperties));
$pdoFetch->addTime('Query parameters are prepared.');
$rows = $pdoFetch->run();

if (!empty($returnIds)) {
    return $rows;
}
// Processing rows
$output = array();
// Batch-load view timestamps and new-comment counts for the whole
// page instead of two queries per row (#252). Deleted comments are
// no longer counted as new.
$viewsByParent = array();
$newCommentsByTicket = array();
if ($Tickets->authenticated && !empty($rows) && is_array($rows)) {
    $ticketIds = array();
    $threadToTicket = array();
    foreach ($rows as $row) {
        $ticketIds[] = (int)$row['id'];
        if (!empty($row['thread'])) {
            $threadToTicket[(int)$row['thread']] = (int)$row['id'];
        }
    }
    if (!empty($ticketIds)) {
        $q = $modx->newQuery('tickets\Model\TicketView');
        $q->select('parent, MAX(timestamp) as timestamp');
        $q->where(array('parent:IN' => $ticketIds, 'uid' => $modx->user->id));
        $q->groupby('parent');
        if ($q->prepare() && $q->stmt->execute()) {
            while ($viewRow = $q->stmt->fetch(PDO::FETCH_ASSOC)) {
                $viewsByParent[(int)$viewRow['parent']] = $viewRow['timestamp'];
            }
        }
    }
    // Only threads of tickets the user has actually viewed: other
    // threads' rows would be fetched and discarded anyway (#252).
    $threadToTicket = array_filter($threadToTicket, function ($ticketId) use ($viewsByParent) {
        return isset($viewsByParent[$ticketId]);
    });
    if (!empty($threadToTicket) && !empty($viewsByParent)) {
        $q = $modx->newQuery('tickets\Model\TicketComment');
        $q->select('thread, createdon');
        $q->where(array(
            'published' => 1,
            'deleted' => 0,
            'thread:IN' => array_keys($threadToTicket),
            'createdby:!=' => $modx->user->id,
            'createdon:>' => min($viewsByParent),
        ));
        if ($q->prepare() && $q->stmt->execute()) {
            while ($commentRow = $q->stmt->fetch(PDO::FETCH_ASSOC)) {
                $ticketId = $threadToTicket[(int)$commentRow['thread']];
                if (isset($viewsByParent[$ticketId]) && $commentRow['createdon'] > $viewsByParent[$ticketId]) {
                    $newCommentsByTicket[$ticketId] = ($newCommentsByTicket[$ticketId] ?? 0) + 1;
                }
            }
        }
    }
}
if (!empty($rows) && is_array($rows)) {
    foreach ($rows as $k => $row) {
        // Handle properties
        $properties = is_string($row['properties'])
            ? json_decode($row['properties'], true)
            : $row['properties'];
        if (!empty($properties['tickets'])) {
            $properties = $properties['tickets'];
        }
        if (empty($properties['process_tags'])) {
            foreach ($row as $field => $value) {
                $row[$field] = str_replace(
                    array('[', ']', '`', '{', '}'),
                    array('&#91;', '&#93;', '&#96;', '&#123;', '&#125;'),
                    $value
                );
            }
        }
        if (!is_array($properties)) {
            $properties = array();
        }

        // Handle rating
        if ($row['rating'] > 0) {
            $row['rating'] = '+' . $row['rating'];
            $row['rating_positive'] = 1;
        } elseif ($row['rating'] < 0) {
            $row['rating_negative'] = 1;
        }
        $row['rating_total'] = abs((int)$row['rating_plus']) + abs((int)$row['rating_minus']);
        // Handle rating
        if (isset($row['section.properties']['ratings']['days_ticket_vote'])) {
            if ($row['section.properties']['ratings']['days_ticket_vote'] !== '') {
                $max = $row['createdon'] + ((float)$row['section.properties']['ratings']['days_ticket_vote'] * 86400);
                if (time() > $max) {
                    $row['cant_vote'] = 1;
                }
            }
        }
        if (!isset($row['cant_vote'])) {
            if (!$Tickets->authenticated || $modx->user->id == $row['createdby']) {
                $row['cant_vote'] = 1;
            } elseif (array_key_exists('vote', $row)) {
                if ($row['vote'] == '') {
                    $row['can_vote'] = 1;
                } elseif ($row['vote'] > 0) {
                    $row['voted_plus'] = 1;
                    $row['cant_vote'] = 1;
                } elseif ($row['vote'] < 0) {
                    $row['voted_minus'] = 1;
                    $row['cant_vote'] = 1;
                } else {
                    $row['voted_none'] = 1;
                    $row['cant_vote'] = 1;
                }
            }
        }
        // Special fields for quick placeholders
        $row['active'] = (int)!empty($row['can_vote']);
        $row['inactive'] = (int)!empty($row['cant_vote']);
        $row['can_star'] = $Tickets->authenticated;
        $row['stared'] = !empty($row['star']);
        $row['unstared'] = empty($row['star']);
        $row['isauthor'] = $modx->user->id == $row['createdby'];
        $row['unpublished'] = empty($row['published']);

        $row['date_ago'] = $Tickets->dateFormat($row['createdon']);
        $row['idx'] = $pdoFetch->idx++;
        // Processing new comments
        $row['comments_anchor'] = '#comments';
        if ($Tickets->authenticated && !empty($row['thread'])) {
            if (!empty($viewsByParent[$row['id']])) {
                $row['new_comments'] = $newCommentsByTicket[$row['id']] ?? 0;
                if (!empty($row['new_comments'])) {
                    $row['comments_anchor'] = '#first_unread';
                }
            } else {
                $row['new_comments'] = $row['comments'];
            }
        } else {
            $row['new_comments'] = '';
        }

        // Processing chunk
        $tpl = $pdoFetch->defineChunk($row);
        $output[] = empty($tpl)
            ? '<pre>' . $pdoFetch->getChunk('', $row) . '</pre>'
            : $pdoFetch->getChunk($tpl, $row, $pdoFetch->config['fastMode']);
    }
}
$pdoFetch->addTime('Returning processed chunks');

$log = '';
if ($modx->user->hasSessionContext('mgr') && !empty($showLog)) {
    $log .= '<pre class="getTicketsLog">' . print_r($pdoFetch->getTime(), 1) . '</pre>';
}

// Return output
if (!empty($toSeparatePlaceholders)) {
    $output['log'] = $log;
    $modx->setPlaceholders($output, $toSeparatePlaceholders);
} else {
    if (empty($outputSeparator)) {
        $outputSeparator = "\n";
    }
    $output = implode($outputSeparator, $output);
    $output .= $log;

    if (!empty($tplWrapper) && (!empty($wrapIfEmpty) || !empty($output))) {
        $array = array('output' => $output);
        if ($Tickets->authenticated && $modx->resource->class_key == 'tickets\Model\TicketsSection') {
            /** @var TicketsSection $section */
            $section = &$modx->resource;
            $array['subscribed'] = $section->isSubscribed();
        }
        $output = $pdoFetch->getChunk($tplWrapper, $array, $pdoFetch->config['fastMode']);
    }

    if (!empty($toPlaceholder)) {
        $modx->setPlaceholder($toPlaceholder, $output);
    } else {
        return $output;
    }
}
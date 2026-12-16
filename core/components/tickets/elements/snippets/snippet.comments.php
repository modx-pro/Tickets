<?php
/** @var array $scriptProperties */
if (empty($thread)) {
    $scriptProperties['thread'] = $modx->getOption('thread', $scriptProperties, 'resource-' . $modx->resource->id,
        true);
}
$scriptProperties['resource'] = $modx->resource->get('id');
// Fenom-first pipeline (pdoTools3): converted {$field} tags render
// via Fenom; remaining MODX tags (dotted placeholders, lexicon,
// output filters) resolve via fastProcess. See SPIKE increment 13.
$scriptProperties['fastMode'] = true;
$scriptProperties['snippetPrepareComment'] = $modx->getOption('tickets.snippet_prepare_comment');
$scriptProperties['commentEditTime'] = $modx->getOption('tickets.comment_edit_time', null, 180);

$depth = $modx->getOption('depth', $scriptProperties, 0);
$threadTree = filter_var($modx->getOption('tree', $scriptProperties, true), FILTER_VALIDATE_BOOLEAN);
$tplComments = $modx->getOption('tplComments', $scriptProperties, 'tpl.Tickets.comment.wrapper');
$tplCommentForm = $modx->getOption('tplCommentForm', $scriptProperties, 'tpl.Tickets.comment.form');
$tplCommentFormGuest = $modx->getOption('tplCommentFormGuest', $scriptProperties, 'tpl.Tickets.comment.form.guest');
$tplCommentAuth = $modx->getOption('tplCommentAuth', $scriptProperties, 'tpl.Tickets.comment.one.auth');
$tplCommentGuest = $modx->getOption('tplCommentGuest', $scriptProperties, 'tpl.Tickets.comment.one.guest');
$tplLoginToComment = $modx->getOption('tplLoginToComment', $scriptProperties, 'tpl.Tickets.comment.login');
$outputSeparator = $modx->getOption('outputSeparator', $scriptProperties, "\n");

/** @var Tickets $Tickets */
$Tickets = new \Tickets\Tickets($modx, $scriptProperties);
$Tickets->initialize($modx->context->key, $scriptProperties);

$tplFiles = $Tickets->config['tplFiles'] = $modx->getOption('tplFiles', $scriptProperties, 'tpl.Tickets.comment.form.files');
$tplFile = $Tickets->config['tplFile'] = $modx->getOption('tplFile', $scriptProperties, 'tpl.Tickets.form.file', true);
$tplImage = $Tickets->config['tplImage'] = $modx->getOption('tplImage', $scriptProperties, 'tpl.Tickets.form.image',
    true);

/** @var pdoFetch $pdoFetch */
$pdoFetch = $modx->getService('pdoFetch');
$pdoFetch->setConfig($scriptProperties);
$pdoFetch->addTime('pdoTools loaded');

// Prepare Ticket Thread
/** @var TicketThread $thread */
if (!$thread = $modx->getObject('tickets\Model\TicketThread', array('name' => $scriptProperties['thread']))) {
    $thread = $modx->newObject('tickets\Model\TicketThread');
    $thread->fromArray(array(
        'name' => $scriptProperties['thread'],
        'resource' => $modx->resource->get('id'),
        'createdby' => $modx->user->id,
        'createdon' => date('Y-m-d H:i:s'),
        'subscribers' => array($modx->resource->get('createdby')),
    ));
} elseif ($thread->get('deleted')) {
    return $modx->lexicon('ticket_thread_err_deleted');
}
// Prepare session for guests
if (!empty($allowGuest) && !isset($_SESSION['TicketComments'])) {
    $_SESSION['TicketComments'] = array('name' => '', 'email' => '', 'ids' => array());
}

// Migrate authors to subscription system
$threadSnapshot = array($thread->get('resource'), $thread->get('properties'), $thread->get('subscribers'));
if (!is_array($thread->get('subscribers'))) {
    $thread->set('subscribers', array($modx->resource->get('createdby')));
}
$thread->set('resource', $modx->resource->get('id'));
$thread->set('properties', $scriptProperties);
// Persist only on change: this snippet runs on every ticket page
// view and used to UPDATE the thread row each time (#256).
if ($thread->isNew()
    || $thread->get('resource') != $threadSnapshot[0]
    || json_encode($thread->get('properties')) !== json_encode($threadSnapshot[1])
    || $thread->get('subscribers') != $threadSnapshot[2]
) {
    $thread->save();
}

$ratings = array();
/** @var Ticket $ticket */
if ($ticket = $thread->getOne('Ticket')) {
    /** @var TicketsSection $section */
    if ($section = $ticket->getOne('Section')) {
        $sectionProperties = $section->get('properties');
        $ratings = is_array($sectionProperties) ? ($sectionProperties['ratings'] ?? null) : null;
    }
}

// Prepare query to db
$class = 'tickets\Model\TicketComment';
$where = array();
if (empty($showUnpublished)) {
    $where['published'] = 1;
}

// Joining tables
$innerJoin = array(
    'Thread' => array(
        'class' => 'tickets\Model\TicketThread',
        'on' => '`Thread`.`id` = `TicketComment`.`thread` AND `Thread`.`name` = "' . $thread->get('name') . '"',
    ),
);
$leftJoin = array(
    'User' => array('class' => 'MODX\Revolution\modUser', 'on' => '`User`.`id` = `TicketComment`.`createdby`'),
    'Profile' => array('class' => 'MODX\Revolution\modUserProfile', 'on' => '`Profile`.`internalKey` = `TicketComment`.`createdby`'),
);
if ($Tickets->authenticated) {
    $leftJoin['Vote'] = array(
        'class' => 'tickets\Model\TicketVote',
        'on' => '`Vote`.`id` = `TicketComment`.`id` AND `Vote`.`class` = "TicketComment" AND `Vote`.`createdby` = ' . $modx->user->id,
    );
    $leftJoin['Star'] = array(
        'class' => 'tickets\Model\TicketStar',
        'on' => '`Star`.`id` = `TicketComment`.`id` AND `Star`.`class` = "TicketComment" AND `Star`.`createdby` = ' . $modx->user->id,
    );
}
// Fields to select
$select = array(
    'TicketComment' => $modx->getSelectColumns('tickets\Model\TicketComment', 'TicketComment', '', array('raw'), true) .
        ', `parent` as `new_parent`',
    'Thread' => '`Thread`.`resource`',
    'User' => '`User`.`username`',
    // sessionid excluded: pdoTools3's security check rejects any
    // query touching user tables that mentions sensitive columns.
    'Profile' => $modx->getSelectColumns('MODX\Revolution\modUserProfile', 'Profile', '', array('id', 'email', 'sessionid'),
            true) . ',`Profile`.`email` as `user_email`',
);
if ($Tickets->authenticated) {
    $select['Vote'] = '`Vote`.`value` as `vote`';
    // Star join is unique per (comment, user): MAX replaces COUNT
    // so no GROUP BY is needed (#263).
    $select['Star'] = 'MAX(`Star`.`id`) as `star`';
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
    'sortby' => $class . '.id',
    'sortdir' => 'ASC',
    // No GROUP BY: all joins are many-to-one and the only aggregate
    // became MAX() above (MySQL 8 ONLY_FULL_GROUP_BY, #263).
    'groupby' => '',
    'limit' => 0,
    'fastMode' => true,
    'return' => 'data',
    'nestedChunkPrefix' => 'tickets_',
);

// Optional bound for tree mode (#277): fetch only the newest
// N comments (id DESC + limit), then restore ASC order so parents
// still precede children during tree building. Flat-mode
// limit/offset pagination is unaffected.
$maxComments = isset($scriptProperties['maxComments']) ? (int)$scriptProperties['maxComments'] : 0;
if ($maxComments > 0 && $threadTree) {
    $scriptProperties['sortdir'] = 'DESC';
    $scriptProperties['limit'] = $maxComments;
    // The window only makes sense ordered by id, from the newest
    // comment: user sortby/offset would break the parent-before-child
    // invariant of the ASC restore below (#277 review).
    $scriptProperties['sortby'] = $class . '.id';
    $scriptProperties['offset'] = 0;
}

// The authenticated Star select uses MAX(): on strict MySQL
// (ONLY_FULL_GROUP_BY) an aggregate without GROUP BY rejects the
// bare columns. Grouping by the comment PK satisfies the mode
// (all joins are many-to-one), for both pdoTools 2 and 3.
if (!empty($Tickets->authenticated)) {
    $scriptProperties['groupby'] = 'TicketComment.id';
}

// Merge all properties and run!
$pdoFetch->setConfig(array_merge($default, $scriptProperties), false);
$pdoFetch->addTime('Query parameters prepared.');
$rows = $pdoFetch->run();
if ($maxComments > 0 && $threadTree && is_array($rows)) {
    $rows = array_reverse($rows);
    // Replies inside the window may have parents outside it. Fetch
    // the missing ancestors (same joins/filters as the main query)
    // so the tree keeps its nesting instead of promoting boundary
    // replies to roots with a dangling parent link (#277 review).
    $knownIds = array();
    $missingParents = array();
    foreach ($rows as $row) {
        $knownIds[(int)$row['id']] = true;
        if (!empty($row['parent'])) {
            $missingParents[(int)$row['parent']] = true;
        }
    }
    foreach (array_keys($knownIds) as $knownId) {
        unset($missingParents[$knownId]);
    }
    $guard = 0;
    while (!empty($missingParents) && $guard++ < 100) {
        $ancestorWhere = $where;
        $ancestorWhere['id:IN'] = array_keys($missingParents);
        $ancestorConfig = array_merge($default, $scriptProperties, array(
            'where' => json_encode($ancestorWhere),
            'sortby' => $class . '.id',
            'sortdir' => 'ASC',
            'limit' => 0,
            'offset' => 0,
        ));
        $pdoFetch->setConfig($ancestorConfig, false);
        $ancestorRows = $pdoFetch->run();
        if (!is_array($ancestorRows) || empty($ancestorRows)) {
            break;
        }
        $nextMissing = array();
        foreach ($ancestorRows as $ancestorRow) {
            $ancestorId = (int)$ancestorRow['id'];
            if (isset($knownIds[$ancestorId])) {
                continue;
            }
            $knownIds[$ancestorId] = true;
            $rows[] = $ancestorRow;
            if (!empty($ancestorRow['parent']) && !isset($knownIds[(int)$ancestorRow['parent']])) {
                $nextMissing[(int)$ancestorRow['parent']] = true;
            }
        }
        $missingParents = $nextMissing;
    }
    usort($rows, function ($a, $b) {
        return (int)$a['id'] - (int)$b['id'];
    });
    // Restore the main query config: the ancestor runs above replaced
    // it on the shared pdoFetch singleton, and other snippets on the
    // same page/request reuse that instance.
    $pdoFetch->setConfig(array_merge($default, $scriptProperties), false);
}

// Processing rows
$output = $commentsThread = null;
// pdoFetch totalVar breaks with GROUP BY + Vote/Star joins
$commentTotal = (int)$thread->get('comments');
if ($commentTotal <= 0) {
    $countWhere = array('thread' => $thread->get('id'), 'deleted' => 0);
    if (empty($showUnpublished)) {
        $countWhere['published'] = 1;
    }
    $commentTotal = $modx->getCount('tickets\Model\TicketComment', $countWhere);
}
if (!empty($rows) && is_array($rows)) {
    $tmp = array();
    $i = 1;
    foreach ($rows as $row) {
        $row['ratings'] = $ratings;
        $row['idx'] = $i++;
        $tmp[$row['id']] = $row;
    }
    if ($threadTree) {
        $rows = $thread->buildTree($tmp, $depth);
    } else {
        $rows = array_values($tmp);
    }
    unset($tmp, $i);

    if (!empty($formBefore)) {
        $rows = array_reverse($rows);
    }

    $tpl = !$thread->get('closed') && ($Tickets->authenticated || !empty($allowGuest))
        ? $tplCommentAuth
        : $tplCommentGuest;
    foreach ($rows as $row) {
        $output[] = $Tickets->templateNode($row, $tpl);
    }

    $pdoFetch->addTime('Returning processed chunks');
    $output = implode($outputSeparator, $output);
}

$commentsThread = $pdoFetch->getChunk($tplComments, array(
    'total' => $commentTotal,
    'comments' => $output,
    'subscribed' => $thread->isSubscribed(),
));

$pls = array('thread' => $scriptProperties['thread']);

if (!empty($allowFiles)) {
    if ($Tickets->authenticated) {
        if (empty($source)) {
            $source = $Tickets->config['source'] = $modx->getOption('tickets.source_default', null,
                $modx->getOption('default_media_source'));
        }

        $pls['files'] = $Tickets->getFileComment();

        /** @var modMediaSource $source */
        if ($source = $modx->getObject('MODX\Revolution\Sources\modMediaSource', array('id' => $source))) {
            $properties = $source->getPropertyList();
            $config = array(
                'size' => !empty($properties['maxUploadSize'])
                    ? $properties['maxUploadSize']
                    : 3145728,
                'height' => !empty($properties['maxUploadHeight'])
                    ? $properties['maxUploadHeight']
                    : 1080,
                'width' => !empty($properties['maxUploadWidth'])
                    ? $properties['maxUploadWidth']
                    : 1920,
                'extensions' => !empty($properties['allowedFileTypes'])
                    ? $properties['allowedFileTypes']
                    : 'jpg,jpeg,png,gif',
            );
            $modx->regClientStartupScript('<script type="text/javascript">TicketsConfig.source=' . json_encode($config) . ';</script>',
                true);
        }
        $modx->regClientScript($Tickets->config['jsUrl'] . 'web/lib/plupload/plupload.full.min.js');
        $modx->regClientScript($Tickets->config['jsUrl'] . 'web/files.js');

        $lang = $modx->getOption('cultureKey');
        if ($lang != 'en' && file_exists($Tickets->config['jsPath'] . 'web/lib/plupload/i18n/' . $lang . '.js')) {
            $modx->regClientScript($Tickets->config['jsUrl'] . 'web/lib/plupload/i18n/' . $lang . '.js');
        }
    }
    else {
        $pls['allowFiles'] = 1;
    }
}

$key = md5(json_encode($Tickets->config));
$_SESSION['TicketForm'][$key] = $Tickets->config;
$pls['formkey'] = $key;

if (!$Tickets->authenticated && empty($allowGuest)) {
    $form = $pdoFetch->getChunk($tplLoginToComment);
} elseif (!$Tickets->authenticated) {
    $pls['name'] = $_SESSION['TicketComments']['name'];
    $pls['email'] = $_SESSION['TicketComments']['email'];
    if (!empty($enableCaptcha)) {
        $tmp = $Tickets->getCaptcha();
        $pls['captcha'] = $modx->lexicon('ticket_comment_captcha', $tmp);
    }
    $form = $pdoFetch->getChunk($tplCommentFormGuest, $pls);
} else {
    $form = $pdoFetch->getChunk($tplCommentForm, $pls);
}

$commentForm = $thread->get('closed')
    ? $modx->lexicon('ticket_thread_err_closed')
    : $form;
$threadAttr = htmlspecialchars($pls['thread'], ENT_QUOTES, 'UTF-8');
$output = !empty($formBefore)
    ? '<div class="comments-thread" id="' . $threadAttr . '">' . $commentForm . $commentsThread . '</div>'
    : '<div class="comments-thread" id="' . $threadAttr . '">' . $commentsThread . $commentForm . '</div>';

if ($modx->user->hasSessionContext('mgr') && !empty($showLog)) {
    $output .= '<pre class="CommentsLog">' . print_r($pdoFetch->getTime(), 1) . '</pre>';
}

$modx->regClientStartupScript('<script type="text/javascript">TicketsConfig.formBefore = ' . (int)!empty($formBefore) . ';TicketsConfig.thread_depth = ' . (int)$depth . ';TicketsConfig.thread_tree = ' . (int)$threadTree . ';</script>',
    true);

// Return output
if (!empty($toPlaceholder)) {
    $modx->setPlaceholder($toPlaceholder, $output);
    if (!empty($separatePlaceholder)) {
        $modx->setPlaceholder($toPlaceholder.'_form', $commentForm);
        $modx->setPlaceholder($toPlaceholder.'_thread', $commentsThread);
    }
} else {
    return $output;
}
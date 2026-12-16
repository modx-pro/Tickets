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

$class = 'tickets\Model\TicketsSection';
$where = array('class_key' => $class);

// Add custom parameters
foreach (array('where') as $v) {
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

// Joining tables
$leftJoin = array(
    'Total' => array('class' => 'tickets\Model\TicketTotal', 'on' => '`Total`.`id` = `TicketsSection`.`id` AND `Total`.`class` = "tickets\Model\TicketsSection"'),
);

// Fields to select
$select = array(
    'TicketsSection' => !empty($includeContent)
        ? $modx->getSelectColumns($class, 'TicketsSection')
        : $modx->getSelectColumns($class, 'TicketsSection', '', array('content'), true),
    'Total' => 'tickets, comments, views, stars, rating, rating_plus, rating_minus',
);

$default = array(
    'class' => $class,
    'where' => json_encode($where),
    'leftJoin' => json_encode($leftJoin),
    'select' => json_encode($select),
    // No GROUP BY: Total join is unique per section after the class
    // criteria (MySQL 8 ONLY_FULL_GROUP_BY, #263).
    'groupby' => '',
    'sortby' => 'views',
    'sortdir' => 'DESC',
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
if (!empty($rows) && is_array($rows)) {
    foreach ($rows as $k => $row) {
        $row['date_ago'] = $Tickets->dateFormat($row['createdon']);
        $row['idx'] = $pdoFetch->idx++;

        $tpl = $pdoFetch->defineChunk($row);
        $output[] = empty($tpl)
            ? '<pre>' . $pdoFetch->getChunk('', $row) . '</pre>'
            : $pdoFetch->getChunk($tpl, $row, $pdoFetch->config['fastMode']);
    }
}
$pdoFetch->addTime('Returning processed chunks');
if (empty($outputSeparator)) {
    $outputSeparator = "\n";
}
$log = '';
if ($modx->user->hasSessionContext('mgr') && !empty($showLog)) {
    $log .= '<pre class="getSectionsLog">' . print_r($pdoFetch->getTime(), 1) . '</pre>';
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
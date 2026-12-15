<?php

define('MODX_API_MODE', true);

/** @noinspection PhpIncludeInspection */
require_once dirname(dirname(dirname(dirname(dirname(__FILE__))))) . '/index.php';
/** @var modX $modx */
$modx->getService('error', 'error.modError');
$modx->getRequest();
$modx->setLogLevel(modX::LOG_LEVEL_ERROR);
$modx->setLogTarget('FILE');
$modx->error->message = null;

if ($modx->loadClass('TicketQueue')) {
    $q = $modx->newQuery('TicketQueue');
    $q->sortby('timestamp', 'ASC');
    // Bounded batch per run (index timestamp_id): a poison letter
    // must not starve the queue or hit max_execution_time (#257).
    $q->limit(50);
    $queue = $modx->getCollection('TicketQueue', $q);

    /** @var TicketQueue $letter */
    foreach ($queue as $letter) {
        if ($letter->Send() === true) {
            $letter->remove();
            continue;
        }
        $attempts = (int)$letter->get('attempts') + 1;
        if ($attempts >= 5) {
            $modx->log(modX::LOG_LEVEL_ERROR,
                '[Tickets] Dropping mail queue letter #' . $letter->get('id') . ' after ' . $attempts . ' failed attempts.');
            $letter->remove();
        } else {
            $letter->set('attempts', $attempts);
            $letter->save();
        }
    }
}

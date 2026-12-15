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
    // must not starve the queue or hit max_execution_time (#257/#277).
    $q->limit(50);
    $queue = $modx->getCollection('TicketQueue', $q);

    // Preload recipients once for the whole batch (#277). Note the
    // snapshot can go stale for later letters in a long batch —
    // accepted trade-off for the N+1 removal.
    $uids = array();
    /** @var TicketQueue $letter */
    foreach ($queue as $letter) {
        if ((int)$letter->get('uid') > 0) {
            $uids[] = (int)$letter->get('uid');
        }
    }
    $usersById = array();
    $profilesByUid = array();
    if (!empty($uids)) {
        $uids = array_unique($uids);
        foreach ($modx->getCollection('modUser', array('id:IN' => $uids)) as $user) {
            $usersById[(int)$user->get('id')] = $user;
        }
        foreach ($modx->getCollection('modUserProfile', array('internalKey:IN' => $uids)) as $profile) {
            $profilesByUid[(int)$profile->get('internalKey')] = $profile;
        }
    }

    foreach ($queue as $letter) {
        $letterId = (int)$letter->get('id');
        $uid = (int)$letter->get('uid');
        $attempts = (int)($letter->get('attempts') ?? 0) + 1;
        $requeue = array(
            'uid' => $uid,
            'subject' => $letter->get('subject'),
            'body' => $letter->get('body'),
            'email' => $letter->get('email'),
            'attempts' => $attempts,
        );
        // Atomic claim: DELETE by id and require exactly one affected
        // row (removeCollection() would return true even when another
        // process already deleted the row). A concurrent cron that
        // loses the claim skips the letter instead of sending a
        // duplicate (#277 review).
        $table = $modx->getTableName('TicketQueue');
        $stmt = $modx->query('DELETE FROM ' . $table . ' WHERE id = ' . $letterId);
        if (!$stmt || $stmt->rowCount() !== 1) {
            continue;
        }
        try {
            $sent = $letter->Send(
                $usersById[$uid] ?? null,
                $profilesByUid[$uid] ?? null,
                true
            );
        } catch (Throwable $throwable) {
            $modx->log(modX::LOG_LEVEL_ERROR,
                '[Tickets] Sending mail queue letter #' . $letterId . ' failed with ' . get_class($throwable) . ': ' . $throwable->getMessage());
            $sent = false;
        }
        if ($sent === true) {
            continue;
        }
        if ($attempts >= 5) {
            $modx->log(modX::LOG_LEVEL_ERROR,
                '[Tickets] Dropping mail queue letter #' . $letterId . ' (uid ' . $uid . ') after ' . $attempts . ' failed attempts.');
            continue;
        }
        // Re-queue at the tail: retries spread over time instead of
        // burning all attempts in consecutive runs (#257 review).
        $retry = $modx->newObject('TicketQueue', $requeue);
        if (!$retry->save()) {
            $modx->log(modX::LOG_LEVEL_ERROR,
                '[Tickets] Could not re-queue mail letter #' . $letterId . ' (uid ' . $uid . '); the letter is lost.');
        }
    }
}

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

$modx->removeCollection('tickets\\Model\\TicketAuthorAction', array());
$modx->removeCollection('tickets\\Model\\TicketTotal', array());

$c = $modx->newQuery('MODX\\Revolution\\modUser');
$c->sortby('id', 'asc');
$users = $modx->getIterator('MODX\\Revolution\\modUser', $c);
/** @var modUser $user */
foreach ($users as $user) {
    /** @var TicketAuthor $profile */
    // No AuthorProfile relation on modUser in the MODX 3
    // metadata; TicketAuthor.id is the user id by design.
    if (!$profile = $modx->getObject('tickets\\Model\\TicketAuthor', $user->get('id'))) {
        $profile = $modx->newObject('tickets\\Model\\TicketAuthor');
        $profile->set('id', $user->get('id'));
    }
    $profile->refreshActions(true, true);
    $profile->save();
}

echo "Done in " . (time() - $time) . " sec.\n\n";
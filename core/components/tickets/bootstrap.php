<?php
/** @var \MODX\Revolution\modX $modx */
/** @var array $namespace */

require_once $namespace['path'] . 'model/tickets/tickets.class.php';

$modx->services->add('tickets', function ($c) use ($modx) {
    $config = $c['tickets_config'] ?? array();
    $c['tickets_config'] = array();

    return new \Tickets\Tickets($modx, $config);
});

<?php
/** @var \MODX\Revolution\modX $modx */
/** @var array $namespace */

require_once $namespace['path'] . 'model/tickets/tickets.class.php';

$modx->services->add('tickets', function ($c) use ($modx) {
    $config = $c['tickets_config'] ?? array();
    $c['tickets_config'] = array();

    return new \Tickets\Tickets($modx, $config);
});

// Processors live in processors/<context>/<group>/<action>.class.php
// under Tickets\Processors\<Context>\<Group>\<Action> names.
spl_autoload_register(function ($class) use ($namespace) {
    $prefix = 'Tickets\\Processors\\';
    if (strpos($class, $prefix) === 0) {
        $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
        $file = $namespace['path'] . 'processors/' . strtolower($relative) . '.class.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

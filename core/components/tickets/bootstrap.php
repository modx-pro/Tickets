<?php
/** @var \MODX\Revolution\modX $modx */
/** @var array $namespace */

require_once $namespace['path'] . 'model/tickets/tickets.class.php';

// Register the model package on every request: processor-only
// requests (e.g. mgr connector calls) may run before the Tickets
// service is ever constructed, and xPDO cannot load
// tickets\Model\* classes (path casing) without the package.
$modx->addPackage('tickets\\Model', $namespace['path'] . 'model/', null);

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

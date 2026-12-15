<?php

use MODX\Revolution\Error\modError;
use MODX\Revolution\modX;

if (!defined('MODX_BASE_PATH')) {
    require 'build.config.php';
}

// Define sources
$root = dirname(dirname(__FILE__)) . '/';
$sources = array(
    'root' => $root,
    'build' => $root . '_build/',
    'source_core' => $root . 'core/components/' . PKG_NAME_LOWER,
    'model' => $root . 'core/components/' . PKG_NAME_LOWER . '/model/',
    'schema' => $root . 'core/components/' . PKG_NAME_LOWER . '/model/schema/',
    'xml' => $root . 'core/components/' . PKG_NAME_LOWER . '/model/schema/' . PKG_NAME_LOWER . '.mysql.schema.xml',
);
unset($root);

/** @noinspection PhpIncludeInspection */
require_once MODX_CORE_PATH . 'vendor/autoload.php';
/** @noinspection PhpIncludeInspection */
require $sources['build'] . '/includes/functions.php';

$modx = new modX();
$modx->initialize('mgr');
$modx->services->add('error', new modError($modx));
$modx->error = $modx->services->get('error');
$modx->setLogLevel(modX::LOG_LEVEL_ERROR);
$modx->setLogTarget(PHP_SAPI === 'cli' ? 'ECHO' : 'HTML');

/** @var \xPDO\Om\xPDOManager $manager */
$manager = $modx->getManager();
/** @var \xPDO\Om\xPDOGenerator $generator */
$generator = $manager->getGenerator();

// The generated model is committed (tickets\Model\* under
// model/tickets/Model/, hand-merged with the custom entity classes).
// Regenerate only when it is absent (fresh schema iteration);
// blind regeneration would overwrite the merged custom methods.
$metadataPath = $sources['model'] . 'tickets/Model/metadata.mysql.php';
if (file_exists($metadataPath)) {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Model already generated at ' . $metadataPath . ', skipping regeneration.');
    return;
}

// Remove old generated model artifacts (MODX 2 mysql/ stubs).
rrmdir($sources['model'] . PKG_NAME_LOWER . '/mysql');
rrmdir($sources['model'] . 'Tickets');

// Generate a new one
$generator->parseSchema($sources['xml'], $sources['model']);

// Add connection to modUser: locate the generated metadata file
// (its exact path depends on the package namespace layout).
$metadataFile = null;
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($sources['model'], FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $fileInfo) {
    if ($fileInfo->isFile() && $fileInfo->getFilename() === 'metadata.mysql.php') {
        $metadataFile = $fileInfo->getPathname();
        break;
    }
}
if ($metadataFile !== null) {
    $data = file_get_contents($metadataFile);
    $data .= '
$this->map[\'MODX\\Revolution\\modUser\'][\'composites\'][\'AuthorProfile\'] = array(
  \'class\' => \'tickets\\Model\\TicketAuthor\',
  \'local\' => \'id\',
  \'foreign\' => \'id\',
  \'cardinality\' => \'one\',
  \'owner\' => \'local\',
);';
    file_put_contents($metadataFile, $data);
    $modx->log(modX::LOG_LEVEL_INFO, 'Model generated, modUser composite appended to ' . $metadataFile);
} else {
    $modx->log(modX::LOG_LEVEL_ERROR, 'Model generated, but metadata.mysql.php not found under ' . $sources['model']);
}

<?php
/**
 * Manager connector for Tickets processors (MODX 3).
 *
 * Mirrors the core connectors/index.php flow in API mode: the
 * request class is forced to modConnectorRequest so the MODAUTH
 * token check and processor dispatch (by FQCN action, resolved
 * through the namespace processor autoloader) run as in core.
 */

define('MODX_API_MODE', true);
/** @noinspection PhpIncludeInspection */
require_once dirname(__FILE__, 4) . '/config.core.php';
/** @noinspection PhpIncludeInspection */
require_once MODX_CORE_PATH . 'vendor/autoload.php';

$modx = new \MODX\Revolution\modX();
$modx->initialize('mgr');
$modx->services->add('error', new \MODX\Revolution\Error\modError($modx));
$modx->error = $modx->services->get('error');
$modx->lexicon->load('tickets:default');

$modx->config['modRequest.class'] = \MODX\Revolution\modConnectorRequest::class;
$modx->getRequest();
$modx->request->sanitizeRequest();
$modx->request->handleRequest(array(
    'processors_path' => MODX_CORE_PATH . 'components/tickets/processors/',
));

@session_write_close();

<?php

if (empty($_REQUEST['action'])) {
    die('Access denied');
} else {
    $action = $_REQUEST['action'];
}

define('MODX_API_MODE', true);
/** @noinspection PhpIncludeInspection */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/index.php';

$modx->services->add('error', new \MODX\Revolution\Error\modError($modx));
$modx->error = $modx->services->get('error');
$modx->getRequest();
$modx->setLogLevel(\MODX\Revolution\modX::LOG_LEVEL_ERROR);
$modx->setLogTarget('FILE');
$modx->error->message = null;

// Register the model before any lookup: a failed autoload is cached
// by Composer for the rest of the request, so calling getObject()
// before the Tickets service adds the package poisons class loading.
$corePath = $modx->getOption('tickets.core_path', null, $modx->getOption('core_path') . 'components/tickets/');
$modx->addPackage('tickets\\Model', $corePath . 'model/', null);

// Get properties
$properties = array();
/** @var TicketThread $thread */
if (!empty($_REQUEST['thread']) && $thread = $modx->getObject('tickets\Model\TicketThread', array('name' => $_REQUEST['thread']))) {
    $properties = $thread->get('properties');
    if (!empty($_REQUEST['form_key']) && isset($_SESSION['TicketForm'][$_REQUEST['form_key']])) {
        $properties = array_merge($_SESSION['TicketForm'][$_REQUEST['form_key']], $properties);
    }
} elseif (!empty($_REQUEST['form_key']) && isset($_SESSION['TicketForm'][$_REQUEST['form_key']])) {
    $properties = $_SESSION['TicketForm'][$_REQUEST['form_key']];
} elseif (!empty($_SESSION['TicketForm'])) {
    $properties = $_SESSION['TicketForm'];
}

// Switch context
$context = 'web';
if (!empty($thread) && $thread->get('resource') && $object = $thread->getOne('Resource')) {
    $context = $object->get('context_key');
} elseif (!empty($_REQUEST['section']) && $object = $modx->getObject('MODX\Revolution\modResource', (int)$_REQUEST['section'])) {
    $context = $object->get('context_key');
} elseif (!empty($_REQUEST['parent']) && $object = $modx->getObject('MODX\Revolution\modResource', (int)$_REQUEST['parent'])) {
    $context = $object->get('context_key');
} elseif (!empty($_REQUEST['ctx']) && $object = $modx->getObject('MODX\Revolution\modContext', array('key' => $_REQUEST['ctx']))) {
    $context = $object->get('key');
}
if ($context != 'web') {
    $modx->switchContext($context);
}

/** @var Tickets $Tickets */
define('MODX_ACTION_MODE', true);
$Tickets = new \Tickets\Tickets($modx, $properties);
if ($modx->error->hasError() || !($Tickets instanceof \Tickets\Tickets)) {
    die('Error');
}

// CSRF protection (#241): state-changing actions require POST and
// the per-session token issued via TicketsConfig.csrfToken. The
// legacy form_key is a deterministic snippet-config hash and is
// not accepted as a substitute. Read-only actions are exempt.
$readOnlyActions = array('comment/preview', 'ticket/preview', 'comment/get', 'comment/getlist');
if (!in_array($action, $readOnlyActions, true)) {
    if (empty($_SESSION['TicketsCsrfToken'])) {
        $_SESSION['TicketsCsrfToken'] = bin2hex(random_bytes(32));
    }
    $tokenValid = isset($_POST['csrf_token'])
        && hash_equals($_SESSION['TicketsCsrfToken'], (string)$_POST['csrf_token']);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$tokenValid) {
        die(json_encode(array(
            'success' => false,
            'message' => $modx->lexicon('access_denied'),
        )));
    }
}

switch ($action) {
    case 'comment/preview':
        $response = $Tickets->previewComment($_POST);
        break;
    case 'comment/save':
        $response = $Tickets->saveComment($_POST);
        break;
    case 'comment/get':
        $response = $Tickets->getComment((int)($_POST['id'] ?? 0));
        break;
    case 'comment/getlist':
        $response = $Tickets->getNewComments($_POST['thread'] ?? '');
        break;
    case 'comment/subscribe':
        $response = $Tickets->subscribeThread($_POST['thread'] ?? '');
        break;
    case 'comment/vote':
        $response = $Tickets->voteComment((int)($_POST['id'] ?? 0), (int)($_POST['value'] ?? 0));
        break;
    case 'comment/star':
        $response = $Tickets->starComment((int)($_POST['id'] ?? 0));
        break;
    case 'comment/file/upload':
        $response = $Tickets->fileUploadComment($_POST, 'TicketComment');
        break;

    case 'ticket/draft':
    case 'ticket/publish':
    case 'ticket/update':
    case 'ticket/save':
        $response = $Tickets->saveTicket($_POST);
        break;
    case 'ticket/preview':
        $response = $Tickets->previewTicket($_POST);
        break;
    case 'ticket/vote':
        $response = $Tickets->voteTicket((int)($_POST['id'] ?? 0), (int)($_POST['value'] ?? 0));
        break;
    case 'ticket/star':
        $response = $Tickets->starTicket((int)($_POST['id'] ?? 0));
        break;
    case 'ticket/delete':
        $response = $Tickets->deleteTicket(['id'=>(int)($_POST['tid'] ?? 0)]);
        break;
    case 'ticket/undelete':
        $response = $Tickets->deleteTicket(['id'=>(int)($_POST['tid'] ?? 0)], true);
        break;

    case 'section/subscribe':
        $response = $Tickets->subscribeSection((int)($_POST['section'] ?? 0));
        break;
    case 'author/subscribe':
        $response = $Tickets->subscribeAuthor((int)($_POST['author'] ?? 0));
        break;

    case 'ticket/file/upload':
        $response = $Tickets->fileUpload($_POST, 'Ticket');
        break;
    case 'ticket/file/delete':
        $response = $Tickets->fileDelete((int)($_POST['id'] ?? 0));
        break;
    case 'ticket/file/desc':
        $response = $Tickets->fileDesc((int)($_POST['id'] ?? 0), isset($_POST['desc']) ? $_POST['desc'] : '');
        break;
    case 'ticket/file/sort':
        $response = $Tickets->fileSort($_POST['rank'] ?? '');
        break;
    default:
        $message = $_REQUEST['action'] != $action
            ? 'tickets_err_register_globals'
            : 'tickets_err_unknown';
        $response = json_encode(array(
            'success' => false,
            'message' => $modx->lexicon($message),
        ));
}

if (is_array($response)) {
    $response = json_encode($response);
}

@session_write_close();
exit($response);
<?php
/**
 * HTTP-level smoke for the frontend ticket save path on MODX 3
 * (#262 gate conditions): logs in on the web context, renders
 * TicketForm over php -S, creates a ticket via action.php
 * ticket/save (core resource/create processor with server-set
 * FQCN class_key) and updates it, verifying DB state.
 */

use MODX\Revolution\modX;

$base = getenv('MODX_TEST_BASE');
if (!is_string($base) || $base === '') {
    fwrite(STDERR, "MODX_TEST_BASE is not set\n");
    exit(2);
}
$base = rtrim($base, '/') . '/';
require $base . 'config.core.php';
require_once MODX_CORE_PATH . 'vendor/autoload.php';

$modx = new modX();
$modx->initialize('mgr');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$fail = function ($message) {
    $serverLog = sys_get_temp_dir() . '/tkt3_frontend_ticket_server.log';
    if (is_file($serverLog)) {
        $tail = substr(preg_replace('/\s+/', ' ', (string)file_get_contents($serverLog)), -5000);
        if ($tail !== '') {
            fwrite(STDERR, "SMOKE3FT_SERVERLOG: {$tail}\n");
        }
    }
    $errorLog = MODX_CORE_PATH . 'cache/logs/error.log';
    if (is_file($errorLog)) {
        $tail = substr(preg_replace('/\s+/', ' ', (string)file_get_contents($errorLog)), -3000);
        if ($tail !== '') {
            fwrite(STDERR, "SMOKE3FT_ERRORLOG: {$tail}\n");
        }
    }
    fwrite(STDERR, "SMOKE3FT_FAIL: {$message}\n");
    exit(1);
};

$admin = $modx->getObject('MODX\Revolution\modUser', 1);
if (!$admin) {
    $fail('admin user #1 not found');
}
$modx->user = $admin;
$_SESSION['modx.user.contextTokens'] = array('web' => 1, 'mgr' => 1);
$_SESSION['webValidated'] = 1;
$_SESSION['mgrValidated'] = 1;

$modx->addPackage('tickets\Model', MODX_CORE_PATH . 'components/tickets/model/', null);

$created = array('ticket' => null, 'section' => null, 'page' => null, 'template' => null);
$cleanup = function () use ($modx, &$created) {
    foreach (array('ticket', 'section', 'page', 'template') as $key) {
        if ($created[$key] && $obj = $modx->getObject($created[$key]['class'], $created[$key]['id'])) {
            $obj->remove();
        }
    }
    $modx->cacheManager->refresh();
};

$sectionMarker = 'Modx3FrontSection' . bin2hex(random_bytes(3));
$ticketMarker = 'Modx3FrontTicket' . bin2hex(random_bytes(3));
$now = date('Y-m-d H:i:s');

$section = $modx->newObject('tickets\Model\TicketsSection');
$section->fromArray(array(
    'pagetitle' => $sectionMarker,
    'alias' => 'modx3-front-section-' . bin2hex(random_bytes(4)),
    'published' => 1,
    'parent' => 0,
    'context_key' => 'web',
    'content' => $sectionMarker,
    'content_type' => 1,
    'createdby' => 1,
    'createdon' => $now,
    'publishedon' => $now,
    'hidemenu' => 0,
    'deleted' => 0,
));
if (!$section->save()) {
    $fail('section fixture save failed');
}
$created['section'] = array('class' => 'tickets\Model\TicketsSection', 'id' => (int)$section->get('id'));
$sectionId = (int)$section->get('id');

// Page hosting the TicketForm snippet (same minimal MODX-tag
// template pattern as the comments smoke).
$smokeTemplate = $modx->newObject('MODX\Revolution\modTemplate');
$smokeTemplate->fromArray(array(
    'templatename' => 'Modx3FrontTpl',
    'content' => '<html><head><title>Front</title></head><body>[[!TicketForm? &parents=`0`]]</body></html>',
));
$smokeTemplate->save();
$created['template'] = array('class' => 'MODX\Revolution\modTemplate', 'id' => (int)$smokeTemplate->get('id'));

$page = $modx->newObject('MODX\Revolution\modDocument');
$page->fromArray(array(
    'pagetitle' => 'Modx3FrontPage',
    'alias' => 'modx3-front-page-' . bin2hex(random_bytes(4)),
    'published' => 1,
    'template' => (int)$smokeTemplate->get('id'),
    'parent' => 0,
    'context_key' => 'web',
    'content' => 'frontend ticket fixture',
    'content_type' => 1,
    'createdby' => 1,
    'createdon' => $now,
    'publishedon' => $now,
));
if (!$page->save()) {
    $cleanup();
    $fail('page fixture save failed');
}
$created['page'] = array('class' => 'MODX\Revolution\modResource', 'id' => (int)$page->get('id'));
$pageId = (int)$page->get('id');
$modx->cacheManager->refresh();

// Built-in server (same router as the comments smoke).
$socket = stream_socket_server('tcp://127.0.0.1:0');
if (!$socket) {
    $cleanup();
    $fail('could not allocate a free TCP port');
}
$sockName = stream_socket_get_name($socket, false);
fclose($socket);
$port = (int)substr($sockName, strrpos($sockName, ':') + 1);
$routerBase = tempnam(sys_get_temp_dir(), 'tkt3_router_');
$router = $routerBase . '.php';
file_put_contents($router, <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = $_SERVER['DOCUMENT_ROOT'] . $path;
if ($path !== '/' && is_file($file)) {
    return false;
}
require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
PHP
);
@unlink($routerBase);
$serverLog = sys_get_temp_dir() . '/tkt3_frontend_ticket_server.log';
@unlink($serverLog);
$server = proc_open(
    array(PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $base, $router),
    array(0 => array('pipe', 'r'), 1 => array('file', $serverLog, 'a'), 2 => array('file', $serverLog, 'a')),
    $pipes
);
if (!is_resource($server)) {
    $cleanup();
    $fail('could not start php -S');
}
$jar = tempnam(sys_get_temp_dir(), 'tkt3front_cookies_');
register_shutdown_function(function () use (&$server, &$router, &$jar) {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    @unlink($router);
    @unlink($jar);
});

$http = function ($method, $url, $post = null) use ($jar) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $jar);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $jar);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    }
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($error) {
        return array(0, '');
    }

    return array((int)$code, (string)$body);
};
$root = "http://127.0.0.1:{$port}";

// Web-context login through the core connector.
for ($i = 0; $i < 30; $i++) {
    list($code, $html) = $http('GET', $root . "/index.php?id={$pageId}");
    if ($code === 200 && $html !== '') {
        break;
    }
    usleep(500000);
}
if ($code !== 200) {
    $cleanup();
    $fail("page render failed with HTTP {$code}");
}
list($code, $body) = $http('POST', $root . '/connectors/index.php', array(
    'action' => 'Security/Login',
    'username' => 'admin',
    'password' => 'AdminAdmin1',
    'login_context' => 'web',
));
$decoded = json_decode($body, true);
if (empty($decoded['success'])) {
    $cleanup();
    $fail('web login over HTTP failed (HTTP ' . $code . '): ' . substr(preg_replace('/\s+/', ' ', strip_tags((string)$body)), 0, 400));
}
echo "SMOKE3FT web login ok\n";

// Render the form as the authenticated web user; scrape the
// CSRF token (TicketsConfig) and the snippet form_key.
list($code, $html) = $http('GET', $root . "/index.php?id={$pageId}");
if ($code !== 200 || strpos($html, $sectionMarker) === false) {
    $cleanup();
    $fail('TicketForm did not render sections (HTTP ' . $code . '): ' . substr(preg_replace('/\s+/', ' ', strip_tags((string)$html)), 0, 400));
}
if (!preg_match('/"csrfToken"\s*:\s*"([a-f0-9]{32,})"/', $html, $m)) {
    $cleanup();
    $fail('csrfToken not found on the rendered page');
}
$token = $m[1];
if (!preg_match('/name="form_key" value="([a-f0-9]{32})"/', $html, $fm)) {
    $cleanup();
    $fail('form_key not found on the rendered form');
}
$formKey = $fm[1];
echo "SMOKE3FT TicketForm rendered with form_key\n";

$saveTicket = function ($extra) use ($http, $root, $token, $formKey, $sectionId, $cleanup, $fail, $ticketMarker) {
    list($code, $body) = $http('POST', $root . '/assets/components/tickets/action.php', array_merge(array(
        'action' => 'ticket/save',
        'parent' => $sectionId,
        'pagetitle' => $ticketMarker,
        'content' => $ticketMarker . ' body text',
        'tid' => '',
        'form_key' => $formKey,
        'csrf_token' => $token,
    ), $extra));
    $decoded = json_decode($body, true);
    if (empty($decoded['success'])) {
        $cleanup();
        $fail('ticket/save over HTTP failed (HTTP ' . $code . '): ' . substr(preg_replace('/\s+/', ' ', strip_tags((string)$body)), 0, 500));
    }

    return $decoded;
};

$saveTicket(array());
$ticket = $modx->getObject('tickets\Model\Ticket', array('pagetitle' => $ticketMarker));
if (!$ticket) {
    $cleanup();
    $fail('created ticket row not found in DB');
}
if ($ticket->get('class_key') !== 'tickets\Model\Ticket' || (int)$ticket->get('parent') !== $sectionId) {
    $cleanup();
    $fail('created ticket has wrong class_key/parent: ' . json_encode(array(
        'class_key' => $ticket->get('class_key'), 'parent' => $ticket->get('parent'),
    )));
}
$created['ticket'] = array('class' => 'tickets\Model\Ticket', 'id' => (int)$ticket->get('id'));
echo "SMOKE3FT ticket created via action.php ticket/save\n";

$ticketId = (int)$ticket->get('id');
$saveTicket(array(
    'tid' => $ticketId,
    'pagetitle' => $ticketMarker . 'Updated',
    'content' => $ticketMarker . ' updated body',
));
$reloaded = $modx->getObject('tickets\Model\Ticket', $ticketId);
if (!$reloaded || $reloaded->get('pagetitle') !== $ticketMarker . 'Updated') {
    $cleanup();
    $fail('ticket update via action.php did not persist');
}
echo "SMOKE3FT ticket updated via action.php ticket/save\n";

$cleanup();
@unlink($jar);
echo "SMOKE3_FRONTEND_TICKET_OK\n";
exit(0);

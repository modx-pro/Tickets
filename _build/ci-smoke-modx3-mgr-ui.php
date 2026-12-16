<?php
/**
 * HTTP-level smoke for the MODX 3 mgr UI increment (#262 Phase A
 * increment 7): logs into the manager over HTTP, renders the
 * Tickets home controller and the derivative ticket/section
 * create+update controllers, and dispatches two mgr processors
 * through the assets connector with the MODAUTH token.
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
    $serverLog = sys_get_temp_dir() . '/tkt3_mgrui_smoke_server.log';
    if (is_file($serverLog)) {
        $tail = substr(preg_replace('/\s+/', ' ', (string)file_get_contents($serverLog)), -5000);
        if ($tail !== '') {
            fwrite(STDERR, "SMOKE3MU_SERVERLOG: {$tail}\n");
        }
    }
    $errorLog = MODX_CORE_PATH . 'cache/logs/error.log';
    if (is_file($errorLog)) {
        $tail = substr(preg_replace('/\s+/', ' ', (string)file_get_contents($errorLog)), -3000);
        if ($tail !== '') {
            fwrite(STDERR, "SMOKE3MU_ERRORLOG: {$tail}\n");
        }
    }
    fwrite(STDERR, "SMOKE3MU_FAIL: {$message}\n");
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

$sectionMarker = 'Modx3MgrUiSection' . bin2hex(random_bytes(3));
$ticketMarker = 'Modx3MgrUiTicket' . bin2hex(random_bytes(3));
$now = date('Y-m-d H:i:s');

$created = array('ticket' => null, 'section' => null);
$cleanup = function () use ($modx, &$created) {
    foreach (array('ticket', 'section') as $key) {
        if ($created[$key] && $obj = $modx->getObject($created[$key]['class'], $created[$key]['id'])) {
            $obj->remove();
        }
    }
    $modx->cacheManager->refresh();
};

$section = $modx->newObject('tickets\Model\TicketsSection');
$section->fromArray(array(
    'pagetitle' => $sectionMarker,
    'alias' => 'modx3-mgrui-section-' . bin2hex(random_bytes(4)),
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

$ticket = $modx->newObject('tickets\Model\Ticket');
$ticket->fromArray(array(
    'pagetitle' => $ticketMarker,
    'alias' => 'modx3-mgrui-ticket-' . bin2hex(random_bytes(4)),
    'published' => 1,
    'parent' => $sectionId,
    'context_key' => 'web',
    'content' => $ticketMarker . ' body',
    'content_type' => 1,
    'createdby' => 1,
    'createdon' => $now,
    'publishedon' => $now,
    'hidemenu' => 0,
    'deleted' => 0,
));
if (!$ticket->save()) {
    $cleanup();
    $fail('ticket fixture save failed');
}
$created['ticket'] = array('class' => 'tickets\Model\Ticket', 'id' => (int)$ticket->get('id'));
$ticketId = (int)$ticket->get('id');
$modx->cacheManager->refresh();

// Built-in server with a minimal router (friendly URLs off).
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
$serverLog = sys_get_temp_dir() . '/tkt3_mgrui_smoke_server.log';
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
$jar = tempnam(sys_get_temp_dir(), 'tkt3mgrui_cookies_');
register_shutdown_function(function () use (&$server, &$router, &$jar) {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    @unlink($router);
    @unlink($jar);
});

$http = function ($method, $url, $post = null, $headers = array()) use ($jar) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $jar);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $jar);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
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

// Login page renders for guests.
for ($i = 0; $i < 30; $i++) {
    list($code, $html) = $http('GET', $root . '/manager/index.php');
    if ($code === 200 && $html !== '') {
        break;
    }
    usleep(500000);
}
if ($code !== 200) {
    $cleanup();
    $fail("manager login page failed with HTTP {$code}");
}

// Real manager login through the core connector.
list($code, $body) = $http('POST', $root . '/connectors/index.php', array(
    'action' => 'Security/Login',
    'username' => 'admin',
    'password' => 'AdminAdmin1',
    'login_context' => 'mgr',
), array('X-Requested-With: XMLHttpRequest'));
$decoded = json_decode($body, true);
if (empty($decoded['success'])) {
    $cleanup();
    $fail('manager login over HTTP failed (HTTP ' . $code . '): ' . substr(preg_replace('/\s+/', ' ', strip_tags((string)$body)), 0, 400));
}
echo "SMOKE3MU manager login ok\n";

// Tickets home controller renders with its ExtJS panel boot.
list($code, $html) = $http('GET', $root . '/manager/index.php?a=home&namespace=tickets');
if ($code !== 200 || strpos($html, 'tickets-page-home') === false) {
    $cleanup();
    $fail('tickets home controller did not render (HTTP ' . $code . '): ' . substr(preg_replace('/\s+/', ' ', strip_tags((string)$html)), 0, 400));
}
echo "SMOKE3MU home controller rendered\n";

// MODAUTH token for connector calls (manager header config URL).
if (!preg_match('/HTTP_MODAUTH=([A-Za-z0-9_.\-]+)/', $html, $m)) {
    $cleanup();
    $fail('HTTP_MODAUTH token not found on manager page');
}
$token = $m[1];

// Processor dispatch through the assets connector.
list($code, $body) = $http('POST', $root . '/assets/components/tickets/connector.php', array(
    'action' => 'Tickets\\Processors\\Mgr\\Comment\\GetUnpublishedCount',
    'HTTP_MODAUTH' => $token,
), array(
    'HTTP_MODAUTH: ' . $token,
    'X-Requested-With: XMLHttpRequest',
));
$decoded = json_decode($body, true);
if (empty($decoded['success']) || !isset($decoded['object']['count'])) {
    $cleanup();
    $fail('connector GetUnpublishedCount dispatch failed (HTTP ' . $code . '): ' . substr(preg_replace('/\s+/', ' ', strip_tags((string)$body)), 0, 400));
}
echo "SMOKE3MU connector dispatch ok\n";

list($code, $body) = $http('POST', $root . '/assets/components/tickets/connector.php', array(
    'action' => 'Tickets\\Processors\\Mgr\\Section\\GetList',
    'query' => $sectionMarker,
    'limit' => 0,
    'HTTP_MODAUTH' => $token,
), array(
    'HTTP_MODAUTH: ' . $token,
    'X-Requested-With: XMLHttpRequest',
));
if (strpos((string)$body, $sectionMarker) === false) {
    $cleanup();
    $fail('connector Section GetList did not return seeded section (HTTP ' . $code . '): ' . substr(preg_replace('/\s+/', ' ', strip_tags((string)$body)), 0, 400));
}
echo "SMOKE3MU connector section getlist ok\n";

// Derivative resource controllers via core delegation.
$pages = array(
    'ticket create' => array(
        'url' => $root . '/manager/index.php?a=resource/create&class_key=' . urlencode('tickets\Model\Ticket')
            . '&parent=' . $sectionId . '&context_key=web',
        'marker' => 'tickets-page-ticket-create',
    ),
    'ticket update' => array(
        'url' => $root . '/manager/index.php?a=resource/update&id=' . $ticketId,
        'marker' => 'tickets-page-ticket-update',
    ),
    'section create' => array(
        'url' => $root . '/manager/index.php?a=resource/create&class_key=' . urlencode('tickets\Model\TicketsSection')
            . '&parent=0&context_key=web',
        'marker' => 'tickets-page-section-create',
    ),
    'section update' => array(
        'url' => $root . '/manager/index.php?a=resource/update&id=' . $sectionId,
        'marker' => 'tickets-page-section-update',
    ),
);
foreach ($pages as $label => $page) {
    list($code, $html) = $http('GET', $page['url']);
    if ($code !== 200 || strpos($html, $page['marker']) === false) {
        $cleanup();
        $fail("{$label} controller did not render (HTTP {$code}): " . substr(preg_replace('/\s+/', ' ', strip_tags((string)$html)), 0, 400));
    }
    echo "SMOKE3MU {$label} controller rendered\n";
}

$cleanup();
@unlink($jar);
echo "SMOKE3_MGR_UI_OK\n";
exit(0);

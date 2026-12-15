<?php
/**
 * HTTP-level regression smoke (#241, #274 F5, #261): renders a real
 * page with TicketComments over HTTP and drives action.php the way
 * the browser does — CSRF token required for mutations, denied
 * without; plus, when TICKETS_HTTP_SMOKE_ADMIN_PASSWORD is set, an
 * authorized-user pass (login, comment, vote, file upload).
 *
 * Run in CI after the integration suite:
 *   MODX_TEST_BASE=/path/to/modx php core/components/tickets/tests/Integration/http-smoke.php
 *
 * Exits non-zero on the first failed probe.
 */

$base = getenv('MODX_TEST_BASE');
if (!$base) {
    fwrite(STDERR, "MODX_TEST_BASE is required\n");
    exit(2);
}
$base = rtrim($base, '/') . '/';
require $base . 'config.core.php';
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('web');
$modx->getRequest();
$modx->getService('error', 'error.modError');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$admin = $modx->getObject('modUser', 1);
if (!$admin) {
    fwrite(STDERR, "Installer admin user #1 not found\n");
    exit(1);
}
$modx->user = $admin;
$_SESSION['modx.user.contextTokens'] = array('web' => 1, 'mgr' => 1);
$_SESSION['webValidated'] = 1;
$_SESSION['mgrValidated'] = 1;

$fail = function ($message) {
    fwrite(STDERR, "HTTP_SMOKE_FAIL: {$message}\n");
    exit(1);
};

$siteStart = (int)$modx->getOption('site_start', null, 1);
$home = $modx->getObject('modResource', $siteStart);
$template = $home ? (int)$home->get('template') : 0;

$alias = 'http-smoke-' . bin2hex(random_bytes(4));
$response = $modx->runProcessor('resource/create', array(
    'pagetitle' => 'HttpSmokePage',
    'alias' => $alias,
    'published' => 1,
    'template' => $template,
    'parent' => 0,
    'context_key' => 'web',
    'content' => '[[!TicketComments? &allowGuest=`1` &allowFiles=`1` &enableCaptcha=`0`]]',
));
if ($response->isError()) {
    $fail('page fixture creation failed: ' . $response->getMessage());
}
$pageId = (int)$response->response['object']['id'];
$threadName = 'resource-' . $pageId;
$commentId = 0;
$adminCommentId = 0;
$uploadedFileId = 0;

$cleanedUp = false;
$cleanup = function () use ($modx, $pageId, &$commentId, &$adminCommentId, &$uploadedFileId, &$cleanedUp) {
    if ($cleanedUp) {
        return;
    }
    $cleanedUp = true;
    if ($commentId && $comment = $modx->getObject('TicketComment', $commentId)) {
        $comment->remove();
    }
    if ($adminCommentId && $adminComment = $modx->getObject('TicketComment', $adminCommentId)) {
        $adminComment->remove();
    }
    if ($uploadedFileId && $uploadedFile = $modx->getObject('TicketFile', $uploadedFileId)) {
        // Object remove() also deletes the physical file/thumbnails
        // from the media source (removeCollection would orphan them).
        $uploadedFile->remove();
    }
    if ($thread = $modx->getObject('TicketThread', array('name' => 'resource-' . $pageId))) {
        $thread->remove();
    }
    if ($page = $modx->getObject('modResource', $pageId)) {
        $page->remove();
    }
};

// Built-in PHP server with a minimal router (friendly URLs off is
// fine: index.php?id= works either way, router passes through).
$socket = stream_socket_server('tcp://127.0.0.1:0');
if (!$socket) {
    $cleanup();
    $fail('could not allocate a free TCP port');
}
$sockName = stream_socket_get_name($socket, false);
fclose($socket);
$port = (int)substr($sockName, strrpos($sockName, ':') + 1);
$probeSuffix = bin2hex(random_bytes(4));
$routerBase = tempnam(sys_get_temp_dir(), 'tkt_router_');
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
$server = proc_open(
    array(PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $base, $router),
    array(0 => array('pipe', 'r'), 1 => array('file', sys_get_temp_dir() . '/tkt_http_smoke_server.log', 'a'), 2 => array('file', sys_get_temp_dir() . '/tkt_http_smoke_server.log', 'a')),
    $pipes
);
if (!is_resource($server)) {
    $cleanup();
    $fail('could not start php built-in server');
}
register_shutdown_function(function () use (&$server, &$router, &$jar, $cleanup) {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    $cleanup();
    @unlink($router);
    @unlink($jar);
});

$jar = tempnam(sys_get_temp_dir(), 'tkt_cookies_');
$pageUrl = "http://127.0.0.1:{$port}/index.php?id={$pageId}";
$actionUrl = "http://127.0.0.1:{$port}/assets/components/tickets/action.php";

$http = function ($method, $url, $post = null, $jarFile = null, $follow = true, $referer = null) use ($jar) {
    $effectiveJar = $jarFile !== null ? $jarFile : $jar;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $follow);
    if ($referer !== null) {
        curl_setopt($ch, CURLOPT_REFERER, $referer);
    }
    curl_setopt($ch, CURLOPT_COOKIEJAR, $effectiveJar);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $effectiveJar);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    }
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($error) {
        return array(0, '', $error);
    }

    return array($code, (string)$body, '');
};

// Wait for the server to accept connections, then render the page.
$html = '';
$curlError = '';
for ($i = 0; $i < 30; $i++) {
    list($code, $html, $curlError) = $http('GET', $pageUrl);
    if ($code === 200 && $html !== '') {
        break;
    }
    usleep(500000);
}
if ($code !== 200) {
    $serverLog = @file_get_contents(sys_get_temp_dir() . '/tkt_http_smoke_server.log');
    $logTail = $serverLog ? substr($serverLog, -600) : '(no server log)';
    $fail("page render failed with HTTP {$code}" . ($curlError ? " (curl: {$curlError})" : '') . "; server log tail: {$logTail}");
}
if (strpos($html, 'TicketsConfig') === false) {
    $cleanup();
    $fail('rendered page does not contain TicketsConfig (snippets not initialized)');
}
if (!preg_match('/"csrfToken"\s*:\s*"([a-f0-9]{32,})"/', $html, $m)) {
    $cleanup();
    $fail('TicketsConfig.csrfToken not found on rendered page');
}
$token = $m[1];
echo "HTTP_SMOKE page rendered, csrf token present\n";

// 1) Mutation without token must be denied.
list($code, $body) = $http('POST', $actionUrl, array(
    'action' => 'comment/save',
    'thread' => $threadName,
    'parent' => 0,
    'text' => 'HttpSmokeNoToken' . $probeSuffix,
    'name' => 'Smoke Guest',
    'email' => 'smoke@example.test',
));
$decoded = json_decode($body, true);
$denialMessage = (string)($decoded['message'] ?? '');
if (!empty($decoded['success']) || ($denialMessage !== 'access_denied' && strpos($denialMessage, 'Access denied') === false)) {
    $cleanup();
    $fail('comment/save without csrf_token was not denied with access_denied: ' . $body);
}
if ($modx->getObject('TicketComment', array('raw' => 'HttpSmokeNoToken' . $probeSuffix))) {
    $cleanup();
    $fail('comment/save without csrf_token created a comment row');
}
echo "HTTP_SMOKE mutation without token denied\n";

// 2) Mutation with token succeeds and persists.
list($code, $body) = $http('POST', $actionUrl, array(
    'action' => 'comment/save',
    'thread' => $threadName,
    'parent' => 0,
    'text' => 'HttpSmokeWithToken' . $probeSuffix,
    'name' => 'Smoke Guest',
    'email' => 'smoke@example.test',
    'csrf_token' => $token,
));
$decoded = json_decode($body, true);
if (empty($decoded['success'])) {
    $cleanup();
    $fail('comment/save with csrf_token failed: ' . $body);
}
$comment = $modx->getObject('TicketComment', array('raw' => 'HttpSmokeWithToken' . $probeSuffix));
if (!$comment) {
    $cleanup();
    $fail('comment created via HTTP not found in DB');
}
$commentId = (int)$comment->get('id');
if (empty($decoded['data']['id']) || (int)$decoded['data']['id'] !== $commentId) {
    $cleanup();
    $fail('saveComment success payload does not carry the comment id');
}
echo "HTTP_SMOKE mutation with token accepted (comment #{$commentId})\n";

// 3) GET mutation (vote) must be denied even with a valid session.
// The access_denied message proves the CSRF layer fired (action.php
// dies before dispatch); the rating check proves no vote landed.
$ratingBefore = (int)$modx->getObject('TicketComment', $commentId)->get('rating');
list($code, $body) = $http('GET', $actionUrl . '?action=comment/vote&id=' . $commentId . '&value=1');
$decoded = json_decode($body, true);
$denialMessage = (string)($decoded['message'] ?? '');
if (!empty($decoded['success']) || ($denialMessage !== 'access_denied' && strpos($denialMessage, 'Access denied') === false)) {
    $fail('GET comment/vote mutation was not denied with access_denied: ' . $body);
}
$ratingAfter = (int)$modx->getObject('TicketComment', $commentId)->get('rating');
if ($ratingAfter !== $ratingBefore) {
    $fail('GET comment/vote changed the comment rating');
}
echo "HTTP_SMOKE GET mutation denied\n";

// 4) Authorized-user pass (#261 phase 2): real login over HTTP,
// comment as the admin user, a POST vote on the guest comment and
// a file upload. Gated on the fixture admin password from the CI
// setup.xml so local runs with unknown credentials skip cleanly.
// Bounds failure output: response bodies (error pages) are large.
$excerptOf = function ($body) {
    $text = preg_replace('#<(style|script)[^>]*>.*?</\\1>#is', ' ', (string)$body);
    $text = trim(preg_replace('/\\s+/', ' ', strip_tags($text)));
    $pos = stripos($text, 'error');
    if ($pos === false) {
        $pos = stripos($text, 'congratulations');
    }
    if ($pos === false) {
        return substr($text, 0, 400);
    }

    return substr($text, max(0, $pos - 100), 500);
};

$adminPassword = getenv('TICKETS_HTTP_SMOKE_ADMIN_PASSWORD');
if (!is_string($adminPassword) || $adminPassword === '') {
    echo "HTTP_SMOKE authorized-user probes skipped (TICKETS_HTTP_SMOKE_ADMIN_PASSWORD not set)\n";
} else {
    $adminJar = tempnam(sys_get_temp_dir(), 'tkt_admin_cookies_');
    // MODX 2.8 has no root connector.php; the connector entry is
    // connectors/index.php and defaults to the mgr context, so pass
    // ctx=web explicitly for a web-authenticated session.
    list($code, $body) = $http('POST', "http://127.0.0.1:{$port}/connectors/index.php?action=security/login&ctx=web", array(
        'action' => 'security/login',
        'ctx' => 'web',
        'username' => 'admin',
        'password' => $adminPassword,
        'contextkey' => 'web',
        'login_context' => 'web',
    ), $adminJar, false, $pageUrl);
    $decoded = json_decode($body, true);
    if (empty($decoded['success'])) {
        @unlink($adminJar);
        $fail('admin login over HTTP failed (HTTP ' . $code . '): ' . $excerptOf($body));
    }
    echo "HTTP_SMOKE admin login accepted\n";

    list($code, $adminHtml) = $http('GET', $pageUrl, null, $adminJar);
    if (!preg_match('/"csrfToken"\s*:\s*"([a-f0-9]{32,})"/', $adminHtml, $m)) {
        @unlink($adminJar);
        $fail('admin page render does not contain a csrfToken');
    }
    $adminToken = $m[1];
    $formKey = '';
    if (preg_match('/name="form_key" value="([a-f0-9]+)"/', $adminHtml, $m)) {
        $formKey = $m[1];
    }
    if ($formKey === '') {
        @unlink($adminJar);
        $fail('admin page render does not contain the comment form_key');
    }

    $adminText = 'HttpSmokeAdmin' . $probeSuffix;
    list($code, $body) = $http('POST', $actionUrl, array(
        'action' => 'comment/save',
        'thread' => $threadName,
        'parent' => 0,
        'text' => $adminText,
        'csrf_token' => $adminToken,
    ), $adminJar);
    $decoded = json_decode($body, true);
    if (empty($decoded['success'])) {
        @unlink($adminJar);
        $fail('authorized comment/save failed: ' . $excerptOf($body));
    }
    $adminComment = $modx->getObject('TicketComment', array('raw' => $adminText));
    if (!$adminComment) {
        @unlink($adminJar);
        $fail('authorized comment not found in DB');
    }
    $adminCommentId = (int)$adminComment->get('id');
    if ((int)$adminComment->get('createdby') !== 1) {
        @unlink($adminJar);
        $fail('authorized comment createdby is not the admin user');
    }
    echo "HTTP_SMOKE authorized comment accepted\n";

    $ratingBeforeVote = (int)$modx->getObject('TicketComment', $commentId)->get('rating');
    list($code, $body) = $http('POST', $actionUrl, array(
        'action' => 'comment/vote',
        'id' => $commentId,
        'value' => 1,
        'csrf_token' => $adminToken,
    ), $adminJar);
    $decoded = json_decode($body, true);
    if (empty($decoded['success'])) {
        @unlink($adminJar);
        $fail('authorized POST comment/vote failed: ' . $excerptOf($body));
    }
    $ratingAfterVote = (int)$modx->getObject('TicketComment', $commentId)->get('rating');
    if ($ratingAfterVote !== $ratingBeforeVote + 1) {
        @unlink($adminJar);
        $fail("authorized vote did not increment rating ({$ratingBeforeVote} -> {$ratingAfterVote})");
    }
    echo "HTTP_SMOKE authorized vote accepted\n";

    // The Tickets media source allowlist is jpg/jpeg/png/gif
    // (fail-closed), so probe with a tiny valid PNG, not .txt.
    $uploadedFileName = 'http-smoke-' . $probeSuffix . '.png';
    $tmpUpload = tempnam(sys_get_temp_dir(), 'tkt_upload_');
    file_put_contents($tmpUpload, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII='));
    list($code, $body) = $http('POST', $actionUrl, array(
        'action' => 'comment/file/upload',
        'thread' => $threadName,
        'tid' => 0,
        'form_key' => $formKey,
        'csrf_token' => $adminToken,
        'file' => new CURLFile($tmpUpload, 'image/png', $uploadedFileName),
    ), $adminJar);
    @unlink($tmpUpload);
    $decoded = json_decode($body, true);
    if (empty($decoded['success'])) {
        @unlink($adminJar);
        $fail('authorized comment/file/upload failed: ' . $excerptOf($body));
    }
    // The php -S process may have cached empty TicketFile query
    // results at file-count-check time; drop caches before reading
    // the row it just saved.
    $modx->cacheManager->clearCache();
    $uploadedFile = $modx->getObject('TicketFile', array('name' => $uploadedFileName));
    if (!$uploadedFile) {
        // Diagnostic fallback: raw SQL bypasses xPDO object caches
        // entirely and shows what the processor actually stored.
        $table = $modx->getTableName('TicketFile');
        $stmt = $modx->query('SELECT `name`, `createdby`, `file` FROM ' . $table . ' ORDER BY `id` DESC LIMIT 10');
        $similarNames = array();
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $similarNames[] = $row['name'] . '|' . $row['createdby'] . '|' . $row['file'];
            }
        }
        @unlink($adminJar);
        $fail('uploaded file row not found in DB. Recent rows: ' . implode(',', $similarNames) . '. Upload response: ' . $excerptOf($body));
    }
    $uploadedFileId = (int)$uploadedFile->get('id');
    echo "HTTP_SMOKE authorized upload accepted\n";
    @unlink($adminJar);
}

$cleanup();
@unlink($jar);
echo "HTTP_SMOKE_OK\n";
exit(0);

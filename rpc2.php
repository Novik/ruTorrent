<?php

/**
 * A filtered XMLRPC endpoint for rtorrent.
 *
 * Point your web server's XMLRPC location at this file instead of passing the
 * request straight to rtorrent's SCGI socket. The usual recipe —
 *
 *     location /RPC2 { include scgi_params; scgi_pass 127.0.0.1:5000; }
 *
 * — publishes rtorrent's whole command surface, execute.capture included, to
 * anyone who gets past the web server's authentication. rtorrent runs commands
 * as its own user, so that is a shell.
 *
 * This applies the same filtering ruTorrent's httprpc proxy applies, from the
 * same policy in conf/xmlrpc_proxy.php, and forwards what survives.
 *
 *     location = /RPC2 {
 *         # authenticate the caller however you already do
 *         include fastcgi_params;
 *         fastcgi_param SCRIPT_FILENAME /path/to/rutorrent/rpc2.php;
 *         fastcgi_param RUTORRENT_XMLRPC_ENDPOINT on;
 *         fastcgi_pass unix:/run/php/php-fpm.sock;
 *     }
 *
 * RUTORRENT_XMLRPC_ENDPOINT is required, and without it this file does
 * nothing. It is what stops the endpoint also being reachable at its own URL
 * under the ruTorrent docroot, through whatever authentication the rest of
 * ruTorrent uses — which would make tightening the XMLRPC credential
 * pointless. Set it in the one location block you meant to expose, and the
 * endpoint has exactly one door.
 *
 * $XMLRPCEndpointOwnURL = true in conf/config.php opens a second door on
 * purpose: this file at its own URL, behind the authentication the web server
 * applies to the rest of ruTorrent. A browser holding that authentication
 * sends it with any request a page on another site makes it send, so there a
 * request must also prove it is not one of those: it has to carry HTTP
 * credentials (an Authorization header), or the X-Requested-With header that
 * only a script on this site can send; a cookie alone is refused. Its body
 * has to be declared text/xml or application/xml, which an HTML form cannot
 * declare and a script on another site cannot send without a CORS preflight
 * this file never approves.
 *
 * A form or JSON body is not XMLRPC: it asks in the vocabulary of ruTorrent's
 * RPC gateway plugins (mode=list, ...), and is handed to the one that is
 * enabled; see php/rpcdispatch.php. The same rules about who may send it
 * apply at both doors, and a request sent from another site is refused.
 *
 * It does not authenticate. That is the web server's job here, exactly as it
 * is for ruTorrent itself.
 */

$rpc2OwnURL = !isset($_SERVER['RUTORRENT_XMLRPC_ENDPOINT'])
    || ($_SERVER['RUTORRENT_XMLRPC_ENDPOINT'] !== 'on');

require_once(dirname(__FILE__) . '/conf/config.php');

// Not reachable except from the location block the operator wrote for it,
// unless the operator has also opened its own URL.
if ($rpc2OwnURL && (!isset($XMLRPCEndpointOwnURL) || ($XMLRPCEndpointOwnURL !== true))) {
    header('HTTP/1.1 404 Not Found');
    exit;
}

// A form or JSON body is a gateway request: the gateway's action.php runs as
// a request to it would, at the top level and from its own directory. An
// XMLRPC body sent with a form's type was XMLRPC here before there were
// gateways, and it still is; nothing below is loaded for XMLRPC.
$rpc2Type = isset($_SERVER['CONTENT_TYPE']) ? strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'], 2)[0])) : '';
if ((($rpc2Type === 'application/x-www-form-urlencoded') || ($rpc2Type === 'application/json'))
    && (substr(ltrim((string) file_get_contents('php://input')), 0, 1) !== '<')) {
    require_once(dirname(__FILE__) . '/php/util.php');
    require_once(dirname(__FILE__) . '/php/rpcgateways.php');
    require_once(dirname(__FILE__) . '/php/rpcdispatch.php');
    $rpc2Gateway = RPCDispatch::gatewayFor($rpc2OwnURL);
    chdir(dirname($rpc2Gateway));
    require($rpc2Gateway);
    exit;
}

require_once(dirname(__FILE__) . '/php/xmlrpc_proxy.php');
require_once(dirname(__FILE__) . '/php/scgitransport.php');

$policyFile = dirname(__FILE__) . '/conf/xmlrpc_proxy.php';
if (is_file($policyFile) && is_readable($policyFile)) {
    require_once($policyFile);
}

$mode = isset($XMLRPCProxy) ? $XMLRPCProxy : 'sanitize';
$logging = isset($XMLRPCProxyLog) ? $XMLRPCProxyLog : true;
$safeParams = isset($XMLRPCProxySafeParams) ? $XMLRPCProxySafeParams : [];
$allowLocalPaths = isset($XMLRPCProxyAllowLocalPaths) ? $XMLRPCProxyAllowLocalPaths : false;
$allowRootDirectory = isset($XMLRPCProxyAllowRootDirectory) ? $XMLRPCProxyAllowRootDirectory : false;

/**
 * Resolve as much of a path as exists, so a symlink cannot be the difference
 * between where a caller says a download goes and where it lands. The path
 * usually does not exist yet, so realpath() alone answers nothing: walk up to
 * the deepest ancestor that does exist, resolve that, and re-attach the rest.
 */
function rpc2_resolve_path($path)
{
    $real = @realpath($path);
    if ($real !== false) {
        return $real;
    }

    $parts = explode('/', trim($path, '/'));
    $tail = [];
    while (count($parts) > 0) {
        array_unshift($tail, array_pop($parts));
        $base = '/' . implode('/', $parts);
        $real = @realpath(($base === '') ? '/' : $base);
        if ($real !== false) {
            return rtrim($real, '/') . '/' . implode('/', $tail);
        }
    }
    return '';
}

/**
 * Keep logging independent of ruTorrent's profile/settings bootstrap.
 */
function rpc2_log($message)
{
    global $logging, $log_file;
    if (!$logging) {
        return;
    }
    $line = date('d.m.Y H:i:s') . ' rpc2: ' . str_replace(["\r", "\n"], ' ', $message) . "\n";
    if (!empty($log_file) && (@file_put_contents($log_file, $line, FILE_APPEND | LOCK_EX) !== false)) {
        return;
    }
    error_log('rpc2: ' . $line);
}

function rpc2_fault($status, $message)
{
    header('HTTP/1.1 ' . $status);
    header('Content-Type: text/xml');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<methodResponse><fault><value><struct>'
        . '<member><name>faultCode</name><value><i4>-501</i4></value></member>'
        . '<member><name>faultString</name><value><string>'
        . htmlspecialchars($message, ENT_NOQUOTES, 'UTF-8')
        . '</string></value></member>'
        . '</struct></value></fault></methodResponse>';
    exit;
}

/**
 * One exchange through the shared transport, without the settings bootstrap.
 */
function rpc2_send($payload, $trusted)
{
    global $scgi_host;
    $result = rSCGITransport::sendConfigured(
        $payload,
        $trusted,
        ['responseMode' => rSCGITransport::RESPONSE_BODY],
        $failure,
        $error,
    );
    if ($result === null) {
        rpc2_log(($failure === 'connect-failed') ? 'cannot reach rtorrent at ' . $scgi_host . ': ' . $error
            : rSCGITransport::describeFailure($failure));
        rpc2_fault('502 Bad Gateway', ($failure === 'connect-failed')
            ? 'Could not reach rTorrent over XMLRPC. Is rTorrent running?'
            : 'Could not complete the rTorrent XMLRPC request.');
    }
    return $result;
}

/**
 * At its own URL, refuse what a browser could have been made to send by a
 * page on another site; see the comment at the top of this file.
 */
function rpc2_own_url_gate()
{
    $credentials = !empty($_SERVER['HTTP_AUTHORIZATION']) || !empty($_SERVER['PHP_AUTH_USER']);
    $sameSiteScript = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
        && (strcasecmp($_SERVER['HTTP_X_REQUESTED_WITH'], 'XMLHttpRequest') === 0);
    if (!$credentials && !$sameSiteScript) {
        if (!empty($_SERVER['HTTP_COOKIE'])) {
            rpc2_log('refused at its own URL: a cookie and no HTTP credentials or X-Requested-With header');
            rpc2_fault('403 Forbidden', 'A cookie alone does not authorise XMLRPC requests here: '
                . 'send HTTP credentials, or the X-Requested-With header from a script on this site.');
        }
        // Ask for credentials only where no browser will show a prompt for it.
        $navigation = isset($_SERVER['HTTP_ACCEPT']) && (stripos($_SERVER['HTTP_ACCEPT'], 'text/html') !== false);
        if (!$navigation) {
            header('WWW-Authenticate: Basic realm="ruTorrent XMLRPC", charset="UTF-8"');
        }
        rpc2_fault('401 Unauthorized', 'XMLRPC requests here need HTTP credentials.');
    }
    $type = isset($_SERVER['CONTENT_TYPE']) ? strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'], 2)[0])) : '';
    if (($type !== 'text/xml') && ($type !== 'application/xml')) {
        rpc2_log('refused at its own URL: content type "' . $type . '" is not text/xml');
        rpc2_fault('415 Unsupported Media Type', 'XMLRPC requests here must be sent as text/xml.');
    }
}

if ($rpc2OwnURL) {
    rpc2_own_url_gate();
}

if (!isset($_SERVER['REQUEST_METHOD']) || ($_SERVER['REQUEST_METHOD'] !== 'POST')) {
    header('HTTP/1.1 405 Method Not Allowed');
    header('Allow: POST');
    exit;
}

// A caller may name the directory a download is written into, so the endpoint
// has to know what is out of bounds before it answers anything. $topDirectory
// is ruTorrent's own answer and correctDirectory() already holds the panel to
// it; stock ruTorrent ships it as "/", which is not a boundary. Rather than
// apply a check that confines nothing, refuse to serve until somebody has said
// which it is.
$topDirectory = isset($topDirectory) ? trim($topDirectory) : '';
if ((($topDirectory === '') || ($topDirectory === '/')) && !$allowRootDirectory) {
    rpc2_log('refusing to serve: $topDirectory is "' . $topDirectory . '"'
        . ' and $XMLRPCProxyAllowRootDirectory is false');
    rpc2_fault(
        '503 Service Unavailable',
        'This XMLRPC endpoint is not configured: set $topDirectory in conf/config.php '
        . 'to the directory downloads may be written under, or set '
        . '$XMLRPCProxyAllowRootDirectory = true in conf/xmlrpc_proxy.php to allow any path.',
    );
}

$raw = file_get_contents('php://input');
if ($raw === false) {
    rpc2_log('could not read request body');
    rpc2_fault('400 Bad Request', 'Could not read XMLRPC request.');
}
if ($raw === '') {
    rpc2_log('empty request body');
    rpc2_fault('400 Bad Request', 'Empty XMLRPC request.');
}

$decision = XMLRPCProxy::decide($raw, $mode, $safeParams, $allowLocalPaths, [
    'directory' => [
        'root' => ($topDirectory === '') ? '/' : $topDirectory,
        'resolve' => 'rpc2_resolve_path',
    ],
]);
foreach ($decision['log'] as $line) {
    rpc2_log($line);
}

if ($decision['action'] !== 'send') {
    rpc2_fault('403 Forbidden', XMLRPCProxy::rejectionMessage($decision['method'] ?? null));
}

$result = rpc2_send($decision['payload'], $decision['trusted']);

header('Content-Type: text/xml');
header('Content-Length: ' . strlen($result));
echo $result;

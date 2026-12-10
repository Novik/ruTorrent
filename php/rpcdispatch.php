<?php

// rpc2.php speaks raw XMLRPC. A request that asks in a gateway's vocabulary
// instead -- mode=list, mode=fls, ... posted as a form, or the same fields as
// a JSON object -- is handed to the one enabled gateway (see rpcgateways.php),
// as if it had been posted to that gateway's action.php: the client needs
// one URL whichever gateway the server runs.
//
// JSON carries exactly the fields a form does, {"mode":"list","cid":...,
// "hash":[...],"s":[...],"v":[...],"cmd":[...]}, and is turned into that form.
// It is not a way to name raw methods: those go as XMLRPC, through the
// filter rpc2.php applies.
//
// rpc2.php decides by the request's type whether it is one, and only then
// loads ruTorrent's bootstrap (php/util.php, at the top level, where a user's
// own conf/config.php has to land), php/rpcgateways.php and this file, and
// calls gatewayFor(): the XMLRPC path does not pay for any of them.
class RPCDispatch
{
    // The fields a gateway request has, in the order a form carries them,
    // and whether each may be given more than once.
    private const FIELDS = [ 'mode' => false, 'cid' => false, 'hash' => true, 's' => true, 'v' => true, 'cmd' => true ];

    // The action.php of the gateway that answers this request, with the
    // request rewritten as the form it would have posted there. Refusals end
    // the request here.
    public static function gatewayFor($ownURL)
    {
        if (!isset($_SERVER['REQUEST_METHOD']) || ($_SERVER['REQUEST_METHOD'] !== 'POST')) {
            header('Allow: POST');
            self::refuse('405 Method Not Allowed', 'Gateway requests are POSTed.');
        }
        self::checkCaller($ownURL);

        $gateway = RPCGateways::active($error);
        if (is_null($gateway)) {
            FileUtil::toLog('rpc2: ' . $error);
            self::refuse('503 Service Unavailable', $error);
        }
        if (!is_file($gateway['action'])) {
            $error = 'The RPC gateway plugin ' . $gateway['name'] . ' has no action.php.';
            FileUtil::toLog('rpc2: ' . $error);
            self::refuse('503 Service Unavailable', $error);
        }

        $body = file_get_contents('php://input');
        if (!is_string($body)) {
            self::refuse('400 Bad Request', 'Could not read the request.');
        }
        if (self::type() === 'application/json') {
            $body = self::formOf($body);
            parse_str($body, $fields);
            $_POST = $fields;
            $_REQUEST = $fields;
            $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
            $_SERVER['CONTENT_LENGTH'] = (string) strlen($body);
        }
        if (!isset($_POST['mode']) || !is_string($_POST['mode']) || ($_POST['mode'] === '')) {
            self::refuse('400 Bad Request', 'A gateway request names a mode.');
        }
        $GLOBALS['HTTP_RAW_POST_DATA'] = $body;
        return($gateway['action']);
    }

    // A browser sends what it holds -- a session cookie, Basic credentials --
    // with any request a page on another site makes it send, and a form or
    // its type is exactly what such a page can make it send. So a request
    // sent from another site is refused here, and at rpc2.php's own URL a
    // cookie alone is not enough, as for XMLRPC there.
    private static function checkCaller($ownURL)
    {
        if ((isset($_SERVER['HTTP_ORIGIN']) || isset($_SERVER['HTTP_REFERER'])) && !Requests::isFromThisSite()) {
            FileUtil::toLog('rpc2: refused a gateway request sent from another site');
            self::refuse('403 Forbidden', 'Gateway requests are not accepted from another site.');
        }
        if (!$ownURL) {
            return;
        }
        $credentials = !empty($_SERVER['HTTP_AUTHORIZATION']) || !empty($_SERVER['PHP_AUTH_USER']);
        $sameSiteScript = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && (strcasecmp($_SERVER['HTTP_X_REQUESTED_WITH'], 'XMLHttpRequest') === 0);
        if ($credentials || $sameSiteScript) {
            return;
        }
        if (!empty($_SERVER['HTTP_COOKIE'])) {
            FileUtil::toLog('rpc2: refused at its own URL: a cookie and no HTTP credentials or X-Requested-With header');
            self::refuse('403 Forbidden', 'A cookie alone does not authorise requests here: '
                . 'send HTTP credentials, or the X-Requested-With header from a script on this site.');
        }
        $navigation = isset($_SERVER['HTTP_ACCEPT']) && (stripos($_SERVER['HTTP_ACCEPT'], 'text/html') !== false);
        if (!$navigation) {
            header('WWW-Authenticate: Basic realm="ruTorrent XMLRPC", charset="UTF-8"');
        }
        self::refuse('401 Unauthorized', 'Requests here need HTTP credentials.');
    }

    // The form a JSON gateway request stands for.
    private static function formOf($json)
    {
        $request = json_decode($json, true);
        if (!is_array($request) || (count($request) && self::isList($request))) {
            self::refuse('400 Bad Request', 'A JSON gateway request is an object.');
        }
        $pairs = [];
        foreach (self::FIELDS as $name => $repeats) {
            if (!array_key_exists($name, $request)) {
                continue;
            }
            $values = $request[$name];
            if (!is_array($values)) {
                $values = [ $values ];
            } elseif (!$repeats || !self::isList($values)) {
                self::refuse('400 Bad Request', 'The JSON field ' . $name . ' is ' . ($repeats ? 'a value or a list of values.' : 'a single value.'));
            }
            foreach ($values as $value) {
                if (!is_string($value) && !is_int($value) && !is_float($value)) {
                    self::refuse('400 Bad Request', 'The JSON field ' . $name . ' holds strings or numbers.');
                }
                $pairs[] = $name . '=' . rawurlencode((string) $value);
            }
            unset($request[$name]);
        }
        if (count($request)) {
            self::refuse('400 Bad Request', 'A JSON gateway request has no field '
                . implode(', ', array_map('strval', array_keys($request))) . '.');
        }
        return(implode('&', $pairs));
    }

    // array_is_list(), which arrived in PHP 8.1.
    private static function isList($array)
    {
        return(!count($array) || (array_keys($array) === range(0, count($array) - 1)));
    }

    private static function type()
    {
        return(isset($_SERVER['CONTENT_TYPE']) ? strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'], 2)[0])) : '');
    }

    private static function refuse($status, $message)
    {
        header('HTTP/1.1 ' . $status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([ 'error' => $message ]);
        exit;
    }
}

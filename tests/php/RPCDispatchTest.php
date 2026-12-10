<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/TestHttpServer.php');
require_once(__DIR__ . '/TestTree.php');
require_once(__DIR__ . '/FakeRtorrentDaemon.php');
require_once(__DIR__ . '/RtorrentProbeFixture.php');

/**
 * rpc2.php handing form and JSON requests to the one enabled RPC gateway,
 * driven over HTTP. Each case copies the production rpc2.php, php/ and conf/
 * into a fresh tree with a plugins/ directory, serves it with php -S, and
 * points it at a fake rTorrent. The gateways are httprpc, as shipped, and
 * "echo", a fixture that answers with what it was handed.
 */
class RPCDispatchTest extends TestCase
{
    private const VERSION_CALL = '<?xml version="1.0"?><methodCall>'
        . '<methodName>system.client_version</methodName><params></params></methodCall>';
    private const HASH = 'C0FFEE0123456789C0FFEE0123456789C0FFEE01';
    // Stands for the test server's port in a header, which is known only once it runs.
    private const PORT_PLACEHOLDER = '{port}';

    // What the echo gateway answers with. It is written as a plugin's own
    // action.php is: it loads util.php by a path relative to its directory.
    private const ECHO_ACTION = <<<'PHP'
<?php
require_once('../../php/util.php');
file_put_contents(__DIR__ . '/ran', '.', FILE_APPEND);
file_put_contents(__DIR__ . '/input', file_get_contents('php://input'));
header('Content-Type: application/json');
echo json_encode([
    'raw' => isset($HTTP_RAW_POST_DATA) ? $HTTP_RAW_POST_DATA : null,
    'post' => $_POST,
    'request' => $_REQUEST,
    'type' => isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : null,
    'directory' => basename(getcwd()),
]) . "\n  (answered as written)\n";
PHP;

    private const JSON_LIST = '{"mode":"list","cid":"1234","hash":["' . self::HASH . '","AB&C=D"],'
        . '"s":["throttle"],"v":[2],"cmd":["d.get_custom=x y","d.get_throttle_name="]}';
    private const FORM_LIST = 'mode=list&cid=1234&hash=' . self::HASH . '&hash=AB%26C%3DD&s=throttle&v=2'
        . '&cmd=d.get_custom%3Dx%20y&cmd=d.get_throttle_name%3D';

    public function testAFormIsHandedToTheGatewayAsPosted()
    {
        $result = $this->request(['echo'], true, false, [$this->basic()], 'application/x-www-form-urlencoded', self::FORM_LIST);
        $this->assertStatus($result, '200 OK');
        $answer = $this->echoed($result);
        $this->assertEquals(self::FORM_LIST, $answer['raw'], 'the gateway reads the body as sent');
        $this->assertEquals(self::FORM_LIST, $result['input'], 'and so does php://input');
        $this->assertEquals('list', $answer['post']['mode'] ?? null, '$_POST is the form');
        $this->assertEquals('d.get_throttle_name=', $answer['request']['cmd'] ?? null, '$_REQUEST too');
        $this->assertEquals('echo', $answer['directory'], 'it runs from its own directory');
        $this->assertEquals(1, $result['runs'], 'once');
    }

    public function testAJsonRequestIsHandedToTheGatewayAsTheSameForm()
    {
        $json = $this->request(['echo'], true, false, [$this->basic()], 'application/json; charset=UTF-8', self::JSON_LIST);
        $form = $this->request(['echo'], true, false, [$this->basic()], 'application/x-www-form-urlencoded', self::FORM_LIST);
        $this->assertStatus($json, '200 OK');
        $this->assertEquals($form['body'], $json['body'], 'the gateway answers exactly as for the form, and the answer is passed on as written');
        $answer = $this->echoed($json);
        $this->assertEquals(self::FORM_LIST, $answer['raw'], 'every field, in a form\'s order, encoded as a form encodes it');
        $this->assertEquals('application/x-www-form-urlencoded', $answer['type'], 'declared as a form');
        $this->assertEquals(
            ['mode' => 'list', 'cid' => '1234', 'hash' => 'AB&C=D', 's' => 'throttle', 'v' => '2', 'cmd' => 'd.get_throttle_name='],
            $answer['post'],
            '$_POST is what PHP makes of that form',
        );
        $this->assertEquals($answer['post'], $answer['request'], '$_REQUEST too');

        $single = $this->echoed($this->request(['echo'], true, false, [$this->basic()], 'application/json', '{"hash":"' . self::HASH . '","mode":"stop"}'));
        $this->assertEquals('mode=stop&hash=' . self::HASH, $single['raw'], 'a single value stands for a list of one');
    }

    public function testAJsonRequestThatIsNotAGatewayRequestIsRefused()
    {
        foreach ([
            '[1,2]' => 'A JSON gateway request is an object.',
            'not json' => 'A JSON gateway request is an object.',
            '{"mode":"list","method":"execute.capture"}' => 'A JSON gateway request has no field method.',
            '{"mode":["list","stop"]}' => 'The JSON field mode is a single value.',
            '{"mode":"list","hash":{"a":"b"}}' => 'The JSON field hash is a value or a list of values.',
            '{"mode":"list","cmd":[["d.name="]]}' => 'The JSON field cmd holds strings or numbers.',
            '{"mode":"list","cid":true}' => 'The JSON field cid holds strings or numbers.',
            '{"cid":"1"}' => 'A gateway request names a mode.',
        ] as $body => $error) {
            $result = $this->request(['echo'], true, false, [$this->basic()], 'application/json', $body);
            $this->assertStatus($result, '400 Bad Request');
            $this->assertEquals(['error' => $error], json_decode($result['body'], true), $body . ' is refused: ' . $result['body']);
            $this->assertEquals(0, $result['runs'], $body . ' does not reach the gateway');
        }
        $form = $this->request(['echo'], true, false, [$this->basic()], 'application/x-www-form-urlencoded', 'cid=1');
        $this->assertStatus($form, '400 Bad Request');
        $this->assertEquals(0, $form['runs'], 'nor does a form without a mode');
    }

    public function testThereMustBeExactlyOneGateway()
    {
        foreach ([[], ['echo', 'httprpc']] as $enabled) {
            foreach (['application/x-www-form-urlencoded' => 'mode=list', 'application/json' => '{"mode":"list"}'] as $type => $body) {
                $result = $this->request($enabled, true, false, [$this->basic()], $type, $body);
                $what = count($enabled) . ' gateways, ' . $type;
                $this->assertStatus($result, '503 Service Unavailable');
                $this->assertEquals(
                    ['error' => count($enabled)
                        ? 'RPC gateway plugins echo and httprpc are both enabled; enable exactly one in conf/plugins.ini.'
                        : 'No RPC gateway plugin is enabled; enable exactly one in conf/plugins.ini.'],
                    json_decode($result['body'], true),
                    $what . ': the answer says why',
                );
                $this->assertTrue(strpos($result['log'], json_decode($result['body'], true)['error'] ?? '?') !== false, $what . ': and so does the log');
                $this->assertEquals(0, $result['runs'], $what . ': no gateway runs');
                $this->assertEquals([], $result['calls'], $what . ': nothing reaches rTorrent');
            }
            // XMLRPC needs no gateway.
            $this->assertServedXML($this->request($enabled, true, false, [$this->basic()]), count($enabled) . ' gateways, XMLRPC');
        }
    }

    public function testAtItsOwnURLACookieAloneIsRefused()
    {
        foreach (['application/x-www-form-urlencoded' => 'mode=list', 'application/json' => '{"mode":"list"}'] as $type => $body) {
            $cookie = $this->request(['echo'], true, false, ['Cookie: session=1'], $type, $body);
            $this->assertStatus($cookie, '403 Forbidden');
            $this->assertEquals(null, $cookie['headers']['www-authenticate'] ?? null, $type . ': a cookie alone gets no prompt');
            $this->assertEquals(0, $cookie['runs'], $type . ': a cookie alone does not reach the gateway');

            $none = $this->request(['echo'], true, false, [], $type, $body);
            $this->assertStatus($none, '401 Unauthorized');
            $this->assertEquals(
                'Basic realm="ruTorrent XMLRPC", charset="UTF-8"',
                $none['headers']['www-authenticate'] ?? null,
                $type . ': a client without credentials is asked for them',
            );
            $page = $this->request(['echo'], true, false, ['Accept: text/html'], $type, $body);
            $this->assertStatus($page, '401 Unauthorized');
            $this->assertEquals(null, $page['headers']['www-authenticate'] ?? null, $type . ': a browser navigation gets no prompt');
            $this->assertEquals(0, $none['runs'] + $page['runs'], $type . ': neither reaches the gateway');

            $script = $this->request(['echo'], true, false, ['Cookie: session=1', 'X-Requested-With: XMLHttpRequest',
                'Origin: http://127.0.0.1:' . self::PORT_PLACEHOLDER], $type, $body);
            $this->assertStatus($script, '200 OK');
            $this->assertEquals(1, $script['runs'], $type . ': the page\'s own script, with the cookie, is served');
        }
    }

    public function testARequestFromAnotherSiteIsRefused()
    {
        // What a page on another site can make a logged-in browser send.
        foreach ([true, false] as $ownURL) {
            $where = $ownURL ? 'own URL' : 'operator location';
            foreach ([
                ['application/x-www-form-urlencoded', 'mode=list', ['Origin: https://elsewhere.example', 'Cookie: session=1', $this->basic()]],
                ['application/x-www-form-urlencoded', 'mode=list', ['Origin: null', 'Cookie: session=1', $this->basic()]],
                ['application/x-www-form-urlencoded', 'mode=list', ['Referer: https://elsewhere.example/page', 'Cookie: session=1', $this->basic()]],
                ['application/json', '{"mode":"list"}', ['Origin: https://elsewhere.example', 'Cookie: session=1', 'X-Requested-With: XMLHttpRequest']],
            ] as list($type, $body, $headers)) {
                $result = $this->request(['echo'], $ownURL, !$ownURL, $headers, $type, $body);
                $this->assertStatus($result, '403 Forbidden');
                $this->assertEquals(0, $result['runs'], $where . ', ' . $type . ' from ' . $headers[0] . ': the gateway does not run');
                $this->assertTrue(strpos($result['log'], 'from another site') !== false, $where . ': the refusal is logged');
            }
            // A form's text/plain body is no gateway request; at the own URL
            // it is refused as XMLRPC is refused there.
            $plain = $this->request(
                ['echo'],
                $ownURL,
                !$ownURL,
                ['Origin: https://elsewhere.example', 'Cookie: session=1', $this->basic()],
                'text/plain',
                'mode=list',
            );
            $this->assertEquals(0, $plain['runs'], $where . ': a text/plain form does not reach the gateway');
            if ($ownURL) {
                $this->assertStatus($plain, '415 Unsupported Media Type');
            }
        }
    }

    public function testTheOperatorLocationServesGatewayRequestsAsItServesXMLRPC()
    {
        // The location that sets RUTORRENT_XMLRPC_ENDPOINT vouches for the
        // caller, as it does for XMLRPC: no credential is asked for here.
        $form = $this->request(['echo'], false, true, [], 'application/x-www-form-urlencoded', self::FORM_LIST);
        $this->assertStatus($form, '200 OK');
        $this->assertEquals(self::FORM_LIST, $this->echoed($form)['raw'], 'a form is handed on');
        $json = $this->request(['echo'], false, true, [], 'application/json', self::JSON_LIST);
        $this->assertEquals($form['body'], $json['body'], 'and JSON as the same form');

        // XMLRPC there is unchanged, whatever type it was declared with.
        foreach (['text/xml', 'text/plain', 'application/x-www-form-urlencoded', 'application/json'] as $type) {
            $this->assertServedXML($this->request(['echo'], false, true, [], $type), 'XMLRPC declared ' . $type);
        }
        // And with the switch off, the own URL stays shut to all of it.
        $shut = $this->request(['echo'], false, false, [$this->basic()], 'application/json', self::JSON_LIST);
        $this->assertStatus($shut, '404 Not Found');
        $this->assertEquals(0, $shut['runs'], 'the own URL, switched off, runs no gateway');
    }

    public function testAGatewayRequestIsAPost()
    {
        $result = $this->request(['echo'], true, false, [$this->basic()], 'application/x-www-form-urlencoded', 'mode=list', 'GET');
        $this->assertStatus($result, '405 Method Not Allowed');
        $this->assertEquals(0, $result['runs'], 'the gateway does not run');
    }

    public function testHttprpcAnswersAListThroughIt()
    {
        foreach ([[true, false, [$this->basic()]], [false, true, []]] as list($ownURL, $operator, $headers)) {
            foreach (['application/x-www-form-urlencoded' => 'mode=list&cid=0', 'application/json' => '{"mode":"list","cid":0}'] as $type => $body) {
                $what = ($ownURL ? 'own URL' : 'operator location') . ', ' . $type;
                $result = $this->request(['httprpc'], $ownURL, $operator, $headers, $type, $body, 'POST', true);
                $this->assertStatus($result, '200 OK');
                $list = json_decode($result['body'], true);
                $this->assertTrue(is_array($list) && isset($list['t'][self::HASH]), $what . ': httprpc lists the torrent: ' . substr($result['body'], 0, 200));
                $this->assertTrue(
                    in_array('d.multicall2', $result['calls'], true) || in_array('d.multicall', $result['calls'], true),
                    $what . ': by asking rTorrent for it: ' . json_encode($result['calls']),
                );
            }
        }
    }


    private function basic()
    {
        return 'Authorization: Basic ' . base64_encode('user:secret');
    }

    private function echoed($result)
    {
        $json = substr($result['body'], 0, (int) strpos($result['body'], "\n"));
        $answer = json_decode($json, true);
        if (!is_array($answer)) {
            throw new Exception('the echo gateway did not answer: ' . $result['status'] . ' ' . substr($result['body'], 0, 300));
        }
        return $answer;
    }

    private function assertServedXML($result, $what)
    {
        $this->assertStatus($result, '200 OK');
        $this->assertTrue(strpos($result['body'], '<string>0.16.28</string>') !== false, $what . ' gets rTorrent\'s answer');
        $this->assertEquals(['system.client_version'], $result['calls'], $what . ' reaches rTorrent once');
        $this->assertEquals(0, $result['runs'], $what . ' runs no gateway');
    }

    private function assertStatus($result, $status)
    {
        $this->assertTrue(strpos($result['status'], $status) !== false, 'HTTP status is ' . $status . ': ' . $result['status']
            . ' ' . substr($result['body'], 0, 200));
    }

    private function request($enabled, $ownURL, $operatorLocation, $headers, $type = 'text/xml', $body = self::VERSION_CALL, $method = 'POST', $rtorrent = false)
    {
        $source = realpath(__DIR__ . '/../..');
        $tree = sys_get_temp_dir() . '/rutorrent-rpc-dispatch-' . uniqid('', true);
        $server = null;
        $daemon = null;
        try {
            mkdir($tree, 0700, true);
            copy($source . '/rpc2.php', $tree . '/rpc2.php');
            foreach (['php', 'conf', 'plugins/httprpc'] as $directory) {
                $this->copy($source . '/' . $directory, $tree . '/' . $directory);
            }
            foreach (glob($tree . '/conf/users/*') ?: [] as $stale) {
                TestTree::remove($stale);
            }
            // httprpc is a gateway; say so where a tree does not say it yet.
            $info = file_get_contents($tree . '/plugins/httprpc/plugin.info');
            if (!preg_match('/^plugin\.gateway:\s*yes\s*$/m', $info)) {
                file_put_contents($tree . '/plugins/httprpc/plugin.info', rtrim($info, "\n") . "\nplugin.gateway: yes\n");
            }
            mkdir($tree . '/plugins/echo', 0700, true);
            file_put_contents($tree . '/plugins/echo/plugin.info', "plugin.version: 1.0\nplugin.gateway: yes\n");
            file_put_contents($tree . '/plugins/echo/action.php', self::ECHO_ACTION);
            file_put_contents($tree . '/conf/plugins.ini', "[default]\nenabled = yes\n"
                . '[echo]' . "\nenabled = " . (in_array('echo', $enabled, true) ? 'yes' : 'no') . "\n"
                . '[httprpc]' . "\nenabled = " . (in_array('httprpc', $enabled, true) ? 'yes' : 'no') . "\n");
            mkdir($tree . '/profile', 0700, true);
            $daemon = $rtorrent
                ? new FakeRtorrentDaemon(RtorrentProbeFixture::responder(self::HASH), $tree . '/daemon.log', false, RtorrentProbeFixture::replyClassFiles())
                : new FakeRtorrentDaemon([['0.16.28']], $tree . '/daemon.log');
            file_put_contents($tree . '/conf/config.local.php', "<?php\n"
                . '$topDirectory = ' . var_export($tree . '/', true) . ";\n"
                . '$log_file = ' . var_export($tree . '/rpc2.log', true) . ";\n"
                . '$profilePath = ' . var_export($tree . '/profile', true) . ";\n"
                . "\$scgi_host = '127.0.0.1';\n"
                . '$scgi_port = ' . $daemon->port() . ";\n"
                . "\$rpcTimeOut = 10;\n"
                . ($ownURL ? "\$XMLRPCEndpointOwnURL = true;\n" : ''));
            file_put_contents($tree . '/prepend.php', "<?php\n"
                . ($operatorLocation ? "\$_SERVER['RUTORRENT_XMLRPC_ENDPOINT'] = 'on';\n" : ''));
            $server = TestHttpServer::start($tree, [], ['-d', 'auto_prepend_file=' . $tree . '/prepend.php']);
            $headers = str_replace(self::PORT_PLACEHOLDER, (string) $server->port(), $headers);
            $result = $this->send($server->port(), $method, array_merge(['Content-Type: ' . $type], $headers), $body);
            // The daemon may still be logging the call it answered.
            usleep(50000);
            $result['calls'] = $daemon->calls();
            $result['log'] = is_file($tree . '/rpc2.log') ? file_get_contents($tree . '/rpc2.log') : '';
            $result['runs'] = is_file($tree . '/plugins/echo/ran') ? strlen(file_get_contents($tree . '/plugins/echo/ran')) : 0;
            $result['input'] = is_file($tree . '/plugins/echo/input') ? file_get_contents($tree . '/plugins/echo/input') : null;
            return $result;
        } finally {
            if ($server !== null) {
                $server->close();
            }
            if ($daemon !== null) {
                $daemon->stop();
            }
            TestTree::remove($tree);
        }
    }

    private function copy($from, $to)
    {
        mkdir($to, 0700, true);
        foreach (scandir($from) as $entry) {
            if (($entry === '.') || ($entry === '..')) {
                continue;
            }
            if (is_dir($from . '/' . $entry) && !is_link($from . '/' . $entry)) {
                $this->copy($from . '/' . $entry, $to . '/' . $entry);
            } elseif (!copy($from . '/' . $entry, $to . '/' . $entry)) {
                throw new Exception('could not copy ' . $from . '/' . $entry);
            }
        }
    }

    private function send($port, $method, $headers, $body)
    {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 2);
        if ($socket === false) {
            throw new Exception('could not connect: ' . $error);
        }
        stream_set_timeout($socket, 20);
        fwrite($socket, $method . " /rpc2.php HTTP/1.1\r\nHost: 127.0.0.1:" . $port . "\r\n" . implode("\r\n", $headers)
            . "\r\nContent-Length: " . strlen($body) . "\r\nConnection: close\r\n\r\n" . $body);
        $raw = stream_get_contents($socket);
        fclose($socket);
        if (!is_string($raw) || (strpos($raw, "\r\n\r\n") === false)) {
            throw new Exception('no complete HTTP response');
        }
        list($head, $responseBody) = explode("\r\n\r\n", $raw, 2);
        $lines = explode("\r\n", $head);
        $status = array_shift($lines);
        $values = [];
        $chunked = false;
        foreach ($lines as $line) {
            $position = strpos($line, ':');
            if ($position !== false) {
                $name = strtolower(trim(substr($line, 0, $position)));
                $values[$name] = trim(substr($line, $position + 1));
                $chunked = $chunked || (($name === 'transfer-encoding') && (stripos($values[$name], 'chunked') !== false));
            }
        }
        if ($chunked) {
            $responseBody = $this->unchunk($responseBody);
        }
        return ['status' => $status, 'headers' => $values, 'body' => $responseBody];
    }

    private function unchunk($body)
    {
        $out = '';
        while (($line = strpos($body, "\r\n")) !== false) {
            $size = hexdec(trim(substr($body, 0, $line)));
            if ($size === 0) {
                break;
            }
            $out .= substr($body, $line + 2, $size);
            $body = substr($body, $line + 2 + $size + 2);
        }
        return $out;
    }
}

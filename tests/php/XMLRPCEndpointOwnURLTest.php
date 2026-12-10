<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/TestHttpServer.php');
require_once(__DIR__ . '/TestTree.php');
require_once(__DIR__ . '/FakeRtorrentDaemon.php');

/**
 * rpc2.php at its own URL, driven over HTTP. Each case copies the production
 * endpoint, its proxy, its transport and the shipped conf/config.php
 * byte-for-byte into a fresh tree, serves it with php -S, and points it at a
 * fake rTorrent; conf/config.local.php only says where rTorrent and the log
 * are, and whether the test turns the own-URL switch on.
 */
class XMLRPCEndpointOwnURLTest extends TestCase
{
    private const VERSION_CALL = '<?xml version="1.0"?><methodCall>'
        . '<methodName>system.client_version</methodName><params></params></methodCall>';

    public function testTheOperatorLocationIsUnchangedWhateverTheRequestCarries()
    {
        // The shipped switch is off; the web server's location vouches for the
        // caller, as before, so no credential or content type is asked for.
        $result = $this->request(false, true, ['Cookie: session=1'], 'text/plain');
        $this->assertServed($result, 'the location that sets RUTORRENT_XMLRPC_ENDPOINT');
    }

    public function testItsOwnURLIsInertWithTheShippedConfiguration()
    {
        $result = $this->request(false, false, [$this->basic()]);
        $this->assertStatus($result, '404 Not Found');
        $this->assertEquals([], $result['calls'], 'nothing reaches rTorrent');
    }

    public function testHttpCredentialsAreServedAtItsOwnURL()
    {
        $this->assertServed($this->request(true, false, [$this->basic()]), 'Basic credentials');
        $this->assertServed(
            $this->request(true, false, [$this->basic()], 'text/xml; charset=UTF-8'),
            'Basic credentials with a charset parameter',
        );
    }

    public function testACookieAloneIsRefused()
    {
        $result = $this->request(true, false, ['Cookie: session=1']);
        $this->assertStatus($result, '403 Forbidden');
        $this->assertFault($result, 'A cookie alone does not authorise XMLRPC requests here');
        $this->assertEquals(null, $result['headers']['www-authenticate'] ?? null, 'and no credential prompt');
        $this->assertEquals([], $result['calls'], 'nothing reaches rTorrent');
        $this->assertTrue(strpos($result['log'], 'refused at its own URL: a cookie') !== false, 'the refusal is logged');
    }

    public function testACookieWithTheScriptHeaderIsServed()
    {
        $this->assertServed(
            $this->request(true, false, ['Cookie: session=1', 'X-Requested-With: XMLHttpRequest'], 'application/xml'),
            'a cookie with X-Requested-With',
        );
    }

    public function testACrossSiteFormIsRefused()
    {
        // What a form on another site can make a logged-in browser send: a
        // text/plain body, the cookie, and any Basic credentials it holds.
        $form = ['Origin: https://elsewhere.example', 'Cookie: session=1'];
        foreach ([[], [$this->basic()]] as $extra) {
            $result = $this->request(true, false, array_merge($form, $extra), 'text/plain');
            $this->assertTrue(
                (strpos($result['status'], '403') !== false) || (strpos($result['status'], '415') !== false),
                'a text/plain form is refused: ' . $result['status'],
            );
            $this->assertEquals([], $result['calls'], 'nothing reaches rTorrent');
        }
        $ambient = $this->request(true, false, array_merge($form, [$this->basic()]), 'text/plain');
        $this->assertStatus($ambient, '415 Unsupported Media Type');
        $this->assertFault($ambient, 'XMLRPC requests here must be sent as text/xml.');
    }

    public function testNoCredentialAsksForOneOnlyOutsideABrowser()
    {
        $client = $this->request(true, false, []);
        $this->assertStatus($client, '401 Unauthorized');
        $this->assertEquals(
            'Basic realm="ruTorrent XMLRPC", charset="UTF-8"',
            $client['headers']['www-authenticate'] ?? null,
            'a client without credentials is asked for Basic ones',
        );
        $this->assertEquals([], $client['calls'], 'nothing reaches rTorrent');

        $page = $this->request(true, false, ['Accept: text/html,application/xhtml+xml']);
        $this->assertStatus($page, '401 Unauthorized');
        $this->assertEquals(null, $page['headers']['www-authenticate'] ?? null, 'a browser navigation gets no prompt');
    }

    private function basic()
    {
        return 'Authorization: Basic ' . base64_encode('user:secret');
    }

    private function assertServed($result, $what)
    {
        $this->assertStatus($result, '200 OK');
        $this->assertTrue(strpos($result['body'], '<string>0.16.28</string>') !== false, $what . ' gets rTorrent\'s answer');
        $this->assertEquals(['system.client_version'], $result['calls'], $what . ' reaches rTorrent once');
    }

    private function assertStatus($result, $status)
    {
        $this->assertTrue(strpos($result['status'], $status) !== false, 'HTTP status is ' . $status . ': ' . $result['status']);
    }

    private function assertFault($result, $message)
    {
        $this->assertTrue(strpos($result['body'], '<i4>-501</i4>') !== false, 'the answer is an XMLRPC fault');
        $this->assertTrue(strpos($result['body'], $message) !== false, 'the fault says: ' . $message);
    }

    private function request($ownURL, $operatorLocation, $headers, $type = 'text/xml')
    {
        $source = realpath(__DIR__ . '/../..');
        $tree = sys_get_temp_dir() . '/rutorrent-rpc2-own-url-' . uniqid('', true);
        $server = null;
        $daemon = null;
        try {
            mkdir($tree . '/conf', 0700, true);
            foreach (['rpc2.php', 'php/xmlrpc_proxy.php', 'php/scgitransport.php',
                'conf/xmlrpc_proxy.php', 'conf/config.php'] as $relative) {
                if (!is_dir(dirname($tree . '/' . $relative))) {
                    mkdir(dirname($tree . '/' . $relative), 0700, true);
                }
                if (!copy($source . '/' . $relative, $tree . '/' . $relative)) {
                    throw new Exception('could not copy production ' . $relative);
                }
            }
            $daemon = new FakeRtorrentDaemon([['0.16.28']], $tree . '/daemon.log');
            file_put_contents($tree . '/conf/config.local.php', "<?php\n"
                . '$topDirectory = ' . var_export($tree . '/', true) . ";\n"
                . '$log_file = ' . var_export($tree . '/rpc2.log', true) . ";\n"
                . "\$scgi_host = '127.0.0.1';\n"
                . '$scgi_port = ' . $daemon->port() . ";\n"
                . ($ownURL ? "\$XMLRPCEndpointOwnURL = true;\n" : ''));
            file_put_contents($tree . '/prepend.php', "<?php\n"
                . ($operatorLocation ? "\$_SERVER['RUTORRENT_XMLRPC_ENDPOINT'] = 'on';\n" : ''));
            $server = TestHttpServer::start($tree, [], ['-d', 'auto_prepend_file=' . $tree . '/prepend.php']);
            $result = $this->post($server->port(), array_merge(['Content-Type: ' . $type], $headers));
            // The daemon may still be logging the call it answered.
            usleep(50000);
            $result['calls'] = $daemon->calls();
            $result['log'] = is_file($tree . '/rpc2.log') ? file_get_contents($tree . '/rpc2.log') : '';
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

    private function post($port, $headers)
    {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 2);
        if ($socket === false) {
            throw new Exception('could not connect: ' . $error);
        }
        stream_set_timeout($socket, 10);
        $body = self::VERSION_CALL;
        fwrite($socket, "POST /rpc2.php HTTP/1.1\r\nHost: 127.0.0.1\r\n" . implode("\r\n", $headers)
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
        foreach ($lines as $line) {
            $position = strpos($line, ':');
            if ($position !== false) {
                $values[strtolower(trim(substr($line, 0, $position)))] = trim(substr($line, $position + 1));
            }
        }
        return ['status' => $status, 'headers' => $values, 'body' => $responseBody];
    }
}

<?php

require_once(__DIR__ . '/../../php/Snoopy.class.inc');

function bodyBytesAssert($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Use a real HTTP peer and the installed curl: a scripted curl would not
// exercise -d's interpretation of a leading @ as a local filename.
function bodyBytesRequest($curl, $body, $response = 'ok')
{
    $peer = <<<'PHP'
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($server === false) exit(2);
fwrite(STDOUT, stream_socket_get_name($server, false) . "\n");
fflush(STDOUT);
$socket = @stream_socket_accept($server, 5);
if ($socket === false) exit(3);
stream_set_timeout($socket, 5);
$headers = '';
while (($line = fgets($socket)) !== false && $line !== "\r\n") $headers .= $line;
$length = preg_match('/^Content-Length: *([0-9]+)\r?$/mi', $headers, $match) ? (int)$match[1] : 0;
$body = '';
while (strlen($body) < $length) {
    $part = fread($socket, $length - strlen($body));
    if ($part === false || $part === '') exit(4);
    $body .= $part;
}
$answer = $argv[1];
fwrite($socket, "HTTP/1.0 200 OK\r\nContent-Length: " . strlen($answer)
    . "\r\nConnection: close\r\n\r\n" . $answer);
fclose($socket);
fclose($server);
echo json_encode(array('headers' => $headers, 'body' => base64_encode($body)));
PHP;
    $process = proc_open(
        [PHP_BINARY, '-c', __DIR__ . '/../php-test.ini', '-r', $peer, $response],
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    bodyBytesAssert(is_resource($process), 'The loopback peer starts');
    try {
        stream_set_timeout($pipes[1], 8);
        $address = trim((string) fgets($pipes[1]));
        bodyBytesAssert(preg_match('/^127\.0\.0\.1:[0-9]+$/D', $address) === 1, 'The peer announces its listener');
        $client = new Snoopy();
        $client->proxy_host = $client->proxy_port = '';
        $client->proxy_proto = 'http';
        $client->IP = null;
        // php/util.php loads conf/config.php, so the configuration of the
        // install the suite is run from reaches this client. With the
        // private-network guard on, fetch() refuses the loopback peer before
        // connecting and the failure reads as the peer's.
        $client->block_private = false;
        $client->read_timeout = 3;
        $url = 'http://' . $address . '/body';
        if ($curl) {
            // _httpsrequest is the curl transport; HTTP keeps the peer local
            // without introducing a certificate fixture unrelated to body bytes.
            $client->host = '127.0.0.1';
            $client->port = parse_url($url, PHP_URL_PORT);
            $ok = $client->_httpsrequest($url, 'text/plain', $body, 'POST');
        } else {
            $ok = $client->fetch($url, 'POST', 'text/plain', $body);
        }
        $capture = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        unset($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        unset($pipes[2]);
        $code = proc_close($process);
        $process = null;
        bodyBytesAssert($code === 0 && $errors === '', 'The peer completes without errors: ' . $errors);
        bodyBytesAssert($ok && (int) $client->status === 200, 'The request succeeds: ' . $client->error);
        $request = json_decode($capture, true);
        bodyBytesAssert(is_array($request) && isset($request['headers'], $request['body']), 'The peer captured a request');
        $request['body'] = base64_decode($request['body'], true);
        return [$client, $request];
    } finally {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
    }
}

$tests = [
    'a literal zero response is not EOF' => function (): void {
        list($client) = bodyBytesRequest(false, '', '0');
        bodyBytesAssert($client->results === '0', 'The one-byte HTTP response must be retained');
    },
    'the socket request sends zero with its content length' => function (): void {
        list($client, $request) = bodyBytesRequest(false, '0');
        bodyBytesAssert($request['body'] === '0', 'The receiver must read the socket POST body');
        bodyBytesAssert(preg_match('/^Content-Length: 1\r?$/mi', $request['headers']) === 1, 'Zero needs content length 1');
    },
    'the curl request sends zero with its content length' => function (): void {
        list($client, $request) = bodyBytesRequest(true, '0');
        bodyBytesAssert($request['body'] === '0', 'The receiver must read the curl POST body');
        bodyBytesAssert(preg_match('/^Content-Length: 1\r?$/mi', $request['headers']) === 1, 'Zero needs content length 1');
    },
    'curl sends a leading at sign literally' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'snoopy-body-');
        try {
            $body = '@' . $file;
            // The old -d path must complete with wrong bytes, not merely time
            // out because its file length differs from the declared length.
            $canary = str_repeat('s', strlen($body));
            bodyBytesAssert(file_put_contents($file, $canary) === strlen($canary), 'The local canary is written');
            list($client, $request) = bodyBytesRequest(true, $body);
            bodyBytesAssert($request['body'] === $body, 'The POST must contain the supplied string, not file contents');
            bodyBytesAssert(file_get_contents($file) === $canary, 'The local canary remains unchanged');
        } finally {
            unlink($file);
        }
    },
    // The two transports build a request in different ways -- one writes the
    // bytes to a socket itself, the other hands them to curl as an argument --
    // so a body is only known to survive if both are measured on the same one.
    // These shapes are the ones a transport could read as something other than
    // bytes: a local filename, curl options, shell metacharacters, and the line
    // breaks curl -d strips out of the input it reads from a file.
    'both transports put the same bytes on the wire for every body shape' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'snoopy-body-');
        try {
            bodyBytesAssert(file_put_contents($file, 'canary') === 6, 'The local canary is written');
            $bodies = [
                'a leading at sign' => '@' . $file,
                'a leading dash' => '-X POST',
                'the spelling of a curl option' => '--data-raw',
                'embedded line breaks' => "first=1\nsecond=2\r\nthird=3",
                'nothing but a line break' => "\n",
                'a single quote' => "name=it's",
                'a shell substitution' => 'name=$(id)`id`',
                'a backslash' => 'name=a\\b',
            ];
            foreach ($bodies as $label => $body) {
                $sent = [];
                foreach ([false => 'socket', true => 'curl'] as $curl => $transport) {
                    try {
                        list($client, $request) = bodyBytesRequest($curl, $body);
                    } catch (Throwable $error) {
                        // A body the transport mangles makes the peer wait for
                        // bytes that never arrive, which it reports as its own
                        // failure; say which shape it was.
                        throw new RuntimeException('The ' . $transport . ' transport did not complete '
                            . $label . ' (' . bin2hex($body) . '): ' . $error->getMessage());
                    }
                    bodyBytesAssert(
                        $request['body'] === $body,
                        'The ' . $transport . ' transport must send ' . $label . ' unchanged: sent '
                        . bin2hex($body) . ', received ' . bin2hex($request['body']),
                    );
                    bodyBytesAssert(
                        preg_match(
                            '/^Content-Length: ' . strlen($body) . '\r?$/mi',
                            $request['headers'],
                        ) === 1,
                        'The ' . $transport . ' transport must declare ' . strlen($body) . ' bytes for '
                        . $label . ': ' . json_encode($request['headers']),
                    );
                    $sent[$transport] = $request['body'];
                }
                bodyBytesAssert(
                    $sent['socket'] === $sent['curl'],
                    'The transports must agree on the bytes of ' . $label . ': socket sent '
                    . bin2hex($sent['socket']) . ', curl sent ' . bin2hex($sent['curl']),
                );
                bodyBytesAssert(
                    file_get_contents($file) === 'canary',
                    'No transport may read or write a local file for ' . $label,
                );
            }
        } finally {
            unlink($file);
        }
    },
    'empty and ordinary bodies keep their bytes on both transports' => function (): void {
        foreach ([false, true] as $curl) {
            foreach (['', 'plain=body&value=0'] as $body) {
                list($client, $request) = bodyBytesRequest($curl, $body);
                bodyBytesAssert($request['body'] === $body, 'Ordinary and empty bodies must be preserved');
            }
        }
    },
];

$failures = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo 'ok - ' . $name . "\n";
    } catch (Throwable $error) {
        ++$failures;
        echo 'not ok - ' . $name . ': ' . $error->getMessage() . "\n";
    }
}
echo count($tests) . ' tests, ' . $failures . " failures\n";
exit($failures ? 1 : 0);

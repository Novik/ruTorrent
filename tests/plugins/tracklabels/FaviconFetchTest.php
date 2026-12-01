<?php

// The tracker name tracklabels fetches a favicon for comes from the request,
// so the fetch has to stay on the public internet, on every hop of a redirect,
// even where an administrator has turned $httpBlockPrivateNetworks off for
// feeds. The real action runs under php -S with an HTTP proxy configured for
// its user; the proxy is a local fixture that logs every request line it is
// sent, so no request leaves the machine and the log shows each fetch the
// action attempted.

function faviconStart($command, $directory, $log, $address)
{
    $process = proc_open($command, [
        0 => ['file', '/dev/null', 'r'],
        1 => ['file', $log, 'a'],
        2 => ['file', $log, 'a']], $pipes, $directory);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start ' . $command[count($command) - 1]);
    }
    for ($attempt = 0; $attempt < 200; $attempt++) {
        $peer = @stream_socket_client('tcp://' . $address, $errno, $error, 0.05);
        if ($peer !== false) {
            fclose($peer);
            return $process;
        }
        if (!proc_get_status($process)['running']) {
            break;
        }
        usleep(10000);
    }
    proc_terminate($process);
    proc_close($process);
    throw new RuntimeException('A fixture did not start: ' . file_get_contents($log));
}

function faviconFreeAddress()
{
    $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if ($listener === false) {
        throw new RuntimeException('Could not reserve an address: ' . $error);
    }
    $address = stream_socket_get_name($listener, false);
    fclose($listener);
    return $address;
}

function faviconGet($address, $tracker)
{
    $peer = stream_socket_client('tcp://' . $address, $errno, $error, 3);
    if ($peer === false) {
        throw new RuntimeException('Could not connect to the action: ' . $error);
    }
    // A name is looked up before the action decides, and a resolver that
    // cannot answer takes its own timeouts to say so.
    stream_set_timeout($peer, 180);
    fwrite($peer, 'GET /?tracker=' . rawurlencode($tracker) . " HTTP/1.0\r\nHost: " . $address
        . "\r\nConnection: close\r\n\r\n");
    $response = stream_get_contents($peer);
    fclose($peer);
    if (!is_string($response) || strpos($response, "\r\n\r\n") === false) {
        throw new RuntimeException('The action sent no complete response');
    }
    return explode("\r\n\r\n", $response, 2)[1];
}

$root = dirname(__DIR__, 3);
$directory = (getenv('TMPDIR') ?: sys_get_temp_dir())
    . '/tracklabels-favicon-' . getmypid() . '-' . bin2hex(random_bytes(4));
$user = 'tracklabels-favicon-' . getmypid() . '-' . bin2hex(random_bytes(4));
$userConf = $root . '/conf/users/' . $user;
$placeholder = file_get_contents($root . '/plugins/tracklabels/trackers/unknown.png');
$icon = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg==')
    . 'served-by-the-fixture';
$processes = [];
$failures = 0;
$count = 0;
try {
    if (!mkdir($directory . '/profile', 0700, true) || !mkdir($userConf, 0700, true)) {
        throw new RuntimeException('Could not create the fixture directories');
    }
    $proxyAddress = faviconFreeAddress();
    list($proxyHost, $proxyPort) = explode(':', $proxyAddress);
    file_put_contents($userConf . '/config.php', '<?php $httpProxy = ["use" => true, "proto" => "http", '
        . '"host" => ' . var_export($proxyHost, true) . ', "port" => ' . (int) $proxyPort . ']; $httpBlockPrivateNetworks = false;'
        . ' $httpVerifyCertificates = false; $httpPrivateNetworkAllowlist = ["10.0.0.2"];');
    file_put_contents($directory . '/icon', $icon);
    // A certificate for the fixture's TLS leg, made here so that nothing about
    // it is committed; the action does not verify it ($httpVerifyCertificates).
    $opensslConfig = $directory . '/openssl.cnf';
    file_put_contents($opensslConfig, "[req]\ndistinguished_name = dn\n[dn]\n");
    $key = openssl_pkey_new(['config' => $opensslConfig, 'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $csr = ($key === false) ? false
        : openssl_csr_new(['commonName' => 'fixture'], $key, ['config' => $opensslConfig, 'digest_alg' => 'sha256']);
    $certificate = ($csr === false) ? false
        : openssl_csr_sign($csr, null, $key, 1, ['config' => $opensslConfig, 'digest_alg' => 'sha256']);
    if ($certificate === false || !openssl_x509_export($certificate, $certificatePem)
        || !openssl_pkey_export($key, $keyPem, null, ['config' => $opensslConfig])) {
        throw new RuntimeException('Could not make the fixture certificate');
    }
    file_put_contents($directory . '/cert.pem', $certificatePem);
    file_put_contents($directory . '/key.pem', $keyPem);
    // As a proxy, the fixture answers every request it is sent and logs its
    // request line; a CONNECT is logged, then answered over TLS, and the
    // request inside it is logged too. 8.8.4.4 redirects into the loopback,
    // 8.8.4.5 to another port of another public address, 8.8.4.6 to https on
    // the same host, 8.8.4.7 to https on the link-local metadata address,
    // 8.8.4.8 to an allowlisted private address, 9.9.9.9 answers more than a
    // favicon, and anything else answers an icon.
    $proxy = '<?php
function readRequest($peer, $log)
{
    $line = rtrim((string) fgets($peer));
    while (($header = fgets($peer)) !== false && rtrim($header) !== "") {
    }
    file_put_contents($log, $line . "\n", FILE_APPEND);
    return $line;
}
$redirects = [
    "//8.8.4.4/" => "http://127.0.0.1:9/secret.png",
    "//8.8.4.5/" => "http://8.8.8.8:8080/favicon.png",
    "//8.8.4.6/" => "https://8.8.4.6/favicon.ico",
    "//8.8.4.7/" => "https://169.254.169.254/latest/meta-data/",
    "//8.8.4.8/" => "http://10.0.0.2/favicon.ico",
];
$context = stream_context_create(["ssl" => ["local_cert" => $argv[4], "local_pk" => $argv[5]]]);
$server = stream_socket_server("tcp://" . $argv[1], $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
$icon = file_get_contents($argv[2]);
while ($peer = @stream_socket_accept($server, -1)) {
    stream_set_timeout($peer, 10);
    $line = readRequest($peer, $argv[3]);
    if (strpos($line, "CONNECT ") === 0) {
        fwrite($peer, "HTTP/1.1 200 Connection established\r\n\r\n");
        if (!@stream_socket_enable_crypto($peer, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
            fclose($peer);
            continue;
        }
        $line = readRequest($peer, $argv[3]);
    }
    $location = null;
    foreach ($redirects as $from => $to) {
        if (strpos($line, $from) !== false) {
            $location = $to;
        }
    }
    if ($location !== null) {
        @fwrite($peer, "HTTP/1.0 302 Found\r\nLocation: " . $location . "\r\nContent-Length: 0\r\n\r\n");
    } else {
        $body = (strpos($line, "//9.9.9.9/") !== false) ? $icon . str_repeat("x", 1048576) : $icon;
        // The action hangs up on an answer past its bound, so this write may fail.
        @fwrite($peer, "HTTP/1.0 200 OK\r\nContent-Type: image/png\r\nContent-Length: " . strlen($body) . "\r\n\r\n" . $body);
    }
    @fclose($peer);
}
';
    file_put_contents($directory . '/proxy.php', $proxy);
    $processes[] = faviconStart(
        [PHP_BINARY, '-c', $root . '/tests/php-test.ini', $directory . '/proxy.php', $proxyAddress,
            $directory . '/icon', $directory . '/requests', $directory . '/cert.pem', $directory . '/key.pem'],
        $directory,
        $directory . '/proxy.log',
        $proxyAddress,
    );

    $router = '<?php $_SERVER["REMOTE_USER"] = ' . var_export($user, true) . '; $_ENV["RU_PROFILE_PATH"] = '
        . var_export($directory . '/profile', true) . '; $_ENV["RU_LOG_FILE"] = '
        . var_export($directory . '/application.log', true) . '; require '
        . var_export($root . '/plugins/tracklabels/action.php', true) . ';';
    file_put_contents($directory . '/router.php', $router);
    $address = faviconFreeAddress();
    $processes[] = faviconStart([PHP_BINARY, '-c', $root . '/tests/php-test.ini', '-S', $address,
        $directory . '/router.php'], $root . '/plugins/tracklabels', $directory . '/server.log', $address);

    $ico = function ($host) {
        return 'GET http://' . $host . '/favicon.ico HTTP/1.0';
    };
    $png = function ($host) {
        return 'GET http://' . $host . '/favicon.png HTTP/1.0';
    };
    $cases = [
        'a loopback address is not fetched' => ['127.0.0.1', [], $placeholder],
        'a loopback address written short is not fetched' => ['127.1', [], $placeholder],
        'a loopback address written in hex is not fetched' => ['0x7f.0.0.1', [], $placeholder],
        'a name under localhost is not fetched' => ['tracker.localhost', [], $placeholder],
        'a private address is not fetched' => ['10.0.0.1', [], $placeholder],
        'the link-local metadata address is not fetched' => ['169.254.169.254', [], $placeholder],
        'a carrier-grade NAT address is not fetched' => ['100.64.0.1', [], $placeholder],
        'a redirect into the loopback is not followed' => ['8.8.4.4',
            [$ico('8.8.4.4'), $png('8.8.4.4')], $placeholder],
        'a redirect to https on the metadata address is not followed' => ['8.8.4.7',
            [$ico('8.8.4.7'), $png('8.8.4.7')], $placeholder],
        'a redirect to another public host and port is followed' => ['8.8.4.5',
            [$ico('8.8.4.5'), 'GET http://8.8.8.8:8080/favicon.png HTTP/1.0'], $icon],
        'a redirect to https on the same host is followed' => ['8.8.4.6',
            [$ico('8.8.4.6'), 'CONNECT 8.8.4.6:443 HTTP/1.1', 'GET /favicon.ico HTTP/1.1'], $icon],
        'a redirect to an allowlisted private address is followed' => ['8.8.4.8',
            [$ico('8.8.4.8'), $ico('10.0.0.2')], $icon],
        'an answer larger than a favicon is not kept' => ['9.9.9.9',
            [$ico('9.9.9.9'), $png('9.9.9.9')], $placeholder],
        'a public address is fetched and served' => ['8.8.8.8', [$ico('8.8.8.8')], $icon],
        'an allowlisted private address is fetched' => ['10.0.0.2', [$ico('10.0.0.2')], $icon],
    ];
    foreach ($cases as $name => list($tracker, $requests, $expected)) {
        $count++;
        try {
            @unlink($directory . '/requests');
            $body = faviconGet($address, $tracker);
            $seen = is_file($directory . '/requests')
                ? explode("\n", trim(file_get_contents($directory . '/requests'))) : [];
            if ($seen !== $requests) {
                throw new RuntimeException('Requests sent: ' . json_encode($seen));
            }
            if ($body !== $expected) {
                throw new RuntimeException('Unexpected response of ' . strlen($body) . ' bytes');
            }
            $cached = false;
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                $directory . '/profile',
                FilesystemIterator::SKIP_DOTS,
            )) as $file) {
                $cached = $cached || ($file->getFilename() === $tracker . '.ico');
            }
            if ($cached !== ($expected === $icon)) {
                throw new RuntimeException($cached ? 'The answer was cached' : 'The icon was not cached');
            }
            echo 'ok - ', $name, "\n";
        } catch (Throwable $error) {
            $failures++;
            echo 'not ok - ', $name, ': ', $error->getMessage(), "\n";
        }
    }
} finally {
    foreach ($processes as $process) {
        proc_terminate($process);
        proc_close($process);
    }
    foreach ([$directory, $userConf] as $tree) {
        if (!is_dir($tree)) {
            continue;
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $tree,
            FilesystemIterator::SKIP_DOTS,
        ), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($tree);
    }
}
echo $count, ' tests, ', $failures, " failures\n";
exit($failures ? 1 : 0);

<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/TestHttpServer.php');

class CheckPortRedirectTest extends TestCase
{
    public function testRealRedirectsContinueWhileTheDeadlineAllows()
    {
        $root = sys_get_temp_dir() . '/check-port-redirect-' . getmypid();
        mkdir($root, 0700, true);
        $server = null;
        try {
            $router = <<<'PHP'
<?php
$slow = isset($_GET['slow']);
if ($slow) { usleep(600000); }
file_put_contents(__DIR__ . '/hits', "x", FILE_APPEND);
$step = (int) ($_GET['step'] ?? 0);
if ($step < 2) {
    header('Location: /?step=' . ($step + 1) . ($slow ? '&slow=1' : ''));
    exit;
}
echo 'complete';
PHP;
            file_put_contents($root . '/router.php', $router);
            $wrapper = <<<'SH'
#!/bin/sh
count=$#
while [ "$count" -gt 0 ]; do
    arg=$1
    shift
    case "$arg" in
        https://check.invalid:443/*) arg="http://127.0.0.1:$FAKE_HTTP_PORT/${arg#https://check.invalid:443/}" ;;
        https://check.invalid/*) arg="http://127.0.0.1:$FAKE_HTTP_PORT/${arg#https://check.invalid/}" ;;
        http://*|https://*) exit 1 ;;
    esac
    set -- "$@" "$arg"
    count=$((count - 1))
done
exec curl "$@"
SH;
            file_put_contents($root . '/curl-wrapper', $wrapper);
            chmod($root . '/curl-wrapper', 0700);
            $server = TestHttpServer::start($root, [], PhpProcess::sameIni(), $root . '/router.php');
            $script = <<<'PHP'
$_ENV['RU_PROFILE_PATH'] = $argv[1];
require $argv[2] . '/plugins/check_port/deadline-snoopy.php';
$settings = (new ReflectionClass('rTorrentSettings'))->newInstanceWithoutConstructor();
$prop = new ReflectionProperty('rTorrentSettings', 'theSettings');
if (PHP_VERSION_ID < 80100) { $prop->setAccessible(true); }
$prop->setValue(null, $settings);
$pathToExternals['curl'] = $argv[1] . '/curl-wrapper';
putenv('FAKE_HTTP_PORT=' . $argv[5]);
$client = new CheckPortSnoopy(check_port_now() + (float) $argv[4]);
$client->block_private = false;
$client->status = 200;
$client->results = 'previous body';
$client->headers = ['Previous-Response: stale'];
$client->error = 'previous error';
$ok = $client->fetch($argv[3]);
echo json_encode([
    'ok' => $ok,
    'failed' => $client->status === Snoopy::RESPONSE_BODY_FAILED,
    'body' => $client->results,
    'headers' => $client->headers,
    'error' => $client->error,
]);
PHP;
            $base = 'https://check.invalid/?step=0';
            $source = realpath(__DIR__ . '/../..');
            $cases = [
                'fast' => [$base, '3', 3, null],
                'slow' => [$base . '&slow=1', '2', 2, 'port-check-deadline-expired'],
                'expired' => [$base, '0.5', 0, 'port-check-deadline-expired'],
                'http' => ['http://127.0.0.1:' . $server->port() . '/', '3', 0, 'port-check-https-required'],
            ];
            foreach ($cases as $mode => [$url, $timeout, $expectedHits, $reason]) {
                @unlink($root . '/hits');
                $run = PhpProcess::run(array_merge(PhpProcess::sameIni(), ['-r', $script, $root, $source,
                    $url, $timeout, (string) $server->port()]), ['timeout' => 10]);
                $this->assertEquals(0, $run['code'], "$mode child exits: " . $run['err']);
                $result = json_decode($run['out'], true);
                $hits = is_file($root . '/hits') ? strlen(file_get_contents($root . '/hits')) : 0;
                $this->assertEquals($expectedHits, $hits, "$mode transport hits: " . $run['out'] . ' ' . $run['err']);
                if ($reason === null) {
                    $this->assertEquals('complete', $result['body'] ?? null, 'final response is preserved');
                } else {
                    $this->assertEquals(false, $result['ok'] ?? null, "$mode reports failure");
                    $this->assertEquals($reason, $result['error'] ?? null, "$mode reports a classified reason");
                    $this->assertEquals(true, $result['failed'] ?? null, "$mode clears response status");
                    $this->assertEquals('', $result['body'] ?? null, "$mode clears the body");
                    $this->assertEquals([], $result['headers'] ?? null, "$mode clears the previous headers");
                }
            }
        } finally {
            if ($server !== null) {
                $server->close();
            }
            TestTree::remove($root);
        }
    }
}

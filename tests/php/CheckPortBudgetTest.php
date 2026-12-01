<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/PhpProcess.php');

class Snoopy
{
    public $read_timeout;
    public $proxy_host = 'configured-proxy.invalid';
    public $rawheaders = [];
    public $referer;
    public $status;
    public $results;
    public $error = '';
    public static $calls = 0;
    public static $timeouts = [];
    public static $redirects = 0;
    public static $redirectTarget = null;
    public static $rewriteTarget = null;
    public static $responseError = null;
    public static $responseErrorAtCall = 1;
    public function __construct() {}

    public function fetch($url, $method = null, $type = null, $body = null)
    {
        self::$calls++;
        self::$timeouts[] = $this->read_timeout;
        if (self::$rewriteTarget !== null) {
            return $this->_httpsrequest(self::$rewriteTarget);
        }
        if (self::$responseError !== null && self::$calls >= self::$responseErrorAtCall) {
            return $this->refuseRequest(self::$responseError);
        }
        usleep(600000);
        $this->status = 200;
        $this->results = strpos($url, 'globalping') !== false
            ? '{"id":"test"}' : 'name="_csrf" value="token"';
        if (self::$redirects > 0) {
            self::$redirects--;
            return $this->fetch(self::$redirectTarget ?? $url);
        }
        return true;
    }

    public function setcookies() {}
    public function _httpsrequest($url, $content_type = '', $body = '', $http_method = 'GET')
    {
        return true;
    }

    protected function refuseRequest($reason)
    {
        $this->status = 0;
        $this->results = '';
        $this->error = $reason;
        return false;
    }
}

require_once(__DIR__ . '/../../plugins/check_port/providers/portchecker.php');
require_once(__DIR__ . '/../../plugins/check_port/providers/yougetsignal.php');
require_once(__DIR__ . '/../../plugins/check_port/providers/globalping.php');

class CheckPortBudgetTest extends TestCase
{
    public function testAddressFamiliesShareOneDeadline()
    {
        $command = $this->actionCommand();
        $run = PhpProcess::run($command, ['timeout' => 10]);
        $this->assertEquals(0, $run['code'], 'action fixture exits successfully: ' . $run['err']);
        $response = json_decode($run['out'], true);
        $this->assertEquals(2, $response['ipv4_status'] ?? null, 'first provider completed');
        $this->assertEquals(0, $response['ipv6_status'] ?? null, 'skipped IPv6 is unknown');
        $this->assertEquals('-', $response['ipv6'] ?? null, 'no address was discovered for skipped IPv6');
        $this->assertTrue(strpos($run['err'], 'IPv6 skipped: shared deadline exhausted') !== false, 'the skipped family and reason are logged');
        $this->assertTrue(preg_match('/elapsed=([0-9.]+)/', $run['err'], $elapsed) === 1
            && (float) $elapsed[1] < 1.9, 'the simulated check does not spend another budget on IPv6');
        $fast = PhpProcess::run($command, ['timeout' => 10, 'env' => ['FAST' => '1']]);
        $this->assertEquals(0, $fast['code'], 'fast action exits');
        $response = json_decode($fast['out'], true);
        $this->assertEquals(2, $response['ipv4_status'] ?? null, 'first provider receives remaining time without truncation: ' . $fast['out'] . ' ' . $fast['err']);
        $this->assertEquals(2, $response['ipv6_status'] ?? null, 'second family runs while time remains: ' . $fast['out'] . ' ' . $fast['err']);
        $this->assertTrue(strpos($fast['err'], "discovery-timeout=1\n") !== false, 'discovery uses the shared deadline');

        $known = PhpProcess::run($command, ['timeout' => 10, 'env' => ['KNOWN_V6' => '1']]);
        $this->assertEquals(0, $known['code'], 'action with a configured IPv6 address exits successfully');
        $response = json_decode($known['out'], true);
        $this->assertEquals(0, $response['ipv4_status'] ?? null, 'discovery that spends the budget leaves IPv4 unknown');
        $this->assertEquals(0, $response['ipv6_status'] ?? null, 'skipping IPv6 with a known address leaves it unknown');
        $this->assertEquals('2001:db8::2', $response['ipv6'] ?? null, 'the skipped check keeps the configured address');
    }

    public function testHungIpv4RequestLeavesTimeForIpv6()
    {
        foreach (['hung-v4' => '192.0.2.1', 'hung-v4-discovery' => '-'] as $case => $ipv4) {
            $run = PhpProcess::run($this->actionCommand(), ['timeout' => 10,
                'env' => ['CHECK_PORT_BUDGET_CASE' => $case, 'BUDGET' => '4', 'FAST' => '1']]);
            $this->assertEquals(0, $run['code'], "$case: action fixture exits successfully: " . $run['err']);
            $response = json_decode($run['out'], true);
            $this->assertEquals($ipv4, $response['ipv4'] ?? null, "$case: IPv4 address");
            $this->assertEquals(2, $response['ipv6_status'] ?? null, "$case: IPv6 is still checked: " . $run['out'] . ' ' . $run['err']);
            $this->assertTrue(strpos($run['err'], 'shared deadline exhausted') === false, "$case: nothing is skipped");
            $this->assertTrue(preg_match('/elapsed=([0-9.]+)/', $run['err'], $elapsed) === 1
                && (float) $elapsed[1] < 4, "$case: the whole check stays within the timeout");
        }
    }

    public function testSkippedIpv6IsHiddenWithoutAnIpv6Route()
    {
        $run = PhpProcess::run($this->actionCommand(), ['timeout' => 10, 'env' => ['NO_IPV6' => '1']]);
        $this->assertEquals(0, $run['code'], 'action fixture exits successfully: ' . $run['err']);
        $response = json_decode($run['out'], true);
        $this->assertEquals(2, $response['ipv4_status'] ?? null, 'first provider completed');
        $this->assertTrue(($response['ipv6_status'] ?? null) === -1, 'IPv6 is unavailable, as when it is checked: ' . $run['out']);
        $this->assertEquals('-', $response['ipv6'] ?? null, 'no IPv6 address');

        $known = PhpProcess::run($this->actionCommand(), ['timeout' => 10, 'env' => ['NO_IPV6' => '1', 'KNOWN_V6' => '1']]);
        $response = json_decode($known['out'], true);
        $this->assertTrue(($response['ipv6_status'] ?? null) === 0, 'a configured IPv6 address stays unknown: ' . $known['out']);
        $this->assertEquals('2001:db8::2', $response['ipv6'] ?? null, 'the configured address is kept');
        $this->assertTrue(($response['ipv4_status'] ?? null) === 0, 'a skipped IPv4 check stays unknown: ' . $known['out']);
    }

    public function testIpv6RouteProbeOnlyConsultsTheRoutingTable()
    {
        $script = <<<'PHP'
class Snoopy {}
$source = file_get_contents($argv[1]);
eval('namespace CheckPortRouteProbe { class Snoopy extends \\Snoopy {} '
    . 'function stream_socket_client($address) { $GLOBALS["addresses"][] = $address; '
    . 'return $GLOBALS["route"] ? fopen("php://memory", "r") : false; } '
    . substr($source, 5)
    . ' $GLOBALS["route"] = false; $without = check_port_has_ipv6_route();'
    . ' $GLOBALS["route"] = true; $with = check_port_has_ipv6_route();'
    . ' echo json_encode([$without, $with, $GLOBALS["addresses"]]); }');
PHP;
        $helpers = __DIR__ . '/../../plugins/check_port/deadline-snoopy.php';
        $run = PhpProcess::run(array_merge(PhpProcess::sameIni(), ['-r', $script, $helpers]), ['timeout' => 10]);
        $this->assertEquals(0, $run['code'], 'probe fixture exits: ' . $run['err']);
        $this->assertEquals(
            [false, true, ['udp://[2001:db8::1]:9', 'udp://[2001:db8::1]:9']],
            json_decode($run['out'], true),
            'a UDP connect to a documentation address decides the result',
        );
    }

    public function testIpv6RouteProbeAssumesARouteWithoutSockets()
    {
        $helpers = __DIR__ . '/../../plugins/check_port/deadline-snoopy.php';
        $run = PhpProcess::run(array_merge(PhpProcess::sameIni(), [
            '-d', 'disable_functions=stream_socket_client',
            '-r', 'class Snoopy {} require $argv[1]; var_export(check_port_has_ipv6_route());', $helpers,
        ]), ['timeout' => 10]);
        $this->assertTrue(
            [$run['code'], $run['out'], $run['err']] === [0, 'true', ''],
            'a disabled stream_socket_client() assumes a route without a PHP diagnostic: ' . $run['out'] . $run['err'],
        );
    }

    public function testProvidersReceiveWholeSecondsThenTheDeadline()
    {
        foreach (['legacy' => ["legacy v4 timeout=2\n", "legacy v6 timeout=3\n"], 'legacy-v4-only' => ["legacy v4 timeout=3\n"]] as $case => $lines) {
            $run = PhpProcess::run($this->actionCommand(), ['timeout' => 10,
                'env' => ['CHECK_PORT_BUDGET_CASE' => $case, 'BUDGET' => '4']]);
            $this->assertEquals(0, $run['code'], "$case: action fixture exits successfully: " . $run['err']);
            foreach ($lines as $line) {
                $this->assertTrue(strpos($run['err'], $line) !== false, "$case: provider is called with $line" . $run['err']);
            }
            $response = json_decode($run['out'], true);
            $this->assertEquals(2, $response['ipv4_status'] ?? null, "$case: provider written for the old signature works");
        }
    }

    public function testDiscoveryKeepsTheAddressWhenNoProviderCanStart()
    {
        $run = PhpProcess::run($this->actionCommand(), ['timeout' => 10, 'env' => ['CHECK_PORT_BUDGET_CASE' => 'late-address']]);
        $this->assertEquals(0, $run['code'], 'action fixture exits successfully: ' . $run['err']);
        $response = json_decode($run['out'], true);
        $this->assertEquals('192.0.2.9', $response['ipv4'] ?? null, 'the address just discovered is preserved');
        $this->assertTrue(($response['ipv4_status'] ?? null) === 0, 'IPv4 is unknown');
        $this->assertTrue(strpos($run['err'], 'IPv4 skipped: shared deadline exhausted') !== false, 'the skipped provider chain is logged');
    }

    public function testExhaustedDeadlineSkipsAndLogsTheNextProvider()
    {
        $run = PhpProcess::run($this->actionCommand(), ['timeout' => 10, 'env' => ['CHECK_PORT_BUDGET_CASE' => 'failover']]);
        $this->assertEquals(0, $run['code'], 'action fixture exits successfully: ' . $run['err']);
        $response = json_decode($run['out'], true);
        $this->assertEquals('192.0.2.1', $response['ipv4'] ?? null, 'the configured address is preserved');
        $this->assertTrue(($response['ipv4_status'] ?? null) === 0, 'IPv4 is unknown');
        $this->assertTrue(strpos($run['err'], 'provider=slow') !== false, 'the first provider ran');
        $this->assertTrue(strpos($run['err'], 'provider=next') === false, 'the next provider is skipped');
        $this->assertTrue(strpos($run['err'], 'IPv4 skipped: shared deadline exhausted') !== false, 'the skipped provider is logged');
    }

    public function testRedirectsShareTheSameDeadline()
    {
        Snoopy::$calls = 0;
        Snoopy::$redirects = 5;
        $client = new CheckPortSnoopy(check_port_now() + 2);
        $result = $client->fetch('https://example.invalid/');
        $this->assertEquals(2, Snoopy::$calls, 'redirects stop when less than a second remains');
        $this->assertEquals(false, $result, 'expired redirect chain is a failure');
        Snoopy::$redirects = 0;
    }

    public function testMonotonicClockIsUsedWhenAvailable()
    {
        if (function_exists('hrtime')) {
            $sample = hrtime(true);
            if (is_int($sample) || is_float($sample)) {
                $this->assertTrue(abs(check_port_now() - $sample / 1000000000) < 3, 'deadline uses monotonic time');
            }
        }
    }

    public function testClockFailureFallsBackToWallTime()
    {
        $script = <<<'PHP'
class Snoopy {}
set_error_handler(static function ($level, $message) { throw new ErrorException($message, 0, $level); });
$source = file_get_contents($argv[1]);
eval('namespace FailingCheckPortClock { class Snoopy extends \\Snoopy {} '
    . 'function function_exists($name) { return $name === "hrtime"; } '
    . 'function hrtime($asNumber = false) { return false; } '
    . substr($source, 5) . ' echo check_port_now(); }');
PHP;
        $clock = __DIR__ . '/../../plugins/check_port/deadline-snoopy.php';
        $run = PhpProcess::run(array_merge(PhpProcess::sameIni(), ['-r', $script, $clock]), ['timeout' => 10]);
        $this->assertEquals(0, $run['code'], 'unavailable monotonic clock generates no diagnostic: ' . $run['err']);
        $this->assertTrue(abs((float) $run['out'] - microtime(true)) < 2, 'clock failure falls back to wall time');
    }

    public function testHookCannotChangeTheTransportToHttp()
    {
        Snoopy::$rewriteTarget = 'http://example.invalid/';
        try {
            $client = new CheckPortSnoopy(check_port_now() + 3);
            $this->assertEquals(false, $client->fetch('https://example.invalid/'), 'HTTP rewrite is refused at transport');
        } finally {
            Snoopy::$rewriteTarget = null;
        }
    }

    public function testHttpRedirectIsRefused()
    {
        Snoopy::$calls = 0;
        Snoopy::$redirects = 1;
        Snoopy::$redirectTarget = 'http://example.invalid/';
        $client = new CheckPortSnoopy(check_port_now() + 3);
        $this->assertEquals(false, $client->fetch('https://example.invalid/'), 'HTTP downgrade is refused');
        $this->assertEquals(1, Snoopy::$calls, 'HTTP redirect never reaches the transport');
        Snoopy::$redirects = 0;
        Snoopy::$redirectTarget = null;
    }

    public function testSecondRequestUsesOnlyTheRemainingTime()
    {
        foreach (['check_port_portchecker', 'check_port_yougetsignal', 'check_port_globalping'] as $provider) {
            Snoopy::$calls = 0;
            Snoopy::$timeouts = [];
            $provider('192.0.2.1', 1234, 5, check_port_now() + 2.5);
            $this->assertEquals(2, Snoopy::$calls, $provider . ' starts its next request');
            $this->assertEquals([2, 1], Snoopy::$timeouts, $provider . ' recalculates the timeout for each request');
        }
    }

    public function testEachRequestWaitsAtMostTheGivenTimeout()
    {
        foreach (['check_port_portchecker', 'check_port_yougetsignal', 'check_port_globalping'] as $provider) {
            Snoopy::$calls = 0;
            Snoopy::$timeouts = [];
            $provider('192.0.2.1', 1234, 1, check_port_now() + 5);
            $this->assertEquals([1, 1], Snoopy::$timeouts, $provider . ' caps each request at the given timeout');
        }
    }

    public function testGlobalpingSeparatesTransferLimitFromPollWindow()
    {
        $created = '{"id":"fixture"}';
        $pending = '{"status":"in-progress"}';
        $finished = '{"status":"finished","results":[{"result":{"rawOutput":"Reply from fixture tcp_conn=1"}}]}';
        $cases = [
            'late poll may finish' => [15, [[4500000, $created], [1900000, $pending], [1900000, $pending], [300000, $finished]],
                [5, 5, 5, 5], [0, 4500000, 6900000, 9300000], 2],
            'no polls at the local window boundary' => [15, [[0, $created], [4800000, $pending], [0, $finished]],
                [5, 5], [0, 0], 0],
            'a pending poll that ends after the window stops polling' => [15, [[0, $created], [1900000, $pending], [1900000, $pending], [300000, $pending]],
                [5, 5, 5, 5], [0, 0, 2400000, 4800000], 0],
            'a redirect keeps the transfer cap with time to spare' => [15, [[1000000, 'redirect'], [4500000, $created], [100000, $finished]],
                [5, 5, 5], [0, 1000000, 5500000], 2],
            'redirect and poll use the shrinking shared deadline' => [8, [[4500000, 'redirect'], [600000, $created], [100000, $finished]],
                [5, 3, 2], [0, 4500000, 5100000], 2],
        ];
        foreach ($cases as $name => [$budget, $steps, $timeouts, $starts, $status]) {
            $result = $this->globalpingTimeline($budget, $steps);
            $this->assertEquals($timeouts, $result['timeouts'] ?? null, "$name: curl timeouts");
            $this->assertEquals($starts, $result['starts'] ?? null, "$name: request start times in microseconds");
            $this->assertEquals($status, $result['status'] ?? null, "$name: port check status");
            $this->assertEquals(array_fill(0, count($timeouts), ''), $result['proxies'] ?? null, "$name: direct transfers");
        }
    }

    public function testLargeDeadlineUsesACurlCompatibleTimeout()
    {
        Snoopy::$timeouts = [];
        Snoopy::$responseError = 'test transport refused the transfer';
        try {
            $client = new CheckPortSnoopy(check_port_now() + PHP_INT_MAX);
            $client->fetch('https://example.invalid/');
            $timeout = Snoopy::$timeouts[0] ?? null;
            $this->assertTrue(
                is_int($timeout) && $timeout > 0 && $timeout <= 2147483,
                'even a large configured timeout fits the curl argument range',
            );
        } finally {
            Snoopy::$responseError = null;
        }
    }

    public function testProvidersDoNotStartWithoutAWholeSecondRemaining()
    {
        foreach (['check_port_portchecker', 'check_port_yougetsignal', 'check_port_globalping'] as $provider) {
            Snoopy::$calls = 0;
            $provider('192.0.2.1', 1234, 1, check_port_now() + 0.5);
            $this->assertEquals(0, Snoopy::$calls, $provider . ' cannot start a request without a full second');
        }
    }

    public function testInitialProviderFailuresLogTheTransportReason()
    {
        $log = getenv('PHP_TEST_ERROR_LOG');
        $temporaryLog = $log === false || $log === '';
        if ($temporaryLog) {
            $log = tempnam(sys_get_temp_dir(), 'check-port-budget-');
        }
        $previousLog = ini_get('error_log');
        ini_set('error_log', $log);
        try {
            foreach (['check_port_portchecker', 'check_port_yougetsignal', 'check_port_globalping'] as $provider) {
                foreach ([
                    'port-check-deadline-expired' => [0.5, null],
                    'port-check-https-required' => [3, 'http://example.invalid/'],
                ] as $reason => [$remaining, $target]) {
                    clearstatcache(true, $log);
                    $offset = filesize($log);
                    Snoopy::$rewriteTarget = $target;
                    $status = $provider('192.0.2.1', 1234, 3, check_port_now() + $remaining);
                    $this->assertEquals(0, $status, "$provider reports an unknown result");
                    $this->assertTrue(
                        strpos(file_get_contents($log, false, null, $offset), "Error: $reason") !== false,
                        "$provider logs $reason for the initial request",
                    );
                }

                clearstatcache(true, $log);
                $offset = filesize($log);
                Snoopy::$rewriteTarget = null;
                Snoopy::$responseError = 'oversized-response-body';
                $status = $provider('192.0.2.1', 1234, 3, check_port_now() + 3);
                $entry = file_get_contents($log, false, null, $offset);
                $this->assertEquals(0, $status, "$provider reports an unknown result for a transport refusal");
                $this->assertTrue(
                    strpos($entry, 'Status: 0, Error: oversized-response-body') !== false,
                    "$provider logs the transport status and reason",
                );
                Snoopy::$responseError = null;
            }

            Snoopy::$responseErrorAtCall = 2;
            foreach (['check_port_portchecker', 'check_port_yougetsignal', 'check_port_globalping'] as $provider) {
                foreach (['port-check-deadline-expired', 'missing-final-response'] as $reason) {
                    Snoopy::$calls = 0;
                    Snoopy::$responseError = $reason;
                    clearstatcache(true, $log);
                    $offset = filesize($log);
                    $status = $provider('192.0.2.1', 1234, 3, check_port_now() + 3);
                    $entry = file_get_contents($log, false, null, $offset);
                    $this->assertEquals(0, $status, "$provider reports an unknown result for a failed follow-up");
                    $this->assertEquals(2, Snoopy::$calls, "$provider reaches the follow-up request");
                    $this->assertTrue(strpos($entry, "Status: 0, Error: $reason") !== false, "$provider logs follow-up status and reason $reason");
                }
            }
        } finally {
            Snoopy::$rewriteTarget = null;
            Snoopy::$responseError = null;
            Snoopy::$responseErrorAtCall = 1;
            ini_set('error_log', $previousLog);
            if ($temporaryLog) {
                unlink($log);
            }
        }
    }

    private function actionCommand()
    {
        $script = <<<'PHP'
class rTorrentSettings {
    public static function get() {
        if (in_array(getenv('CHECK_PORT_BUDGET_CASE'), ['late-address', 'hung-v4-discovery'], true)) { return (object) ['port' => 1234, 'ip' => '']; }
        return (object) ['port' => 1234, 'ip' => getenv('KNOWN_V6') ? '2001:db8::2' : '192.0.2.1'];
    }
}
function check_port_live_settings() {
    $settings = rTorrentSettings::get();
    return [$settings->port, $settings->ip];
}
function check_port_log($message) { error_log('check_port: ' . $message); }
class Utility { public static function getExternal($name) { return true; } }
class Snoopy {
    public $agent; public $proxy_host;
    public $read_timeout;
    public $status = 200;
    public $results = '2001:db8::1';
    public function __construct() {}
    public function fetch($url, $method = null, $type = null, $body = null) {
        fwrite(STDERR, 'discovery-timeout=' . $this->read_timeout . "\n");
        if (getenv('CHECK_PORT_BUDGET_CASE') === 'hung-v4-discovery' && strpos($url, 'api4') !== false) {
            usleep($this->read_timeout * 1000000);
            $this->status = 0;
            return false;
        }
        if (getenv('KNOWN_V6')) {
            usleep(1100000);
            $this->status = 0;
        }
        if (getenv('CHECK_PORT_BUDGET_CASE') === 'late-address') {
            usleep(1100000);
            $this->results = '192.0.2.9';
        }
    }
    protected function refuseRequest($reason) { throw new RuntimeException($reason); }
}
class CachedEcho { public static function send($body, $type) { echo $body; } }
class JSON { public static function safeEncode($value) { return json_encode($value); } }
function slow_provider($ip, $port, $timeout, $deadline = null) {
    fwrite(STDERR, "provider=slow\n");
    if (function_exists('check_port_now') && abs($deadline - $GLOBALS['expectedDeadline']) > 0.15) { return 1; }
    if (getenv('FAST') !== '1') { usleep(1100000); }
    return getenv('CHECK_PORT_BUDGET_CASE') === 'failover' ? 0 : 2;
}
function next_provider($ip, $port, $timeout) { fwrite(STDERR, "provider=next\n"); return 2; }
function hang_provider($ip, $port, $timeout) { usleep((int) (min($timeout, 4) * 1000000)); return 0; }
function legacy_provider($ip, $port, $timeout) {
    $family = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 'v6' : 'v4';
    fwrite(STDERR, "legacy $family timeout=" . var_export($timeout, true) . "\n");
    return 2;
}
$case = (string) getenv('CHECK_PORT_BUDGET_CASE');
$checkPortTimeout = (int) (getenv('BUDGET') ?: 2);
$checkPortCacheTTL = 0;
$useWebsiteIPv4 = ['hung-v4' => 'hang', 'legacy' => 'legacy', 'legacy-v4-only' => 'legacy'][$case] ?? 'slow';
$useWebsiteIPv6 = in_array($case, ['late-address', 'failover', 'legacy-v4-only'], true)
    ? false : ($case === 'legacy' ? 'legacy' : 'slow');
$failoverProvidersIPv4 = getenv('CHECK_PORT_BUDGET_CASE') === 'failover' ? ['next'] : [];
$failoverProvidersIPv6 = [];
$checkPortProviders = [
    'slow' => ['function' => 'slow_provider', 'ipv4' => true, 'ipv6' => true],
    'next' => ['function' => 'next_provider', 'ipv4' => true],
    'hang' => ['function' => 'hang_provider', 'ipv4' => true],
    'legacy' => ['function' => 'legacy_provider', 'ipv4' => true, 'ipv6' => true],
];
$source = file_get_contents($argv[1]);
$source = preg_replace('/^<\?php\s*/', '', $source, 1);
$source = preg_replace('/^require_once\(.*;\s*$/m', '', $source);
$source = str_replace("eval(FileUtil::getPluginConf('check_port'));", '', $source);
$source = str_replace('check_port_has_ipv6_route()', "(getenv('NO_IPV6') !== '1')", $source);
ini_set('error_log', '');
if (is_file($argv[2])) { require $argv[2]; }
$clock = function_exists('check_port_now') ? 'check_port_now' : static function () { return microtime(true); };
$start = $clock();
$expectedDeadline = $start + $checkPortTimeout;
eval($source);
fwrite(STDERR, 'elapsed=' . ($clock() - $start));
PHP;
        $plugin = __DIR__ . '/../../plugins/check_port';
        return array_merge(PhpProcess::sameIni(), ['-r', $script, "$plugin/action.php", "$plugin/deadline-snoopy.php"]);
    }

    private function globalpingTimeline($budget, $steps)
    {
        $script = <<<'PHP'
namespace GlobalpingTimeline;

function hrtime() {
    $now = $GLOBALS['fixtureTime'];
    return [intdiv($now, 1000000), ($now % 1000000) * 1000];
}

function usleep($delay) {
    if ($delay < 0) {
        throw new \LogicException('Fixture received a negative delay.');
    }
    $GLOBALS['fixtureTime'] += $delay;
}

class Snoopy {
    public $proxy_host = 'configured-proxy.invalid';
    public $read_timeout;
    public $status;
    public $results;
    public $error = '';

    public function __construct() {}

    public function fetch($url, $method = null, $contentType = null, $body = null) {
        $GLOBALS['timeouts'][] = $this->read_timeout;
        $GLOBALS['starts'][] = $GLOBALS['fixtureTime'];
        $GLOBALS['proxies'][] = $this->proxy_host;
        [$duration, $response] = array_shift($GLOBALS['steps']);
        if ($duration > $this->read_timeout * 1000000) {
            usleep($this->read_timeout * 1000000);
            return $this->refuseRequest('fixture curl timed out', 28);
        }
        usleep($duration);
        if ($response === 'redirect') {
            return $this->fetch('https://redirect.invalid/');
        }
        $this->status = 200;
        $this->results = $response;
        return true;
    }

    protected function refuseRequest($reason, $status = 0) {
        $this->status = $status;
        $this->results = '';
        $this->error = $reason;
        return false;
    }
}

class_alias(Snoopy::class, 'Snoopy');
$GLOBALS['fixtureTime'] = 0;
$GLOBALS['steps'] = json_decode($argv[3], true, 512, JSON_THROW_ON_ERROR);
$GLOBALS['timeouts'] = $GLOBALS['starts'] = $GLOBALS['proxies'] = [];
$plugin = $argv[1];
require $plugin . '/parse.php';
foreach (['deadline-snoopy.php', 'providers/globalping.php'] as $path) {
    $source = file_get_contents($plugin . '/' . $path);
    $source = preg_replace('/^require_once\(.*;\s*$/m', '', $source);
    eval('namespace GlobalpingTimeline;' . substr($source, 5));
}
$status = check_port_globalping('192.0.2.1', 1234, (int) $argv[2], (int) $argv[2]);
echo json_encode(['status' => $status, 'timeouts' => $GLOBALS['timeouts'], 'starts' => $GLOBALS['starts'], 'proxies' => $GLOBALS['proxies']]);
PHP;
        $plugin = __DIR__ . '/../../plugins/check_port';
        $run = PhpProcess::run(array_merge(PhpProcess::sameIni(), ['-r', $script, $plugin, (string) $budget, json_encode($steps)]), ['timeout' => 5]);
        $this->assertEquals(0, $run['code'], 'scripted Globalping fixture exits: ' . $run['err']);
        return json_decode($run['out'], true);
    }
}

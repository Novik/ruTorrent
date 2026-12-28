<?php

[, $profileRoot, $login, $mode, $livePort, $liveIp, $primaryIPv4] = $argv;
$repo = dirname(__DIR__, 2);
$_ENV['RU_PROFILE_PATH'] = $profileRoot;
$_SERVER['REMOTE_USER'] = $login;
$_SERVER['REQUEST_METHOD'] = 'GET';
if (in_array($mode, ['init', 'init-setport'], true)) {
    $_GET['init'] = '';
}
if ($mode === 'setport' || $mode === 'init-setport') {
    $_REQUEST['setport'] = $livePort;
}
require $repo . '/php/cache.php';
$forbidUserSettings = true;
$profile = new ReflectionProperty('FileUtil', 'profilePathInstance');
if (PHP_VERSION_ID < 80100) {
    $profile->setAccessible(true);
}
$profile->setValue(null, null);
require $repo . '/plugins/check_port/result-cache.php';
class rTorrentSettings
{
    public static function get()
    {
        return (object) ['port' => (int) getenv('FALLBACK_PORT'), 'ip' => getenv('FALLBACK_IP')];
    }
}
class rXMLRPCCommand
{
    public $name;
    public $args;

    public function __construct($name, $args = [])
    {
        $this->name = $name;
        $this->args = $args;
    }
}
class rXMLRPCRequest
{
    public $val;
    public $important = true;
    public $transportFailure = null;
    private $live;
    private static $setterAttempted = false;

    public function __construct($cmd)
    {
        $this->live = is_array($cmd);
    }

    public function success()
    {
        global $profileRoot, $livePort, $liveIp;
        if (!$this->live) {
            file_put_contents($profileRoot . '/rpc-trace', 'S', FILE_APPEND);
            self::$setterAttempted = true;
            $outcome = getenv('SET_OUTCOME');
            if ($outcome === 'lost') {
                $this->transportFailure = 'closed-before-headers';
            }
            return !in_array($outcome, ['denied', 'lost'], true);
        }

        file_put_contents($profileRoot . '/rpc-trace', $this->important ? 'U' : 'R', FILE_APPEND);
        if (getenv('LIVE_DELAY_MS')) {
            usleep((int) getenv('LIVE_DELAY_MS') * 1000);
        }
        $port = self::$setterAttempted && getenv('READBACK_PORT') ? getenv('READBACK_PORT') : $livePort;
        $this->val = [$port, $liveIp];
        switch (getenv('BAD_LIVE')) {
            case 'partial':
                $this->val = [$port];
                break;
            case 'port':
                $this->val[0] = '0';
                break;
        }
        if (getenv('FAIL_LIVE') === '1' || (self::$setterAttempted && getenv('READBACK_FAIL') === '1')) {
            $this->transportFailure = 'connect-failed';
            return false;
        }
        return true;
    }

    public static function unescapeValue($value)
    {
        return $value;
    }
}
class JSON
{
    public static function safeEncode($value)
    {
        return json_encode($value);
    }
}
class CachedEcho
{
    public static function send($value, $type)
    {
        exit($value);
    }
}
class Snoopy
{
    public $agent;
    public $read_timeout;
    public $proxy_host;
    public $status;
    public $results;

    public function __construct() {}

    public function fetch($url)
    {
        // An empty address is a failed lookup. api64 answers over IPv4 when IPv6 does not work.
        $this->status = 200;
        $this->results = strpos($url, 'api4') !== false
            ? (string) getenv('IPV4_ADDRESS')
            : (getenv('IPV6_ADDRESS') ?: '2001:db8::1');
    }

    protected function refuseRequest($reason)
    {
        $this->status = 0;
        $this->results = '';
        return false;
    }
}
require $repo . '/plugins/check_port/deadline-snoopy.php';

function fake_provider($ip, $port, $timeout, $deadline)
{
    global $profileRoot, $login;
    file_put_contents($profileRoot . '/calls', "x", FILE_APPEND);
    $blockTarget = getenv('BLOCK_RESULT_STORE');
    if (in_array($blockTarget, ['lock', 'guard'], true)) {
        $blocked = $profileRoot . '/settings/check-port-' . hash('sha256', $login) . '.dat.' . $blockTarget;
        @unlink($blocked);
        mkdir($blocked);
    }
    $ipv6 = strpos($ip, ':') !== false;
    if (!$ipv6 && getenv('SPEND_IPV4_BUDGET') === '1') {
        $microseconds = (int) max(0, ceil(($deadline - check_port_now() - 0.5) * 1000000));
        usleep($microseconds);
    }
    if (getenv('CLOSED_IPV4') === '1' && !$ipv6) {
        return 1;
    }
    return getenv('UNKNOWN_IPV6') === '1' && $ipv6 ? 0 : 2;
}

function check_port_fixture_cache()
{
    if (getenv('CACHE_ERROR') !== false) {
        throw new RuntimeException(getenv('CACHE_ERROR'));
    }
    return new rCache();
}

require $repo . '/plugins/check_port/conf.php';
$ttl = getenv('TEST_TTL');
if ($ttl === 'unset') {
    unset($checkPortCacheTTL);
} elseif ($ttl !== false) {
    $checkPortCacheTTL = (int) $ttl;
}
$useWebsiteIPv4 = $primaryIPv4 !== '' ? $primaryIPv4 : false;
$useWebsiteIPv6 = getenv('PRIMARY_IPV6') ?: false;
$failoverProvidersIPv4 = getenv('FAILOVER_IPV4') ? [getenv('FAILOVER_IPV4')] : [];
$failoverProvidersIPv6 = getenv('FAILOVER_IPV6') ? [getenv('FAILOVER_IPV6')] : [];
$checkPortTimeout = getenv('CHECK_TIMEOUT') ?: $checkPortTimeout;
$provider = ['function' => 'fake_provider', 'ipv4' => true, 'ipv6' => true];
$checkPortProviders = ['v6' => $provider, 'v6-alternate' => $provider];
if ($useWebsiteIPv4 !== false) {
    $checkPortProviders[$useWebsiteIPv4] = $provider;
}
$source = file_get_contents($repo . '/plugins/check_port/action.php');
$source = preg_replace('/^<\?php\s*/', '', $source, 1);
$source = preg_replace('/^require_once\(.*;\s*$/m', '', $source);
$source = str_replace("eval(FileUtil::getPluginConf('check_port'));", '', $source);
$source = str_replace('check_port_has_ipv6_route()', "(getenv('NO_IPV6_ROUTE') !== '1')", $source);
$source = str_replace('new rCache()', 'check_port_fixture_cache()', $source);
eval($source);

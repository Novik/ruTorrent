<?php

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../php/FakeRtorrentDaemon.php');
require_once(__DIR__ . '/../../php/RtorrentProbeFixture.php');
require_once(__DIR__ . '/HttprpcStringResponder.php');

/**
 * Mode trk answers a fault that names a command the caller added with cmd=
 * with that fault, and every other fault with an empty tracker list as before.
 *
 * The page adds the tracker status getters the daemon listed when the page
 * loaded. A daemon replaced since by a build without them refuses the whole
 * t.multicall; told so, the page asks again without them.
 */
class HttprpcTrackerGetterFaultTest extends TestCase
{
    public const HASH = 'C0FFEE0123456789C0FFEE0123456789C0FFEE01';
    private const BODY = 'mode=trk&hash=' . self::HASH . '&cmd=t.success_counter%3D&cmd=t.error_message%3D';

    private $base;
    private $daemon;
    private $runs = 0;

    public function setUp()
    {
        $this->base = sys_get_temp_dir() . '/rutorrent-httprpc-trkfault-' . getmypid();
        $this->removeTree($this->base);
        @mkdir($this->base, 0700, true);
    }

    public function tearDown()
    {
        $this->stopDaemon();
        $this->removeTree($this->base);
    }

    public function testAMissingAddedCommandIsAnsweredWithTheFault()
    {
        $missing = 'Command "t.error_message" does not exist.';
        $out = $this->post(self::BODY, FakeRtorrentDaemon::fault($missing, -503));
        $this->assertTrue($out === $missing, 'mode=trk relays the fault: ' . substr($out, 0, 300));
    }

    public function testOtherFaultsStillReadAsNoTrackers()
    {
        foreach ([
            'a missing command the caller did not add' => ['Command "t.get_url" does not exist.', -503],
            'a torrent that is gone' => ['Could not find info-hash.', -501],
        ] as $case => [$message, $code]) {
            $out = $this->post(self::BODY, FakeRtorrentDaemon::fault($message, $code));
            $this->assertTrue($out === '[]', $case . ' answers []: ' . substr($out, 0, 300));
        }
    }

    public function testTheAddedValuesStillFollowTheTrackerFields()
    {
        $row = ['http://tracker.example.invalid/announce', 1, 1, 0, 5, 6, 7, 1800, 0, 2, 'offline'];
        $out = $this->post(self::BODY, $row);
        $this->assertTrue(
            json_decode($out, true) === [array_map('strval', $row)],
            'mode=trk answers the row: ' . substr($out, 0, 300),
        );
    }

    /**
     * Runs plugins/httprpc/action.php with $body against a daemon answering its
     * t.multicall with $answer, and returns what it printed.
     */
    private function post($body, $answer)
    {
        $root = realpath(__DIR__ . '/../../..');
        $this->stopDaemon();
        $run = $this->base . '/run' . (++$this->runs);
        @mkdir($run, 0700, true);
        RtorrentProbeFixture::warmSettingsCache($run . '/profile');
        $this->daemon = new FakeRtorrentDaemon(
            new HttprpcStringResponder(self::HASH, ['t.multicall' => $answer]),
            $run . '/calls.log',
            false,
            [__DIR__ . '/HttprpcStringResponder.php'],
        );

        $driver = $run . '/drive-httprpc.php';
        file_put_contents($driver, "<?php\n"
            . '$_ENV[\'RU_PROFILE_PATH\'] = ' . var_export($run . '/profile', true) . ";\n"
            . '$_ENV[\'RU_SCGI_HOST\'] = "127.0.0.1";' . "\n"
            . '$_ENV[\'RU_SCGI_PORT\'] = ' . var_export((string) $this->daemon->port(), true) . ";\n"
            . 'require_once(' . var_export($root . '/conf/config.php', true) . ");\n"
            . '$rpcTimeOut = 10;' . "\n"
            . '$rpcLogCalls = false;' . "\n"
            . '$HTTP_RAW_POST_DATA = ' . var_export($body, true) . ";\n"
            . 'chdir(' . var_export($root . '/plugins/httprpc', true) . ");\n"
            . 'require(' . var_export($root . '/plugins/httprpc/action.php', true) . ");\n");

        $output = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($driver) . ' 2>&1', $output);
        return implode("\n", $output);
    }

    private function stopDaemon()
    {
        if ($this->daemon !== null) {
            $this->daemon->stop();
            $this->daemon = null;
        }
    }

    private function removeTree($path)
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (glob($path . '/*') as $entry) {
            is_dir($entry) ? $this->removeTree($entry) : @unlink($entry);
        }
        @rmdir($path);
    }
}

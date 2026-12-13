<?php

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../php/FakeRtorrentDaemon.php');
require_once(__DIR__ . '/../../php/RtorrentProbeFixture.php');
require_once(__DIR__ . '/HttprpcStringResponder.php');

/**
 * mode=getsavepath of plugins/httprpc/action.php reads a torrent's base path
 * without changing whether the torrent is open.
 *
 * rTorrent reports an empty base path for a closed torrent, so the plugin
 * opens it, reads the path and closes it again. A torrent that is already
 * open (started, or paused) has its base path, and closing it would stop it:
 * for such a torrent no d.open and no d.close may be sent.
 */
class HttprpcGetSavePathTest extends TestCase
{
    public const HASH = 'C0FFEE0123456789C0FFEE0123456789C0FFEE01';
    public const PATH = '/data/some torrent';

    private $base;
    private $daemon;
    private $runs = 0;

    public function setUp()
    {
        $this->base = sys_get_temp_dir() . '/rutorrent-httprpc-savepath-' . getmypid();
        $this->removeTree($this->base);
        @mkdir($this->base, 0700, true);
    }

    public function tearDown()
    {
        $this->stopDaemon();
        $this->removeTree($this->base);
    }

    public function testAnOpenTorrentIsNeitherOpenedNorClosed()
    {
        $json = $this->post([
            'd.is_open' => [1, self::PATH],
            'd.open' => [0, '/wrong', 0],
        ]);
        $this->assertTrue(
            ($json[1] ?? null) === self::PATH,
            'the base path of an open torrent is answered: ' . json_encode($json),
        );
        $sent = $this->torrentCalls();
        $this->assertTrue(
            !in_array('d.open', $sent, true) && !in_array('d.close', $sent, true),
            'an open torrent is neither opened nor closed: ' . implode(', ', $sent),
        );
    }

    public function testAClosedTorrentIsOpenedForItsPathAndClosedAgain()
    {
        $json = $this->post([
            'd.is_open' => [0, ''],
            'd.open' => [0, self::PATH, 0],
        ]);
        $this->assertTrue(
            $json === ['0', self::PATH, '0'],
            'a closed torrent answers d.open, its base path, d.close: ' . json_encode($json),
        );
        $sent = $this->torrentCalls();
        $tail = array_slice($sent, -3);
        $this->assertTrue(
            $tail === ['d.open', 'd.base_path', 'd.close'],
            'a closed torrent is opened, read and closed, in that order: ' . implode(', ', $sent),
        );
    }

    public function testAnOpenTorrentWithAnEmptyPathIsNotClosed()
    {
        // An open torrent is left alone whatever path it reports.
        $this->post([
            'd.is_open' => [1, ''],
            'd.open' => [0, '/wrong', 0],
        ]);
        $sent = $this->torrentCalls();
        $this->assertTrue(
            !in_array('d.close', $sent, true),
            'an open torrent is not closed: ' . implode(', ', $sent),
        );
    }

    /** The d.* methods the daemon was sent, in order. */
    private function torrentCalls()
    {
        return array_values(array_filter(
            $this->daemon->calls(),
            function ($name) {
                return strncmp($name, 'd.', 2) === 0;
            },
        ));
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

    /**
     * Runs mode=getsavepath of plugins/httprpc/action.php against a daemon
     * answering each request from $answers by its first method, and returns
     * the json it printed, decoded. The daemon is kept for torrentCalls().
     */
    private function post($answers)
    {
        $root = realpath(__DIR__ . '/../../..');
        $this->stopDaemon();
        $run = $this->base . '/run' . (++$this->runs);
        @mkdir($run, 0700, true);
        RtorrentProbeFixture::warmSettingsCache($run . '/profile');
        $this->daemon = new FakeRtorrentDaemon(
            new HttprpcStringResponder(self::HASH, $answers),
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
            . '$HTTP_RAW_POST_DATA = ' . var_export('mode=getsavepath&hash=' . self::HASH, true) . ";\n"
            . 'chdir(' . var_export($root . '/plugins/httprpc', true) . ");\n"
            . 'require(' . var_export($root . '/plugins/httprpc/action.php', true) . ");\n");

        $output = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($driver) . ' 2>&1', $output);
        $out = implode("\n", $output);
        $json = json_decode($out, true);
        $this->assertTrue(is_array($json), 'getsavepath answers with json: ' . substr($out, 0, 300));
        return is_array($json) ? $json : [];
    }
}

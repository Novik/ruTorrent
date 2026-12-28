<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/FakeRtorrentDaemon.php');
require_once(__DIR__ . '/CliPHPRtorrentResponder.php');

/**
 * env_check.php reports the command-line PHP that plugin helper scripts run
 * under: the one $pathToExternals['php'] names, else the php in PATH -- the
 * choice Utility::getPHP() makes -- and the version that binary reports. It
 * runs here against a tree of its own, whose conf/config.php points at
 * tests/fixtures/cli-php/php, a script that answers as PHP 7.0.33.
 */
class EnvCheckCliPHPTest extends TestCase
{
    private $tree;

    public function testAnOldConfiguredPHPIsReportedByPathAndVersion()
    {
        $this->fresh();
        $php = $this->tree . '/bin/php';
        list($code, $line) = $this->run_check($php);
        $this->assertTrue(strpos($line, '[WARN]') === 0, 'an old PHP is a warning: ' . $line);
        $this->assertTrue(strpos($line, $php . ' is PHP 7.0.33') !== false, 'naming the path and the version');
        $this->assertTrue(strpos($line, '7.4 or newer') !== false, 'and what is needed');
        $this->assertEquals(0, $code, 'plugins lose their helpers, ruTorrent itself still works');
    }

    public function testAGoodConfiguredPHPPasses()
    {
        $this->fresh();
        list(, $line) = $this->run_check(PHP_BINARY);
        $this->assertTrue(strpos($line, '[OK  ]') === 0, 'the PHP running the suite passes: ' . $line);
        $this->assertTrue(strpos($line, PHP_BINARY . ' is PHP ' . PHP_VERSION) !== false, 'and is named');
    }

    public function testTheConfiguredPathWinsOverPath()
    {
        $this->fresh();
        // The php in PATH is the suite's own; the configured one is old.
        list(, $line) = $this->run_check($this->tree . '/bin/php', dirname(PHP_BINARY));
        $this->assertTrue(strpos($line, '[WARN]') === 0, "\$pathToExternals['php'] is the one checked: " . $line);
    }

    public function testAnOldPHPInPathIsReported()
    {
        $this->fresh();
        list(, $line) = $this->run_check('', $this->tree . '/bin');
        $this->assertTrue(strpos($line, '[WARN]') === 0, 'with nothing configured, PATH decides: ' . $line);
        $this->assertTrue(strpos($line, $this->tree . '/bin/php is PHP 7.0.33') !== false, 'and it is named');
    }

    public function testAMissingConfiguredPHPIsReported()
    {
        $this->fresh();
        $missing = $this->tree . '/bin/no-such-php';
        list(, $line) = $this->run_check($missing);
        $this->assertTrue(strpos($line, '[WARN]') === 0, 'a configured path that is not there: ' . $line);
        $this->assertTrue(strpos($line, $missing) !== false, 'is named');
    }

    public function testAPHPThatDoesNotRunIsReported()
    {
        $this->fresh();
        list(, $line) = $this->run_check($this->tree . '/bin/php', null, 'none');
        $this->assertTrue(strpos($line, '[WARN]') === 0, 'no version is a warning: ' . $line);
        $this->assertTrue(strpos($line, $this->tree . '/bin/php') !== false, 'naming it');
    }

    // Runs the checker and answers its exit code and its "program: php" line.
    // The reporter of #3660 had this: PHP 8.3 first in the shell's PATH, and
    // PHP 7.0 in rTorrent's.
    public function testRtorrentsPHPIsReportedBesideTheShellsWhenTheyDiffer()
    {
        $this->fresh();
        $php = $this->tree . '/bin/php';
        list($output, $bodies) = $this->withRtorrent(CliPHPRtorrentResponder::answer('/usr/bin/php', '7.0.33'), function ($scgi) {
            return($this->run_check('', $this->tree . '/bin', '8.3.38', $scgi));
        });
        list(, $line, $all) = $output;
        $this->assertTrue(strpos($line, '[OK  ]') === 0, 'the shell\'s PHP passes: ' . $line);
        $rtorrent = $this->line($all, 'php for rTorrent');
        $this->assertTrue(strpos($rtorrent, '[WARN]') === 0, 'rTorrent\'s does not: ' . $rtorrent);
        $this->assertTrue(
            strpos($rtorrent, 'rTorrent finds /usr/bin/php (PHP 7.0.33); this shell finds ' . $php . ' (PHP 8.3.38)') !== false,
            'and both are named, which is the diagnosis',
        );
        $this->assertTrue(strpos($rtorrent, '7.4 or newer') !== false, 'with what is needed');
        $asked = implode("\n", $bodies);
        $this->assertTrue(
            strpos($asked, '<string>sh</string></value></param><param><value><string>php</string>') !== false,
            'rTorrent is asked about the php the helpers name, not the shell\'s path for it',
        );
    }

    public function testAgreeingAnswersAreReportedOnce()
    {
        $this->fresh();
        $php = $this->tree . '/bin/php';
        list($output) = $this->withRtorrent(CliPHPRtorrentResponder::answer($php, '8.3.38'), function ($scgi) use ($php) {
            return($this->run_check($php, null, '8.3.38', $scgi));
        });
        $rtorrent = $this->line($output[2], 'php for rTorrent');
        $this->assertTrue(strpos($rtorrent, '[OK  ]') === 0, 'rTorrent\'s PHP passes: ' . $rtorrent);
        $this->assertTrue(strpos($rtorrent, 'this shell') === false, 'and is not compared with itself');
    }

    public function testARtorrentThatCannotRunItsPHPIsReported()
    {
        $this->fresh();
        $php = '/home/someone/bin/php8.3';
        list($output) = $this->withRtorrent("cliphp-path=" . $php . "\ncliphp-state=missing\n", function ($scgi) use ($php) {
            return($this->run_check($php, null, null, $scgi, false));
        });
        $rtorrent = $this->line($output[2], 'php for rTorrent');
        $this->assertTrue(strpos($rtorrent, '[WARN]') === 0, 'a PHP the rTorrent user may not run: ' . $rtorrent);
        $this->assertTrue(strpos($rtorrent, $php . ' (not an executable file for it)') !== false, 'is named');
    }

    // The runner calls no setUp(): each test starts from here, in the TMPDIR
    // the runner gives this file and removes after it.
    private function fresh()
    {
        $this->tree = sys_get_temp_dir() . '/envcheck-' . uniqid('', true);
        mkdir($this->tree);
        mkdir($this->tree . '/conf');
        mkdir($this->tree . '/bin');
        copy(__DIR__ . '/../../env_check.php', $this->tree . '/env_check.php');
        symlink(realpath(__DIR__ . '/../../php'), $this->tree . '/php');
        copy(__DIR__ . '/../fixtures/cli-php/php', $this->tree . '/bin/php');
        chmod($this->tree . '/bin/php', 0755);
    }

    private function withRtorrent($probe, $check)
    {
        $daemon = new FakeRtorrentDaemon(
            new CliPHPRtorrentResponder($probe),
            $this->tree . '/calls.log',
            false,
            [__DIR__ . '/CliPHPRtorrentResponder.php'],
        );
        try {
            $output = $check(['127.0.0.1', $daemon->port()]);
            return([$output, $daemon->bodies()]);
        } finally {
            $daemon->stop();
        }
    }

    private function line($output, $label)
    {
        $lines = preg_grep('/\] ' . preg_quote($label, '/') . ' /', $output);
        $this->assertEquals(1, count($lines), 'one line says ' . $label . ': ' . implode("\n", $output));
        return(ltrim((string) reset($lines)));
    }

    // Runs the checker and answers its exit code, its "program: php" line and
    // all of its output. $scgi is array(host, port) of an rTorrent to ask.
    private function run_check($configured, $path = null, $version = null, $scgi = null, $phpLine = true)
    {
        file_put_contents($this->tree . '/conf/config.php', "<?php\n"
            . ($scgi === null
                ? "\$scgi_host = 'unix://' . __DIR__ . '/no-such-socket';\n\$scgi_port = 0;\n"
                : "\$scgi_host = " . var_export($scgi[0], true) . ";\n\$scgi_port = " . (int) $scgi[1] . ";\n")
            . "\$XMLRPCMountPoint = '/RPC2';\n"
            . "\$pathToExternals = ['php' => " . var_export($configured, true) . "];\n");
        $env = 'PATH=' . escapeshellarg(($path === null ? '' : $path . ':') . '/usr/bin:/bin')
            . ($version === null ? '' : ' FAKE_PHP_VERSION=' . escapeshellarg($version));
        $output = [];
        exec('env ' . $env . ' ' . escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg($this->tree . '/env_check.php') . ' 2>&1', $output, $code);
        $line = $phpLine ? $this->line($output, 'program: php') : '';
        return([$code, $line, $output]);
    }
}

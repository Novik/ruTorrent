<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/../../php/utility/cliphp.php');

/**
 * Plugin helper scripts run under the command-line PHP that
 * Utility::getPHP() names, not under the PHP serving the request, and that
 * binary can be older than the code it is handed. CliPHP finds out which
 * version it is. These run it against tests/fixtures/cli-php/php, a shell
 * script that answers as whichever version FAKE_PHP_VERSION names, and
 * against the PHP running the suite.
 */
class CliPHPTest extends TestCase
{
    private $dir;
    private $savedPath;

    public function testAnOldPHPIsRefusedNamingItsPathAndVersion()
    {
        $this->fresh();
        $php = $this->fake('php');
        $result = CliPHP::inspect($php);
        $this->assertEquals(CliPHP::OLD, $result['state'], 'PHP 7.0 is too old');
        $this->assertEquals('7.0.33', $result['version'], 'the version it reported is kept');
        $this->assertEquals($php, $result['path'], 'and the path it was found at');
        $message = (string) CliPHP::describe($result);
        $this->assertTrue(strpos($message, 'PHP at ' . $php . ' is 7.0.33') !== false, 'the message names both: ' . $message);
        $this->assertTrue(strpos($message, '7.4 or newer') !== false, 'and the version needed');
        $this->assertTrue(strpos($message, "\$pathToExternals['php']") !== false, 'and the setting that fixes it');
    }

    public function testTheBoundaryIsSevenFour()
    {
        $this->fresh();
        $php = $this->fake('php');
        foreach (['5.6.40' => CliPHP::OLD, '7.3.33' => CliPHP::OLD, '7.4.0' => CliPHP::OK,
            '8.3.38' => CliPHP::OK, '10.0.0' => CliPHP::OK] as $version => $state) {
            putenv('FAKE_PHP_VERSION=' . $version);
            $result = CliPHP::inspect($php);
            $this->assertEquals($state, $result['state'], 'PHP ' . $version);
        }
        putenv('FAKE_PHP_VERSION=7.4.0');
        $this->assertEquals(null, CliPHP::describe(CliPHP::inspect($php)), 'nothing to say about 7.4');
    }

    public function testThePHPRunningTheSuiteIsAccepted()
    {
        $this->fresh();
        $result = CliPHP::inspect(PHP_BINARY);
        $this->assertEquals(CliPHP::OK, $result['state'], 'PHP ' . PHP_VERSION . ' at ' . PHP_BINARY);
        $this->assertEquals(PHP_VERSION, $result['version'], 'and its version is read');
        $this->assertEquals(null, CliPHP::describe($result), 'with nothing to report');
    }

    public function testAPHPThatDoesNotRunIsReported()
    {
        $this->fresh();
        $php = $this->fake('php');
        putenv('FAKE_PHP_VERSION=none');
        $result = CliPHP::inspect($php);
        $this->assertEquals(CliPHP::BROKEN, $result['state'], 'no version, so it cannot be used');
        $message = (string) CliPHP::describe($result);
        $this->assertTrue(strpos($message, $php) !== false, 'the message names it: ' . $message);
    }

    public function testAMissingOrNonExecutablePathIsReported()
    {
        $this->fresh();
        $missing = $this->dir . '/no-such-php';
        $result = CliPHP::inspect($missing);
        $this->assertEquals(CliPHP::MISSING, $result['state'], 'a configured path that is not there');
        $this->assertTrue(strpos((string) CliPHP::describe($result), $missing) !== false, 'is named');

        $plain = $this->dir . '/plain-php';
        copy(__DIR__ . '/../fixtures/cli-php/php', $plain);
        chmod($plain, 0644);
        $this->assertEquals(CliPHP::MISSING, CliPHP::inspect($plain)['state'], 'nor one without the execute bit');
    }

    public function testABareNameIsLookedUpInPath()
    {
        $this->fresh();
        mkdir($this->dir . '/bin');
        $php = $this->fake('bin/php');
        putenv('PATH=' . $this->dir . '/bin:' . $this->savedPath);
        $result = CliPHP::inspect('php');
        $this->assertEquals(CliPHP::OLD, $result['state'], 'the php PATH finds is the one checked');
        $this->assertEquals($php, $result['path'], 'and named');

        putenv('PATH=' . $this->dir . '/nowhere');
        $this->assertEquals(CliPHP::UNKNOWN, CliPHP::inspect('php')['state'], 'not on this PATH: left to the other checks');
        $this->assertEquals(null, CliPHP::describe(CliPHP::inspect('php')), 'and not refused here');
    }

    public function testTheConfiguredPathIsTheOneChecked()
    {
        $this->fresh();
        global $pathToExternals;
        $saved = $pathToExternals;
        $php = $this->fake('php');
        $pathToExternals = ['php' => $php];
        require_once(__DIR__ . '/../../php/utility/utility.php');
        $this->assertEquals(CliPHP::OLD, CliPHP::inspect(Utility::getPHP())['state'], "\$pathToExternals['php'] is honoured");
        $pathToExternals = $saved;
    }

    public function testTheVersionIsCachedPerBinary()
    {
        $this->fresh();
        $php = $this->fake('php');
        $calls = $this->dir . '/calls';
        $cache = $this->dir . '/cliphp.json';
        putenv('FAKE_PHP_CALLS=' . $calls);

        $first = CliPHP::inspect($php, $cache);
        $second = CliPHP::inspect($php, $cache);
        $this->assertEquals(CliPHP::OLD, $second['state'], 'the cached answer is the same answer');
        $this->assertEquals('7.0.33', $second['version'], 'with the same version');
        $this->assertEquals($first, $second, 'all of it');
        $this->assertEquals(1, $this->calls($calls), 'the binary ran once for two checks');

        // A replaced binary is a different binary: an upgrade is seen at once.
        putenv('FAKE_PHP_VERSION=8.3.38');
        file_put_contents($php, file_get_contents($php) . "\n");
        $this->assertEquals(CliPHP::OK, CliPHP::inspect($php, $cache)['state'], 'the upgrade is seen');
        $this->assertEquals(2, $this->calls($calls), 'because the changed file ran again');

        // A cache somebody else wrote, or one that is damaged, is not trusted
        // for more than what it can be checked against.
        file_put_contents($cache, '{not json');
        $this->assertEquals(CliPHP::OK, CliPHP::inspect($php, $cache)['state'], 'a damaged cache is ignored');
        $this->assertEquals(3, $this->calls($calls), 'and the binary asked again');
    }

    public function testAnUnknownStateIsNotCached()
    {
        $this->fresh();
        $cache = $this->dir . '/cliphp.json';
        CliPHP::inspect($this->dir . '/no-such-php', $cache);
        $this->assertTrue(!is_file($cache) || strpos(file_get_contents($cache), 'no-such-php') === false, 'a missing binary leaves nothing behind');
    }

    public function testTheProbeRtorrentRunsReportsWhatItsShellFinds()
    {
        $this->fresh();
        mkdir($this->dir . '/bin');
        $php = $this->fake('bin/php');
        putenv('PATH=' . $this->dir . '/bin:' . $this->savedPath);
        $result = CliPHP::parseProbe($this->shell('php'), 'php');
        $this->assertEquals(CliPHP::OLD, $result['state'], 'a bare name is what the shell\'s PATH finds');
        $this->assertEquals($php, $result['path'], 'named by where it was found');
        $this->assertEquals('7.0.33', $result['version'], 'with its version');
        $this->assertEquals('rtorrent', $result['via'], 'and said to be rTorrent\'s');
        $message = (string) CliPHP::describe($result);
        $this->assertTrue(strpos($message, 'PHP at ' . $php . ', the php rTorrent runs, is 7.0.33') !== false, 'which the message says: ' . $message);

        putenv('FAKE_PHP_VERSION=8.3.38');
        $this->assertEquals(CliPHP::OK, CliPHP::parseProbe($this->shell($php), $php)['state'], 'a path is run as given');

        putenv('FAKE_PHP_VERSION=none');
        $this->assertEquals(CliPHP::BROKEN, CliPHP::parseProbe($this->shell($php), $php)['state'], 'one that does not run');
        putenv('FAKE_PHP_VERSION');

        chmod($php, 0644);
        $result = CliPHP::parseProbe($this->shell($php), $php);
        $this->assertEquals(CliPHP::MISSING, $result['state'], 'one it may not execute');
        $this->assertTrue(strpos((string) CliPHP::describe($result), $php . ' is not an executable file for the rTorrent user') !== false, 'is named');

        putenv('PATH=' . $this->dir . '/nowhere');
        $result = CliPHP::parseProbe($this->shell('php'), 'php');
        $this->assertEquals(CliPHP::MISSING, $result['state'], 'and a PATH without php is definite: the helper would not start');
        $this->assertTrue(strpos((string) CliPHP::describe($result), 'rTorrent finds no php in its PATH') !== false, 'and said so');
    }

    public function testAnAnswerThatIsNoProbeAnswerConcludesNothing()
    {
        $this->fresh();
        foreach ([null, '', "1000\n1000 1001\n/home/rtorrent\n"] as $output) {
            $result = CliPHP::parseProbe($output, 'php');
            $this->assertEquals(CliPHP::UNKNOWN, $result['state'], 'unknown: ' . var_export($output, true));
            $this->assertEquals(null, CliPHP::describe($result), 'and nothing refused');
        }
    }

    public function testRtorrentsAnswerIsCachedPerInstanceAndBinary()
    {
        $this->fresh();
        $php = $this->fake('php');
        $cache = $this->dir . '/cliphp.json';
        $runs = 0;
        $run = function ($script, $name) use (&$runs) {
            $runs++;
            return($this->shell($name, $script));
        };
        $first = CliPHP::inspectThroughRtorrent($php, $run, $cache, 'one');
        $this->assertEquals(CliPHP::OLD, $first['state'], 'rTorrent\'s answer');
        $this->assertEquals($first, CliPHP::inspectThroughRtorrent($php, $run, $cache, 'one'), 'is kept');
        $this->assertEquals(1, $runs, 'so rTorrent is asked once');

        CliPHP::inspectThroughRtorrent($php, $run, $cache, 'two');
        $this->assertEquals(2, $runs, 'a restarted rTorrent, whose PATH may differ, is asked again');

        putenv('FAKE_PHP_VERSION=8.3.38');
        file_put_contents($php, file_get_contents($php) . "\n");
        $this->assertEquals(CliPHP::OK, CliPHP::inspectThroughRtorrent($php, $run, $cache, 'two')['state'], 'a replaced binary');
        $this->assertEquals(3, $runs, 'is asked about again');

        // A path this host cannot stat is kept for CliPHP::TTL seconds.
        $gone = $this->dir . '/not-here/php';
        $missing = function ($script, $name) use (&$runs) {
            $runs++;
            return("cliphp-path=" . $name . "\ncliphp-state=missing\n");
        };
        CliPHP::inspectThroughRtorrent($gone, $missing, $cache, 'two');
        CliPHP::inspectThroughRtorrent($gone, $missing, $cache, 'two');
        $this->assertEquals(4, $runs, 'an answer about it is kept');
        $data = json_decode(file_get_contents($cache), true);
        foreach ($data as $id => $entry) {
            $data[$id]['time'] = $entry['time'] - CliPHP::TTL - 1;
        }
        file_put_contents($cache, json_encode($data));
        CliPHP::inspectThroughRtorrent($gone, $missing, $cache, 'two');
        $this->assertEquals(5, $runs, 'until it is older than the TTL');

        $none = function ($script, $name) use (&$runs) {
            $runs++;
            return(null);
        };
        CliPHP::inspectThroughRtorrent('php', $none, $cache, 'two');
        CliPHP::inspectThroughRtorrent('php', $none, $cache, 'two');
        $this->assertEquals(7, $runs, 'no answer is not kept');
    }

    public function testARemoteRtorrentsAnswerIsKeptForTheTTLOnly()
    {
        $this->fresh();
        // The file here at that path is not the one a remote rTorrent found.
        $php = $this->fake('php');
        $cache = $this->dir . '/cliphp.json';
        $runs = 0;
        $run = function ($script, $name) use (&$runs) {
            $runs++;
            return($this->shell($name, $script));
        };
        CliPHP::inspectThroughRtorrent($php, $run, $cache, '0', false);
        file_put_contents($php, file_get_contents($php) . "\n");
        CliPHP::inspectThroughRtorrent($php, $run, $cache, '0', false);
        $this->assertEquals(1, $runs, 'a change to the local file says nothing about rTorrent\'s');
        $data = json_decode(file_get_contents($cache), true);
        foreach ($data as $id => $entry) {
            $data[$id]['time'] = $entry['time'] - CliPHP::TTL - 1;
        }
        file_put_contents($cache, json_encode($data));
        CliPHP::inspectThroughRtorrent($php, $run, $cache, '0', false);
        $this->assertEquals(2, $runs, 'the TTL does');
    }

    // The runner calls no setUp(): each test starts from here. Its files are
    // in the TMPDIR the runner gives this file and removes after it.
    private function fresh()
    {
        $this->dir = sys_get_temp_dir() . '/cliphp-' . uniqid('', true);
        mkdir($this->dir);
        if ($this->savedPath === null) {
            $this->savedPath = getenv('PATH');
        }
        putenv('PATH=' . $this->savedPath);
        putenv('FAKE_PHP_VERSION');
        putenv('FAKE_PHP_CALLS');
    }

    // What CliPHP::PROBE_SCRIPT prints when a shell runs it for $php.
    private function shell($php, $script = CliPHP::PROBE_SCRIPT)
    {
        return(shell_exec('/bin/sh -c ' . escapeshellarg($script) . ' sh ' . escapeshellarg($php)));
    }

    private function fake($name)
    {
        $path = $this->dir . '/' . $name;
        copy(__DIR__ . '/../fixtures/cli-php/php', $path);
        chmod($path, 0755);
        return($path);
    }

    private function calls($file)
    {
        return(is_file($file) ? count(file($file)) : 0);
    }
}

<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/GetpluginsHarness.php');
require_once(__DIR__ . '/CliPHPRtorrentResponder.php');

/**
 * What php/getplugins.php does with a plugin whose helper scripts run under
 * a command-line PHP too old to parse them.
 *
 * With rTorrent linked, the helpers are started by rTorrent, so the PHP that
 * counts is the one rTorrent's shell finds: the fake daemon answers the probe
 * for it. The PHP the web server's PATH finds is
 * tests/fixtures/cli-php/php, which answers as whichever version
 * FAKE_PHP_VERSION names, and must not decide.
 */
class GetpluginsCliPHPTest extends TestCase
{
    public function testAnOldPHPInRtorrentsPathIsRefusedThoughTheWebOneIsCurrent()
    {
        $output = $this->runWith('8.3.38', CliPHPRtorrentResponder::answer('/usr/bin/php', '7.0.33'));
        foreach (['create', 'autotools', 'datadir', 'erasedata'] as $plugin) {
            $this->assertTrue(
                strpos($output, "noty('" . $plugin . ": '+theUILang.cliPHPUnusableError+' ('+\"rTorrent: /usr/bin/php is 7.0.33\"+').','error');") !== false,
                $plugin . ' names the PHP rTorrent runs',
            );
            $this->assertTrue(self::disabled($output, $plugin), 'and is disabled: ' . $plugin);
        }
        // _task runs any program; only its end-of-task notice is a PHP script,
        // so it and the plugins built on it keep working without one.
        foreach (['ratio', 'loginmgr', '_task'] as $plugin) {
            $this->assertTrue(
                strpos($output, "noty('" . $plugin . ": '+theUILang.cliPHPUnusableWarning+' ('+\"rTorrent: /usr/bin/php is 7.0.33\"+').','error');") !== false,
                'a plugin that only loses a feature is warned about: ' . $plugin,
            );
            $this->assertTrue(!self::disabled($output, $plugin), 'and still starts: ' . $plugin);
        }
        $this->assertTrue(!self::disabled($output, 'mediainfo'), 'as does a plugin that needs _task and no PHP');
    }

    public function testACurrentPHPInRtorrentsPathIsAcceptedThoughTheWebOneIsOld()
    {
        $output = $this->runWith('7.0.33', CliPHPRtorrentResponder::answer('/opt/php/bin/php', '8.3.38'));
        $this->assertTrue(strpos($output, 'cliPHPUnusable') === false, 'the web server\'s PHP runs no helper here');
        $this->assertTrue(
            strpos($output, "rTorrentExternalNotFoundError+' ('+'php'") === false,
            'and the PHP rTorrent found is not reported missing as well',
        );
    }

    public function testAPHPRtorrentCannotRunIsNamed()
    {
        $php = '/home/someone/bin/php8.3';
        $output = $this->runWith('8.3.38', "cliphp-path=" . $php . "\ncliphp-state=missing\n");
        $this->assertTrue(
            strpos($output, "noty('create: '+theUILang.cliPHPUnusableError+' ('+\"rTorrent: " . $php . " is not an executable file\"+').','error');") !== false,
            'a PHP the rTorrent user may not run is named: ' . self::notices($output),
        );
        $this->assertTrue(
            strpos($output, "rTorrentExternalNotFoundError+' ('+'php'") === false,
            'once, not again as a missing program',
        );

        $output = $this->runWith('8.3.38', "cliphp-path=\ncliphp-state=missing\n");
        $this->assertTrue(
            strpos($output, "noty('create: '+theUILang.cliPHPUnusableError+' ('+\"rTorrent: no php in its PATH\"+').','error');") !== false,
            'and so is a PATH without one: ' . self::notices($output),
        );

        $output = $this->runWith('8.3.38', "cliphp-path=/usr/bin/php\ncliphp-rc=126\ncliphp-version=\n");
        $this->assertTrue(
            strpos($output, "noty('create: '+theUILang.cliPHPUnusableError+' ('+\"rTorrent: /usr/bin/php did not run\"+').','error');") !== false,
            'and one that does not run: ' . self::notices($output),
        );
    }

    public function testARtorrentThatCannotSayRefusesNothing()
    {
        // The responder's execute.capture answer is no probe answer.
        $output = $this->runWith('7.0.33', null);
        $this->assertTrue(strpos($output, 'cliPHPUnusable') === false, 'nothing is concluded from the web server\'s PHP');
    }

    public function testWithoutRtorrentTheWebServersPHPDecides()
    {
        $harness = new GetpluginsHarness('cliphp-nort');
        $bin = self::fakeBin($harness);
        $path = getenv('PATH');
        putenv('PATH=' . $bin . ':' . $path);
        putenv('FAKE_PHP_VERSION=7.0.33');
        try {
            $output = $harness->run(['RU_TEMP_DIRECTORY' => $harness->directory('temp', 0700)]);
        } finally {
            putenv('PATH=' . $path);
            putenv('FAKE_PHP_VERSION');
            $harness->release();
        }
        $this->assertTrue(
            strpos($output, "theUILang.cliPHPUnusableWarning+' ('+\"" . $bin . "/php is 7.0.33\"+')") !== false,
            'tasks then run as the web user, under its PHP: ' . self::notices($output),
        );
    }

    // Whether the output sets $plugin up disabled: plugin.disable() straight
    // after its rPlugin, whose arguments are quoted strings and numbers.
    private static function disabled($output, $plugin)
    {
        return((bool) preg_match('/new rPlugin\(\s*\'' . preg_quote($plugin, '/')
            . '\'(?:[^()\']|\'[^\']*\')*\);\s*plugin\.disable\(\);/', $output));
    }

    private static function notices($output)
    {
        preg_match_all('/noty\([^;]*;/', $output, $found);
        return(implode("\n", $found[0]));
    }

    // The fake php, and a pgrep for _task, which not every test image has.
    private static function fakeBin($harness)
    {
        $bin = $harness->directory('bin', 0755);
        copy(__DIR__ . '/../fixtures/cli-php/php', $bin . '/php');
        chmod($bin . '/php', 0755);
        file_put_contents($bin . '/pgrep', "#!/bin/sh\nexit 1\n");
        chmod($bin . '/pgrep', 0755);
        return($bin);
    }

    private function runWith($webVersion, $probe)
    {
        $harness = new GetpluginsHarness('cliphp');
        $bin = self::fakeBin($harness);
        $harness->withResponder(
            new CliPHPRtorrentResponder($probe, getmyuid(), (string) getmygid()),
            __DIR__ . '/CliPHPRtorrentResponder.php',
        );
        $path = getenv('PATH');
        putenv('PATH=' . $bin . ':' . $path);
        putenv('FAKE_PHP_VERSION=' . $webVersion);
        try {
            $output = $harness->run(['RU_TEMP_DIRECTORY' => $harness->directory('temp', 0700)]);
        } finally {
            putenv('PATH=' . $path);
            putenv('FAKE_PHP_VERSION');
            $harness->release();
        }
        return($output);
    }
}

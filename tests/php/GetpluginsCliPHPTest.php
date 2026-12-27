<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/GetpluginsHarness.php');

/**
 * What php/getplugins.php does with a plugin whose helper scripts run under
 * a command-line PHP too old to parse them. The PHP found in PATH here is
 * tests/fixtures/cli-php/php, which answers as whichever version
 * FAKE_PHP_VERSION names.
 */
class GetpluginsCliPHPTest extends TestCase
{
    public function testAPluginNeedingAnOldPHPIsNotStartedAndSaysWhy()
    {
        list($output, $php) = $this->runWith('7.0.33');
        foreach (['create', 'autotools', 'datadir', 'erasedata'] as $plugin) {
            $this->assertTrue(
                strpos($output, "noty('" . $plugin . ": '+theUILang.cliPHPUnusableError+' ('+\"" . $php . " is 7.0.33\"+').','error');") !== false,
                $plugin . ' says which PHP it cannot use',
            );
            $this->assertTrue(
                self::disabled($output, $plugin),
                'and is disabled: ' . $plugin,
            );
        }
        // _task runs any program; only its end-of-task notice is a PHP script,
        // so it and the plugins built on it keep working without one.
        foreach (['ratio', 'loginmgr', '_task'] as $plugin) {
            $this->assertTrue(
                strpos($output, "noty('" . $plugin . ": '+theUILang.cliPHPUnusableWarning+' ('+\"" . $php . " is 7.0.33\"+').','error');") !== false,
                'a plugin that only loses a feature is warned about: ' . $plugin,
            );
            $this->assertTrue(!self::disabled($output, $plugin), 'and still starts: ' . $plugin);
        }
        $this->assertTrue(!self::disabled($output, 'mediainfo'), 'as does a plugin that needs _task and no PHP');
    }

    public function testAPHPThatDoesNotRunIsNamedToo()
    {
        list($output, $php) = $this->runWith('none');
        $this->assertTrue(
            strpos($output, "noty('create: '+theUILang.cliPHPUnusableError+' ('+\"" . $php . " did not run\"+').','error');") !== false,
            'a PHP without a version is named',
        );
    }

    public function testACurrentPHPChangesNothing()
    {
        foreach (['7.4.0', '8.3.38'] as $version) {
            list($output) = $this->runWith($version);
            $this->assertTrue(strpos($output, 'cliPHPUnusable') === false, 'PHP ' . $version . ' is not reported');
        }
    }

    // Whether the output sets $plugin up disabled: plugin.disable() straight
    // after its rPlugin, whose arguments are quoted strings and numbers.
    private static function disabled($output, $plugin)
    {
        return((bool) preg_match('/new rPlugin\(\s*\'' . preg_quote($plugin, '/')
            . '\'(?:[^()\']|\'[^\']*\')*\);\s*plugin\.disable\(\);/', $output));
    }

    private function runWith($version)
    {
        $harness = new GetpluginsHarness('cliphp');
        $bin = $harness->directory('bin', 0755);
        copy(__DIR__ . '/../fixtures/cli-php/php', $bin . '/php');
        chmod($bin . '/php', 0755);
        // _task also needs pgrep, which not every test image has.
        file_put_contents($bin . '/pgrep', "#!/bin/sh\nexit 1\n");
        chmod($bin . '/pgrep', 0755);
        $harness->withRtorrent(getmyuid(), (string) getmygid());
        $path = getenv('PATH');
        putenv('PATH=' . $bin . ':' . $path);
        putenv('FAKE_PHP_VERSION=' . $version);
        try {
            $output = $harness->run(['RU_TEMP_DIRECTORY' => $harness->directory('temp', 0700)]);
        } finally {
            putenv('PATH=' . $path);
            putenv('FAKE_PHP_VERSION');
            $harness->release();
        }
        return([$output, $bin . '/php']);
    }
}

<?php

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../php/GetpluginsHarness.php');
require_once(__DIR__ . '/../../php/TestHttpServer.php');

class RetrackersFormTest extends TestCase
{
    // retrackers.dat of a profile that has switched the setting on.
    private const SWITCHED_ON = 'O:11:"rRetrackers":2:{s:8:"suppress";i:1;s:10:"tosuppress";a:1:{i:0;s:5:"test.";}}';

    private $profile;
    private $server;

    public function setUp()
    {
        $this->profile = new GetpluginsHarness('retrackers-form');
        $plugin = dirname(__DIR__, 3) . '/plugins/retrackers';
        $router = $this->profile->path('router.php');
        // No daemon answers this socket, so applying the setting fails.
        file_put_contents($router, '<?php $_ENV["RU_PROFILE_PATH"] = __DIR__ . "/profile"; '
            . '$_ENV["RU_SCGI_HOST"] = "unix://" . __DIR__ . "/no-daemon.sock"; $_ENV["RU_SCGI_PORT"] = 0; '
            . 'chdir(' . var_export($plugin, true) . '); '
            . 'if ($_SERVER["REQUEST_URI"] === "/action") { require "action.php"; return; } '
            . 'require "retrackers.php"; $settings = rRetrackers::load(); '
            . 'if ($_SERVER["REQUEST_METHOD"] === "POST") { header("X-Retrackers-Save-Result: " . json_encode($settings->set())); } '
            . 'echo $settings->get();');
        $this->server = TestHttpServer::start($this->profile->path(), [], [], $router);
    }

    public function tearDown()
    {
        if ($this->server !== null) {
            $this->server->close();
        }
        $this->profile->release();
    }

    public function testAnOlderFormKeepsTheSuppressionSettingAndItsOwnMeaning()
    {
        $this->submit('dont_private=1&add_begin=1&suppress=1&tosuppress=first%2Bpattern&tosuppress=second%3Dpattern&tosuppress=raw=value');
        $this->submit('tracker=http://fixture.invalid/a?x=y&tracker=&tracker=http%3A%2F%2Ffixture.invalid%2Fb%3Fx%3Dy'
            . '&todelete=raw=tail&todelete=encoded%3Dvalue');
        $settings = $this->settings();

        $this->assertTrue($settings['addToBegin'] === 0, 'An omitted add_begin is 0, as it was.');
        $this->assertTrue($settings['dontAddPrivate'] === 0, 'An omitted dont_private is 0, as it was.');
        $this->assertEquals([['http://fixture.invalid/a?x'], ['http://fixture.invalid/b?x=y']], $settings['list']);
        $this->assertEquals(['raw', 'encoded=value'], $settings['todelete']);
        $this->assertEquals(1, $settings['suppress']);
        $this->assertEquals(['first+pattern', 'second=pattern', 'raw'], $settings['tosuppress'], 'Patterns are read as the other lists are.');
    }

    public function testTheSettingStaysUnsetUntilFirstSwitchedOn()
    {
        @unlink($this->profile->path('profile/settings/retrackers.dat'));
        $this->submit('suppress=0&tosuppress=kept');
        $this->assertTrue($this->settings()['suppress'] === null, 'Off before the first On has nothing to undo.');
        $this->assertEquals(['kept'], $this->settings()['tosuppress']);
        $this->submit('suppress=1&tosuppress=kept');
        $this->assertTrue($this->settings()['suppress'] === 1);
        $this->submit('suppress=0&tosuppress=kept');
        $this->assertTrue($this->settings()['suppress'] === 0, 'Off after On is remembered.');
        $limit = str_repeat('&tosuppress=' . str_repeat('x', 256), 64);
        $this->submit('suppress=1' . $limit);
        $this->assertTrue(count($this->settings()['tosuppress']) === 64, '64 patterns of 256 bytes are accepted.');
    }

    public function testInvalidSuppressionFormExplainsTheErrorAndKeepsTheSettings()
    {
        $this->submit('add_begin=1&tracker=http://fixture.invalid/old&suppress=1&tosuppress=old');
        $previous = $this->settings();
        foreach ([
            'suppress=1' . str_repeat('&tosuppress=fragment', 65),
            'suppress=1&tosuppress=' . str_repeat('x', 257),
            'suppress=1&tosuppress=bad%01value',
            'suppress=2&tosuppress=value',
            'suppress=1&tosuppress=',
        ] as $invalid) {
            $response = $this->submit($invalid . '&add_begin=0&tracker=http://fixture.invalid/new&todelete=old', '/action');
            $this->assertTrue(strpos($response, 'theUILang.retrackersSuppressInvalid') !== false, 'The action reports validation separately.');
            $this->assertTrue(strpos($response, 'theUILang.retrackersSuppressFailed') === false, 'The generic startup error is reserved for other failures.');
            $this->assertEquals($previous, $this->settings(), 'The invalid form leaves the saved settings intact.');
        }
    }

    public function testTheActionSavesAndReportsASettingItCouldNotApply()
    {
        @unlink($this->profile->path('profile/settings/retrackers.dat'));
        $response = $this->submit('suppress=1&tosuppress=saved', '/action');
        $this->assertTrue(strpos($response, 'thePlugins.get("retrackers").showError("theUILang.retrackersSuppressFailed");') !== false);
        $this->assertEquals(['saved'], $this->settings()['tosuppress'], 'The form is saved first.');
        $this->assertTrue(preg_match('/^theWebUI\.retrackers = \{.*"suppress":1,/', $response) === 1, 'The page gets what was saved.');
    }

    public function testTheActionNeedsTheSuppressionLock()
    {
        $this->submit('suppress=1&tosuppress=before');
        $lock = $this->profile->path('profile/settings/retrackers-suppression.lock');
        @unlink($lock);
        mkdir($lock);
        try {
            $response = $this->submit('suppress=1&tosuppress=after', '/action');
        } finally {
            rmdir($lock);
        }
        $this->assertTrue(strpos($response, 'thePlugins.get("retrackers").showError("theUILang.retrackersSuppressFailed");') !== false);
        $this->assertEquals(['before'], $this->settings()['tosuppress'], 'Nothing is saved without the lock.');
    }

    public function testTheActionSaysWhenReloadWorkersKeepTheLock()
    {
        $this->submit('suppress=1&tosuppress=before');
        $path = $this->profile->path('profile/settings/retrackers-suppression.lock');
        touch($path);
        $lock = fopen($path, 'r');
        $this->assertTrue(flock($lock, LOCK_SH));
        try {
            $response = $this->submit('suppress=1&tosuppress=after', '/action');
        } finally {
            fclose($lock);
        }
        $this->assertTrue(strpos($response, 'thePlugins.get("retrackers").showError("theUILang.retrackersSuppressBusy");') !== false);
        $this->assertTrue(strpos($response, 'retrackersSuppressFailed') === false);
        $this->assertEquals(['before'], $this->settings()['tosuppress'], 'Nothing is saved while workers hold the lock.');
        $this->assertTrue(preg_match('/^theWebUI\.retrackers = \{.*"tosuppress":\["before"\]/', $response) === 1, 'The page gets what is stored.');
    }

    public function testAFailedStoreIsReported()
    {
        $this->submit('suppress=1&tosuppress=before');
        $settings = $this->profile->path('profile/settings');
        chmod($settings, 0500);
        try {
            $response = TestHttpServer::rawPost($this->server->port(), '/form', 'suppress=1&tosuppress=after', 'application/x-www-form-urlencoded');
        } finally {
            chmod($settings, 0700);
        }
        $this->assertEquals('"retrackersSuppressFailed"', $response['headers']['x-retrackers-save-result'] ?? '');
        $this->assertEquals(['before'], $this->settings()['tosuppress'], 'The profile keeps what was saved.');
    }

    public function testGetpluginsDefersTheStartupNoticeAndLoadsThePluginLanguage()
    {
        // A directory at the lock path makes startup stop before applying settings.
        $bootstrap = new GetpluginsHarness('retrackers-startup');
        try {
            $bootstrap->directory('profile/settings/retrackers-suppression.lock', 0700);
            file_put_contents($bootstrap->path('profile/settings/retrackers.dat'), self::SWITCHED_ON);
            $bootstrap->withRtorrent();
            $output = $bootstrap->run(['RU_TEMP_DIRECTORY' => $bootstrap->directory('temp', 0700)]);
            $notice = strpos($output, 'thePlugins.get("retrackers").showError("theUILang.retrackersSuppressFailed");');
            $this->assertTrue($notice !== false, 'The startup passes the language key to the plugin’s deferred error handler.');
            $this->assertTrue(strpos($output, 'noty(theUILang.retrackersSuppressFailed') === false, 'The reload failure has no immediate notification.');
            $this->assertTrue(preg_match(
                '/new rPlugin\(\s*[\x22\x27]retrackers[\x22\x27][^;]*;(?:(?!new rPlugin\().)*?plugin\.loadLang\(\)/s',
                $output,
            ) === 1, 'The plugin still starts loading its language.');
        } finally {
            $bootstrap->release();
        }
    }

    public function testStartupWithTheSettingNeverSwitchedOnHasNothingToApply()
    {
        $bootstrap = new GetpluginsHarness('retrackers-unused');
        try {
            $bootstrap->directory('profile/settings/retrackers-suppression.lock', 0700);
            $bootstrap->withRtorrent();
            $output = $bootstrap->run(['RU_TEMP_DIRECTORY' => $bootstrap->directory('temp', 0700)]);
            $this->assertTrue(preg_match('/theWebUI\.retrackers\s*=\s*\{/', $output) === 1, 'The plugin started.');
            $this->assertTrue(strpos($output, 'showError("theUILang.retrackersSuppress') === false, 'Without the setting the lock is not needed.');
        } finally {
            $bootstrap->release();
        }
    }

    public function testPluginDeclaresEachPhpFileItsDaemonWorkerLoads()
    {
        $info = file_get_contents(dirname(__DIR__, 3) . '/plugins/retrackers/plugin.info');
        preg_match('/^rtorrent\.php\.error:\s*(.*)$/m', $info, $found);
        $files = explode(',', $found[1] ?? '');
        $this->assertEquals(['update.php', 'retrackers.php', 'suppression.php'], $files);
    }

    private function submit($body, $path = '/form')
    {
        $response = TestHttpServer::rawPost($this->server->port(), $path, $body, 'application/x-www-form-urlencoded');
        $this->assertTrue(strpos($response['status'], ' 200 ') !== false, 'The form returned JavaScript.');
        if ($path === '/form') {
            $this->assertEquals('null', $response['headers']['x-retrackers-save-result'] ?? '', 'The form was saved.');
        }
        return $response['body'];
    }

    private function settings()
    {
        $response = TestHttpServer::rawGet($this->server->port(), '/form');
        return json_decode(substr(trim($response['body']), strlen('theWebUI.retrackers = '), -1), true, 512, JSON_THROW_ON_ERROR);
    }
}

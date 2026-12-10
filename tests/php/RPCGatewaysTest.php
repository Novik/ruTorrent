<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/TestTree.php');

/**
 * php/rpcgateways.php: which enabled plugins declare "plugin.gateway: yes",
 * and the notice php/getplugins.php gives when more than one does.
 *
 * Each case copies the production php/ and conf/ into a fresh tree beside a
 * plugins/ directory of fixtures, and runs both the registry and the real
 * getplugins.php against it in processes of their own, as a request would.
 * The registry has to agree with getplugins.php on every plugin, because
 * getplugins.php decides which gateway the page talks to.
 */
class RPCGatewaysTest extends TestCase
{
    // Every way plugins.ini can leave a plugin on or off, one plugin each.
    private const SECTIONS = <<<'INI'
[p_yes]
enabled = yes
[p_no]
enabled = no
[p_true]
enabled = true
[p_false]
enabled = false
[p_on]
enabled = on
[p_off]
enabled = off
[p_one]
enabled = 1
[p_zero]
enabled = 0
[p_ud]
enabled = user-defined
[p_ud_default_off]
enabled = user-defined
enabledByDefault = no
[p_ud_user_off]
enabled = user-defined
[p_ud_user_on]
enabled = user-defined
enabledByDefault = no
[p_unlaunchable]
enabled = user-defined
[p_no_version]
enabled = yes
[p_plain]
enabled = yes
[p_declared_no]
enabled = yes
INI;

    // [default] answers for p_unset, which has no section of its own.
    private const DEFAULTS = [
        'user-defined' => "[default]\nenabled = user-defined\n",
        'yes' => "[default]\nenabled = yes\n",
        'no' => "[default]\nenabled = no\n",
        'absent' => '',
    ];

    // What the user turned on and off from the UI, as plugins.dat holds it.
    private const LAUNCHED = ['p_ud_user_off' => false, 'p_ud_user_on' => true, 'p_unlaunchable' => false];

    private $tree = null;

    public function tearDown()
    {
        if ($this->tree !== null) {
            TestTree::remove($this->tree);
            $this->tree = null;
        }
    }

    public function testTheRegistryAgreesWithGetpluginsOnEveryEnabledValue()
    {
        foreach (self::DEFAULTS as $label => $defaults) {
            $this->build(self::DEFAULTS[$label] . self::SECTIONS);
            $this->launch(null, self::LAUNCHED);
            $loaded = array_values(array_intersect($this->loadedByGetplugins(null), $this->declared()));
            $registry = $this->registry(null);
            $this->assertEquals(
                $loaded,
                $registry,
                '[default] ' . $label . ': the registry lists the gateways getplugins.php loads, '
                    . json_encode($loaded) . ' and ' . json_encode($registry),
            );
            $expected = ['p_on', 'p_one', 'p_true', 'p_ud', 'p_ud_user_on', 'p_unlaunchable', 'p_yes'];
            if ($label !== 'no') {
                $expected[] = 'p_unset';
            }
            sort($expected);
            $this->assertEquals($expected, $registry, '[default] ' . $label . ': and they are these');
            $this->tearDown();
        }
    }

    public function testAUsersOwnPluginsIniIsTheOneRead()
    {
        $all = '';
        foreach ($this->declared() as $name) {
            $all .= '[' . $name . "]\nenabled = yes\n";
        }
        $this->build($all, ['alice' => self::DEFAULTS['user-defined'] . self::SECTIONS]);
        $this->launch('alice', self::LAUNCHED);
        foreach ([null, 'alice', 'bob'] as $user) {
            $loaded = array_values(array_intersect($this->loadedByGetplugins($user), $this->declared()));
            $registry = $this->registry($user);
            $this->assertEquals(
                $loaded,
                $registry,
                'user ' . var_export($user, true) . ': the registry lists the gateways getplugins.php loads, '
                    . json_encode($loaded) . ' and ' . json_encode($registry),
            );
        }
        $this->assertEquals(
            ['p_on', 'p_one', 'p_true', 'p_ud', 'p_ud_user_on', 'p_unlaunchable', 'p_unset', 'p_yes'],
            $this->registry('alice'),
            'alice gets her own plugins.ini and her own choices',
        );
        $this->assertEquals(
            array_values(array_diff($this->declared(), ['p_no_version'])),
            $this->registry('bob'),
            'bob, with no file of his own, gets the shared one',
        );
    }

    public function testExactlyOneGatewayIsActive()
    {
        $this->build("[gw_a]\nenabled = no\n[gw_b]\nenabled = no\n[gw_c]\nenabled = no\n", [], ['gw_a', 'gw_b', 'gw_c']);
        list($active, $error) = $this->active();
        $this->assertEquals(null, $active, 'none enabled: no gateway');
        $this->assertEquals('No RPC gateway plugin is enabled; enable exactly one in conf/plugins.ini.', $error, 'and the reason');
        $this->tearDown();

        $this->build("[gw_a]\nenabled = yes\n[gw_b]\nenabled = no\n[gw_c]\nenabled = no\n", [], ['gw_a', 'gw_b', 'gw_c']);
        list($active, $error) = $this->active();
        $this->assertEquals('gw_a', $active['name'] ?? null, 'one enabled: that one');
        $this->assertEquals(
            realpath($this->tree . '/plugins/gw_a/action.php'),
            realpath($active['action'] ?? ''),
            'with its action.php',
        );
        $this->assertEquals(null, $error, 'and no error');
        $this->tearDown();

        $this->build("[gw_a]\nenabled = yes\n[gw_b]\nenabled = yes\n[gw_c]\nenabled = no\n", [], ['gw_a', 'gw_b', 'gw_c']);
        list($active, $error) = $this->active();
        $this->assertEquals(null, $active, 'two enabled: no gateway');
        $this->assertEquals(
            'RPC gateway plugins gw_a and gw_b are both enabled; enable exactly one in conf/plugins.ini.',
            $error,
            'and the error names both',
        );
        $this->tearDown();

        $this->build("[gw_a]\nenabled = yes\n[gw_b]\nenabled = yes\n[gw_c]\nenabled = yes\n", [], ['gw_a', 'gw_b', 'gw_c']);
        list($active, $error) = $this->active();
        $this->assertEquals(null, $active, 'three enabled: no gateway');
        $this->assertEquals(
            'RPC gateway plugins gw_a, gw_b and gw_c are all enabled; enable exactly one in conf/plugins.ini.',
            $error,
            'and the error names all three',
        );
    }

    public function testThePageIsToldWhenMoreThanOneGatewayIsEnabled()
    {
        foreach ([
            [['gw_a', 'gw_b'], '/theWebUI\\.reportRPCGatewayConflict\\(\\["gw_a","gw_b"\\]\\)/',
                'RPC gateway plugins gw_a and gw_b are both enabled'],
            [['gw_a'], null, null],
            [[], null, null],
        ] as list($enabled, $call, $logged)) {
            $ini = '';
            foreach (['gw_a', 'gw_b'] as $name) {
                $ini .= '[' . $name . "]\nenabled = " . (in_array($name, $enabled, true) ? 'yes' : 'no') . "\n";
            }
            $this->build($ini, [], ['gw_a', 'gw_b']);
            $output = $this->getplugins(null);
            $what = count($enabled) . ' enabled';
            $this->assertTrue(strpos($output, 'theWebUI.systemInfo') !== false, $what . ': getplugins.php ran');
            $log = is_file($this->tree . '/errors.log') ? file_get_contents($this->tree . '/errors.log') : '';
            if ($call === null) {
                $this->assertTrue(strpos($output, 'reportRPCGatewayConflict') === false, $what . ': no notice');
                $this->assertTrue(strpos($log, 'RPC gateway') === false, $what . ': nothing logged');
            } else {
                $this->assertTrue(preg_match($call, $output) === 1, $what . ': the page is told, with the names');
                $this->assertTrue(strpos($log, $logged) !== false, $what . ': and the log says so');
            }
            $this->tearDown();
        }
    }

    /** The fixture plugins that declare "plugin.gateway: yes". */
    private function declared()
    {
        $names = ['p_yes', 'p_no', 'p_true', 'p_false', 'p_on', 'p_off', 'p_one', 'p_zero', 'p_ud',
            'p_ud_default_off', 'p_ud_user_off', 'p_ud_user_on', 'p_unlaunchable', 'p_no_version', 'p_unset'];
        sort($names);
        return $names;
    }

    private function build($pluginsIni, $userInis = [], $gateways = null)
    {
        $this->tree = sys_get_temp_dir() . '/rutorrent-rpc-gateways-' . uniqid('', true);
        $source = realpath(__DIR__ . '/../..');
        foreach (['php', 'conf'] as $directory) {
            $this->copy($source . '/' . $directory, $this->tree . '/' . $directory);
        }
        foreach (glob($this->tree . '/conf/users/*') ?: [] as $stale) {
            TestTree::remove($stale);
        }
        file_put_contents($this->tree . '/conf/plugins.ini', $pluginsIni);
        foreach ($userInis as $user => $ini) {
            mkdir($this->tree . '/conf/users/' . $user, 0700, true);
            file_put_contents($this->tree . '/conf/users/' . $user . '/plugins.ini', $ini);
        }
        mkdir($this->tree . '/profile', 0700, true);
        if ($gateways === null) {
            foreach ($this->declared() as $name) {
                $this->plugin($name, ($name === 'p_unlaunchable') ? "plugin.may_be_launched: 0\n" : '', $name !== 'p_no_version');
            }
            $this->plugin('p_plain', '', true, false);
            $this->plugin('p_declared_no', "plugin.gateway: no\n", true, false);
        } else {
            foreach ($gateways as $name) {
                $this->plugin($name, '', true);
            }
        }
    }

    private function plugin($name, $extra, $versioned, $gateway = true)
    {
        mkdir($this->tree . '/plugins/' . $name, 0700, true);
        file_put_contents($this->tree . '/plugins/' . $name . '/plugin.info', ($versioned ? "plugin.version: 1.0\n" : '')
            . "plugin.runlevel: 10\nrtorrent.need: 0\n" . ($gateway ? "plugin.gateway: yes\n" : '') . $extra);
        file_put_contents($this->tree . '/plugins/' . $name . '/action.php', "<?php\n");
    }

    private function copy($from, $to)
    {
        mkdir($to, 0700, true);
        foreach (scandir($from) as $entry) {
            if (($entry === '.') || ($entry === '..')) {
                continue;
            }
            if (is_dir($from . '/' . $entry) && !is_link($from . '/' . $entry)) {
                $this->copy($from . '/' . $entry, $to . '/' . $entry);
            } elseif (!copy($from . '/' . $entry, $to . '/' . $entry)) {
                throw new Exception('could not copy ' . $from . '/' . $entry);
            }
        }
    }

    /** Stores the choices a user made from the UI, the way ruTorrent stores them. */
    private function launch($user, $choices)
    {
        $this->php($user, '$cache = new rCache();' . "\n"
            . '$choices = array_merge(["__hash__" => "plugins.dat"], ' . var_export($choices, true) . ");\n"
            . 'echo $cache->set($choices) ? "stored" : "failed";' . "\n", ['cache.php']);
    }

    private function registry($user)
    {
        $output = $this->php($user, 'echo json_encode(RPCGateways::enabled());' . "\n", ['rpcgateways.php']);
        $names = json_decode($output, true);
        if (!is_array($names)) {
            throw new Exception('the registry did not answer: ' . $output);
        }
        return $names;
    }

    private function active()
    {
        $output = $this->php(null, '$active = RPCGateways::active($error);' . "\n"
            . 'echo json_encode([$active, $error]);' . "\n", ['rpcgateways.php']);
        $answer = json_decode($output, true);
        if (!is_array($answer)) {
            throw new Exception('the registry did not answer: ' . $output);
        }
        return $answer;
    }

    private function getplugins($user)
    {
        return $this->php($user, '', ['getplugins.php']);
    }

    /** The plugins getplugins.php set up enabled, sorted by name. */
    private function loadedByGetplugins($user)
    {
        $output = $this->getplugins($user);
        if (strpos($output, 'theWebUI.systemInfo') === false) {
            throw new Exception('getplugins.php did not run: ' . substr($output, 0, 500));
        }
        // The script may be minified ($pluginMinification), so spacing is not relied on.
        preg_match_all('/new\s+rPlugin\(\s*\'([^\']+)\'(.*?)\}\)\(\);/s', $output, $blocks, PREG_SET_ORDER);
        $loaded = [];
        foreach ($blocks as $block) {
            if (!preg_match('/plugin\.disable\(\)/', $block[2])) {
                $loaded[] = $block[1];
            }
        }
        sort($loaded);
        return $loaded;
    }

    /** Runs $code from the tree's php/ directory, as $user, after $requires. */
    private function php($user, $code, $requires)
    {
        $source = "<?php\n"
            . '$_ENV["RU_PROFILE_PATH"] = ' . var_export($this->tree . '/profile', true) . ";\n"
            . '$_ENV["RU_LOG_FILE"] = ' . var_export($this->tree . '/errors.log', true) . ";\n"
            . '$_ENV["RU_SCGI_HOST"] = ' . var_export('unix://' . $this->tree . '/absent.sock', true) . ";\n"
            . '$_ENV["RU_SCGI_PORT"] = "0";' . "\n"
            . (($user !== null) ? '$_SERVER["REMOTE_USER"] = ' . var_export($user, true) . ";\n" : '')
            . 'chdir(' . var_export($this->tree . '/php', true) . ");\n";
        foreach ($requires as $file) {
            $source .= 'require(' . var_export($file, true) . ");\n";
        }
        $script = $this->tree . '/run-' . uniqid() . '.php';
        file_put_contents($script, $source . $code);
        $output = [];
        exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=0 ' . escapeshellarg($script) . ' 2>&1', $output);
        return implode("\n", $output);
    }
}

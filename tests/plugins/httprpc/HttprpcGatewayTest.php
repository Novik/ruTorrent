<?php

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../php/TestTree.php');

/**
 * httprpc is an RPC gateway (see php/rpcgateways.php), and the only one
 * ruTorrent ships, so an install that changes nothing has exactly one.
 *
 * Each case copies the production php/ and conf/ and every shipped plugin's
 * plugin.info into a fresh tree and asks the registry, in a process of its
 * own, as a request would.
 */
class HttprpcGatewayTest extends TestCase
{
    private $tree = null;

    public function tearDown()
    {
        if ($this->tree !== null) {
            TestTree::remove($this->tree);
            $this->tree = null;
        }
    }

    public function testHttprpcDeclaresItself()
    {
        $info = file_get_contents(__DIR__ . '/../../../plugins/httprpc/plugin.info');
        $this->assertTrue(preg_match('/^plugin\.gateway:\s*yes\s*$/m', $info) === 1, 'plugin.info says plugin.gateway: yes');
    }

    public function testItIsTheActiveGatewayOfAnInstallThatChangesNothing()
    {
        $this->build(null);
        $this->assertEquals(['httprpc'], $this->ask('echo json_encode(RPCGateways::enabled());'), 'httprpc is the one gateway shipped');
        list($active, $error) = $this->ask('$active = RPCGateways::active($error); echo json_encode([$active, $error]);');
        $this->assertEquals('httprpc', $active['name'] ?? null, 'and the active one');
        $this->assertEquals(
            realpath($this->tree . '/plugins/httprpc/action.php'),
            realpath($active['action'] ?? ''),
            'answering at its own action.php',
        );
        $this->assertEquals(null, $error, 'with nothing to report');
    }

    public function testTurningItOffLeavesNoGateway()
    {
        $this->build("[httprpc]\nenabled = no\n");
        list($active, $error) = $this->ask('$active = RPCGateways::active($error); echo json_encode([$active, $error]);');
        $this->assertEquals(null, $active, 'no gateway');
        $this->assertEquals('No RPC gateway plugin is enabled; enable exactly one in conf/plugins.ini.', $error, 'and the reason');
    }

    private function build($pluginsIni)
    {
        $this->tree = sys_get_temp_dir() . '/rutorrent-httprpc-gateway-' . uniqid('', true);
        $source = realpath(__DIR__ . '/../../..');
        foreach (['php', 'conf'] as $directory) {
            $this->copy($source . '/' . $directory, $this->tree . '/' . $directory);
        }
        foreach (glob($this->tree . '/conf/users/*') ?: [] as $stale) {
            TestTree::remove($stale);
        }
        if ($pluginsIni !== null) {
            file_put_contents($this->tree . '/conf/plugins.ini', file_get_contents($source . '/conf/plugins.ini') . "\n" . $pluginsIni);
        }
        foreach (glob($source . '/plugins/*/plugin.info') as $info) {
            $name = basename(dirname($info));
            mkdir($this->tree . '/plugins/' . $name, 0700, true);
            copy($info, $this->tree . '/plugins/' . $name . '/plugin.info');
        }
        copy($source . '/plugins/httprpc/action.php', $this->tree . '/plugins/httprpc/action.php');
        mkdir($this->tree . '/profile', 0700, true);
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

    private function ask($code)
    {
        $script = $this->tree . '/ask-' . uniqid() . '.php';
        file_put_contents($script, "<?php\n"
            . '$_ENV["RU_PROFILE_PATH"] = ' . var_export($this->tree . '/profile', true) . ";\n"
            . '$_ENV["RU_LOG_FILE"] = ' . var_export($this->tree . '/errors.log', true) . ";\n"
            . 'chdir(' . var_export($this->tree . '/php', true) . ");\n"
            . "require('rpcgateways.php');\n" . $code . "\n");
        $output = [];
        exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=0 ' . escapeshellarg($script) . ' 2>&1', $output);
        $answer = json_decode(implode("\n", $output), true);
        if (!is_array($answer)) {
            throw new Exception('the registry did not answer: ' . implode("\n", $output));
        }
        return $answer;
    }
}

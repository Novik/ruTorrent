<?php

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../php/PhpProcess.php');

/**
 * action.php does what its mode names. A request without a mode does
 * nothing and is answered with an empty reply.
 */
class ActionModeTest extends TestCase
{
    public function testARequestWithoutAModeIsAnsweredWithNothing()
    {
        $run = $this->request([]);

        $this->assertEquals('[]', $run['out'], 'the reply without a mode; got ' . $run['out'] . ' ' . $run['err']);
    }

    public function testACheckIsAnsweredWithTheRewrittenURL()
    {
        $run = $this->request([
            'mode' => 'checkrule', 'pattern' => '/http:/', 'replacement' => 'https:', 'test' => 'http://feed.example/a',
        ]);
        $reply = json_decode($run['out'], true);

        $this->assertTrue(
            is_array($reply) && in_array('https://feed.example/a', $reply, true),
            'the check answers the rewritten URL; got ' . $run['out'] . ' ' . $run['err'],
        );
    }

    private function request($request)
    {
        $base = sys_get_temp_dir() . '/rutorrent-rssurlrewrite-action-' . getmypid();
        @mkdir($base . '/profile', 0700, true);
        $root = realpath(__DIR__ . '/../../..');
        file_put_contents($base . '/drive.php', "<?php\n"
            . '$_ENV["RU_PROFILE_PATH"] = ' . var_export($base . '/profile', true) . ";\n"
            . '$_ENV["RU_LOG_FILE"] = ' . var_export($base . '/errors.log', true) . ";\n"
            . 'require_once(' . var_export($root . '/conf/config.php', true) . ");\n"
            . '$_REQUEST = ' . var_export($request, true) . ";\n"
            . 'chdir(' . var_export($root . '/plugins/rssurlrewrite', true) . "); require 'action.php';\n");
        return PhpProcess::run(array_merge(PhpProcess::sameIni(), [$base . '/drive.php']));
    }
}

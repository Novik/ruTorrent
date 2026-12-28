<?php

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../php/PhpProcess.php');

/**
 * getdata.php answers a day, month or year of traffic. A mode it does not
 * know has no statistics to answer with, and the answer is null rather than
 * a reply built from a variable no branch set.
 */
class GetdataModeTest extends TestCase
{
    public function testAnUnknownModeIsAnsweredWithNull()
    {
        $run = $this->request(['mode' => 'week']);

        $this->assertEquals('null', $run['out'], 'the reply to an unknown mode; got ' . $run['out'] . ' ' . $run['err']);
    }

    public function testAKnownModeIsAnsweredWithItsStatistics()
    {
        $run = $this->request(['mode' => 'day']);
        $reply = json_decode($run['out'], true);

        $this->assertTrue(
            is_array($reply) && isset($reply['up'], $reply['down'], $reply['labels']),
            'a day of traffic; got ' . $run['out'] . ' ' . $run['err'],
        );
    }

    private function request($request)
    {
        $base = sys_get_temp_dir() . '/rutorrent-trafic-getdata-' . getmypid();
        @mkdir($base . '/profile', 0700, true);
        $root = realpath(__DIR__ . '/../../..');
        file_put_contents($base . '/drive.php', "<?php\n"
            . '$_ENV["RU_PROFILE_PATH"] = ' . var_export($base . '/profile', true) . ";\n"
            . '$_ENV["RU_LOG_FILE"] = ' . var_export($base . '/errors.log', true) . ";\n"
            . 'require_once(' . var_export($root . '/conf/config.php', true) . ");\n"
            . '$_REQUEST = ' . var_export($request, true) . ";\n"
            . 'chdir(' . var_export($root . '/plugins/trafic', true) . "); require 'getdata.php';\n");
        return PhpProcess::run(array_merge(PhpProcess::sameIni(), [$base . '/drive.php']));
    }
}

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

    /**
     * The page numbers each rule and sends that number with every save; it
     * reads the numbers back to number the next rule it adds.
     */
    public function testASavedRuleKeepsItsNumber()
    {
        $run = $this->request(['mode' => 'setrules'], 'mode=setrules&name=first&pattern=' . rawurlencode('/http:/')
            . '&enabled=1&replacement=https%3A&hash=&hrefAsSrc=1&hrefAsDest=0&no=3');
        $reply = json_decode($run['out'], true);

        $this->assertTrue(
            is_array($reply) && isset($reply[0]['no']) && $reply[0]['no'] === 3,
            'the saved rule keeps its number; got ' . $run['out'] . ' ' . $run['err'],
        );
    }

    /** $body, when given, is the request body action.php reads from php://input. */
    private function request($request, $body = null)
    {
        $base = sys_get_temp_dir() . '/rutorrent-rssurlrewrite-action-' . getmypid();
        @mkdir($base . '/profile', 0700, true);
        $root = realpath(__DIR__ . '/../../..');
        file_put_contents($base . '/drive.php', "<?php\n"
            . '$_ENV["RU_PROFILE_PATH"] = ' . var_export($base . '/profile', true) . ";\n"
            . '$_ENV["RU_LOG_FILE"] = ' . var_export($base . '/errors.log', true) . ";\n"
            . 'require_once(' . var_export($root . '/conf/config.php', true) . ");\n"
            . (($body === null) ? '' : 'require_once(' . var_export(__DIR__ . '/RequestBodyFixture.php', true)
                . "); RequestBodyFixture::install();\n")
            . '$_REQUEST = ' . var_export($request, true) . ";\n"
            . 'chdir(' . var_export($root . '/plugins/rssurlrewrite', true) . "); require 'action.php';\n");
        return PhpProcess::run(
            array_merge(PhpProcess::sameIni(), [$base . '/drive.php']),
            ['env' => ['RUTORRENT_REQUEST_BODY' => (string) $body]],
        );
    }
}

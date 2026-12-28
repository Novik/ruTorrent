<?php

/**
 * ABTorrents answers a search with its private-message page while the
 * account has unread messages. The engine then returns one entry asking the
 * user to read them, in place of results, under the "" key the other engines
 * use for an entry that is not a torrent -- never under the link of a result
 * from an earlier page, which it would replace.
 */

$abBase = sys_get_temp_dir() . '/extsearch-abtorrents-message-' . getmypid();
mkdir($abBase . '/settings', 0700, true);
$_ENV['RU_PROFILE_PATH'] = $abBase;
$_ENV['RU_LOG_FILE'] = $abBase . '/application.log';

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../../plugins/extsearch/engines.php');
require_once(__DIR__ . '/../../../plugins/extsearch/engines/ABTorrents.php');
// Loads loginmgr's conf.php, which would reset an origin set before it.
require_once(__DIR__ . '/../../../plugins/loginmgr/accounts.php');

global $abTorrentsOrigin;
$abTorrentsOrigin = 'https://abtorrents.example';

// Answers each search page from a script instead of the network.
class ABTorrentsScriptedEngine extends ABTorrentsEngine
{
    public $pages = [];

    public function makeClient($url)
    {
        throw new RuntimeException('the engine asked for a live client: ' . $url);
    }

    public function fetch($url, $encode = 1, $method = "GET", $content_type = "", $body = "")
    {
        $client = new stdClass();
        $client->status = 200;
        $client->results = (string) array_shift($this->pages);
        $client->headers = [];
        return $client;
    }
}

class ABTorrentsMessageTest extends TestCase
{
    private const MESSAGES = '<form action="pm_system.php" method="post"></form>';
    private const RESULT = "<a href='browse.php?cat=1'><img border='0' src='c.png' alt='Fiction' /></a>"
        . "<a href='details.php?id=7' onmouseover=\"Tip('A Book<br /><b>Size:&nbsp;1.5 MB</b>')\">"
        . "&nbsp;&nbsp;&nbsp;&nbsp;</a><td align='center'><a href=\"download.php?id=7\">get</a></td>"
        . "<span style='white-space: nowrap;'>2026-01-02 03:04:05</span><font color='green'>5</font>"
        . "<td align='right'>2</td>";

    public function testTheMessagePageIsOneEntryUnderTheEmptyKey()
    {
        $ret = $this->search([self::MESSAGES]);

        $this->assertEquals([''], array_keys($ret), 'the message entry is the only one, under ""');
        $this->assertTrue(
            strpos($ret['']['desc'], '/pm_system.php?action=view_mailbox') !== false,
            'the entry points at the mailbox',
        );
    }

    public function testTheMessagePageKeepsTheResultsBeforeIt()
    {
        $ret = $this->search([self::RESULT, self::MESSAGES]);

        $link = 'https://abtorrents.example/download.php?id=7';
        $this->assertTrue(isset($ret[$link]), 'the result from the first page is kept');
        $this->assertEquals('A Book', $ret[$link]['name'] ?? null, 'the result is the torrent, not the message');
        $this->assertTrue(isset($ret['']), 'the message entry is added beside it');
    }

    private function search($pages)
    {
        $engine = new ABTorrentsScriptedEngine();
        $engine->pages = $pages;
        $ret = [];
        $engine->action('a%20book', 'all', $ret, 100, false);
        return $ret;
    }
}

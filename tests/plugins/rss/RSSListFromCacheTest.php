<?php

$_ENV['RU_PROFILE_PATH'] = sys_get_temp_dir() . '/rutorrent-rss-listcache-' . getmypid();

@define('HISTORY_MAX_COUNT', 100, true);
@define('HISTORY_MAX_TRY', 3, true);
@define('WAIT_AFTER_LOADING', 0, true);

require_once(__DIR__ . '/../../php/TestCase.php');

$minInterval = 2;
$feedsWithIncorrectTimes = [];
$rss_debug_enabled = false;
require_once(__DIR__ . '/../../../plugins/rss/rss.php');

/**
 * The WebUI asks plugins/rss/action.php for the feed list (mode=get) when it
 * starts and on every RSS timer tick, with the WebUI's request timeout. The
 * feeds themselves are fetched by the scheduled update (update.php), by the
 * Refresh actions, and when a feed is added or edited. The list request reads
 * what those stored: a feed that does not answer must not hold the list back
 * or be contacted by it.
 *
 * Each case drives the real action.php or update.php in a PHP of its own,
 * against a listener in this process that either never answers or answers
 * once with a small feed.
 */
final class RSSListFromCacheTest extends TestCase
{
    /** Far below Snoopy's 30 second read timeout, far above a PHP start. */
    private const DEADLINE = 8.0;

    private $listener = null;
    private $address = null;

    public function tearDown()
    {
        $this->closeListener();
        $this->clearProfile();
    }

    public function testTheListIsAnsweredFromTheCacheWithoutContactingTheFeed()
    {
        $this->freshProfile();
        $url = $this->listen() . '/hang';
        $this->seedFeed($url, true);

        $run = $this->runPhp($this->actionCode(['mode' => 'get']));

        $this->assertTrue($run['done'], 'the list arrives while the feed never answers: ' . $run['summary']);
        $this->assertTrue(!$this->contacted(), 'the list request did not contact the feed');
        $this->assertEquals(
            [$url => ['cached item']],
            $this->titlesByFeed($run['out']),
            'the feed is listed with the items stored for it: ' . $run['out'],
        );
    }

    public function testAFeedWithNoStoredCopyIsListedEmptyWithoutBeingFetched()
    {
        $this->freshProfile();
        $url = $this->listen() . '/hang';
        $this->seedFeed($url, false);

        $run = $this->runPhp($this->actionCode(['mode' => 'get']));

        $this->assertTrue($run['done'], 'the list arrives while the uncached feed never answers: ' . $run['summary']);
        $this->assertTrue(!$this->contacted(), 'the list request did not fetch the uncached feed');
        $this->assertEquals(
            [$url => []],
            $this->titlesByFeed($run['out']),
            'the uncached feed is still listed, with no items: ' . $run['out'],
        );
    }

    public function testAddingAFeedFetchesItAtOnce()
    {
        $this->freshProfile();
        $url = $this->listen() . '/new';
        $filters = new rRSSFilterList();
        $filters->add(new rRSSFilter('All feeds', '', '', 1, ''));
        (new rRSSManager())->setFilters($filters);

        $run = $this->runPhp($this->actionCode(['mode' => 'add', 'url' => $url, 'label' => '  ']), 'fresh item');

        $this->assertTrue($run['served'], 'the new feed was fetched by the add request');
        $this->assertTrue($run['done'], 'the add request finished: ' . $run['summary']);
        $this->assertEquals(
            [$url => ['fresh item']],
            $this->titlesByFeed($run['out']),
            'the add response lists the new feed with its items: ' . $run['out'],
        );
        $manager = new rRSSManager();
        $this->assertEquals(
            'feed',
            $manager->rssList->lst[md5($url)]['label'] ?? null,
            'a blank label saves the channel title',
        );
        $this->assertTrue(
            array_column($manager->getFilters(), 'hash', 'name') === ['All feeds' => ''],
            'adding a feed leaves the filter set to all feeds',
        );
    }

    public function testEditingAFeedToANewAddressFetchesItAtOnce()
    {
        $this->freshProfile();
        $base = $this->listen();
        $this->seedFeed($base . '/old', true);
        (new rRSSManager())->toggleStatus(md5($base . '/old'));

        $run = $this->runPhp(
            $this->actionCode(['mode' => 'edit', 'rss' => md5($base . '/old'), 'url' => $base . '/new', 'label' => 'x']),
            'fresh item',
        );

        $this->assertTrue($run['served'], 'the edited address was fetched by the edit request');
        $this->assertTrue($run['done'] && !$this->contacted(), 'the edit finished after one request');
        $this->assertEquals(
            [$base . '/new' => ['fresh item']],
            $this->titlesByFeed($run['out']),
            'the edit response lists the feed at its new address with its items: ' . $run['out'],
        );
        $manager = new rRSSManager();
        $this->assertTrue($manager->getModified('groups') === false, 'editing an ungrouped feed writes no groups');
        $old = new rRSS($base . '/old');
        $this->assertTrue(!$manager->cache->get($old), 'the old cached feed is retired');
        $this->assertEquals(
            ['label' => 'x', 'auto' => 1, 'enabled' => 0, 'url' => $base . '/new'],
            $manager->rssList->lst[md5($base . '/new')] ?? null,
            'the edit keeps the disabled state and applies the new settings',
        );
    }

    public function testTheFirstItemsAtTheNewAddressRunGroupFiltersOnlyForAnEnabledFeed()
    {
        foreach ([true, false] as $enabled) {
            $this->freshProfile();
            $base = $this->listen();
            $group = $this->seedGroupedFeed($base);
            if (!$enabled) {
                (new rRSSManager())->toggleStatus(md5($base . '/old'));
            }

            // Let the filter record its match without downloading a torrent.
            $run = $this->runPhp(
                'require "plugins/rss/rss.php"; $rss_debug_enabled = "dry-run";' . $this->actionCode([
                    'mode' => 'edit', 'rss' => md5($base . '/old'), 'url' => $base . '/new', 'label' => 'x',
                ]),
                'fresh item',
            );

            $this->assertTrue($run['done'] && $run['served'], 'the grouped feed was fetched: ' . $run['summary']);
            $this->assertFeedReferences($base, '/new', $group, $run['out']);
            $this->assertEquals(
                $enabled,
                isset((new rRSSManager())->history->filtersTime[1]),
                'only an enabled feed runs the group filter during the edit',
            );
        }
    }

    public function testARejectedEditKeepsTheFeedItsItemsAndItsReferences()
    {
        foreach (['/gone' => 'cantFetchRSS', '/other' => 'rssAlreadyExist'] as $path => $error) {
            $this->freshProfile();
            $base = $this->listen();
            $group = $this->seedGroupedFeed($base);
            $this->closeListener();

            $run = $this->runPhp($this->actionCode([
                'mode' => 'edit', 'rss' => md5($base . '/old'), 'url' => $base . $path, 'label' => 'x',
            ]));

            $this->assertEquals(
                [$base . $path => $error],
                array_column($this->decode($run['out'])['errors'] ?? [], 'key', 'prm'),
            );
            $this->assertEquals(
                [$base . '/old' => ['cached item'], $base . '/other' => ['cached item']],
                $this->titlesByFeed($run['out']),
                $error . ' leaves both cached feeds in the list',
            );
            $this->assertFeedReferences($base, '/old', $group, $run['out']);
        }
    }

    public function testRefreshStillFetchesEveryFeed()
    {
        $this->freshProfile();
        $url = $this->listen() . '/feed';
        $this->seedFeed($url, true);

        $run = $this->runPhp($this->actionCode(['mode' => 'refresh']), 'fresh item');

        $this->assertTrue($run['served'], 'Refresh fetched the feed');
        $this->assertEquals(
            [$url => ['fresh item']],
            $this->titlesByFeed($run['out']),
            'the refresh response carries what it fetched: ' . $run['out'],
        );
    }

    public function testTheScheduledUpdateFetchesAFeedWithNoStoredCopy()
    {
        $this->freshProfile();
        $url = $this->listen() . '/feed';
        $this->seedFeed($url, false);

        $update = $this->runPhp(null, 'fresh item');
        $this->assertTrue($update['served'], 'the scheduled update fetched the uncached feed');

        $list = $this->runPhp($this->actionCode(['mode' => 'get']));
        $this->assertEquals(
            [$url => ['fresh item']],
            $this->titlesByFeed($list['out']),
            'the next list carries what the update fetched: ' . $list['out'],
        );
    }

    public function testAnErrorFromTheScheduledUpdateReachesTheList()
    {
        $this->freshProfile();
        $url = $this->listen() . '/gone';
        $this->closeListener();				// nothing listens there any more
        $this->seedFeed($url, true);

        $update = $this->runPhp(null);
        $this->assertTrue($update['done'], 'the scheduled update finished: ' . $update['summary']);

        $list = $this->runPhp($this->actionCode(['mode' => 'get']));
        $keys = array_map(function ($e) {
            return $e['key'] . ' ' . $e['prm'];
        }, $this->decode($list['out'])['errors'] ?? []);
        $this->assertEquals(
            ['cantFetchRSS ' . $url],
            $keys,
            'the list reports the error the update ran into: ' . $list['out'],
        );

        $again = $this->runPhp($this->actionCode(['mode' => 'get']));
        $this->assertEquals([], $this->decode($again['out'])['errors'] ?? null, 'and reports it once');
    }

    // --- helpers -------------------------------------------------------

    /** A listener on a free loopback port; returns http://host:port. */
    private function listen()
    {
        $this->listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($this->listener === false) {
            throw new RuntimeException('Could not listen: ' . $error);
        }
        $this->address = stream_socket_get_name($this->listener, false);
        return 'http://' . $this->address;
    }

    private function closeListener()
    {
        if ($this->listener) {
            fclose($this->listener);
        }
        $this->listener = null;
    }

    /** Whether anything connected to the listener. */
    private function contacted()
    {
        $peer = @stream_socket_accept($this->listener, 0.2);
        if ($peer !== false) {
            fclose($peer);
            return true;
        }
        return false;
    }

    /** A feed in the list; with $cached, a stored copy holding one item. */
    private function seedFeed($url, $cached)
    {
        $manager = new rRSSManager();
        $rss = new rRSS($url);
        $manager->rssList->add($rss, 'feed', 0, 1);
        $manager->saveState(false);
        if ($cached) {
            $rss->items = ['https://example.invalid/cached.torrent' => [
                'title' => 'cached item',
                'timestamp' => 1764583200,
                'link' => 'https://example.invalid/cached.torrent',
                'guid' => 'https://example.invalid/cached.torrent',
                'description' => '',
            ]];
            $this->assertTrue($manager->cache->set($rss), 'the stored copy is written');
        }
    }

    private function seedGroupedFeed($base)
    {
        $this->seedFeed($base . '/old', true);
        $this->seedFeed($base . '/other', true);
        $manager = new rRSSManager();
        $old = md5($base . '/old');
        $manager->addGroup('Both', [md5($base . '/other'), $old]);
        $group = array_key_first($manager->groups->lst);
        $manager->addGroup('Single', [$old]);
        $filters = new rRSSFilterList();
        $filters->add(new rRSSFilter('Direct', '', '', 1, $old));
        $filter = new rRSSFilter('Group', '/^fresh item$/', '', 1, $group, 0, 1, '', '');
        $filter->no = 1;
        $filters->add($filter);
        $manager->setFilters($filters);
        return $group;
    }

    private function assertFeedReferences($base, $path, $group, $out)
    {
        $manager = new rRSSManager();
        $hash = md5($base . $path);
        $other = md5($base . '/other');
        $groups = $manager->groups->getContents();
        $this->assertEquals($groups, $this->decode($out)['groups'] ?? null, 'the response lists the saved groups');
        $this->assertEquals(
            ['Both' => [$other, $hash], 'Single' => [$hash]],
            array_column($groups, 'lst', 'name'),
            'both saved groups include ' . $path . ' in its original position',
        );
        $this->assertEquals(
            ['Direct' => $hash, 'Group' => $group],
            array_column($manager->getFilters(), 'hash', 'name'),
            'the saved filters still select ' . $path . ' and its group',
        );
    }

    private function actionCode(array $request)
    {
        return '$_REQUEST = ' . var_export($request, true) . ';'
            . 'chdir(' . var_export(realpath(__DIR__ . '/../../../plugins/rss'), true) . ');'
            . 'require "action.php";';
    }

    /**
     * Runs $code (null: plugins/rss/update.php) in a PHP of its own, answering
     * one request with a feed holding an item titled $serve when given.
     * Stops it at the deadline.
     */
    private function runPhp($code, $serve = null)
    {
        $root = realpath(__DIR__ . '/../../..');
        $cmd = [PHP_BINARY, '-c', $root . '/tests/php-test.ini'];
        $cmd = array_merge($cmd, is_null($code) ? [$root . '/plugins/rss/update.php'] : ['-r', $code]);
        $env = getenv();
        $env['RU_PROFILE_PATH'] = $_ENV['RU_PROFILE_PATH'];
        $start = microtime(true);
        $process = proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start PHP');
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $served = false;
        if (!is_null($serve)) {
            $served = $this->serveOnce($serve, $start + self::DEADLINE);
        }
        $out = '';
        $err = '';
        $done = false;
        while (microtime(true) < $start + self::DEADLINE) {
            $out .= stream_get_contents($pipes[1]);
            $err .= stream_get_contents($pipes[2]);
            if (!proc_get_status($process)['running']) {
                $done = true;
                break;
            }
            usleep(20000);
        }
        if (!$done) {
            proc_terminate($process, 9);
        }
        $out .= stream_get_contents($pipes[1]);
        $err .= stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $elapsed = microtime(true) - $start;
        return [
            'done' => $done,
            'served' => $served,
            'out' => $out,
            'summary' => sprintf(
                '%s after %.2fs%s',
                $done ? 'finished' : 'stopped at the deadline',
                $elapsed,
                $err === '' ? '' : ', stderr: ' . $err,
            ),
        ];
    }

    private function serveOnce($title, $until)
    {
        $peer = @stream_socket_accept($this->listener, max(0.1, $until - microtime(true)));
        if ($peer === false) {
            return false;
        }
        stream_set_timeout($peer, 5);
        $request = '';
        while (strpos($request, "\r\n\r\n") === false && !feof($peer)) {
            $chunk = fread($peer, 8192);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $request .= $chunk;
        }
        $body = '<?xml version="1.0"?><rss version="2.0"><channel><title>feed</title>'
            . '<link>https://example.invalid/</link><description>d</description>'
            . '<item><title>' . $title . '</title><link>https://example.invalid/fresh.torrent</link>'
            . '<guid>https://example.invalid/fresh.torrent</guid>'
            . '<pubDate>Tue, 01 Dec 2026 10:00:00 GMT</pubDate></item></channel></rss>';
        fwrite($peer, "HTTP/1.0 200 OK\r\nContent-Type: application/rss+xml\r\nContent-Length: "
            . strlen($body) . "\r\nConnection: close\r\n\r\n" . $body);
        fclose($peer);
        return true;
    }

    private function decode($out)
    {
        $json = json_decode($out, true);
        return is_array($json) ? $json : [];
    }

    /** url => item titles, sorted, for every listed feed. */
    private function titlesByFeed($out)
    {
        $ret = [];
        foreach ($this->decode($out)['list'] ?? [] as $feed) {
            $titles = array_column($feed['items'], 'title');
            sort($titles);
            $ret[$feed['url']] = $titles;
        }
        return $ret;
    }

    private function freshProfile()
    {
        $this->closeListener();
        $this->clearProfile();
        @mkdir($_ENV['RU_PROFILE_PATH'], 0700, true);
    }

    private function clearProfile()
    {
        $dir = $_ENV['RU_PROFILE_PATH'];
        foreach (array_reverse(glob($dir . '/{,*/,*/*/,*/*/*/}*', GLOB_BRACE)) as $path) {
            is_dir($path) ? @rmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}

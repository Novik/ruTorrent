<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/ExpectedDiagnostics.php');
require_once(__DIR__ . '/FakeRtorrentDaemon.php');
require_once(__DIR__ . '/RtorrentProbeFixture.php');
require_once(__DIR__ . '/TestHttpServer.php');
require_once(__DIR__ . '/TestTree.php');
require_once(__DIR__ . '/../../php/Torrent.php');

/**
 * php/addtorrent.php reports a torrent rtorrent already has as a duplicate,
 * not as an addition.
 *
 * rtorrent answers a load for an info hash it has already loaded with 0 and
 * no fault, and drops the new copy. So the answer to the load cannot tell the
 * two apart; the script has to know what was loaded before it sent it.
 *
 * A load rtorrent refuses is the third outcome: no hash comes back at all,
 * so it is neither an addition nor a duplicate.
 *
 * PHP's built-in server runs addtorrent.php through a router that points
 * it at FakeRtorrentDaemon. Read the results from the Location header or
 * the JSON answer, including uploads where PHP dropped some files.
 */
class AddTorrentDuplicateTest extends TestCase
{
    public const LOADED = '1111111111111111111111111111111111111111';
    public const FRESH = '2222222222222222222222222222222222222222';

    private $base;
    private $daemon;
    private $server;
    private $saveUploads = true;
    /** The last answer add() read, headers and body. */
    private $response;

    public function setUp()
    {
        $this->base = sys_get_temp_dir() . '/rutorrent-addtorrent-duplicate-' . uniqid('', true);
        @mkdir($this->base . '/profile/torrents', 0700, true);
        @mkdir($this->base . '/profile/settings', 0700, true);
    }

    public function tearDown()
    {
        $this->stop();
        TestTree::remove($this->base);
    }

    public function testAMagnetAlreadyLoadedIsADuplicateNotAnAddition()
    {
        $urls = 'magnet:?xt=urn:btih:' . self::LOADED . '&dn=loaded' . "\n"
            . 'magnet:?xt=urn:btih:' . self::FRESH . "\n"
            . 'magnet:?xt=urn:btih:' . strtolower(self::FRESH);
        $results = $this->add(
            [self::LOADED],
            3,
            'application/x-www-form-urlencoded',
            'url=' . rawurlencode($urls),
        );
        $this->assertEquals(
            ['Duplicate', 'Success', 'Duplicate'],
            $results,
            'the loaded magnet and the second copy of the new one are duplicates: ' . json_encode($results),
        );
        $this->assertEquals(3, $this->loadCalls(), 'each magnet was still sent');
    }

    public function testAnUploadedTorrentAlreadyLoadedIsADuplicateAndNotKept()
    {
        $results = $this->upload(true, ['one.torrent']);
        $this->assertEquals(
            ['Duplicate'],
            $results,
            'an upload of a loaded torrent is a duplicate: ' . json_encode($results),
        );
        $this->assertEquals(1, $this->loadCalls(), 'the upload was still sent');
        $this->assertEquals([], $this->kept(), 'and the uploaded copy is not kept');
    }

    public function testTheSecondCopyInOneUploadIsADuplicate()
    {
        $results = $this->upload(false, ['one.torrent', 'two.torrent']);
        $this->assertEquals(
            ['Success', 'Duplicate'],
            $results,
            'the second copy of the same torrent is a duplicate: ' . json_encode($results),
        );
        $this->assertEquals(2, $this->loadCalls(), 'both uploads were sent');
        $this->assertEquals(
            ['one.torrent'],
            $this->kept(),
            'only the upload that was added is kept: ' . json_encode($this->kept()),
        );
    }

    /**
     * The uploaded copy is addtorrent.php's own file, so with
     * $saveUploadedTorrents off sendTorrent() deletes it.
     */
    public function testAnAddedUploadIsNotKeptWhenUploadsAreNotSaved()
    {
        $this->saveUploads = false;
        $results = $this->upload(false, ['one.torrent']);
        $this->assertEquals(['Success'], $results, 'the upload is added: ' . json_encode($results));
        $this->assertEquals(
            [],
            $this->kept(),
            'and its uploaded copy is not kept: ' . json_encode($this->kept()),
        );
    }

    public function testAnUploadRtorrentRefusesIsFailedAndNotKept()
    {
        $results = $this->upload(
            false,
            ['one.torrent'],
            [FakeRtorrentDaemon::fault('Could not create download')],
        );
        $this->assertEquals(
            ['Failed'],
            $results,
            'a load rtorrent refused is a failure: ' . json_encode($results),
        );
        $this->assertEquals(1, $this->loadCalls(), 'the upload was still sent');
        $this->assertEquals(
            [],
            $this->kept(),
            'and the refused copy is not kept: ' . json_encode($this->kept()),
        );
    }

    public function testAMagnetRtorrentRefusesIsFailed()
    {
        $results = $this->add(
            [self::LOADED],
            [FakeRtorrentDaemon::fault('Could not create download')],
            'application/x-www-form-urlencoded',
            'url=' . rawurlencode('magnet:?xt=urn:btih:' . self::FRESH),
        );
        $this->assertEquals(
            ['Failed'],
            $results,
            'a magnet rtorrent refused is a failure: ' . json_encode($results),
        );
        $this->assertEquals(1, $this->loadCalls(), 'the magnet was still sent');
    }

    /**
     * Randomizing the info hash adds a key to the info dictionary, so the
     * torrent gets a new info hash. The tracker of a private torrent knows it
     * only by its info hash and refuses a randomized copy as unregistered, so
     * a private torrent is sent as it is.
     */
    public function testRandomizingLeavesAPrivateTorrentsHashAlone()
    {
        $this->torrent($hash, true);
        $results = $this->upload(true, ['one.torrent'], null, ['randomize_hash' => '1'], ['private' => true]);
        $this->assertEquals($hash, $this->sentHash(), 'rtorrent was sent the private torrent with its own hash');
        $this->assertEquals(
            ['Duplicate'],
            $results,
            'so a loaded one is still a duplicate: ' . json_encode($results),
        );
    }

    public function testRandomizingStillGivesAPublicTorrentANewHash()
    {
        $this->torrent($hash);
        $results = $this->upload(true, ['one.torrent'], null, ['randomize_hash' => '1']);
        $sent = $this->sentHash();
        $this->assertTrue(
            ($sent !== null) && ($sent !== $hash),
            'rtorrent was sent the public torrent with a new hash: ' . json_encode($sent),
        );
        $this->assertEquals(
            ['Success'],
            $results,
            'so a loaded one is added as a new torrent: ' . json_encode($results),
        );
    }

    public function testTheResultPageShowsADuplicateAsAnAlert()
    {
        $root = realpath(__DIR__ . '/../..');
        $driver = $this->base . '/drive-result.php';
        file_put_contents($driver, "<?php\n"
            . '$_REQUEST = array("result" => array("Duplicate"), "name" => array("x.torrent"));' . "\n"
            . 'chdir(' . var_export($root . '/php', true) . ");\n"
            . 'require(' . var_export($root . '/php/addtorrent.php', true) . ");\n");
        $output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($driver));
        $this->assertEquals(
            'noty("x.torrent - "+theUILang["addTorrent"+"Duplicate"],"alert");',
            $output,
            'a duplicate is named with its own wording in the alert style',
        );
    }

    /**
     * With json_results the answer is the results themselves: every item,
     * each with the name the redirect would carry for it.
     */
    public function testJsonResultsAnswersEveryUploadWithItsName()
    {
        $results = $this->upload(false, ['one.torrent', 'two.torrent'], null, ['json_results' => '1']);
        $this->assertEquals(['no redirect: ' . $this->response['body']], $results, 'no redirect is sent');
        $this->assertJsonResults([
            ['status' => 'Success', 'name' => 'one.torrent'],
            ['status' => 'Duplicate', 'name' => 'two.torrent'],
        ]);
        $this->assertEquals(2, $this->loadCalls(), 'both uploads were sent');
    }

    public function testJsonResultsCountFilesDroppedByMaxFileUploads()
    {
        ExpectedDiagnostics::expect(['/^Warning: .*Maximum number of allowable file uploads has been exceeded/'], function (): void {
            $this->upload(
                false,
                ['one.torrent', 'two.torrent', 'three.torrent', 'four.torrent'],
                2,
                ['json_results' => '1', 'torrent_file_count' => '4'],
                ['ini' => ['-d', 'max_file_uploads=2']],
            );
        });
        $this->assertJsonResults([
            ['status' => 'Success', 'name' => 'one.torrent'],
            ['status' => 'Duplicate', 'name' => 'two.torrent'],
            ['status' => 'Failed', 'missing' => 2, 'selected' => 4],
        ]);
        $this->assertEquals(2, $this->loadCalls(), 'only the two received files were sent');
    }

    public function testJsonResultsCountAllFilesWhenPhpDiscardsTheBody()
    {
        // From PHP 8.6 the built-in server sends 413 before the script runs.
        // Leave the POST unread there to give the script the same empty inputs.
        $rejects = PHP_VERSION_ID >= 80600;
        $warnings = $rejects ? [] : ['/^Warning: .*POST Content-Length of [0-9]+ bytes exceeds the limit/'];
        ExpectedDiagnostics::expect($warnings, function () use ($rejects): void {
            $this->upload(false, ['one.torrent', 'two.torrent'], 0, [], [
                'query' => '?json_results=1&torrent_file_count=2',
                'ini' => ['-d', $rejects ? 'enable_post_data_reading=0' : 'post_max_size=128'],
            ]);
        });
        $this->assertJsonResults([['status' => 'Failed', 'missing' => 2, 'selected' => 2]]);
        $this->assertEquals(0, $this->loadCalls(), 'no file was sent');
    }

    public function testFilesOverUploadMaxFilesizeAlreadyHaveTheirOwnResults()
    {
        $this->upload(false, ['one.torrent', 'two.torrent'], 0, [], [
            'query' => '?json_results=1&torrent_file_count=2',
            'ini' => ['-d', 'upload_max_filesize=1'],
        ]);
        $this->assertJsonResults([
            ['status' => 'Failed', 'name' => 'one.torrent'],
            ['status' => 'Failed', 'name' => 'two.torrent'],
        ]);
    }

    public function testJsonResultsIgnoreInvalidCountsAndReportOnlyAShortfall()
    {
        foreach (['2', '1', '3x', "3\n", '1000000000', ['3']] as $count) {
            $this->upload(false, ['one.torrent', 'two.torrent'], null, [], [
                'query' => '?json_results=1&' . http_build_query(['torrent_file_count' => $count]),
            ]);
            $this->assertJsonResults([
                ['status' => 'Success', 'name' => 'one.torrent'],
                ['status' => 'Duplicate', 'name' => 'two.torrent'],
            ]);
        }
    }

    public function testJsonResultsAnswersEveryUrlWithItsName()
    {
        $loaded = 'magnet:?xt=urn:btih:' . self::LOADED;
        $fresh = 'magnet:?xt=urn:btih:' . self::FRESH;
        $this->add(
            [self::LOADED],
            2,
            'application/x-www-form-urlencoded',
            'json_results=1&url=' . rawurlencode($loaded . "\n" . $fresh),
            ['query' => '?torrent_file_count=3'],
        );
        $this->assertEquals(
            ['results' => [
                ['status' => 'Duplicate', 'name' => $loaded],
                ['status' => 'Success', 'name' => $fresh],
            ]],
            json_decode($this->response['body'], true),
            'every magnet is answered under its own link: ' . $this->response['body'],
        );
    }

    /**
     * A name is the user's file name, which is any string of bytes. It is
     * answered as text the client can show as it is, the way the result page
     * shows it, and the answer stays json that no name turns into markup.
     */
    public function testJsonResultsCarriesNamesAsData()
    {
        $this->upload(false, ["<img src=x>&'x.torrent", "bad\xFF.torrent"], null, ['json_results' => '1']);
        $body = $this->response['body'];
        $this->assertEquals(
            ['results' => [
                ['status' => 'Success', 'name' => "<img src=x>&'x.torrent"],
                ['status' => 'Duplicate', 'name' => 'bad\\xFF.torrent'],
            ]],
            json_decode($body, true),
            'the names come back as the result page shows them: ' . $body,
        );
        $this->assertTrue(
            strpbrk($body, "<>&'") === false,
            'no markup character reaches the answer as it is: ' . $body,
        );
        $this->assertTrue(
            isset($this->response['headers']['content-type'])
                && (strpos($this->response['headers']['content-type'], 'application/json') === 0)
                && (($this->response['headers']['x-content-type-options'] ?? '') === 'nosniff'),
            'and it is declared json, not to be sniffed: ' . json_encode($this->response['headers']),
        );
    }

    /** A request without json_results is still answered with the redirect. */
    public function testWithoutJsonResultsTheUploadIsStillRedirected()
    {
        $results = $this->upload(false, ['one.torrent', 'two.torrent'], null, [], ['query' => '?torrent_file_count=3']);
        $this->assertEquals(['Success', 'Duplicate'], $results, 'the redirect carries both results');
        $this->assertTrue(
            strpos($this->response['status'], ' 302 ') !== false,
            'with a redirect: ' . $this->response['status'],
        );
    }

    private function assertJsonResults($items)
    {
        $this->assertTrue(
            strpos($this->response['status'], ' 200 ') !== false,
            'the upload is answered directly: ' . $this->response['status'],
        );
        $this->assertTrue(
            json_decode($this->response['body'], true) === ['results' => $items],
            'expected ' . json_encode($items) . ' in order, got ' . $this->response['body'],
        );
    }

    private function stop()
    {
        if ($this->daemon !== null) {
            $this->daemon->stop();
            $this->daemon = null;
        }
        if ($this->server !== null) {
            $this->server->close();
        }
        $this->server = null;
    }

    /**
     * A single file torrent whose info dictionary hashes to the return value.
     * The private flag is a key of that dictionary.
     */
    private function torrent(&$hash, $private = false)
    {
        $info = 'd6:lengthi1e4:name5:a.bin12:piece lengthi16384e6:pieces20:'
            . str_repeat("\x01", 20) . ($private ? '7:privatei1e' : '') . 'e';
        $hash = strtoupper(sha1($info));
        $announce = 'http://127.0.0.1:1/announce';
        return 'd8:announce' . strlen($announce) . ':' . $announce . '4:info' . $info . 'e';
    }

    /**
     * Sends one request to addtorrent.php, with a daemon that has the $loaded
     * hashes and answers $loads loads, and returns the result[] values it
     * redirects with. $loads is a count of loads answered the way rtorrent
     * answers an accepted one, or the list of reply entries to answer them
     * with when the answer itself is the subject.
     */
    private function add($loaded, $loads, $contentType, $body, $options = [])
    {
        $this->stop();
        $root = realpath(__DIR__ . '/../..');
        $replies = array_merge(
            [$loaded],
            is_array($loads) ? $loads : array_fill(0, $loads, [0]),
        );
        // An install whose interface has been opened has a settings cache.
        // This script is driven against a profile of its own, so leave one
        // there rather than have it probe and spend the replies below.
        RtorrentProbeFixture::warmSettingsCache($this->base . '/profile');
        $this->daemon = new FakeRtorrentDaemon($replies, $this->base . '/calls.log');

        $router = $this->base . '/router.php';
        file_put_contents($router, "<?php\n"
            . '$_ENV[\'RU_PROFILE_PATH\'] = ' . var_export($this->base . '/profile', true) . ";\n"
            . 'require_once(' . var_export($root . '/conf/config.php', true) . ");\n"
            . '$scgi_host = "127.0.0.1";' . "\n"
            . '$scgi_port = ' . $this->daemon->port() . ";\n"
            . '$rpcTimeOut = 10;' . "\n"
            . '$rpcLogCalls = false;' . "\n"
            . '$saveUploadedTorrents = ' . var_export($this->saveUploads, true) . ";\n"
            . 'chdir(' . var_export($root . '/php', true) . ");\n"
            . 'require(' . var_export($root . '/php/addtorrent.php', true) . ");\n"
            . "return true;\n");

        $args = array_merge(PhpProcess::sameIni(), $options['ini'] ?? []);
        $this->server = TestHttpServer::start($this->base, [], $args, $router);
        $path = '/php/addtorrent.php' . ($options['query'] ?? '');
        $response = TestHttpServer::rawPost($this->server->port(), $path, $body, $contentType);
        $this->response = $response;
        if (!isset($response['headers']['location'])
            || !preg_match('`^[^?]*\?(.*)$`', $response['headers']['location'], $location)) {
            return ['no redirect: ' . $response['body']];
        }
        parse_str($location[1], $query);
        return isset($query['result']) ? $query['result'] : [];
    }

    private function loadCalls()
    {
        $calls = $this->daemon->calls();
        $this->assertEquals(
            'download_list',
            isset($calls[0]) ? $calls[0] : null,
            'the loaded hashes are read before anything is loaded: ' . implode(', ', $calls),
        );
        return count(array_filter($calls, function ($call) {
            return (strpos($call, 'load') === 0);
        }));
    }

    private function upload($loaded, $names, $loads = null, $fields = [], $options = [])
    {
        foreach ($this->kept() as $file) {
            unlink($this->base . '/profile/torrents/' . $file);
        }
        $torrent = $this->torrent($hash, $options['private'] ?? false);
        $boundary = 'dup' . md5($torrent);
        $body = '';
        foreach ($fields as $field => $value) {
            $body .= '--' . $boundary . "\r\n"
                . 'Content-Disposition: form-data; name="' . $field . '"' . "\r\n\r\n" . $value . "\r\n";
        }
        foreach ($names as $name) {
            $body .= '--' . $boundary . "\r\n"
                . 'Content-Disposition: form-data; name="torrent_file[]"; filename="' . $name . '"' . "\r\n"
                . "Content-Type: application/x-bittorrent\r\n\r\n" . $torrent . "\r\n";
        }
        $body .= '--' . $boundary . "--\r\n";
        return $this->add(
            $loaded ? [self::LOADED, $hash] : [self::LOADED],
            $loads === null ? count($names) : $loads,
            'multipart/form-data; boundary=' . $boundary,
            $body,
            $options,
        );
    }

    private function kept()
    {
        return array_values(array_diff(scandir($this->base . '/profile/torrents'), ['.', '..']));
    }

    /** The info hash of the torrent rtorrent was sent: the load is the only call with a base64 value. */
    private function sentHash()
    {
        foreach ($this->daemon->bodies() as $body) {
            if (preg_match('`<base64>([^<]*)</base64>`', $body, $match)) {
                $torrent = new Torrent(base64_decode($match[1]));
                return $torrent->hash_info();
            }
        }
        return null;
    }
}

<?php

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../php/TorrentSequenceFixtures.php');
require_once(__DIR__ . '/../../php/FakeRtorrentDaemon.php');
require_once(__DIR__ . '/../../php/RtorrentProbeFixture.php');
require_once(__DIR__ . '/../../php/TestTree.php');
require_once(__DIR__ . '/../../../php/Torrent.php');
require_once(__DIR__ . '/../../../plugins/retrackers/suppression.php');

/**
 * plugins/retrackers/update.php reads the torrent it adds trackers to from
 * the session directory, or else from the file the download is tied to, then
 * erases the download and loads the changed torrent in its place.
 *
 * rXMLRPCRequest hands back every string with its backslashes doubled and a
 * backslash put before each double quote. Both paths are paths on disk, so
 * they are looked for in their own bytes. Read as they arrive, the session
 * copy is not found: the download gets no tracker and a line is logged --
 * it is started again if it was added started, and otherwise stays stopped
 * -- or, when it has a readable tied file, the trackers are added to that
 * file's torrent instead.
 *
 * The tied file is the user's own .torrent, typically in a watch directory.
 * The reload sends the changed bytes, and ruTorrent itself does not delete
 * that file. FakeRtorrentDaemon runs no erase handlers; rtorrent's default
 * one, ~_delete_tied, still deletes it on d.erase.
 *
 * update.php is a top level script that takes the hash on its command line,
 * so it is driven where it lives, in a process of its own, with
 * FakeRtorrentDaemon on the other end of its SCGI socket. What is asserted is
 * what that daemon was asked for, and whether the tied file is still on disk
 * afterwards. RetrackersUpdateSequenceTest covers the announce lists the
 * script builds.
 */
class RetrackersUpdateReloadTest extends TestCase
{
    use TorrentSequenceFixtures;

    public const HASH = '0123456789ABCDEF0123456789ABCDEF01234567';

    private $base;
    private $daemon;

    public function setUp()
    {
        $this->base = sys_get_temp_dir() . '/rutorrent-retrackers-reload-' . getmypid();
        @mkdir($this->base . '/profile/settings', 0700, true);
    }

    public function tearDown()
    {
        if ($this->daemon !== null) {
            $this->daemon->stop();
            $this->daemon = null;
        }
        TestTree::remove($this->base);
    }

    public function testTheTorrentIsFoundWhenItsPathHoldsAQuoteOrABackslash()
    {
        // A backslash before a quote also shows a second decoding.
        $name = 'x\\"y';
        $fromSession = [['http://one.test/announce'], ['http://added.test/announce']];

        $printed = $this->addTrackers('', $name . '/');
        $this->assertTrue(
            $this->reloaded($fromSession),
            'the session copy is found and reloaded with the tracker; calls: '
            . implode(', ', $this->daemon->calls()) . '; printed: ' . $printed,
        );

        $printed = $this->addTrackers($name . '.torrent');
        $this->assertTrue(
            $this->reloaded([['http://added.test/announce']]),
            'with no session directory the tied file is found; calls: '
            . implode(', ', $this->daemon->calls()) . '; printed: ' . $printed,
        );

        $printed = $this->addTrackers('tied.torrent', $name . '/');
        $this->assertTrue(
            $this->reloaded($fromSession),
            'the session copy is read, not the tied file beside it; calls: '
            . implode(', ', $this->daemon->calls()) . '; printed: ' . $printed,
        );
    }

    /**
     * rtorrent 0.16 queues the session copy for a thread of its own, so the
     * insert event that runs update.php can come before the file is written.
     */
    public function testASessionCopyWrittenAfterTheEventIsWaitedFor()
    {
        $fromSession = [['http://one.test/announce'], ['http://added.test/announce']];
        $printed = $this->addTrackers('tied.torrent', 'late/', 1);
        $this->assertTrue(
            $this->reloaded($fromSession),
            'the session copy written a second later is read; calls: '
            . implode(', ', $this->daemon->calls()) . '; printed: ' . $printed,
        );

        $started = microtime(true);
        $printed = $this->addTrackers('tied.torrent', 'never/', -1);
        $this->assertTrue(
            $this->reloaded([['http://added.test/announce']]),
            'a session copy that never comes falls back to the tied file; calls: '
            . implode(', ', $this->daemon->calls()) . '; printed: ' . $printed,
        );
        $this->assertTrue(microtime(true) - $started < 15, 'and the wait for it is bounded');
        $this->assertTrue(!is_file($this->base . '/app.log'), 'the readable tied file does not log a missing source');
    }

    public function testAMissingSourceIsLoggedAndTheDownloadIsStarted()
    {
        $printed = $this->addTrackers('', 'missing/', -1);
        $calls = $this->daemon->calls();
        $this->assertTrue(in_array('d.start', $calls, true), 'the download is started: ' . implode(', ', $calls));
        $this->assertTrue(!in_array('d.erase', $calls, true), 'the download is not erased: ' . implode(', ', $calls));
        $this->assertEquals(
            1,
            substr_count((string) @file_get_contents($this->base . '/app.log'), 'retrackers: source-unavailable: ' . self::HASH . '; trackers not updated'),
            'the missing source and its consequence are logged once; printed: ' . $printed,
        );
    }

    public function testTheTiedFileIsKept()
    {
        $printed = $this->addTrackers('xy.torrent');
        $this->assertTrue(
            $this->reloaded([['http://added.test/announce']]),
            'with no session directory the tracker is added to the tied file\'s torrent; calls: '
            . implode(', ', $this->daemon->calls()) . '; printed: ' . $printed,
        );
        $this->assertTrue(
            @file_get_contents($this->base . '/xy.torrent') === $this->trackerlessTorrent(),
            'and the tied file is still there, unchanged',
        );
    }

    public function testUnusableDirectoryIsRefusedBeforeErase()
    {
        $this->addTrackers('tied.torrent', '', 0, '/outside');
        $calls = $this->daemon->calls();
        $this->assertTrue(!in_array('d.erase', $calls, true), 'unusable directory must not erase');
        $this->assertTrue(in_array('d.start', $calls, true), 'running download must restart');
        $this->assertTrue(strpos(
            (string) @file_get_contents($this->base . '/app.log'),
            'retrackers: directory-not-reusable: ' . self::HASH . '; trackers not updated',
        ) !== false, 'refusal is logged');
    }

    public function testLoggingFailureDoesNotPreventRestart()
    {
        $printed = $this->addTrackers('tied.torrent', '', 0, '/outside', true);
        $this->assertTrue(strpos($printed, 'log failure') !== false, 'opening the log throws');
        $calls = $this->daemon->calls();
        $this->assertTrue(!in_array('d.erase', $calls, true), 'the download is not erased');
        $this->assertTrue(in_array('d.start', $calls, true), 'restart precedes failed logging');
    }

    public function testASettingNeverSwitchedOnReloadsWithoutTheSuppressionLock()
    {
        mkdir($this->base . '/profile/settings/retrackers-suppression.lock');
        try {
            $this->addTrackers('', 'session/');
            $this->assertTrue(
                $this->reloaded([['http://one.test/announce'], ['http://added.test/announce']]),
                'the reload is as before: ' . implode(', ', $this->daemon->calls()),
            );
            $this->assertTrue(!is_file($this->base . '/app.log'), 'and nothing is logged');
        } finally {
            rmdir($this->base . '/profile/settings/retrackers-suppression.lock');
        }
    }

    public function testBusySettingsLeaveTheSourceInPlace()
    {
        $path = $this->base . '/profile/settings/retrackers-suppression.lock';
        touch($path);
        $lock = fopen($path, 'r');
        $this->assertTrue(flock($lock, LOCK_EX));
        try {
            $started = microtime(true);
            $cpu = $this->childrenCpu();
            $printed = $this->addTrackers('tied.torrent', '', 0, '', false, ['suppress' => 0, 'lockWait' => 2]);
            $this->assertTrue(microtime(true) - $started >= 2, 'the worker waits RETRACKERS_RELOAD_LOCK_WAIT seconds for the lock');
            $this->assertTrue($this->childrenCpu() - $cpu < 0.5, 'asleep between its tries');
            $this->assertTrue($printed === '', 'the wait can be set before the plugin is loaded: ' . $printed);
        } finally {
            fclose($lock);
            unlink($path);
        }
        $calls = $this->daemon->calls();
        $this->assertTrue(!in_array('d.erase', $calls, true), 'a busy suppression lock refuses before erase');
        $this->assertTrue(in_array('d.start', $calls, true), 'a running source resumes after the refusal');
        $this->assertTrue(strpos($this->log(), 'retrackers: reload-refused: ' . self::HASH . '; trackers not updated; '
            . 'suppression-lock-busy: ' . $path) !== false, 'the refusal names the lock');
    }

    public function testAWorkerWaitsForAPassThatHoldsTheLockLonger()
    {
        // A save or a page load holds the lock for a few seconds here; the
        // worker's own wait is the default.
        $path = $this->base . '/profile/settings/retrackers-suppression.lock';
        $holder = proc_open(
            [PHP_BINARY, '-r', '$lock = fopen($argv[1], "c"); flock($lock, LOCK_EX); echo "held\n"; usleep(2500000);', $path],
            [1 => ['pipe', 'w']],
            $pipes,
        );
        try {
            $this->assertTrue(fgets($pipes[1]) === "held\n", 'the holder took the lock');
            $started = microtime(true);
            $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 1, 'carry' => ['', '1http://one.test/announce']]);
            $this->assertTrue(microtime(true) - $started >= 2, 'the worker waited for the lock');
        } finally {
            fclose($pipes[1]);
            proc_close($holder);
            unlink($path);
        }
        $this->assertTrue($this->reloaded([['http://one.test/announce'], ['http://added.test/announce']]), implode(', ', $this->daemon->calls()));
        $this->assertTrue(!is_file($this->base . '/app.log'), 'and nothing is logged');
    }

    public function testWorkersShareTheLock()
    {
        $path = $this->base . '/profile/settings/retrackers-suppression.lock';
        touch($path);
        $lock = fopen($path, 'r');
        $this->assertTrue(flock($lock, LOCK_SH));
        try {
            $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 1, 'carry' => ['', '1http://one.test/announce'], 'lockWait' => 1]);
        } finally {
            fclose($lock);
            unlink($path);
        }
        $this->assertTrue($this->reloaded([['http://one.test/announce'], ['http://added.test/announce']]), implode(', ', $this->daemon->calls()));
        $this->assertTrue(!is_file($this->base . '/app.log'), 'another worker does not keep it waiting');
    }

    public function testARefusedReloadRestartsBeforeItLogs()
    {
        $path = $this->base . '/profile/settings/retrackers-suppression.lock';
        mkdir($path);
        try {
            $printed = $this->addTrackers('tied.torrent', '', 0, '', true, ['suppress' => 0]);
        } finally {
            rmdir($path);
        }
        $this->assertTrue(strpos($printed, 'log failure') !== false, 'opening the log throws');
        $calls = $this->daemon->calls();
        $this->assertTrue(!in_array('d.erase', $calls, true) && in_array('d.start', $calls, true), 'restart precedes failed logging');
    }

    public function testReloadCarriesLiveDisabledStateAndOwnership()
    {
        $url = 'http://one.test/announce';
        $marker = RetrackersSuppression::marker('');
        $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 1, 'carry' => [$url . ' ', '0' . $url]]);
        $this->assertTrue($this->reloaded([[$url], ['http://added.test/announce']]));
        $this->assertTrue(in_array('t.multicall', $this->daemon->calls(), true), 'reads the live flags');
        $this->assertTrue(in_array('d.hash', $this->daemon->calls(), true), 'waits for the load to become visible');
        $torrent = $this->loaded();
        $this->assertTrue($torrent->libtorrent_resume['trackers'][$url]['enabled'] === 0, 'the live flag is carried');
        $this->assertTrue(
            strpos($this->loadBody(), 'd.custom.set="' . $marker . '","' . $url . ' "') !== false,
            'and so is the ownership',
        );
        $this->assertTrue(!is_file($this->base . '/app.log'), 'a confirmed reload logs nothing');
    }

    public function testAUrlWithABackslashAndAQuoteIsCarriedInItsOwnBytes()
    {
        $url = 'http://one.test/a\\b"c';
        $marker = RetrackersSuppression::marker('');
        $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 1, 'carry' => [$url . ' ', '0' . $url], 'copyAnnounce' => $url]);
        $this->assertTrue($this->reloaded([[$url], ['http://added.test/announce']]));
        $this->assertTrue(($this->loaded()->libtorrent_resume['trackers'][$url]['enabled'] ?? null) === 0, 'the live flag is carried');
        $this->assertTrue(
            strpos($this->loadBody(), 'd.custom.set="' . $marker . '","http://one.test/a\\\\b\\"c "') !== false,
            'and so is the ownership',
        );
    }

    public function testOwnershipIsCarriedOnlyForEveryDisabledCopyOfAUrl()
    {
        $url = 'http://one.test/announce';
        foreach ([
            'enabled again by hand' => [$url . ' ', '1' . $url],
            'disabled by hand' => ['', '0' . $url],
            'one of two copies' => [$url . ' ', '0' . $url, '0' . $url],
        ] as $case => $carry) {
            $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 1, 'carry' => $carry]);
            $this->assertTrue($this->reloaded([[$url], ['http://added.test/announce']]), $case . ' reloads');
            $this->assertTrue(strpos($this->loadBody(), 'retrackers-suppressed-') === false, $case . ': not owned');
        }
    }

    public function testLiveEnabledStateWinsOverAnOldSuppressedSessionCopy()
    {
        $url = 'http://one.test/announce';
        $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 0, 'carry' => ['', '1' . $url], 'copyDisabled' => $url]);
        $this->assertTrue($this->reloaded([[$url], ['http://added.test/announce']]));
        $this->assertTrue($this->loaded()->libtorrent_resume['trackers'][$url]['enabled'] === 1);
        $this->assertTrue(strpos($this->loadBody(), 'retrackers-suppressed-') === false, 'nothing is owned');
    }

    public function testOnlyTrackersTheReloadKeepsAreCarried()
    {
        $url = 'http://one.test/announce';
        $gone = 'http://gone.test/announce';
        $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 1, 'carry' => [$gone . ' ', '0' . $gone, '1' . $url]]);
        $this->assertTrue($this->reloaded([[$url], ['http://added.test/announce']]));
        $this->assertTrue(array_keys($this->loaded()->libtorrent_resume['trackers']) === [$url], 'a tracker not in the torrent is not carried');
        $this->assertTrue(strpos($this->loadBody(), 'retrackers-suppressed-') === false, 'nor is its ownership');
    }

    public function testAnAdditionTheDaemonCannotTakeIsRefusedBeforeErase()
    {
        $url = "http://one.test/a\0b";
        $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 1, 'carry' => [$url . ' ', '0' . $url], 'copyAnnounce' => $url]);
        $calls = $this->daemon->calls();
        $this->assertTrue(!in_array('d.erase', $calls, true), 'refused before erase: ' . implode(', ', $calls));
        $this->assertTrue(strpos($this->log(), 'retrackers: reload-refused: ' . self::HASH . '; trackers not updated') !== false);
    }

    public function testAnUnusableResumeIsRefusedBeforeErase()
    {
        $url = 'http://one.test/announce';
        foreach (['x', ['trackers' => 'x'], ['trackers' => [$url => 'x']]] as $resume) {
            $printed = $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 1, 'carry' => ['', '0' . $url], 'copyResume' => $resume]);
            $calls = $this->daemon->calls();
            $this->assertTrue(
                !in_array('d.erase', $calls, true) && in_array('d.start', $calls, true),
                'refused before erase: ' . implode(', ', $calls) . '; printed: ' . $printed,
            );
            $this->assertTrue(strpos($this->log(), 'retrackers: reload-refused: ' . self::HASH . '; trackers not updated') !== false);
        }
    }

    public function testFlagsAreCarriedToTheUrlLibtorrentReads()
    {
        $url = 'http://one.test/announce';
        $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 1, 'carry' => ['', '0' . $url], 'copyAnnounce' => ' ' . $url . ' ']);
        $this->assertTrue(($this->loaded()->libtorrent_resume['trackers'][$url]['enabled'] ?? null) === 0);
    }

    public function testTheReplacementIsAskedForAgainUntilItAppears()
    {
        $url = 'http://one.test/announce';
        $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 1, 'carry' => ['', '1' . $url], 'seen' => 'late']);
        $this->assertTrue(count(array_keys($this->daemon->calls(), 'd.hash', true)) === 2, 'asked twice');
        $this->assertTrue(!is_file($this->base . '/app.log'), 'a replacement seen late is confirmed');
    }

    public function testUncarriableStateIsRefusedBeforeErase()
    {
        $url = 'http://one.test/announce';
        foreach ([['', '1' . $url, '0' . $url], ['not-a-marker', '1' . $url], ['', 'x' . $url]] as $carry) {
            $this->addTrackers('tied.torrent', 'session/', 0, '', false, ['suppress' => 1, 'carry' => $carry]);
            $calls = $this->daemon->calls();
            $this->assertTrue(
                !in_array('d.erase', $calls, true) && in_array('d.start', $calls, true),
                'refused before erase: ' . implode(', ', $calls),
            );
            $this->assertTrue(strpos($this->log(), 'retrackers: reload-refused: ' . self::HASH . '; trackers not updated') !== false);
        }
    }

    public function testAReplacementNotSeenIsLoggedAfterTheErase()
    {
        $url = 'http://one.test/announce';
        $this->addTrackers('', 'session/', 0, '', false, ['suppress' => 1, 'carry' => ['', '1' . $url], 'seen' => false]);
        $this->assertTrue($this->reloaded([[$url], ['http://added.test/announce']]));
        $this->assertTrue(!in_array('d.start', $this->daemon->calls(), true), 'the erased hash is not started');
        $log = $this->log();
        $this->assertTrue(strpos($log, 'retrackers: reload-unconfirmed: ' . self::HASH
            . '; the download was erased and its replacement was not seen') !== false, $log);
        $this->assertTrue(strpos($log, 'reload-refused') === false);
    }

    /** The CPU seconds of the child processes waited for so far. */
    private function childrenCpu()
    {
        $usage = getrusage(1);
        return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1e6 + $usage['ru_stime.tv_sec'] + $usage['ru_stime.tv_usec'] / 1e6;
    }

    private function repoRoot()
    {
        return realpath(__DIR__ . '/../../..');
    }

    /**
     * Runs plugins/retrackers/update.php for HASH with one tracker to add.
     * The seven values are the multicall it opens with: get_session,
     * d.get_custom4 (1: start the download), d.get_tied_to_file,
     * d.get_custom1, d.get_directory_base, d.is_private and d.get_name.
     *
     * The download is tied to $tied, a file under the case's directory that
     * holds a torrent with no tracker, and rtorrent's session directory is
     * $session there, with a copy that has one; '' leaves either out. The
     * reloaded bytes tell which of the two was read.
     */
    private function addTrackers($tied, $session = '', $sessionLate = 0.0, $directory = '', $throwLog = false, array $suppression = [])
    {
        $root = $this->repoRoot();
        @unlink($this->base . '/app.log');
        if ($this->daemon !== null) {
            $this->daemon->stop();
        }
        $sessionPath = ($session === '') ? '' : $this->base . '/' . $session;
        $tiedPath = ($tied === '') ? '' : $this->base . '/' . $tied;
        if ($sessionPath !== '') {
            @mkdir($sessionPath, 0700);
            $copy = $sessionPath . self::HASH . '.torrent';
            if ($sessionLate > 0) {
                // Written $sessionLate seconds into the run, as rtorrent 0.16
                // does from its session thread after the insert event.
                file_put_contents($this->base . '/late.torrent', $this->announceOnlyTorrent());
                exec('(sleep ' . $sessionLate . '; mv ' . escapeshellarg($this->base . '/late.torrent') . ' '
                    . escapeshellarg($copy) . ') >/dev/null 2>&1 &');
            } elseif ($sessionLate == 0) {
                $source = new Torrent($this->announceOnlyTorrent());
                if (isset($suppression['copyAnnounce'])) {
                    $source->announce($suppression['copyAnnounce']);
                }
                if (isset($suppression['copyResume'])) {
                    $source->libtorrent_resume = $suppression['copyResume'];
                }
                if (isset($suppression['copyDisabled'])) {
                    $source->libtorrent_resume['trackers'][$suppression['copyDisabled']]['enabled'] = 0;
                }
                file_put_contents($copy, (string) $source);
            }
        }
        if ($tiedPath !== '') {
            file_put_contents($tiedPath, $this->trackerlessTorrent());
        }
        // An install whose interface has been opened has a settings cache.
        // This script is driven against a profile of its own, so leave one
        // there rather than have it probe and spend the replies below.
        RtorrentProbeFixture::warmSettingsCache($this->base . '/profile');
        $replies = [[$sessionPath, '1', $tiedPath, '', $directory, 0, 'name']];
        if (isset($suppression['suppress'])) {
            // The live marker and flags, then d.erase, the load and the check
            // that the replacement is there.
            $read = new Torrent($sessionPath !== '' ? $this->announceOnlyTorrent() : $this->trackerlessTorrent());
            $replies[] = $suppression['carry'] ?? [''];
            $replies[] = [0];
            $replies[] = [0];
            if (($suppression['seen'] ?? true) === 'late') {
                $replies[] = [''];
            }
            $replies[] = [($suppression['seen'] ?? true) ? $read->hash_info() : ''];
        }
        $replies[] = [0];
        $replies[] = [0];
        $replies[] = [0];
        $this->daemon = new FakeRtorrentDaemon($replies, $this->base . '/calls.log');

        $driver = $this->base . '/drive-update.php';
        file_put_contents($driver, "<?php\n"
            . (isset($suppression['lockWait']) ? 'define(\'RETRACKERS_RELOAD_LOCK_WAIT\', ' . $suppression['lockWait'] . ");\n" : '')
            . '$_ENV[\'RU_TOP_DIR\'] = \'/tmp/\';' . "\n"
            . '$_ENV[\'RU_PROFILE_PATH\'] = ' . var_export($this->base . '/profile', true) . ";\n"
            . '$_ENV[\'RU_LOG_FILE\'] = ' . var_export($this->base . '/app.log', true) . ";\n"
            . 'require_once(' . var_export($root . '/conf/config.php', true) . ");\n"
            . '$scgi_host = "127.0.0.1";' . "\n"
            . '$scgi_port = ' . $this->daemon->port() . ";\n"
            . '$rpcTimeOut = 10;' . "\n"
            . '$rpcLogCalls = false;' . "\n"
            . 'chdir(' . var_export($root . '/plugins/retrackers', true) . ");\n"
            . 'require_once(' . var_export($root . '/plugins/retrackers/retrackers.php', true) . ");\n"
            . '$trackers = new rRetrackers();' . "\n"
            . '$trackers->list = [["http://added.test/announce"]];' . "\n"
            . (isset($suppression['suppress']) ? '$trackers->suppress = ' . $suppression['suppress'] . ";\n" : '')
            . '$trackers->store();' . "\n"
            . ($throwLog ? 'class ThrowLog { public $context; public function stream_open($p, $m, $o, &$x) { throw new Exception("log failure"); } } stream_wrapper_register("throwlog", "ThrowLog"); $log_file = "throwlog://log";' . "\n" : '')
            . ($throwLog ? 'try { ' : '')
            . 'require(' . var_export($root . '/plugins/retrackers/update.php', true) . ");"
            . ($throwLog ? ' } catch (Throwable $e) { echo $e->getMessage(); }' : '') . "\n");

        $output = [];
        exec(escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg($driver) . ' ' . escapeshellarg(self::HASH) . ' 2>&1', $output);
        return implode("\n", $output);
    }

    /** The torrent the run loaded. */
    private function loaded()
    {
        preg_match('~<base64>([^<]+)</base64>~', $this->loadBody(), $match);
        return new Torrent(base64_decode($match[1] ?? ''));
    }

    private function loadBody()
    {
        foreach ($this->daemon->bodies() as $body) {
            if (strpos($body, '<base64>') !== false) {
                return $body;
            }
        }
        return '';
    }

    private function log()
    {
        return (string) @file_get_contents($this->base . '/app.log');
    }

    /**
     * Whether the run erased the download and then loaded it again with
     * $announceList, the tracker added to the torrent that was read.
     */
    private function reloaded($announceList)
    {
        $calls = $this->daemon->calls();
        $erase = array_search('d.erase', $calls, true);
        $load = -1;
        foreach ($calls as $index => $call) {
            if (strpos($call, 'load') === 0) {
                $load = $index;
            }
        }
        if (($erase === false) || ($load < $erase)) {
            return false;
        }
        foreach ($this->daemon->bodies() as $body) {
            if (preg_match('~<base64>([^<]+)</base64>~', $body, $match)) {
                $torrent = new Torrent(base64_decode($match[1]));
                return $torrent->announce_list() === $announceList;
            }
        }
        return false;
    }
}

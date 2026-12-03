<?php

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../php/FakeRtorrentDaemon.php');
require_once(__DIR__ . '/../../php/RtorrentProbeFixture.php');
require_once(__DIR__ . '/../../php/TestTree.php');

/**
 * RetrackersSuppression::refresh() against FakeRtorrentDaemon, in a process of
 * its own: what it asks the daemon, what it returns and what it logs.
 *
 * The daemon does not run the commands it is sent, so each rTorrent command
 * text is compared whole with the one written out below, for the patterns
 * 'test.', '$dollar' and 'q"x'. Those texts were run on rTorrent itself.
 */
class RetrackersSuppressionApplyTest extends TestCase
{
    private const HASH = '0123456789ABCDEF0123456789ABCDEF01234567';
    private const OTHER = '89ABCDEF0123456789ABCDEF0123456789ABCDEF';
    private const MATCH = 'http://tracker.example/TEST./announce';
    private const SECOND = 'udp://tracker.example:80/test.';
    private const MANUAL = 'http://tracker.example/test./manual';
    private const PATTERNS = ['test.', '$dollar', 'q"x'];
    private const LITERALS = ['string.contains', 'string.contains_i', 'string.equals', 'string.starts_with', 'string.substr'];
    private const EXCLUSIONS = 'retrackers.suppression.exclusions';
    private const READ_MARKER = 'retrackers.suppression.marker';
    // The profile's suppressCheck in each case; a save raises it.
    private const CHECK = 7;
    // The patterns as rTorrent arguments: a leading '$' would run as a command.
    private const NEEDLES = '"test.",(string.substr," $dollar",1),"q\"x"';

    private $base;
    private $daemon;

    public function setUp()
    {
        $this->base = sys_get_temp_dir() . '/rutorrent-suppression-apply-' . getmypid();
        @mkdir($this->base . '/profile/settings', 0700, true);
        RtorrentProbeFixture::warmSettingsCache($this->base . '/profile');
    }

    public function tearDown()
    {
        if ($this->daemon !== null) {
            $this->daemon->stop();
            $this->daemon = null;
        }
        TestTree::remove($this->base);
    }

    public function testOnDisablesMatchingTrackersAndOwnsThem()
    {
        $result = $this->refresh(1, self::PATTERNS, [
            $this->methods(), [], ['body'], [0], $this->listed([self::HASH]), [''],
            ['', '11' . self::MATCH . ' 10' . self::MANUAL . ' '],
            [''], [0],
        ]);
        $this->assertTrue($result === null, 'a confirmed change is a success');
        $this->assertEquals(
            ['system.listMethods', 'method.get', 'method.set', 'method.set_key', 'd.multicall', 'method.get', 'd.custom', 'branch', 'branch', 'd.custom.set'],
            $this->daemon->calls(),
        );
        $this->assertEquals(['', self::EXCLUSIONS], $this->parameters(1), 'the insert handler has its scratch keys');
        $this->assertEquals(['', $this->matchName(), $this->matchBody()], $this->parameters(2), 'the read asks the patterns through one command');
        $this->assertEquals(['', 'event.download.inserted_new', 'retrackers_suppress', $this->handler()], $this->parameters(3));
        $this->assertEquals($this->downloads(), $this->parameters(4));
        $this->assertEquals(['', self::READ_MARKER], $this->parameters(5));
        $this->assertEquals($this->read($this->columnOn()), $this->parameters(6));
        // A hand-disabled match is not taken over; the enabled one is.
        $this->assertEquals([
            self::HASH,
            $this->guard('', [self::MATCH => '1']),
            'cat=' . $this->change('t.disable=', [self::MATCH]) . ',' . $this->setMarkers(self::MATCH . ' '),
            'cat=changed',
        ], $this->parameters(7));
        $this->assertEquals($this->marks([self::HASH]), $this->parameters(8), 'then the download is checked');
    }

    public function testAPageLoadReadsOnlyTheDownloadsNotCheckedYet()
    {
        $result = $this->refresh(1, ['test.'], [
            $this->methods(), [], ['body'], [0], array_merge($this->listed([self::HASH], '1'), $this->listed([self::OTHER])), [''],
            ['', ''], [0],
        ]);
        $this->assertTrue($result === null);
        $this->assertEquals($this->read($this->columnOn(), [self::OTHER]), $this->parameters(6), 'a checked download is not read');
        $this->assertEquals($this->marks([self::OTHER]), $this->parameters(7), 'one that needs no change is checked too');
        $this->assertTrue(count($this->daemon->bodies()) === 8);
    }

    public function testAPageLoadWithEveryDownloadCheckedReadsNothing()
    {
        $result = $this->refresh(1, ['test.'], [$this->methods(), [], ['body'], [0], $this->listed([self::HASH, self::OTHER], '1')]);
        $this->assertTrue($result === null);
        $this->assertEquals(['system.listMethods', 'method.get', 'method.set', 'method.set_key', 'd.multicall'], $this->daemon->calls());
    }

    public function testOnlyTheDownloadsAPassGotThroughAreChecked()
    {
        $result = $this->refresh(1, ['test.'], [
            $this->methods(), [], ['body'], [0], $this->listed([self::HASH, self::OTHER]), [''],
            ['', '11' . self::MATCH . ' ', '', ''], ['changed'], [0],
        ]);
        $this->assertTrue($result === 'retrackersSuppressFailed');
        $this->assertTrue($this->parameters(7)[0] === self::HASH);
        $this->assertEquals($this->marks([self::OTHER]), $this->parameters(8), 'the download the guard refused is read again next time');
    }

    public function testAMarkNotWrittenIsNoFailure()
    {
        // Its download is only read again by the next page load.
        $result = $this->refresh(1, ['test.'], [
            $this->methods(), [], ['body'], [0], $this->listed([self::HASH]), [''], ['', ''], FakeRtorrentDaemon::fault('refused'),
        ]);
        $this->assertTrue($result === null);
        $this->assertTrue(array_slice($this->daemon->calls(), -1) === ['d.custom.set']);
        $this->assertTrue($this->log() === '', 'nor logged: ' . $this->log());
    }

    public function testASaveReadsEveryDownloadUnderANewCheck()
    {
        $result = $this->save([
            $this->methods(), [], ['body'], [0], [self::HASH], [''], ['', '11' . self::MATCH . ' '], [''], [0],
        ]);
        $this->assertTrue($result === null);
        $this->assertTrue($this->storedCheck() === self::CHECK + 1, 'the save raised the check');
        $this->assertEquals(['', 'event.download.inserted_new', 'retrackers_suppress', $this->handler(self::CHECK + 1)], $this->parameters(3));
        $this->assertEquals($this->downloads(false, true), $this->parameters(4), 'every download is read, checked or not');
        $this->assertTrue($this->parameters(7)[0] === self::HASH);
        $this->assertEquals($this->marks([self::HASH], self::CHECK + 1), $this->parameters(8));
    }

    public function testAProfileStoredWithoutACheckChecksWithZero()
    {
        // As stored before suppressCheck existed.
        file_put_contents(
            $this->base . '/profile/settings/retrackers.dat',
            'O:11:"rRetrackers":2:{s:8:"suppress";i:1;s:10:"tosuppress";a:1:{i:0;s:5:"test.";}}',
        );
        $result = $this->run_(
            null,
            [],
            [$this->methods(), [], ['body'], [0], $this->listed([self::HASH]), [''], ['', ''], [0]],
            'echo json_encode(RetrackersSuppression::refresh());',
            false,
        );
        $this->assertTrue($result === null);
        $this->assertTrue($this->parameters(4)[3] === 'string.equals=(d.custom,' . $this->checkKey() . '),"0"');
        $this->assertEquals($this->marks([self::HASH], 0), $this->parameters(7));
    }

    public function testAFailedSaveLeavesEveryDownloadToTheNextPageLoad()
    {
        $this->assertTrue($this->save([FakeRtorrentDaemon::fault('refused')]) === 'retrackersSuppressFailed');
        $this->assertTrue($this->storedCheck() === self::CHECK + 1, 'the check is raised with the form');
    }

    public function testSeveralUrlsChangeInOneCommand()
    {
        $result = $this->refresh(1, self::PATTERNS, [
            $this->methods(), [], ['body'], [0], $this->listed([self::HASH]), [''],
            ['', '11' . self::MATCH . ' 11' . self::SECOND . ' 11' . self::MATCH . ' '],
            [''],
        ]);
        $this->assertTrue($result === null);
        $this->assertEquals([
            self::HASH,
            $this->guard('', [self::MATCH => '11', self::SECOND => '1']),
            'cat=' . $this->change('t.disable=', [self::MATCH, self::SECOND]) . ','
                . $this->setMarkers(self::MATCH . ' ' . self::MATCH . ' ' . self::SECOND . ' '),
            'cat=changed',
        ], $this->parameters(7), 'each copy of a URL is owned');
    }

    public function testAUrlWithABackslashAndAQuoteIsChangedInItsOwnBytes()
    {
        // rXMLRPCRequest hands back a backslash doubled and a quote escaped.
        $url = 'http://tracker.example/TEST.\\a"b/announce';
        $result = $this->refresh(1, ['test.'], [
            $this->methods(), [], ['body'], [0], $this->listed([self::HASH]), [''], ['', '11' . $url . ' '], [''],
        ]);
        $this->assertTrue($result === null, $this->log());
        $this->assertEquals([
            self::HASH,
            $this->guard('', [$url => '1']),
            'cat=' . $this->change('t.disable=', [$url]) . ',' . $this->setMarkers($url . ' '),
            'cat=changed',
        ], $this->parameters(7));
    }

    public function testOffEnablesOnlyTheTrackersTheSettingDisabled()
    {
        $result = $this->refresh(0, ['test.'], [
            [0],
            [self::HASH, '0', self::OTHER, '1'],
            $this->methods(), [''],
            [self::MATCH . ' ', '00' . self::MATCH . ' '],
            [''], [0],
        ]);
        $this->assertTrue($result === null);
        $this->assertEquals(
            ['method.set_key', 'd.multicall', 'system.listMethods', 'method.get', 'd.custom', 'branch', 'branch'],
            $this->daemon->calls(),
            'switched off, nothing is checked',
        );
        $this->assertEquals(['', 'event.download.inserted_new', 'retrackers_suppress', 'cat='], $this->parameters(0), 'new downloads are no longer touched');
        $this->assertEquals($this->downloads(true), $this->parameters(1));
        $this->assertEquals($this->read($this->columnOff()), $this->parameters(4), 'a download without a marker is not read');
        $this->assertEquals([
            self::HASH,
            $this->guard(self::MATCH . ' ', [self::MATCH => '0']),
            'cat=' . $this->change('t.enable=', [self::MATCH]) . ',' . $this->setMarkers(''),
            'cat=changed',
        ], $this->parameters(5), 'only the owned tracker is enabled, and the marker is cleared');
    }

    public function testOffEnablesBothOwnedCopiesWhenOneWasEnabledByHand()
    {
        // Switched off, the patterns no longer decide: an owned URL with one
        // copy enabled since is enabled whole, not left as ambiguous.
        $result = $this->refresh(0, ['test.'], [
            [0], [self::HASH, '0'], $this->methods(), [''],
            [self::MATCH . ' ' . self::MATCH . ' ', '01' . self::MATCH . ' 00' . self::MATCH . ' '],
            [''],
        ]);
        $this->assertTrue($result === null);
        $this->assertEquals([
            self::HASH,
            $this->guard(self::MATCH . ' ' . self::MATCH . ' ', [self::MATCH => '10']),
            'cat=' . $this->change('t.enable=', [self::MATCH]) . ',' . $this->setMarkers(''),
            'cat=changed',
        ], $this->parameters(5));
        $this->assertTrue($this->log() === '');
    }

    public function testDownloadsAreReadInBatchesOf500()
    {
        $hashes = $this->hashes(501);
        $result = $this->refresh(1, ['test.'], [
            $this->methods(), [], ['body'], [0], $this->listed($hashes), [''],
            array_fill(0, 1000, ''), array_fill(0, 500, 0),
            ['', '11' . self::MATCH . ' '],
            [''], [0],
        ]);
        $this->assertTrue($result === null);
        $this->assertEquals(11, count($this->daemon->bodies()));
        $this->assertEquals($this->read($this->columnOn(), array_slice($hashes, 0, 500)), $this->parameters(6));
        $this->assertEquals($this->marks(array_slice($hashes, 0, 500)), $this->parameters(7), 'each batch is checked once read');
        $this->assertEquals($this->read($this->columnOn(), [$hashes[500]]), $this->parameters(8));
        $this->assertTrue($this->parameters(9)[0] === $hashes[500], 'the change is made to the download of its reply');
        $this->assertEquals($this->marks([$hashes[500]]), $this->parameters(10));
    }

    public function testAFailedBatchDoesNotStopTheNext()
    {
        $hashes = $this->hashes(501);
        $result = $this->refresh(1, ['test.'], [
            $this->methods(), [], ['body'], [0], $this->listed($hashes), [''],
            FakeRtorrentDaemon::fault('refused'),
            $hashes,
            ['', '11' . self::MATCH . ' '],
            [''], [0],
        ]);
        $this->assertTrue($result === 'retrackersSuppressFailed');
        $this->assertEquals(11, count($this->daemon->bodies()), 'with every download still there, the batch is not sent again');
        $this->assertTrue($this->parameters(9)[0] === $hashes[500], 'the next batch is still read and changed');
        $this->assertEquals($this->marks([$hashes[500]]), $this->parameters(10), 'only the download read is checked');
        $this->assertTrue($this->log() === 'retrackers: suppression-read-failed: ' . $hashes[0], $this->log());
    }

    public function testADownloadRemovedAfterTheListIsLeftOut()
    {
        // rTorrent answers the calls of a download it no longer has with a
        // fault, which fails the whole batch; rTorrent::loadedHashes() names
        // the rest in upper case.
        $other = strtolower(self::OTHER);
        $result = $this->refresh(1, ['test.'], [
            $this->methods(), [], ['body'], [0], $this->listed([self::HASH, $other]), [''],
            FakeRtorrentDaemon::fault('Could not find info-hash.'),
            [self::OTHER],
            ['', '11' . self::MATCH . ' '],
            [''], [0],
        ]);
        $this->assertTrue($result === null, 'a removed download is no failure');
        $this->assertEquals(['system.listMethods', 'method.get', 'method.set', 'method.set_key', 'd.multicall', 'method.get',
            'd.custom', 'branch', 'd.custom', 'branch', 'download_list', 'd.custom', 'branch', 'branch', 'd.custom.set'], $this->daemon->calls());
        $this->assertEquals($this->marks([$other]), $this->parameters(10), 'and checked');
        $this->assertEquals($this->read($this->columnOn(), [self::HASH, $other]), $this->parameters(6));
        $this->assertEquals($this->read($this->columnOn(), [$other]), $this->parameters(8), 'the download still there is read again');
        $this->assertTrue($this->parameters(9)[0] === $other, 'and changed');
        $this->assertTrue($this->log() === '', 'nothing is logged, the refused batch included: ' . $this->log());
    }

    public function testABatchRefusedAgainIsLoggedWithItsFirstDownload()
    {
        $fault = FakeRtorrentDaemon::fault('refused');
        $start = [$this->methods(), [], ['body'], [0]];
        foreach ([
            // rTorrent::loadedHashes() answers a failure with an empty list too.
            [[$this->listed([self::HASH]), [''], $fault, []], 8, self::HASH],
            [[$this->listed([self::HASH, self::OTHER]), [''], $fault, [self::OTHER], $fault], 9, self::OTHER],
        ] as [$replies, $requests, $logged]) {
            $this->assertTrue($this->refresh(1, ['test.'], array_merge($start, $replies)) === 'retrackersSuppressFailed');
            $this->assertTrue(count($this->daemon->bodies()) === $requests, 'requests: ' . count($this->daemon->bodies()));
            $this->assertTrue($this->log() === 'retrackers: suppression-read-failed: ' . $logged, $this->log());
        }
        // Each download of the batch is gone: nothing is left to read.
        $this->assertTrue($this->refresh(1, ['test.'], array_merge($start, [$this->listed([self::HASH]), [''], $fault, [self::OTHER]])) === null);
        $this->assertTrue(count($this->daemon->bodies()) === 8);
        $this->assertTrue($this->log() === '');
    }

    public function testOffWithoutOwnedTrackersReadsNoTrackers()
    {
        $this->assertTrue($this->refresh(0, [], [[0], [self::HASH, '1']]) === null);
        $this->assertEquals(['method.set_key', 'd.multicall'], $this->daemon->calls());
    }

    public function testOffWithOwnedTrackersOnADaemonWithoutLiteralStringCommands()
    {
        $result = $this->refresh(0, [], [[0], [self::HASH, '0'], ['system.listMethods', 'string.contains']]);
        $this->assertTrue($result === 'retrackersSuppressUnsupported');
        $this->assertEquals(['method.set_key', 'd.multicall', 'system.listMethods'], $this->daemon->calls(), 'nothing is changed');
    }

    public function testStopSwitchesTheSettingOffForThisCall()
    {
        $this->assertTrue($this->refresh(1, ['test.'], [[0], [self::HASH, '1']], 'true') === null);
        $this->assertEquals(['method.set_key', 'd.multicall'], $this->daemon->calls());
        $this->assertTrue($this->parameters(0)[3] === 'cat=');
    }

    public function testASwitchStoredAsAnythingButOneIsOff()
    {
        $this->assertTrue($this->refresh(2, ['test.'], [[0], [self::HASH, '1']]) === null);
        $this->assertEquals(['method.set_key', 'd.multicall'], $this->daemon->calls());
    }

    public function testASettingNeverSwitchedOnAsksNothing()
    {
        @unlink($this->base . '/profile/settings/retrackers-suppression.lock');
        $this->assertTrue($this->refresh(null, ['test.'], []) === null);
        $this->assertEquals([], $this->daemon->calls());
        $this->assertTrue(!file_exists($this->base . '/profile/settings/retrackers-suppression.lock'), 'and takes no lock');
    }

    public function testADaemonWithoutLiteralStringCommandsRefusesOn()
    {
        $result = $this->refresh(1, ['test.'], [['system.listMethods', 'string.contains']]);
        $this->assertTrue($result === 'retrackersSuppressUnsupported');
        $this->assertEquals(['system.listMethods'], $this->daemon->calls(), 'nothing is installed or changed');
    }

    public function testMissingDaemonCommandsAreCreated()
    {
        $fault = FakeRtorrentDaemon::fault('missing');
        $result = $this->refresh(1, self::PATTERNS, [
            $this->methods(), $fault, [0], $fault, [0], [0], $this->listed([self::HASH]), $fault, [0], ['', ''], [0],
        ]);
        $this->assertTrue($result === null);
        $this->assertEquals(['system.listMethods', 'method.get', 'method.insert', 'method.set', 'method.insert',
            'method.set_key', 'd.multicall', 'method.get', 'method.insert', 'd.custom', 'branch', 'd.custom.set'], $this->daemon->calls());
        $this->assertEquals(['', self::EXCLUSIONS, 'multi|private'], $this->parameters(2));
        $this->assertEquals(['', $this->matchName(), 'simple|private', $this->matchBody()], $this->parameters(4));
        $this->assertEquals(['', self::READ_MARKER, 'string|private'], $this->parameters(8));
    }

    public function testTheDaemonsMatchBitDecides()
    {
        // Only the daemon matches, so a URL it marks unmatched is not
        // disabled whatever it holds; one it marks matched but no tracker URL
        // the setting may disable is skipped.
        $refused = ['dht://test./x', 'http://', 'HTTP://h.example/test./upper'];
        $column = '01' . self::MANUAL . ' 11' . self::MATCH . ' ';
        foreach ($refused as $url) {
            $column .= '11' . $url . ' ';
        }
        $result = $this->refresh(1, self::PATTERNS, [$this->methods(), [], ['body'], [0], $this->listed([self::HASH]), [''], ['', $column], ['']]);
        $this->assertTrue($result === null);
        $this->assertEquals([
            self::HASH,
            $this->guard('', [self::MATCH => '1']),
            'cat=' . $this->change('t.disable=', [self::MATCH]) . ',' . $this->setMarkers(self::MATCH . ' '),
            'cat=changed',
        ], $this->parameters(7));
    }

    public function testDuplicatesOwnedTogetherAreEnabledTogether()
    {
        $result = $this->refresh(0, [], [
            [0], [self::HASH, '0'], $this->methods(), [''],
            [self::MATCH . ' ' . self::MATCH . ' ', '00' . self::MATCH . ' 00' . self::MATCH . ' '],
            [''],
        ]);
        $this->assertTrue($result === null);
        $this->assertEquals([
            self::HASH,
            $this->guard(self::MATCH . ' ' . self::MATCH . ' ', [self::MATCH => '00']),
            'cat=' . $this->change('t.enable=', [self::MATCH]) . ',' . $this->setMarkers(''),
            'cat=changed',
        ], $this->parameters(5), 'both flags are checked');
    }

    public function testPartlyOwnedDuplicatesStayAsTheyAre()
    {
        $result = $this->refresh(0, [], [
            [0], [self::HASH, '0'], $this->methods(), [''],
            [self::MATCH . ' ', '00' . self::MATCH . ' 00' . self::MATCH . ' '],
            [''],
        ]);
        $this->assertTrue($result === null);
        $this->assertEquals([
            self::HASH, $this->guard(self::MATCH . ' ', [self::MATCH => '00']), 'cat=' . $this->setMarkers(''), 'cat=changed',
        ], $this->parameters(5), 'one owned copy of two cannot be named, so neither is enabled');
    }

    public function testAnObservedManualEnableDropsOwnershipAndIsReported()
    {
        $result = $this->refresh(1, self::PATTERNS, [
            $this->methods(), [], ['body'], [0], $this->listed([self::HASH]), [''],
            [self::MATCH . ' ' . self::MATCH . ' ', '11' . self::MATCH . ' 10' . self::MATCH . ' '],
            [''], [0],
        ]);
        $this->assertTrue($result === 'retrackersSuppressFailed');
        $this->assertTrue(count($this->daemon->bodies()) === 8, 'a download left ambiguous is not checked');
        $this->assertEquals([
            self::HASH,
            $this->guard(self::MATCH . ' ' . self::MATCH . ' ', [self::MATCH => '10']),
            'cat=' . $this->setMarkers(''),
            'cat=changed',
        ], $this->parameters(7), 'no flag changes, the ownership is dropped');
        $this->assertTrue($this->log() === 'retrackers: suppression-ownership-ambiguous: ' . self::HASH);
    }

    public function testAMixedDuplicateNobodyOwnsIsReportedOnEachLoad()
    {
        $replies = [$this->methods(), [], ['body'], [0], $this->listed([self::HASH]), [''], ['', '10' . self::MATCH . ' 11' . self::MATCH . ' '], [0]];
        foreach ([1, 2] as $load) {
            $this->assertTrue($this->refresh(1, self::PATTERNS, $replies) === 'retrackersSuppressFailed');
            $this->assertTrue(count($this->daemon->bodies()) === 7, 'neither copy is changed, nor the download checked');
            $this->assertTrue($this->log() === 'retrackers: suppression-ownership-ambiguous: ' . self::HASH, 'load ' . $load);
        }
    }

    public function testTrackersAlreadyDisabledAndOwnedNeedNoChange()
    {
        $result = $this->refresh(1, ['test.'], [
            $this->methods(), [], ['body'], [0], $this->listed([self::HASH]), [''], [self::MATCH . ' ', '10' . self::MATCH . ' '], [0],
        ]);
        $this->assertTrue($result === null);
        $this->assertTrue(count($this->daemon->bodies()) === 8, 'the ownership is kept as it is');
        $this->assertEquals($this->marks([self::HASH]), $this->parameters(7), 'and the download is checked');
        $this->assertTrue($this->log() === '');
    }

    public function testSavingBeforeTheFirstSwitchOnAsksNothing()
    {
        // The CLI driver posts an empty form.
        $code = 'echo json_encode(RetrackersSuppression::save());';
        $this->assertTrue($this->run_(null, ['test.'], [[0], [self::HASH, '']], $code) === null);
        $this->assertEquals([], $this->daemon->calls(), 'nothing is installed for a setting never used');
    }

    public function testAChangeSeenByTheGuardIsReported()
    {
        $result = $this->refresh(1, ['test.'], [
            $this->methods(), [], ['body'], [0], $this->listed([self::HASH]), [''], ['', '11' . self::MATCH . ' '], ['changed'], [0],
        ]);
        $this->assertTrue($result === 'retrackersSuppressFailed');
        $this->assertTrue($this->log() === 'retrackers: suppression-state-changed: ' . self::HASH);
        $this->assertTrue(count($this->daemon->bodies()) === 8, 'and the download is not checked');
    }

    public function testARefusedChangeIsLoggedUnlessTheDownloadIsGone()
    {
        $start = [$this->methods(), [], ['body'], [0], $this->listed([self::HASH]), [''], ['', '11' . self::MATCH . ' '],
            FakeRtorrentDaemon::fault('refused')];
        $failed = 'retrackers: suppression-change-failed: ' . self::HASH;
        foreach ([
            [[self::HASH], 'retrackersSuppressFailed', $failed],
            // rTorrent::loadedHashes() answers a failure with an empty list too.
            [[], 'retrackersSuppressFailed', $failed],
            // Removed since its batch was read.
            [[self::OTHER], null, ''],
        ] as [$loaded, $result, $log]) {
            $this->assertTrue($this->refresh(1, ['test.'], array_merge($start, [$loaded])) === $result);
            $this->assertTrue(array_slice($this->daemon->calls(), -2) === ['branch', 'download_list'], implode(',', $this->daemon->calls()));
            // The line alone: the request holds tracker URLs.
            $this->assertTrue($this->log() === $log, $this->log());
        }
    }

    public function testUnreadableStateIsReportedAndOtherDownloadsContinue()
    {
        $match = '11' . self::MATCH . ' ';
        $result = $this->refresh(1, ['test.'], [
            $this->methods(), [], ['body'], [0],
            $this->listed([self::HASH, self::OTHER, self::HASH, self::HASH, self::HASH, self::HASH, 'not-a-hash', strtolower(self::HASH)]),
            [''],
            [
                'not-a-marker', $match,
                '', 'x1' . self::MATCH . ' ',
                '', '1x' . self::MATCH . ' ',
                '', '11' . self::MATCH,
                self::MATCH, $match,
                'not-a-url ', $match,
                '', $match,
            ],
            [''], [0],
        ]);
        $this->assertTrue($result === 'retrackersSuppressFailed');
        $this->assertEquals(9, count($this->daemon->bodies()));
        $this->assertTrue(!in_array('not-a-hash', $this->parameters(6), true), 'a value that is not a hash is not read');
        $this->assertTrue($this->parameters(7)[0] === strtolower(self::HASH), 'the readable download is still changed');
        $this->assertEquals($this->marks([strtolower(self::HASH)]), $this->parameters(8), 'and alone checked');
        $unreadable = 'retrackers: suppression-state-unreadable: ';
        $this->assertTrue($this->log() === implode("\n", [
            $unreadable . self::HASH, $unreadable . self::OTHER, $unreadable . self::HASH,
            $unreadable . self::HASH, $unreadable . self::HASH, $unreadable . self::HASH,
        ]), 'markers and tracker values are words, each followed by a space: ' . $this->log());
    }

    public function testAReplyCutShortIsAFailure()
    {
        $result = $this->refresh(1, ['test.'], [
            $this->methods(), [], ['body'], [0], $this->listed([self::HASH, self::OTHER]), [''], ['', '11' . self::MATCH . ' ', ''],
            [self::HASH, self::OTHER],
        ]);
        $this->assertTrue($result === 'retrackersSuppressFailed');
        $this->assertEquals(8, count($this->daemon->bodies()), 'not even the whole download in it is changed');
        $this->assertTrue($this->log() === 'retrackers: suppression-read-failed: ' . self::HASH);
    }

    public function testEachRefusedStepIsAFailure()
    {
        $methods = $this->methods();
        $fault = FakeRtorrentDaemon::fault('refused');
        foreach ([
            [[$fault], 1],
            [[$methods, $fault, $fault], 3],
            [[$methods, [], $fault, $fault], 4],
            [[$methods, [], [], $fault], 4],
            [[$methods, [], [], [0], $fault], 5],
            [[$methods, [], [], [0], [self::HASH]], 5],
            [[$methods, [], [], [0], $this->listed(['not-a-hash'])], 5],
            [[$methods, [], [], [0], $this->listed([self::HASH]), $fault, $fault], 7],
            [[$methods, [], [], [0], $this->listed([self::HASH]), [''], $fault, [self::HASH]], 9],
            [[$methods, [], [], [0], $this->listed([self::HASH]), [''], ['', '11' . self::MATCH . ' '], $fault], 9],
        ] as [$replies, $asked]) {
            $this->assertTrue($this->refresh(1, ['test.'], $replies) === 'retrackersSuppressFailed');
            $this->assertTrue(count($this->daemon->calls()) === $asked, 'stops at the refused step: ' . implode(',', $this->daemon->calls()));
        }
        foreach ([
            [[$fault], 1],
            [[[0], [self::HASH]], 2],
            [[[0], [self::HASH, '0', self::OTHER], $methods, [''], ['', '', '', '']], 2],
            [[[0], $fault], 2],
            [[[0], [self::HASH, '0'], $fault], 3],
            [[[0], [self::HASH, '0'], $methods, $fault, $fault], 5],
        ] as [$replies, $asked]) {
            $this->assertTrue($this->refresh(0, [], $replies) === 'retrackersSuppressFailed');
            $this->assertTrue(count($this->daemon->calls()) === $asked, 'Off stops at the refused step: ' . implode(',', $this->daemon->calls()));
        }
        $this->assertTrue($this->refresh(1, array_fill(0, 65, 'x'), [$methods, [], [], [0], [self::HASH], [''], ['', ''], ['']])
            === 'retrackersSuppressFailed', 'a corrupt profile');
        $this->assertEquals([], $this->daemon->calls());
    }

    public function testTheLockIsRequiredAndItsRefusalLogged()
    {
        $path = $this->base . '/profile/settings/retrackers-suppression.lock';
        touch($path);
        $lock = fopen($path, 'r');
        $this->assertTrue(flock($lock, LOCK_EX));
        try {
            // A page load leaves a busy lock to the next one, without a notice.
            $this->assertTrue($this->refresh(0, [], []) === null);
            $this->assertEquals([], $this->daemon->calls());
            $this->assertTrue(strpos($this->log(), 'retrackers: suppression-lock-busy: ' . $path) !== false);
            // Switching the setting off is reported.
            $this->assertTrue($this->refresh(1, ['test.'], [], 'true') === 'retrackersSuppressFailed');
        } finally {
            fclose($lock);
        }
        $this->assertEquals([], $this->daemon->calls());
        $this->assertTrue(strpos($this->log(), 'retrackers: suppression-lock-busy: ' . $path) !== false);
        // Reload workers share the lock; a pass holds it alone.
        $lock = fopen($path, 'r');
        $this->assertTrue(flock($lock, LOCK_SH));
        try {
            $this->assertTrue($this->refresh(0, [], []) === null);
            $this->assertEquals([], $this->daemon->calls());
            $this->assertTrue(strpos($this->log(), 'retrackers: suppression-lock-busy: ' . $path) !== false);
            $this->assertTrue($this->refresh(1, ['test.'], [], 'true') === 'retrackersSuppressFailed');
        } finally {
            fclose($lock);
        }
        $this->assertEquals([], $this->daemon->calls());
        $this->assertTrue(strpos($this->log(), 'retrackers: suppression-lock-busy: ' . $path) !== false);
        unlink($path);
        mkdir($path);
        $this->assertTrue($this->refresh(0, [], []) === 'retrackersSuppressFailed');
        $this->assertTrue(strpos($this->log(), 'retrackers: suppression-lock-unavailable: ' . $path) !== false);
        rmdir($path);
    }

    public function testASaveWaitsForReloadWorkersToLetGo()
    {
        $path = $this->base . '/profile/settings/retrackers-suppression.lock';
        $holder = proc_open(
            [PHP_BINARY, '-r', '$lock = fopen($argv[1], "c"); flock($lock, LOCK_SH); echo "held\n"; usleep(2500000);', $path],
            [1 => ['pipe', 'w']],
            $pipes,
        );
        try {
            $this->assertTrue(fgets($pipes[1]) === "held\n", 'the worker took the lock');
            $started = microtime(true);
            $result = $this->save([
                $this->methods(), [], ['body'], [0], [self::HASH], [''], ['', '11' . self::MATCH . ' '], [''], [0],
            ]);
            $this->assertTrue(microtime(true) - $started >= 2, 'the save waited for the lock');
        } finally {
            fclose($pipes[1]);
            proc_close($holder);
        }
        $this->assertTrue($result === null);
        $this->assertTrue($this->storedCheck() === self::CHECK + 1, 'the form is stored');
        $this->assertEquals(['', 'event.download.inserted_new', 'retrackers_suppress', $this->handler(self::CHECK + 1)], $this->parameters(3));
        $this->assertEquals($this->marks([self::HASH], self::CHECK + 1), $this->parameters(8), 'and applied');
    }

    public function testASaveThatCannotGetTheLockStoresNothing()
    {
        $path = $this->base . '/profile/settings/retrackers-suppression.lock';
        touch($path);
        $lock = fopen($path, 'r');
        $this->assertTrue(flock($lock, LOCK_SH));
        try {
            $started = microtime(true);
            $result = $this->save([$this->methods()]);
            $this->assertTrue(microtime(true) - $started >= 3, 'the save waited for the lock');
        } finally {
            fclose($lock);
        }
        $this->assertTrue($result === 'retrackersSuppressBusy');
        $this->assertEquals([], $this->daemon->calls(), 'nothing is applied');
        $this->assertTrue($this->storedCheck() === self::CHECK, 'nor stored');
        $this->assertTrue(strpos($this->log(), 'retrackers: suppression-lock-busy: ' . $path) !== false);
    }

    public function testDoneSwitchesTheSettingOff()
    {
        $replies = [[0, 0], [0], [self::HASH, '0'], $this->methods(), [''],
            [self::MATCH . ' ', '00' . self::MATCH . ' '], ['']];
        $this->assertTrue($this->run_(1, ['test.'], $replies, $this->done()) === '');
        $this->assertTrue($this->parameters(1)[3] === 'cat=', 'new downloads are left alone');
        $this->assertTrue($this->parameters(6)[2] === 'cat=' . $this->change('t.enable=', [self::MATCH]) . ',' . $this->setMarkers(''), 'owned trackers are enabled again');
        $this->assertTrue($this->run_(1, ['test.'], [[0, 0], FakeRtorrentDaemon::fault('refused')], $this->done())
            === 'thePlugins.get("retrackers").showError("theUILang.retrackersSuppressFailed");', 'a failure is shown');
    }

    // The insert handler. It disables each enabled tracker that matches,
    // unless a disabled copy of its URL matches too, and appends the URLs it
    // disabled to the marker; the scratch keys are cleared around it. Then it
    // marks the download as checked with $check.
    private function handler($check = self::CHECK)
    {
        $exclusion = 'method.set_key=' . self::EXCLUSIONS . ',(t.url)';
        $match = $this->suppressible() . ',' . self::q('string.contains_i=(t.url),' . self::NEEDLES);
        $enabled = 'and=$t.is_enabled=,' . self::q($match);
        $eligible = 'and=' . self::q($enabled) . ',' . self::q('not=(method.has_key,' . self::EXCLUSIONS . ',(t.url))');
        $clear = self::t('branch=' . self::q($match) . ',' . self::q($exclusion));
        $exclude = self::t('branch=' . self::q('and=' . self::q('not=$t.is_enabled=') . ',' . self::q($match)) . ','
            . self::q($exclusion . ',cat=1'));
        $disable = self::t('branch=' . self::q($eligible) . ',' . self::q('cat=$t.disable=,$t.url=," "'));
        $apply = 'branch=' . self::q('cat=' . self::t('branch=' . self::q($eligible) . ',cat=1')) . ','
            . self::q('d.custom.set=' . $this->marker() . ',(cat,(d.custom,' . $this->marker() . '),' . $disable . ')');
        return 'branch=' . self::q('cat=' . self::t('branch=' . self::q($enabled) . ',cat=1')) . ',{'
            . self::q('cat=' . $clear . ',' . $exclude) . ',' . self::q($apply) . ',' . self::q('cat=' . $clear) . '},cat= ; '
            . 'd.custom.set=' . $this->checkKey() . ',"' . $check . '"';
    }

    // A tracker URL the setting may disable: http, https or udp, with more
    // than the scheme and no space.
    private function suppressible()
    {
        $schemes = '"http://","https://","udp://"';
        return 'and=(string.starts_with,(t.url),' . $schemes . '),' . self::q('not=(string.equals,(t.url),' . $schemes . ')') . ','
            . self::q('not=(string.contains,(t.url)," ")');
    }

    private function matchName()
    {
        return 'retrackers.suppression.match.' . substr(hash('sha256', ''), 0, 32);
    }

    private function matchBody()
    {
        return 'string.contains_i=(argument.0),' . self::NEEDLES;
    }

    // The downloads to read: with the setting off, each with whether it has no
    // marker; on a page load, each with whether it is checked; on a save, all.
    private function downloads($off = false, $save = false)
    {
        if ($save) {
            return ['', 'main', 'd.hash='];
        }
        return array_merge(['', 'main', 'd.hash='], [$off ? 'not=(d.custom,' . $this->marker() . ')'
            : 'string.equals=(d.custom,' . $this->checkKey() . '),"' . self::CHECK . '"']);
    }

    // For each of $hashes, its marker, then $column with the marker in READ_MARKER.
    private function read($column, array $hashes = [self::HASH])
    {
        $read = [];
        foreach ($hashes as $hash) {
            array_push($read, $hash, $this->marker(), $hash, 'cat=(' . self::READ_MARKER . '.set,(d.custom,' . $this->marker() . ')),1', $column);
        }
        return $read;
    }

    // With the setting on: in a download where an enabled tracker matches,
    // each matching tracker with bit 1 and each one the marker names with
    // bit 0; elsewhere each named tracker with the bit the patterns give it.
    private function columnOn()
    {
        $matches = '(' . $this->matchName() . ',(t.url))';
        $row = 'branch=' . $matches . ',' . self::q('branch=' . self::q($this->suppressible()) . ',' . self::q('cat=1,(t.is_enabled),(t.url)," "'))
            . ',' . self::q($this->named('0'));
        return 'branch=(' . $this->matchName() . ',(cat,' . self::t('branch=(t.is_enabled),' . self::q('cat=(t.url)," "')) . ')),'
            . self::q('cat=' . self::t($row)) . ',' . self::q($this->owned('(branch,' . $matches . ',cat=1,cat=0)'));
    }

    private function columnOff()
    {
        return $this->owned('0');
    }

    private function owned($bit)
    {
        return 'branch=(string.equals,(' . self::READ_MARKER . '),""),cat=,' . self::q('cat=' . self::t($this->named($bit)));
    }

    private function named($bit)
    {
        return 'branch=(string.contains,(' . self::READ_MARKER . '),(cat,(t.url)," ")),'
            . self::q('branch=(string.contains,(t.url)," "),cat=,' . self::q('cat=' . $bit . ',(t.is_enabled),(t.url)," "'));
    }

    // The flags each URL had when read, and the marker, or the change is not made.
    private function guard($saved, array $flags)
    {
        $guard = [self::equals('d.custom=' . $this->marker(), $saved)];
        foreach ($flags as $url => $read) {
            $guard[] = self::equals('cat=' . self::t('branch=' . self::q(self::equals('t.url=', $url)) . ',t.is_enabled=,cat='), $read);
        }
        return 'and=' . implode(',', array_map([self::class, 'q'], $guard));
    }

    // $command for each tracker with one of $urls that is enabled for
    // t.disable= or disabled for t.enable=.
    private function change($command, array $urls)
    {
        $conditions = array_map(function ($url) {
            return self::equals('t.url=', $url);
        }, $urls);
        $match = count($conditions) === 1 ? $conditions[0] : 'or=' . implode(',', array_map([self::class, 'q'], $conditions));
        $state = $command === 't.enable=' ? 'not=$t.is_enabled=' : 't.is_enabled=';
        return self::t('branch=' . self::q('and=' . self::q($state) . ',' . self::q($match)) . ',' . $command . ',cat=');
    }

    // The ownership marker set to $value; a change also clears the check mark.
    private function setMarkers($value)
    {
        return '(d.custom.set,' . $this->marker() . ',' . self::q($value) . '),(d.custom.set,' . $this->checkKey() . ',"")';
    }

    private static function equals($getter, $value)
    {
        return 'equal=' . self::q($getter) . ',' . self::q('cat=' . self::q($value));
    }

    // rTorrent quoting: a backslash before each backslash and double quote.
    private static function q($value)
    {
        return '"' . strtr($value, ['\\' => '\\\\', '"' => '\\"']) . '"';
    }

    private static function t($row)
    {
        return '(t.multicall,,' . self::q($row) . ')';
    }

    /** $count download hashes, in order. */
    private function hashes($count)
    {
        return array_map(function ($i) {
            return sprintf('%040X', $i);
        }, range(0, $count - 1));
    }

    private function methods()
    {
        return array_merge(['system.listMethods'], self::LITERALS);
    }

    /**
     * Stores the setting, then runs refresh($stop) in a process of its own
     * with $replies answering it. Returns what refresh() returned.
     */
    private function refresh($suppress, array $patterns, array $replies, $stop = 'false')
    {
        return $this->run_($suppress, $patterns, $replies, 'echo json_encode(RetrackersSuppression::refresh(' . $stop . '));');
    }

    private function save(array $replies)
    {
        return $this->run_(1, self::PATTERNS, $replies, 'echo json_encode(RetrackersSuppression::save());');
    }

    private function done()
    {
        return '$jResult = ""; require(' . var_export(realpath(__DIR__ . '/../../../plugins/retrackers/done.php'), true)
            . '); echo json_encode($jResult);';
    }

    private function run_($suppress, array $patterns, array $replies, $code, $store = true)
    {
        if ($this->daemon !== null) {
            $this->daemon->stop();
        }
        @unlink($this->base . '/app.log');
        $this->daemon = new FakeRtorrentDaemon($replies, $this->base . '/calls.log');
        $root = realpath(__DIR__ . '/../../..');
        $driver = $this->base . '/drive.php';
        file_put_contents($driver, "<?php\n"
            . '$_ENV[\'RU_PROFILE_PATH\'] = ' . var_export($this->base . '/profile', true) . ";\n"
            . '$_ENV[\'RU_LOG_FILE\'] = ' . var_export($this->base . '/app.log', true) . ";\n"
            . 'require_once(' . var_export($root . '/conf/config.php', true) . ");\n"
            . '$scgi_host = "127.0.0.1";' . "\n"
            . '$scgi_port = ' . $this->daemon->port() . ";\n"
            . 'require_once(' . var_export($root . '/plugins/retrackers/retrackers.php', true) . ");\n"
            . ($store ? '$settings = new rRetrackers();' . "\n"
                . '$settings->suppress = ' . var_export($suppress, true) . ";\n"
                . '$settings->tosuppress = ' . var_export($patterns, true) . ";\n"
                . '$settings->suppressCheck = ' . self::CHECK . ";\n"
                . '$settings->store();' . "\n" : '')
            . $code . "\n");
        $output = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($driver) . ' 2>&1', $output);
        $printed = implode("\n", $output);
        $this->assertTrue(preg_match('/^(null|"[^\n]*")$/', $printed) === 1, 'the driver ran: ' . $printed);
        return json_decode($printed);
    }

    /**
     * The string parameters of the $index-th request, as the daemon parses
     * them; of each of its calls in turn when it is a system.multicall.
     */
    private function parameters($index)
    {
        $body = $this->daemon->bodies()[$index] ?? '';
        preg_match_all('~(?:<param>|\r\n)<value><string>(.*)</string></value>~Us', $body, $found);
        return array_map(function ($value) {
            return html_entity_decode($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
        }, $found[1]);
    }

    private function marker()
    {
        return 'retrackers-suppressed-' . hash('sha256', '');
    }

    private function checkKey()
    {
        return 'retrackers-checked-' . hash('sha256', '');
    }

    /** $hashes as the list answers them, each with $checked: whether its check mark holds the check. */
    private function listed(array $hashes, $checked = '0')
    {
        $rows = [];
        foreach ($hashes as $hash) {
            array_push($rows, $hash, $checked);
        }
        return $rows;
    }

    // What marks each of $hashes as checked with $check.
    private function marks(array $hashes, $check = self::CHECK)
    {
        $marks = [];
        foreach ($hashes as $hash) {
            array_push($marks, $hash, $this->checkKey(), (string) $check);
        }
        return $marks;
    }

    /** suppressCheck as the profile holds it. */
    private function storedCheck()
    {
        $stored = (string) @file_get_contents($this->base . '/profile/settings/retrackers.dat');
        return preg_match('/s:13:"suppressCheck";i:(\d+);/', $stored, $found) === 1 ? (int) $found[1] : null;
    }

    /** The application log without its timestamps. */
    private function log()
    {
        return trim(preg_replace('/^\[[^]]*\] /m', '', (string) @file_get_contents($this->base . '/app.log')));
    }
}

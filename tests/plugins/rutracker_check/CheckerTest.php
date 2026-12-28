<?php

/**
 * Focused regression tests for plugins/rutracker_check/check.php.
 *
 * The runner, the assertions and the XMLRPC test double live in TestLib.php;
 * this file keeps only the checker-specific fakes: the real ruTrackerChecker
 * (evaled out of check.php), a fixture-based Torrent and a recording rTorrent.
 *
 * Two rollback tests deliberately exhaust the waitForLoad poll budget and each
 * spend about two seconds in usleep; every other test completes immediately.
 */

require __DIR__ . '/TestLib.php';

function loadClassDefinition($filename, $className)
{
    $source = file_get_contents($filename);
    $offset = strpos($source, 'class ' . $className);
    if ($offset === false) {
        throw new RuntimeException("Class {$className} was not found in {$filename}");
    }
    // ruTrackerChecker is the final declaration in check.php.
    return substr($source, $offset);
}

function getCmd($command)
{
    return $command;
}

class FileUtil
{
    public static $log = [];

    public static function addslash($path)
    {
        return rtrim($path, '/') . '/';
    }

    public static function toLog($message)
    {
        self::$log[] = $message;
    }
}

class Torrent
{
    public static $fixtures = [];
    public $info = [];
    private $hash = '';
    private $hasErrors = false;
    private $announceUrl = '';
    private $announceList = [];
    private $commentUrl = '';

    public function __construct($source)
    {
        $fixture = is_array($source) ? $source : (self::$fixtures[$source] ?? ['errors' => true]);
        $this->hash = $fixture['hash'] ?? '';
        $this->info = $fixture['info'] ?? [];
        $this->hasErrors = !empty($fixture['errors']);
        $this->announceUrl = $fixture['announce'] ?? '';
        $this->announceList = $fixture['announce_list'] ?? [];
        $this->commentUrl = $fixture['comment'] ?? '';
    }

    public function errors()
    {
        return $this->hasErrors;
    }

    public function hash_info()
    {
        return $this->hash;
    }

    public function announce()
    {
        return $this->announceUrl;
    }

    public function announce_list()
    {
        return $this->announceList;
    }

    public function comment()
    {
        return $this->commentUrl;
    }
}

class rTorrent
{
    public static $source = false;
    public static $sendResult = false;
    public static $lastSend = null;
    public static $sends = [];

    public static function canReplaceInDirectory($directory)
    {
        return true;
    }

    public static function getSource($hash)
    {
        return self::$source;
    }

    public static function sendTorrent($torrent, $isStart, $isAddPath, $directory, $label, $saveTorrent, $isFast, $isNew = true, $addition = null)
    {
        self::$lastSend = compact('torrent', 'isStart', 'isAddPath', 'directory', 'label', 'saveTorrent', 'isFast', 'isNew', 'addition');
        self::$sends[] = self::$lastSend;
        return self::$sendResult;
    }

    // rTorrent::additionCommand(): each value quoted on its own, joined with
    // the comma rtorrent separates arguments with. Written out rather than
    // called through, because this file stands in for rTorrent instead of
    // loading it -- and the exact strings the assertions below pin are what
    // this double exists to expose.
    public static function additionCommand($command, ...$values)
    {
        $quoted = [];
        foreach ($values as $value) {
            $quoted[] = '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $value) . '"';
        }
        return getCmd($command . '=') . implode(',', $quoted);
    }
}

eval(loadClassDefinition(
    __DIR__ . '/../../../plugins/rutracker_check/check.php',
    'ruTrackerChecker',
));

class CheckerProbe extends ruTrackerChecker
{
    public static function setStateForTest($hash, $state)
    {
        return parent::setState($hash, $state);
    }

    public static function getStateForTest($hash, &$state, &$time, &$successful_time, &$label)
    {
        return parent::getState($hash, $state, $time, $successful_time, $label);
    }
}

// Minimal double for makeClient(): only the status matters to the tests.
class Snoopy
{
    public static $nextStatus = 200;

    public $status = 0;
    public $results = '';
    public $read_timeout = 0;
    public $_fp_timeout = 0;
    public $agent = '';

    public function fetchComplex($url, $method = 'GET', $contentType = '', $body = '')
    {
        $this->status = self::$nextStatus;
        return true;
    }
}

class CheckerTest
{
    public const SNAPSHOT_KEY = 'd.get_directory_base|d.get_custom1|d.get_throttle_name|d.get_connection_seed|d.get_state|d.is_open|d.stop|d.close';
    public const GETSTATE_KEY = 'd.get_custom|d.get_custom|d.get_custom|d.get_custom1';
    public const PREFLIGHT_KEY = 'd.get_custom|d.get_state|d.is_open';
    public const PREFLIGHT_KEY_COMMANDS = ['d.get_custom', 'd.get_state', 'd.is_open'];

    // The ownership marker as it goes on the wire. d.set_custom takes a key and
    // a value, and each is quoted on its own, so the marker is the last
    // argument and the closing quote is the last byte of the command.
    public const MARKER_PREFIX = 'd.set_custom="chk-replacement","';

    public function testStartedReplacementSucceeds()
    {
        $this->resetFakes();
        $this->stageHappyReplacement(sys_get_temp_dir());
        rXMLRPCRequest::queue('d.start', true, false, [0]);
        rXMLRPCRequest::queue(['d.get_state', 'd.is_open'], true, false, [1, 1]);

        strictAssertSame(null, ruTrackerChecker::createTorrent('new-torrent', 'OLD'), 'a started replacement should succeed');
        strictAssertSame(false, rTorrent::$lastSend['isStart'], 'the replacement must be staged stopped');
        strictAssertSame(sys_get_temp_dir(), rTorrent::$lastSend['directory'], 'the staged copy must reuse the old base directory');
        strictAssertSame('label', rTorrent::$lastSend['label'], 'the staged copy must reuse the old label');
        $addition = rTorrent::$lastSend['addition'];
        strictAssertTrue(strpos($addition[0], self::MARKER_PREFIX) === 0, 'the ownership marker must be the first load command');
        strictAssertTrue(in_array('d.set_connection_seed="seed-value"', $addition, true), 'the connection seed must be forwarded');
        strictAssertTrue(in_array('d.set_throttle_name="slow"', $addition, true), 'the throttle must be forwarded');
        strictAssertSame(
            ['view.set_visible="rat_2"', 'view.set_visible="rat_7"', 'view.set_visible="rat_9"'],
            $this->membershipCommands($addition),
            'exactly the rat_N view memberships must be forwarded, all visible when all are confirmed',
        );

        $waits = $this->requestIndexes('d.get_custom');
        $oldErases = $this->requestIndexes('d.erase', 'OLD');
        strictAssertSame(1, count($oldErases), 'the old hash must be erased exactly once');
        strictAssertTrue(count($waits) === 1 && $oldErases[0] > $waits[0], 'the old hash may be erased only after the staged copy is confirmed');
        strictAssertSame(1, count($this->requestIndexes('d.start', 'NEW')), 'the replacement must be started after commit');

        $clears = rXMLRPCRequest::requestsFor('d.set_custom');
        strictAssertSame(1, count($clears), 'the replacement marker must be cleared exactly once');
        strictAssertSame(['NEW', 'chk-replacement', ''], $clears[0]['commands'][0]->params, 'the marker clear must target the new hash');
    }

    // rTorrent runs a load command list inside ONE try block: the first
    // input_error aborts every command after it, plus rTorrent's own
    // d.state.set and event.download.inserted_new. view.set_visible throws
    // that error for a view that does not exist, and views are runtime state:
    // every rat_N is gone after a restart until ruTorrent's ratio plugin
    // recreates it. An unconfirmed membership must therefore ride along as
    // d.views.push_back_unique -- the attribute write never throws -- both to
    // keep the list abort-free and because an empty d.views would let the
    // ratio plugin's default-group insert hook re-home the replacement into
    // the default ratio group, whose action can be erase-data.
    public function testMissingRatioViewIsForwardedAsAttributeOnly()
    {
        $this->resetFakes();
        $this->withDebugLog(function (): void {
            $this->stageTorrents();
            rXMLRPCRequest::queue('d.hash', true, true, []);
            $this->queueViews(
                ['main', 'rat_2', 'rat_7', 'rat_9'],
                ['main', 'default', 'seeding', 'rat_2', 'rat_9'],  // rat_7 did not survive the restart
            );
            $this->queueSnapshot(sys_get_temp_dir(), 1, 1);
            $this->queueLoadConfirmed();
            rXMLRPCRequest::queue('d.erase', true, false, [0]);
            rXMLRPCRequest::queue('d.set_custom', true, false, []);
            rXMLRPCRequest::queue('d.start', true, false, [0]);
            rXMLRPCRequest::queue(['d.get_state', 'd.is_open'], true, false, [1, 1]);

            strictAssertSame(
                null,
                ruTrackerChecker::createTorrent('new-torrent', 'OLD'),
                'a missing view must cost nothing but the visible membership',
            );
            strictAssertSame(
                [
                    'view.set_visible="rat_2"',
                    'd.views.push_back_unique="rat_7"',
                    'view.set_visible="rat_9"',
                ],
                $this->membershipCommands(rTorrent::$lastSend['addition']),
                'a confirmed membership stays visible; the missing one becomes the d.views attribute only',
            );
            $viewList = $this->requestIndexes('view_list');
            $snapshots = $this->requestIndexes(self::SNAPSHOT_KEY);
            strictAssertSame(
                1,
                count($viewList),
                'the live view list is read exactly once per replacement',
            );
            strictAssertTrue(
                count($snapshots) === 1 && $viewList[0] < $snapshots[0],
                'the view list must be read while the old torrent still runs, before the stop/close',
            );
            $line = strictAssertOneLogMatching(
                FileUtil::$log,
                'rat_7',
                'an attribute-only membership is never silent',
            );
            strictAssertEnglish($line, 'the attribute-only line');
        });
    }

    public function testUnreadableViewListForwardsEveryRatioViewAsAttributeOnly()
    {
        $this->resetFakes();
        $this->withDebugLog(function (): void {
            $this->stageTorrents();
            rXMLRPCRequest::queue('d.hash', true, true, []);
            $this->queueViews(['main', 'rat_2', 'rat_9'], false); // nothing queued: view.list faults
            $this->queueSnapshot(sys_get_temp_dir(), 1, 1);
            $this->queueLoadConfirmed();
            rXMLRPCRequest::queue('d.erase', true, false, [0]);
            rXMLRPCRequest::queue('d.set_custom', true, false, []);
            rXMLRPCRequest::queue('d.start', true, false, [0]);
            rXMLRPCRequest::queue(['d.get_state', 'd.is_open'], true, false, [1, 1]);

            strictAssertSame(
                null,
                ruTrackerChecker::createTorrent('new-torrent', 'OLD'),
                'an unreadable view list must not abort the replacement',
            );
            strictAssertSame(
                ['d.views.push_back_unique="rat_2"', 'd.views.push_back_unique="rat_9"'],
                $this->membershipCommands(rTorrent::$lastSend['addition']),
                'every unconfirmed membership becomes the d.views attribute, none stays view.set_visible',
            );
            $line = strictAssertOneLogMatching(
                FileUtil::$log,
                'rat_2,rat_9',
                'the attribute-only memberships are named',
            );
            strictAssertEnglish($line, 'the unreadable-view-list line');
        });
    }

    // Most replacements belong to no ratio group at all: d.views comes back
    // with nothing matching rat_\d+, so there is no membership to confirm and
    // the view.list round trip would buy nothing. createTorrent() skips it --
    // a lookup whose answer nothing uses is a round trip wasted between the
    // tracker check and the load.
    public function testNoRatioViewsSkipsTheViewListLookup()
    {
        $this->resetFakes();
        $this->stageTorrents();
        rXMLRPCRequest::queue('d.hash', true, true, []);
        // rat_bad and rat_2_extra do not match rat_\d+. view_list is NOT
        // queued, so asking for it anyway would surface as a fault.
        $this->queueViews(['main', 'rat_bad', 'rat_2_extra'], false);
        $this->queueSnapshot(sys_get_temp_dir(), 1, 1);
        $this->queueLoadConfirmed();
        rXMLRPCRequest::queue('d.erase', true, false, [0]);
        rXMLRPCRequest::queue('d.set_custom', true, false, []);
        rXMLRPCRequest::queue('d.start', true, false, [0]);
        rXMLRPCRequest::queue(['d.get_state', 'd.is_open'], true, false, [1, 1]);

        strictAssertSame(
            null,
            ruTrackerChecker::createTorrent('new-torrent', 'OLD'),
            'a replacement without ratio groups must succeed without a view list read',
        );
        $keys = array_map(function ($request) {
            return $request['key'];
        }, rXMLRPCRequest::$requests);
        strictAssertTrue(
            !in_array('view_list', $keys, true),
            'no ratio views were collected, so view.list must never be asked for: saw ' . implode(',', $keys),
        );
        strictAssertSame(
            [],
            $this->membershipCommands(rTorrent::$lastSend['addition']),
            'and no membership command can be emitted either',
        );
    }

    public function testStoppedOpenReplacementUsesOpen()
    {
        $this->resetFakes();
        $this->stageHappyReplacement(sys_get_temp_dir(), 0, 1);
        rXMLRPCRequest::queue('d.open', true, false, [0]);
        rXMLRPCRequest::queue(['d.get_state', 'd.is_open'], true, false, [0, 1]);

        strictAssertSame(null, ruTrackerChecker::createTorrent('new-torrent', 'OLD'), 'a stopped-but-open replacement should succeed');
        strictAssertSame(1, count($this->requestIndexes('d.open', 'NEW')), 'a stopped-but-open torrent must be reopened, not started');
        strictAssertSame(0, count($this->requestIndexes('d.start')), 'a stopped torrent must never be started');
    }

    public function testFullyStoppedReplacementSkipsActivation()
    {
        $this->resetFakes();
        $base = sys_get_temp_dir() . '/rut-check-stopped-' . bin2hex(random_bytes(5));
        mkdir($base, 0777, true);
        file_put_contents($base . '/old.mkv', 'old');
        $this->stageHappyReplacement($base, 0, 0, ['name' => 'old.mkv'], ['name' => 'new.mkv']);

        try {
            strictAssertSame(null, ruTrackerChecker::createTorrent('new-torrent', 'OLD'), 'a fully stopped replacement should still commit');
            strictAssertSame(0, count($this->requestIndexes('d.start')), 'a fully stopped torrent must not be started');
            strictAssertSame(0, count($this->requestIndexes('d.open')), 'a fully stopped torrent must not be opened');
            strictAssertTrue(!file_exists($base . '/old.mkv'), 'cleanup must still run for a stopped replacement');
            strictAssertSame(1, count(rXMLRPCRequest::requestsFor('d.set_custom')), 'the marker must still be cleared for a stopped replacement');
        } finally {
            strictRemoveTree($base);
        }
    }

    public function testStartedReplacementMayRemainClosedWhileWaitingForSchedulerSlot()
    {
        $this->resetFakes();
        $this->stageHappyReplacement(sys_get_temp_dir(), 1, 1);
        rXMLRPCRequest::queue('d.start', true, false, [0]);
        // Started but still closed: the scheduler has not granted a slot yet.
        rXMLRPCRequest::queue(['d.get_state', 'd.is_open'], true, false, [1, 0]);

        strictAssertSame(null, ruTrackerChecker::createTorrent('new-torrent', 'OLD'), 'a started-but-closed replacement is an activation success');
        strictAssertSame(1, count($this->requestIndexes('d.start', 'NEW')), 'a scheduler-queued start must not be retried');
        strictAssertSame(1, count(rXMLRPCRequest::requestsFor('d.get_state|d.is_open')), 'activation must be confirmed on the first attempt');
    }

    public function testPreExistingForeignHashLeavesOldTorrentUntouched()
    {
        $this->resetFakes();
        Torrent::$fixtures['new-torrent'] = ['hash' => 'NEW', 'info' => ['name' => 'new.mkv']];
        rXMLRPCRequest::queue('d.hash', true, false, ['NEW']);
        rXMLRPCRequest::queue(self::PREFLIGHT_KEY_COMMANDS, true, false, ['', 0, 0]);

        strictAssertSame(
            ruTrackerChecker::STE_ERROR,
            ruTrackerChecker::createTorrent('new-torrent', 'OLD'),
            'an unmarked pre-existing target hash must abort the replacement',
        );
        $probes = rXMLRPCRequest::requestsFor('d.hash');
        strictAssertSame(1, count($probes), 'the preflight must issue exactly one hash probe');
        strictAssertSame('NEW', $probes[0]['commands'][0]->params, 'the preflight probe must target the new hash, not the old one');
        $markerReads = rXMLRPCRequest::requestsFor(self::PREFLIGHT_KEY);
        strictAssertSame(1, count($markerReads), 'the pre-existing hash must be inspected exactly once');
        strictAssertSame(['NEW', 'chk-replacement'], $markerReads[0]['commands'][0]->params, 'the marker read must target the new hash');
        $this->assertNoRequestKeyContains('d.stop', 'a preflight conflict must not stop anything');
        $this->assertNoRequestKeyContains('d.erase', 'a foreign target hash must never be erased');
        strictAssertSame(null, rTorrent::$lastSend, 'a preflight conflict must not enqueue a load');
    }

    public function testLiveTorrentWithStaleMarkerIsNotAdopted()
    {
        $this->resetFakes();
        Torrent::$fixtures['new-torrent'] = ['hash' => 'NEW', 'info' => ['name' => 'new.mkv']];
        rXMLRPCRequest::queue('d.hash', true, false, ['NEW']);
        // A committed replacement whose final marker clear was lost: running.
        rXMLRPCRequest::queue(self::PREFLIGHT_KEY_COMMANDS, true, false, ['stale-marker-from-dead-run', 1, 1]);
        rXMLRPCRequest::queue('d.set_custom', true, false, []);

        strictAssertSame(
            ruTrackerChecker::STE_ERROR,
            ruTrackerChecker::createTorrent('new-torrent', 'OLD'),
            'a live torrent with a leftover marker must not be adopted',
        );
        $this->assertNoRequestKeyContains('d.erase', 'a live marked torrent must never be erased');
        $clears = rXMLRPCRequest::requestsFor('d.set_custom');
        strictAssertSame(1, count($clears), 'the stale marker must be repaired');
        strictAssertSame(['NEW', 'chk-replacement', ''], $clears[0]['commands'][0]->params, 'the repair must clear the marker of the live torrent');
        strictAssertSame(null, rTorrent::$lastSend, 'no load may be enqueued');
    }

    public function testOrphanedStagedCopyIsAdoptedAndReplaced()
    {
        $this->resetFakes();
        $this->stageTorrents();
        rXMLRPCRequest::queue('d.hash', true, false, ['NEW']);
        rXMLRPCRequest::queue(self::PREFLIGHT_KEY_COMMANDS, true, false, ['stale-marker-from-dead-run', 0, 0]);
        rXMLRPCRequest::queue('d.erase', true, false, [0]);
        $this->queueViews();
        $this->queueSnapshot(sys_get_temp_dir(), 1, 1);
        $this->queueLoadConfirmed();
        rXMLRPCRequest::queue('d.erase', true, false, [0]);
        rXMLRPCRequest::queue('d.start', true, false, [0]);
        rXMLRPCRequest::queue(['d.get_state', 'd.is_open'], true, false, [1, 1]);

        strictAssertSame(null, ruTrackerChecker::createTorrent('new-torrent', 'OLD'), 'an orphaned marked staged copy must be discarded and replaced');
        $erases = rXMLRPCRequest::requestsFor('d.erase');
        strictAssertSame(2, count($erases), 'the orphan and the old hash must each be erased once');
        strictAssertSame('NEW', $erases[0]['commands'][0]->params, 'the orphaned staged copy must be erased first');
        strictAssertSame('OLD', $erases[1]['commands'][0]->params, 'the old hash must be erased at commit');
    }

    public function testRollbackRestoresOldTorrentEvenWhenStagedStatusUnknown()
    {
        $this->resetFakes();
        $this->stageTorrents();
        $this->queueTransactionStart(sys_get_temp_dir(), 1, 1);
        // Nothing queued for d.get_custom: every waitForLoad poll fails.
        rXMLRPCRequest::queue('d.start', true, false, [0]);

        strictAssertSame(
            ruTrackerChecker::STE_ERROR,
            ruTrackerChecker::createTorrent('new-torrent', 'OLD'),
            'an unconfirmed staged copy must abort the replacement',
        );
        strictAssertSame(
            ruTrackerChecker::LOAD_WAIT_ATTEMPTS,
            count(rXMLRPCRequest::requestsFor('d.get_custom')),
            'the staged copy must be polled until the wait budget is exhausted',
        );
        strictAssertSame(1, count($this->requestIndexes('d.start', 'OLD')), 'the old torrent must be restored even when the staged status is unknown');
        strictAssertSame(0, count(rXMLRPCRequest::requestsFor('d.erase')), 'a hash of unknown ownership must not be erased blindly');
    }

    public function testCommitEraseWithUnknownOldStateLeavesStagedCopy()
    {
        $this->resetFakes();
        $this->stageTorrents();
        $this->queueTransactionStart(sys_get_temp_dir(), 1, 1);
        $this->queueLoadConfirmed();
        rXMLRPCRequest::queue('d.erase', false, true, []);
        // Nothing queued for the follow-up d.hash probe: the old torrent's fate
        // is unknowable, so the marked staged copy must be left for adoption.

        strictAssertSame(
            ruTrackerChecker::STE_ERROR,
            ruTrackerChecker::createTorrent('new-torrent', 'OLD'),
            'an unknowable commit outcome must abort the replacement',
        );
        $erases = rXMLRPCRequest::requestsFor('d.erase');
        strictAssertSame(1, count($erases), 'only the old-hash erase may be attempted');
        strictAssertSame('OLD', $erases[0]['commands'][0]->params, 'the staged copy must never be erased while the old fate is unknown');
        strictAssertSame(0, count($this->requestIndexes('d.start')), 'nothing may be restarted while both fates are unknown');
        strictAssertSame(0, count($this->requestIndexes('d.open')), 'nothing may be reopened while both fates are unknown');
    }

    public function testCurlExitCodeStatusIsLoggedAsTransportFailure()
    {
        $this->resetFakes();
        $savedDebug = isset($GLOBALS['rutrackerCheckDebug']) ? $GLOBALS['rutrackerCheckDebug'] : null;
        $GLOBALS['rutrackerCheckDebug'] = true;
        try {
            // The https path stores curl's exit code (6 = DNS failure) as status.
            Snoopy::$nextStatus = 6;
            ruTrackerChecker::makeClient('https://tracker.test/scrape');
            strictAssertSame(1, count(FileUtil::$log), 'a curl exit-code status must be logged as a failed fetch');
            strictAssertTrue(
                strpos(FileUtil::$log[0], 'Snoopy fetch failed: host=tracker.test status=6') !== false,
                'the transport-failure log line must carry the host and status',
            );

            FileUtil::$log = [];
            Snoopy::$nextStatus = 200;
            ruTrackerChecker::makeClient('https://tracker.test/scrape');
            strictAssertSame(0, count(FileUtil::$log), 'a successful fetch must not be logged as a failure');
        } finally {
            Snoopy::$nextStatus = 200;
            if ($savedDebug === null) {
                unset($GLOBALS['rutrackerCheckDebug']);
            } else {
                $GLOBALS['rutrackerCheckDebug'] = $savedDebug;
            }
        }
    }

    public function testForeignMarkerAfterLoadIsNeverErased()
    {
        $this->resetFakes();
        $this->stageTorrents();
        $this->queueTransactionStart(sys_get_temp_dir(), 1, 1);
        $this->queueLoadConfirmed('another-workers-marker');
        rXMLRPCRequest::queue('d.start', true, false, [0]);

        strictAssertSame(
            ruTrackerChecker::STE_ERROR,
            ruTrackerChecker::createTorrent('new-torrent', 'OLD'),
            'a staged hash owned by another worker must abort the replacement',
        );
        strictAssertSame(1, count(rXMLRPCRequest::requestsFor('d.get_custom')), 'a foreign marker must be recognised on the first poll');
        strictAssertSame(0, count(rXMLRPCRequest::requestsFor('d.erase')), 'a foreign staged copy must never be erased');
        strictAssertSame(1, count($this->requestIndexes('d.start', 'OLD')), 'the old torrent must be restored after a foreign takeover');
    }

    public function testSynchronousLoadFailureRestoresOldTorrent()
    {
        $this->resetFakes();
        $base = sys_get_temp_dir() . '/rut-check-send-fail-' . bin2hex(random_bytes(5));
        mkdir($base, 0777, true);
        file_put_contents($base . '/old.mkv', 'keep');
        $this->stageTorrents(['name' => 'old.mkv'], ['name' => 'new.mkv']);
        rTorrent::$sendResult = false;
        $this->queueTransactionStart($base, 1, 1);
        // Nothing queued for d.get_custom: the load never happened.
        rXMLRPCRequest::queue('d.start', true, false, [0]);

        try {
            strictAssertSame(
                ruTrackerChecker::STE_ERROR,
                ruTrackerChecker::createTorrent('new-torrent', 'OLD'),
                'a synchronous load failure must abort the replacement',
            );
            strictAssertTrue(is_file($base . '/old.mkv'), 'a failed load must not clean up any files');
            strictAssertSame(0, count(rXMLRPCRequest::requestsFor('d.erase')), 'no hash may be erased when enqueueing the new torrent fails');
            strictAssertSame(1, count($this->requestIndexes('d.start', 'OLD')), 'the old torrent must be restored after a failed load');
        } finally {
            strictRemoveTree($base);
        }
    }

    public function testEraseRaceStillCompletesReplacement()
    {
        $this->resetFakes();
        $this->stageTorrents();
        $this->queueTransactionStart(sys_get_temp_dir(), 1, 1);
        $this->queueLoadConfirmed();
        rXMLRPCRequest::queue('d.erase', true, true, []);
        rXMLRPCRequest::queue('d.hash', true, true, []);
        rXMLRPCRequest::queue('d.start', true, false, [0]);
        rXMLRPCRequest::queue(['d.get_state', 'd.is_open'], true, false, [1, 1]);

        strictAssertSame(null, ruTrackerChecker::createTorrent('new-torrent', 'OLD'), 'an already-gone old hash means the replacement is committed');
        $erases = rXMLRPCRequest::requestsFor('d.erase');
        strictAssertSame(1, count($erases), 'only the raced commit erase may run');
        strictAssertSame('OLD', $erases[0]['commands'][0]->params, 'the commit erase must target the old hash');
        strictAssertSame(false, $erases[0]['important'], 'the commit erase must be non-important');
        $probes = rXMLRPCRequest::requestsFor('d.hash');
        strictAssertSame(2, count($probes), 'a failed commit erase needs exactly one follow-up probe');
        strictAssertSame('OLD', $probes[1]['commands'][0]->params, 'the post-erase probe must recheck the old hash');
    }

    public function testEraseFailureRestoresOldTorrentWithoutCleanup()
    {
        $this->resetFakes();
        $base = sys_get_temp_dir() . '/rut-check-erase-fail-' . bin2hex(random_bytes(5));
        mkdir($base, 0777, true);
        file_put_contents($base . '/old.mkv', 'keep');
        $this->stageTorrents(['name' => 'old.mkv'], ['name' => 'new.mkv']);
        $this->queueTransactionStart($base, 1, 1);
        $this->queueLoadConfirmed();
        rXMLRPCRequest::queue('d.erase', true, true, []);
        rXMLRPCRequest::queue('d.hash', true, false, ['OLD']);
        rXMLRPCRequest::queue('d.erase', true, false, [0]);
        rXMLRPCRequest::queue('d.start', true, false, [0]);

        try {
            strictAssertSame(
                ruTrackerChecker::STE_ERROR,
                ruTrackerChecker::createTorrent('new-torrent', 'OLD'),
                'a failed commit erase with the old hash still present must roll back',
            );
            strictAssertTrue(is_file($base . '/old.mkv'), 'an aborted commit must not clean up any files');
            $erases = rXMLRPCRequest::requestsFor('d.erase');
            strictAssertSame(2, count($erases), 'rollback must discard the staged copy after the failed commit erase');
            strictAssertSame('OLD', $erases[0]['commands'][0]->params, 'the commit erase targets the old hash');
            strictAssertSame('NEW', $erases[1]['commands'][0]->params, 'rollback erases the staged copy');
            strictAssertSame(1, count($this->requestIndexes('d.start', 'OLD')), 'the old started torrent must return through the scheduler');
            strictAssertSame(0, count(rXMLRPCRequest::requestsFor('d.set_custom')), 'the marker of a discarded staged copy needs no clearing');
        } finally {
            strictRemoveTree($base);
        }
    }

    public function testActivationFailureAfterCommitStillFinishes()
    {
        $this->resetFakes();
        $base = sys_get_temp_dir() . '/rut-check-activation-' . bin2hex(random_bytes(5));
        mkdir($base, 0777, true);
        file_put_contents($base . '/old.mkv', 'remove');
        $this->stageHappyReplacement($base, 1, 1, ['name' => 'old.mkv'], ['name' => 'new.mkv']);
        // No activation responses queued: both start attempts and checks fail.

        try {
            strictAssertSame(null, ruTrackerChecker::createTorrent('new-torrent', 'OLD'), 'activation trouble after commit must not fail the check');
            strictAssertSame(2, count(rXMLRPCRequest::requestsFor('d.get_state|d.is_open')), 'activation must be attempted exactly twice');
            strictAssertTrue(!file_exists($base . '/old.mkv'), 'cleanup must run even when activation fails');
            $clears = rXMLRPCRequest::requestsFor('d.set_custom');
            strictAssertSame(1, count($clears), 'the marker must be cleared even when activation fails');
            strictAssertSame(['NEW', 'chk-replacement', ''], $clears[0]['commands'][0]->params, 'the marker clear must target the new hash');
        } finally {
            strictRemoveTree($base);
        }
    }

    public function testMissingOldMetainfoAbortsBeforeStoppingAnything()
    {
        $this->resetFakes();
        Torrent::$fixtures['new-torrent'] = ['hash' => 'NEW', 'info' => ['name' => 'new.mkv']];
        rXMLRPCRequest::queue('d.hash', true, true, []);

        strictAssertSame(
            ruTrackerChecker::STE_ERROR,
            ruTrackerChecker::createTorrent('new-torrent', 'OLD'),
            'replacement needs the old metainfo for a safe post-commit recovery',
        );
        strictAssertSame(1, count(rXMLRPCRequest::$requests), 'missing old metainfo must abort right after the preflight probe');
        strictAssertSame('d.hash', rXMLRPCRequest::$requests[0]['key'], 'only the preflight probe may run without the old metainfo');
        strictAssertSame(null, rTorrent::$lastSend, 'missing old metainfo must not enqueue a replacement');
    }

    public function testStateSnapshotAndStopShareOneMulticall()
    {
        $this->resetFakes();
        $this->stageHappyReplacement(sys_get_temp_dir());
        rXMLRPCRequest::queue('d.start', true, false, [0]);
        rXMLRPCRequest::queue(['d.get_state', 'd.is_open'], true, false, [1, 1]);

        strictAssertSame(null, ruTrackerChecker::createTorrent('new-torrent', 'OLD'), 'the happy path should succeed');
        strictAssertSame(1, count(rXMLRPCRequest::requestsFor(self::SNAPSHOT_KEY)), 'state snapshot and stop/close must share one multicall');
        strictAssertSame(0, count(rXMLRPCRequest::requestsFor('d.stop|d.close')), 'no standalone stop/close request may race the snapshot');
        strictAssertSame(0, count(rXMLRPCRequest::requestsFor('d.stop')), 'no lone stop command may race the snapshot');
    }

    public function testInvalidPayloadIsReportedAsDeletedTopic()
    {
        $this->resetFakes();
        Torrent::$fixtures['not-a-torrent'] = ['errors' => true];

        strictAssertSame(
            ruTrackerChecker::STE_DELETED,
            ruTrackerChecker::createTorrent('not-a-torrent', 'OLD'),
            'legacy handlers rely on an unparseable payload meaning a removed topic',
        );
        strictAssertSame(0, count(rXMLRPCRequest::$requests), 'a parse failure must not touch rTorrent');
    }

    public function testMissingHashSkipsStateRead()
    {
        $this->resetFakes();
        rXMLRPCRequest::queue('d.hash', true, true, []);
        $state = null;
        $time = null;
        $successful_time = null;
        $label = null;

        strictAssertSame(false, CheckerProbe::getStateForTest('MISSING', $state, $time, $successful_time, $label), 'a missing hash must fail the state read');
        strictAssertSame(ruTrackerChecker::STE_NOT_NEED, $state, 'a missing hash must resolve to STE_NOT_NEED');
        strictAssertSame(0, count(rXMLRPCRequest::requestsFor(self::GETSTATE_KEY)), 'a missing hash must not read custom state');

        rXMLRPCRequest::reset();
        rXMLRPCRequest::queue('d.hash', true, true, []);
        strictAssertSame(true, ruTrackerChecker::run('MISSING'), 'a stale worker must be a successful no-op');
        strictAssertSame(1, count(rXMLRPCRequest::$requests), 'the stale worker path should only probe the hash');
    }

    public function testStateWriteRaceReportsMissingHashWithoutAnError()
    {
        $this->resetFakes();
        rXMLRPCRequest::queue('d.set_custom|d.set_custom', true, true, []);
        rXMLRPCRequest::queue('d.hash', true, true, []);

        strictAssertSame(null, CheckerProbe::setStateForTest('OLD', ruTrackerChecker::STE_UPDATED), 'setState must report that its target disappeared');
        strictAssertSame(2, count(rXMLRPCRequest::$requests), 'a failed state write needs exactly one follow-up probe');
        strictAssertSame('d.set_custom|d.set_custom', rXMLRPCRequest::$requests[0]['key'], 'the state write must be issued before any probe');
        strictAssertSame(false, rXMLRPCRequest::$requests[0]['important'], 'the racy state write must be non-important');
        strictAssertSame('d.hash', rXMLRPCRequest::$requests[1]['key'], 'the miss is confirmed by a hash probe after the failed write');

        // run() maps the vanished target to a successful no-op.
        rXMLRPCRequest::reset();
        rXMLRPCRequest::queue('d.hash', true, false, ['OLD']);
        rXMLRPCRequest::queue('d.set_custom|d.set_custom', true, true, []);
        rXMLRPCRequest::queue('d.hash', true, true, []);
        strictAssertSame(
            true,
            ruTrackerChecker::run('OLD', ruTrackerChecker::STE_UPTODATE, time(), 0, ''),
            'a state-write race must not be reported as a check failure',
        );
        strictAssertSame(3, count(rXMLRPCRequest::$requests), 'the raced run must stop right after the confirming probe');
    }

    public function testSchedulerStateStillSkipsMissingHash()
    {
        $this->resetFakes();
        rXMLRPCRequest::queue('d.hash', true, true, []);

        strictAssertSame(
            true,
            ruTrackerChecker::run('MISSING', ruTrackerChecker::STE_UPTODATE, time(), 0, ''),
            'a stale scheduler row must be a successful no-op',
        );
        strictAssertSame(1, count(rXMLRPCRequest::$requests), 'cached scheduler state must not bypass the missing-hash guard');
        strictAssertSame('d.hash', rXMLRPCRequest::$requests[0]['key'], 'the stale scheduler path should only probe the hash');
    }

    public function testDispatchPrefersCommentMatchesAndFallsBackToAnnounce()
    {
        $rows = [
            'comment match' => [
                'fixture' => [
                    'hash' => 'OLD',
                    'info' => ['name' => 'file.mkv'],
                    'announce' => 'http://unrelated.invalid/announce',
                    'comment' => 'https://topic.comment-test.invalid/view?id=42',
                ],
                'trackers' => [
                    ['/topic\.comment-test\.invalid/', '/tracker\.comment-test\.invalid/', 'comment-test'],
                ],
                'expect' => ['comment-test', 'https://topic.comment-test.invalid/view?id=42'],
            ],
            'announce fallback' => [
                'fixture' => [
                    'hash' => 'OLD',
                    'info' => ['name' => 'file.mkv'],
                    'announce' => 'http://tracker.announce-test.invalid/announce',
                    'comment' => 'no topic URL here',
                ],
                'trackers' => [
                    ['/topic\.announce-test\.invalid/', '/tracker\.announce-test\.invalid/', 'announce-test'],
                ],
                'expect' => ['announce-test', 'http://tracker.announce-test.invalid/announce'],
            ],
            'comment priority across handlers' => [
                'fixture' => [
                    'hash' => 'OLD',
                    'info' => ['name' => 'file.mkv'],
                    'announce' => 'http://tracker.first-priority.invalid/announce',
                    'comment' => 'https://topic.second-priority.invalid/view?id=42',
                ],
                'trackers' => [
                    ['/topic\.first-priority\.invalid/', '/tracker\.first-priority\.invalid/', 'first'],
                    ['/topic\.second-priority\.invalid/', '/tracker\.second-priority\.invalid/', 'second'],
                ],
                'expect' => ['second', 'https://topic.second-priority.invalid/view?id=42'],
            ],
            'announce-list flattening' => [
                'fixture' => [
                    'hash' => 'OLD',
                    'info' => ['name' => 'file.mkv'],
                    'announce' => 'http://unrelated.invalid/announce',
                    'announce_list' => [
                        ['http://unrelated-two.invalid/announce'],
                        ['http://tracker.list-test.invalid/announce'],
                    ],
                    'comment' => 'no topic URL here',
                ],
                'trackers' => [
                    ['/topic\.list-test\.invalid/', '/tracker\.list-test\.invalid/', 'list-test'],
                ],
                'expect' => ['list-test', 'http://tracker.list-test.invalid/announce'],
            ],
        ];

        foreach ($rows as $label => $row) {
            $this->resetFakes();
            Torrent::$fixtures['dispatch'] = $row['fixture'];
            $calls = [];
            foreach ($row['trackers'] as $tracker) {
                list($commentFilter, $announceFilter, $id) = $tracker;
                ruTrackerChecker::registerTracker($commentFilter, $announceFilter, function ($url) use (&$calls, $id) {
                    $calls[] = [$id, $url];
                    return ruTrackerChecker::STE_UPTODATE;
                });
                strictAssertTrue(
                    in_array($announceFilter, ruTrackerChecker::supportedTrackers(), true),
                    $label . ': supportedTrackers must expose the registered announce filter',
                );
            }

            strictAssertSame(
                ruTrackerChecker::STE_UPTODATE,
                ruTrackerChecker::run_ex('OLD', 'dispatch'),
                $label . ': the matching handler result must be returned',
            );
            strictAssertSame(
                [[$row['expect'][0], $row['expect'][1]]],
                $calls,
                $label . ': exactly the expected handler must run with the matched URL',
            );
        }
    }

    public function testCleanupDeletesOnlyRenamedOldFileAndKeepsBase()
    {
        $this->resetFakes();
        $base = sys_get_temp_dir() . '/rut-check-clean-' . bin2hex(random_bytes(5));
        mkdir($base . '/old', 0777, true);
        file_put_contents($base . '/old/video-old.mkv', 'old');
        file_put_contents($base . '/shared.nfo', 'shared');
        file_put_contents($base . '/unrelated.txt', 'keep');
        $old = new Torrent(['hash' => 'OLD', 'info' => ['files' => [
            ['path' => ['old', 'video-old.mkv'], 'length' => 3],
            ['path' => ['shared.nfo'], 'length' => 6],
        ]]]);
        $new = new Torrent(['hash' => 'NEW', 'info' => ['files' => [
            ['path' => ['video-new.mkv'], 'length' => 3],
            ['path' => ['shared.nfo'], 'length' => 6],
        ]]]);

        try {
            $this->invokeCleanup($old, $new, $base);
            strictAssertTrue(!file_exists($base . '/old/video-old.mkv'), 'the renamed old-only file should be deleted');
            strictAssertTrue(!is_dir($base . '/old'), 'an empty child directory should be removed');
            strictAssertTrue(is_file($base . '/shared.nfo'), 'a file present in both torrents must remain');
            strictAssertTrue(is_file($base . '/unrelated.txt'), 'unrelated files must remain');
            strictAssertTrue(is_dir($base), 'the torrent base directory must never be removed');
        } finally {
            strictRemoveTree($base);
        }
    }

    public function testCleanupDoesNotFollowDirectorySymlinkOutsideBase()
    {
        $this->resetFakes();
        $root = sys_get_temp_dir() . '/rut-check-link-' . bin2hex(random_bytes(5));
        $base = $root . '/base';
        $outside = $root . '/outside';
        mkdir($base, 0777, true);
        mkdir($outside, 0777, true);
        file_put_contents($outside . '/victim.mkv', 'keep');
        symlink($outside, $base . '/link');
        $old = new Torrent(['hash' => 'OLD', 'info' => ['files' => [
            ['path' => ['link', 'victim.mkv'], 'length' => 4],
        ]]]);
        $new = new Torrent(['hash' => 'NEW', 'info' => ['name' => 'replacement.mkv']]);

        try {
            $this->invokeCleanup($old, $new, $base);
            strictAssertTrue(is_file($outside . '/victim.mkv'), 'cleanup must not follow a directory symlink outside the base');
        } finally {
            strictRemoveTree($root);
        }
    }

    public function testCleanupAbortsWhenNewManifestContainsUnsafePath()
    {
        $this->resetFakes();
        $base = sys_get_temp_dir() . '/rut-check-unsafe-' . bin2hex(random_bytes(5));
        mkdir($base . '/folder', 0777, true);
        file_put_contents($base . '/folder/file.mkv', 'keep');
        $old = new Torrent(['hash' => 'OLD', 'info' => ['files' => [
            ['path' => ['folder', 'file.mkv'], 'length' => 4],
        ]]]);
        $new = new Torrent(['hash' => 'NEW', 'info' => ['files' => [
            ['path' => ['folder/file.mkv'], 'length' => 4],
        ]]]);

        try {
            $this->invokeCleanup($old, $new, $base);
            strictAssertTrue(is_file($base . '/folder/file.mkv'), 'an unsafe new manifest must abort cleanup instead of hiding a live path');
        } finally {
            strictRemoveTree($base);
        }
    }

    public function testCleanupNeverRemovesBaseDirectory()
    {
        $this->resetFakes();
        $base = sys_get_temp_dir() . '/rut-check-base-' . bin2hex(random_bytes(5));
        mkdir($base, 0777, true);
        file_put_contents($base . '/old.mkv', 'old');
        $old = new Torrent(['hash' => 'OLD', 'info' => ['name' => 'old.mkv', 'length' => 3]]);
        $new = new Torrent(['hash' => 'NEW', 'info' => ['name' => 'new.mkv', 'length' => 3]]);

        try {
            $this->invokeCleanup($old, $new, $base);
            strictAssertTrue(is_dir($base), 'cleanup may remove an old file but never its base directory');
        } finally {
            strictRemoveTree($base);
        }
    }

    public function testCleanupRefusesFilesystemRootAsBase()
    {
        $this->resetFakes();
        $path = tempnam(sys_get_temp_dir(), 'rut-check-root-');
        file_put_contents($path, 'keep');
        $old = new Torrent(['hash' => 'OLD', 'info' => ['files' => [
            ['path' => explode('/', ltrim($path, '/')), 'length' => 4],
        ]]]);
        $new = new Torrent(['hash' => 'NEW', 'info' => ['name' => 'replacement.mkv']]);

        try {
            $this->invokeCleanup($old, $new, DIRECTORY_SEPARATOR);
            strictAssertTrue(is_file($path), 'cleanup must refuse the filesystem root as its base directory');
        } finally {
            @unlink($path);
        }
    }

    public function testCleanupKeepsFileAliasedByNewTorrent()
    {
        $this->resetFakes();
        $base = sys_get_temp_dir() . '/rut-check-alias-' . bin2hex(random_bytes(5));
        mkdir($base, 0777, true);
        file_put_contents($base . '/a.mkv', 'payload');
        link($base . '/a.mkv', $base . '/b.mkv');
        $old = new Torrent(['hash' => 'OLD', 'info' => ['name' => 'b.mkv']]);
        $new = new Torrent(['hash' => 'NEW', 'info' => ['name' => 'a.mkv']]);

        try {
            $this->invokeCleanup($old, $new, $base);
            strictAssertTrue(is_file($base . '/b.mkv'), 'a path aliasing a file of the new torrent must be kept');
            strictAssertTrue(is_file($base . '/a.mkv'), 'the new torrent file itself must be kept');
        } finally {
            strictRemoveTree($base);
        }
    }

    private function resetFakes()
    {
        Torrent::$fixtures = [];
        rTorrent::$source = false;
        rTorrent::$sendResult = false;
        rTorrent::$lastSend = null;
        rTorrent::$sends = [];
        rXMLRPCRequest::reset();
        FileUtil::$log = [];
        strictSetPrivateStatic('ruTrackerChecker', 'TRACKERS', []);
        strictSetPrivateStatic('ruTrackerChecker', 'ANNOUNCES', []);
    }

    // Fixtures for a replacement of hash OLD by hash NEW.
    private function stageTorrents($oldInfo = [], $newInfo = [])
    {
        Torrent::$fixtures['new-torrent'] = ['hash' => 'NEW', 'info' => $newInfo];
        rTorrent::$source = new Torrent(['hash' => 'OLD', 'info' => $oldInfo]);
        rTorrent::$sendResult = 'NEW';
    }

    // $views is what the OLD torrent belongs to (d.views); $existing is what
    // rTorrent currently has (view.list, aliased "view_list"). They are two
    // different reads: views are runtime state, so a rat_N the old torrent
    // belonged to before a restart can be missing from the live list, and a
    // view.set_visible for it would throw input_error inside the load command
    // list. By default every view the old torrent belongs to still exists.
    private function queueViews($views = null, $existing = null)
    {
        $views = $views === null ? ['main', 'rat_2', 'rat_7', 'rat_9', 'rat_bad', 'rat_2_extra'] : $views;
        rXMLRPCRequest::queue('d.views', true, false, $views);
        if ($existing !== false) {
            rXMLRPCRequest::queue(
                'view_list',
                true,
                false,
                $existing === null ? array_merge(['main', 'default', 'seeding'], $views) : $existing,
            );
        }
    }

    private function queueSnapshot($baseDir, $state = 1, $open = 1)
    {
        rXMLRPCRequest::queue('d.get_directory_base', true, false, [$baseDir]);
        rXMLRPCRequest::queue(
            ['d.get_directory_base', 'd.get_custom1', 'd.get_throttle_name', 'd.get_connection_seed', 'd.get_state', 'd.is_open', 'd.stop', 'd.close'],
            true,
            false,
            [$baseDir, 'label', 'slow', 'seed-value', $state, $open, 0, 0],
        );
    }

    // Preflight (NEW hash absent), ratio views, then the snapshot-and-stop multicall.
    private function queueTransactionStart($baseDir, $state = 1, $open = 1)
    {
        rXMLRPCRequest::queue('d.hash', true, true, []);
        $this->queueViews();
        $this->queueSnapshot($baseDir, $state, $open);
    }

    private function currentReplacementMarker()
    {
        if (!is_array(rTorrent::$lastSend) || !is_array(rTorrent::$lastSend['addition'])) {
            return '';
        }
        foreach (rTorrent::$lastSend['addition'] as $addition) {
            if (strpos($addition, self::MARKER_PREFIX) === 0) {
                return substr($addition, strlen(self::MARKER_PREFIX), -1);
            }
        }
        return '';
    }

    // One waitForLoad poll answer; the marker is resolved lazily because the
    // production code generates it randomly right before sendTorrent().
    private function queueLoadConfirmed($marker = null)
    {
        rXMLRPCRequest::queue('d.get_custom', true, false, function () use ($marker) {
            return [$marker === null ? $this->currentReplacementMarker() : $marker];
        });
    }

    // Everything a committed replacement needs except the activation commands.
    private function stageHappyReplacement($baseDir, $state = 1, $open = 1, $oldInfo = [], $newInfo = [])
    {
        $this->stageTorrents($oldInfo, $newInfo);
        $this->queueTransactionStart($baseDir, $state, $open);
        $this->queueLoadConfirmed();
        rXMLRPCRequest::queue('d.erase', true, false, [0]);
        rXMLRPCRequest::queue('d.set_custom', true, false, []);
    }

    private function requestIndexes($key, $params = null)
    {
        $indexes = [];
        foreach (rXMLRPCRequest::$requests as $index => $request) {
            if ($request['key'] === $key && ($params === null || $request['commands'][0]->params === $params)) {
                $indexes[] = $index;
            }
        }
        return $indexes;
    }

    private function assertNoRequestKeyContains($needle, $message)
    {
        foreach (rXMLRPCRequest::$requests as $request) {
            strictAssertTrue(strpos($request['key'], $needle) === false, $message . ' (saw ' . $request['key'] . ')');
        }
    }

    private function invokeCleanup($oldTorrent, $newTorrent, $baseDir)
    {
        strictInvoke('ruTrackerChecker', 'cleanupObsoleteFiles', [$oldTorrent, $newTorrent, $baseDir]);
    }

    // Both spellings a ratio membership can take in the load command list:
    // view.set_visible for a confirmed view, d.views.push_back_unique for an
    // attribute-only forward of an unconfirmed one.
    private function membershipCommands($addition)
    {
        return array_values(array_filter($addition, function ($command) {
            return strpos($command, 'view.set_visible=') === 0
                || strpos($command, 'd.views.push_back_unique=') === 0;
        }));
    }

    private function withDebugLog($body)
    {
        $savedDebug = isset($GLOBALS['rutrackerCheckDebug']) ? $GLOBALS['rutrackerCheckDebug'] : null;
        $GLOBALS['rutrackerCheckDebug'] = true;
        try {
            $body();
        } finally {
            if ($savedDebug === null) {
                unset($GLOBALS['rutrackerCheckDebug']);
            } else {
                $GLOBALS['rutrackerCheckDebug'] = $savedDebug;
            }
        }
    }
}

$suite = new StrictTestSuite();
$suite->addFromObject(new CheckerTest());
exit($suite->run());

<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/ExpectedDiagnostics.php');
require_once(__DIR__ . '/../../php/utility/fileutil.php');
require_once(__DIR__ . '/PhpProcess.php');

class LogFileModeStream
{
    public $context;
    public static $fileType;
    public static $exists;
    public static $metadataCalls;
    public static $openModes;
    public static $body;
    public static $throwOnWrite = false;
    public static $closed = false;

    public static function reset($fileType, $exists = true)
    {
        clearstatcache(true, 'rutorrent-log-test://sink');
        self::$fileType = $fileType;
        self::$exists = $exists;
        self::$metadataCalls = [];
        self::$openModes = [];
        self::$body = '';
        self::$throwOnWrite = false;
        self::$closed = false;
    }

    public function url_stat($path, $flags)
    {
        return self::$exists ? self::statResult() : false;
    }

    public function stream_open($path, $mode, $options, &$openedPath)
    {
        self::$openModes[] = $mode;
        return true;
    }

    public function stream_write($data)
    {
        if (self::$throwOnWrite) {
            throw new RuntimeException('write failed');
        }
        self::$body .= $data;
        return strlen($data);
    }

    public function stream_close()
    {
        self::$closed = true;
    }

    public function stream_flush()
    {
        return true;
    }

    public function stream_metadata($path, $option, $value)
    {
        self::$metadataCalls[] = $option;
        return true;
    }

    private static function statResult()
    {
        $mode = self::$fileType | 0600;
        $size = strlen(self::$body);
        return [
            2 => $mode, 7 => $size,
            'mode' => $mode, 'size' => $size,
        ];
    }
}

/**
 * FileUtil::toLog() creates $log_file on first write. $profileMask is the only
 * knob an operator has for saying how permissive ruTorrent may be when it
 * creates a file that a second user may also have to write -- config.php
 * documents 0770 for "Webserver and rtorrent users are in the same group" --
 * and FileUtil::makeDirectory(), the method directly above toLog() in this same
 * class, already reads it. The log did not, so an operator who tightened the
 * mask got every profile artifact tightened and the log left at 0666.
 *
 * The mask is an upper bound, never a floor: at the 0777 default 0777 & 0666 is
 * 0666, so a default install is byte-for-byte unchanged and an rtorrent user
 * distinct from the web user keeps the write access the mode exists for.
 */
class LogFileModeTest extends TestCase
{
    // Logs each remaining argument through FileUtil::toLog(), keeping any
    // Throwable alive the way an error handler or a debugger may and naming it
    // on stderr, and prints how many milliseconds the calls took.
    public const LOG_CHILD = '$GLOBALS["log_file"] = $argv[2]; require $argv[1]; $kept = array(); $start = microtime(true);
foreach (array_slice($argv, 3) as $str) { try { FileUtil::toLog($str); }
	catch (Throwable $e) { $kept[] = $e; fwrite(STDERR, "Thrown: " . get_class($e) . "\n"); } }
echo (int)((microtime(true) - $start) * 1000);';
    // Keeps the child's output to the milliseconds and its warnings on stderr.
    public const CHILD_ERRORS_TO_STDERR = ['-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log='];

    private $dir;

    public function setUp()
    {
        if (!in_array('rutorrent-log-test', stream_get_wrappers(), true)) {
            stream_wrapper_register('rutorrent-log-test', 'LogFileModeStream');
        }
        $this->dir = sys_get_temp_dir() . '/rutorrent-log-file-mode-test-' . getmypid();
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0777, true);
        }
        $this->clean();
    }

    public function tearDown()
    {
        $this->clean();
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
        if (in_array('rutorrent-log-test', stream_get_wrappers(), true)) {
            stream_wrapper_unregister('rutorrent-log-test');
        }
    }

    // Passes both before and after the change: the default must not move, or
    // every install where rtorrent runs as its own user loses its log.
    public function testDefaultMaskStillCreatesTheLogWorldWritable()
    {
        $log = $this->logAfterFirstWrite(0777, 'default.log');
        $this->assertTrue(is_file($log), 'toLog() creates the log file');
        $this->assertEquals(
            0666,
            $this->modeOf($log),
            'At the 0777 default the log is created 0666, exactly as before',
        );
    }

    // config.php's own worked example: web server and rtorrent share a group.
    public function testSharedGroupMaskDropsWorldAccess()
    {
        $log = $this->logAfterFirstWrite(0770, 'shared-group.log');
        $this->assertEquals(
            0660,
            $this->modeOf($log),
            'A 0770 mask creates the log 0660, so the group still writes it and the world does not',
        );
    }

    // One user for both roles: nothing outside it needs the log at all.
    public function testSingleUserMaskKeepsTheLogPrivate()
    {
        $log = $this->logAfterFirstWrite(0700, 'single-user.log');
        $this->assertEquals(
            0600,
            $this->modeOf($log),
            'A 0700 mask creates the log 0600',
        );
    }

    // The mask only ever removes bits. A mask with no write bits of its own
    // must not hand the log write bits back.
    public function testMaskIsAnUpperBoundNotAFloor()
    {
        // The 0444 log refuses the line, and toLog() warns that it could not
        // open it.
        $log = ExpectedDiagnostics::expect(
            ['/^Warning: fopen\((?:.*\/read-only\.log)?\): failed to open stream: Permission denied /i'],
            function () {
                return $this->logAfterFirstWrite(0444, 'read-only.log');
            },
        );
        $this->assertEquals(
            0444,
            $this->modeOf($log),
            'A 0444 mask cannot be widened to 0666',
        );
    }

    // toLog() may be reached before conf/config.php has been loaded, so an
    // unset mask must behave like the documented 0777 default rather than
    // chmod'ing the log to 0.
    public function testUnsetMaskFallsBackToTheDocumentedDefault()
    {
        $log = $this->logAfterFirstWrite(null, 'no-mask.log');
        $this->assertEquals(
            0666,
            $this->modeOf($log),
            'With no $profileMask set the log is created 0666',
        );
    }

    // Creation is the only moment toLog() sets a mode. An operator who chmods
    // an existing log keeps that mode.
    public function testAnExistingLogIsNotReChmodded()
    {
        $log = $this->logAfterFirstWrite(0777, 'existing.log');
        chmod($log, 0640);
        $GLOBALS['profileMask'] = 0700;
        FileUtil::toLog('second line');
        $this->assertEquals(
            0640,
            $this->modeOf($log),
            'An existing log keeps the mode it already had',
        );
    }

    // Whatever the mode, the log must still be a log.
    public function testTheLineIsStillWritten()
    {
        $log = $this->logAfterFirstWrite(0700, 'content.log');
        FileUtil::toLog('second line');
        $body = file_get_contents($log);
        $this->assertTrue(
            strpos($body, 'probe') !== false && strpos($body, 'second line') !== false,
            'Both lines are appended to the log',
        );
    }

    public function testAnExistingNonRegularLogIsNotTouchedOrReChmodded()
    {
        LogFileModeStream::reset(0010000); // FIFO
        $GLOBALS['log_file'] = 'rutorrent-log-test://sink';
        $GLOBALS['profileMask'] = 0777;
        FileUtil::toLog('probe');
        $this->assertEquals(
            [],
            LogFileModeStream::$metadataCalls,
            'An existing non-regular log keeps its operator-assigned permissions',
        );
    }

    public function testAnExistingNonRegularFilesystemPathIsNotReChmodded()
    {
        $target = $this->dir . '/non-regular-target';
        mkdir($target, 0700);
        chmod($target, 0700);
        $GLOBALS['log_file'] = $target;
        $GLOBALS['profileMask'] = 0777;
        set_error_handler(function () {
            return true;
        });
        try {
            FileUtil::toLog('probe');
            $mode = $this->modeOf($target);
        } finally {
            restore_error_handler();
            chmod($target, 0700);
            rmdir($target);
        }
        $this->assertEquals(
            0700,
            $mode,
            'An existing non-regular filesystem target keeps its operator-assigned permissions',
        );
    }

    public function testARegularLogIsOpenedWriteOnly()
    {
        LogFileModeStream::reset(0100000); // Regular file
        $GLOBALS['log_file'] = 'rutorrent-log-test://sink';
        FileUtil::toLog('probe');
        $this->assertEquals(
            ['ab'],
            LogFileModeStream::$openModes,
            'A regular log does not require read permission just to append a line',
        );
    }

    // With fs.protected_regular (the default on Ubuntu and Debian), an open
    // that may create the file is refused on a file in a sticky world-writable
    // directory owned by someone else, whatever its mode. Here root opens a
    // file owned by nobody in a sticky directory owned by root, the same
    // shape as the web user and the rTorrent user sharing /tmp/errors.log.
    public function testAnotherUsersLogInAStickyDirectoryIsStillWritten()
    {
        $protected = @file_get_contents('/proc/sys/fs/protected_regular');
        if (!function_exists('posix_geteuid') || posix_geteuid() !== 0 || intval($protected) < 1) {
            return;
        }
        $sticky = $this->dir . '/sticky';
        mkdir($sticky);
        chmod($sticky, 01777);
        $log = $sticky . '/shared.log';
        file_put_contents($log, "first\n");
        chmod($log, 0666);
        chown($log, 65534);
        $GLOBALS['log_file'] = $log;
        set_error_handler(function () {
            return true;
        });
        try {
            FileUtil::toLog('second user');
            $body = file_get_contents($log);
        } finally {
            restore_error_handler();
            unlink($log);
            rmdir($sticky);
        }
        $this->assertTrue(
            strpos($body, "first\n") === 0 && strpos($body, 'second user') !== false,
            'A log owned by another user in a sticky directory gets the line appended',
        );
    }

    // A log the writer may not read is still appended to.
    public function testAWriteOnlyLogIsStillWritten()
    {
        $log = $this->logAfterFirstWrite(0777, 'write-only.log');
        chmod($log, 0200);
        FileUtil::toLog('second line');
        chmod($log, 0600);
        $body = file_get_contents($log);
        $this->assertTrue(
            strpos($body, 'probe') !== false && strpos($body, 'second line') !== false,
            'A write-only log gets the line appended',
        );
    }

    // O_APPEND and the lock keep each line whole and in place.
    public function testConcurrentWritersKeepEveryLine()
    {
        if (!function_exists('pcntl_fork')) {
            return;
        }
        $writers = 4;
        $lines = 200;
        $log = $this->logAfterFirstWrite(0777, 'concurrent.log');
        $children = [];
        for ($i = 0; $i < $writers; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                for ($n = 0; $n < $lines; $n++) {
                    FileUtil::toLog("writer $i line $n");
                }
                posix_kill(getmypid(), SIGKILL);
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }
        $written = file($log, FILE_IGNORE_NEW_LINES);
        $whole = preg_grep('/^\[[0-9-]+ [0-9:]+\] (probe|writer [0-9]+ line [0-9]+)$/', $written);
        $this->assertEquals(
            1 + $writers * $lines,
            count($whole),
            'Every line from concurrent writers is kept whole',
        );
    }

    // Another process appends a line without the lock, as error_log() does,
    // between toLog()'s open and its write. With O_APPEND the line lands after
    // it; a handle placed by a seek would write over it. The lock is held
    // elsewhere, so the writer's wait shows that it still asks for the lock.
    public function testAnOrdinaryLogAsksForTheLockAndKeepsOAppend()
    {
        $log = $this->logAfterFirstWrite(0777, 'o-append.log');
        $holder = fopen($log, 'rb');
        flock($holder, LOCK_EX);
        try {
            $result = $this->logInChild(
                $log,
                self::CHILD_ERRORS_TO_STDERR,
                ['the line'],
                ['beforeWrite' => "other writer\n"],
            );
        } finally {
            fclose($holder);
        }
        $this->assertEquals([], $this->reportsOf($result), 'An ordinary log reports nothing: ' . $result['err']);
        $this->assertEquals(
            "probe\nother writer\nthe line\n",
            $this->messagesOf($log),
            'A line appended between the open and the write survives',
        );
        $this->assertTrue((int) $result['out'] >= 900, 'The writer waits for the held lock: ' . $result['out'] . ' ms');
    }

    // Refused as fs.protected_regular refuses another user's log in a sticky
    // directory, the line is still written at the end, under the lock.
    public function testARefusedAppendWritesAtTheEndUnderTheLock()
    {
        $log = $this->logAfterFirstWrite(0777, 'refused.log');
        $holder = fopen($log, 'rb');
        flock($holder, LOCK_EX);
        try {
            $result = $this->logInChild(
                $log,
                self::CHILD_ERRORS_TO_STDERR,
                ['the line'],
                ['refuse' => ['ab']],
            );
        } finally {
            fclose($holder);
        }
        $this->assertEquals([], $this->reportsOf($result), 'A log the fallback can write reports nothing: ' . $result['err']);
        $this->assertEquals("probe\nthe line\n", $this->messagesOf($log), 'The line follows what the log held');
        $this->assertTrue((int) $result['out'] >= 900, 'The writer waits for the held lock: ' . $result['out'] . ' ms');
    }

    public function testALogRefusedBothWaysFailsVisibly()
    {
        $log = $this->logAfterFirstWrite(0777, 'refused-twice.log');
        $result = $this->logInChild(
            $log,
            self::CHILD_ERRORS_TO_STDERR,
            ['the line'],
            ['refuse' => ['ab', 'r+b']],
        );
        $this->assertOnlyTheOriginalOpenReports($result, 'Only the original open reports the failure');
        $this->assertEquals("probe\n", $this->messagesOf($log), 'The log is unchanged');
    }

    // A disabled function throws on PHP 8 and warns on 7.4. The lock is held,
    // so that a wait would reach usleep().
    public function testWithoutFlockOrUsleepTheLineIsWrittenWithoutTheLock()
    {
        foreach (['flock', 'usleep'] as $function) {
            $log = $this->logAfterFirstWrite(0777, 'without-' . $function . '.log');
            $holder = fopen($log, 'rb');
            flock($holder, LOCK_EX);
            try {
                $result = $this->logInChild(
                    $log,
                    array_merge(self::CHILD_ERRORS_TO_STDERR, ['-d', 'disable_functions=' . $function]),
                    ['the line'],
                );
            } finally {
                fclose($holder);
            }
            $this->assertEquals(
                [],
                $this->reportsOf($result),
                'Without ' . $function . '() nothing is reported: ' . $result['err'],
            );
            $this->assertEquals("probe\nthe line\n", $this->messagesOf($log), 'Without ' . $function . '() the line is appended');
        }
    }

    // Without a function that the r+b fallback needs, the refusal stays what it
    // was before the fallback existed. On 7.4 a fseek() returning NULL would
    // write the line over the start of the log.
    public function testARefusedAppendWithoutAFunctionOfTheFallbackFailsVisibly()
    {
        foreach (['flock', 'fseek', 'usleep'] as $function) {
            $log = $this->logAfterFirstWrite(0777, 'refused-without-' . $function . '.log');
            $result = $this->logInChild(
                $log,
                array_merge(self::CHILD_ERRORS_TO_STDERR, ['-d', 'disable_functions=' . $function]),
                ['the line'],
                ['refuse' => ['ab']],
            );
            $this->assertOnlyTheOriginalOpenReports($result, 'Without ' . $function . '() only the original open reports the failure');
            $this->assertEquals("probe\n", $this->messagesOf($log), 'Without ' . $function . '() the log is unchanged');
        }
    }

    // The fallback does not call fflush(), which does nothing for a plain file:
    // disabled, it would throw after the write on PHP 8 and warn on 7.4.
    public function testARefusedAppendNeedsNoFflush()
    {
        $log = $this->logAfterFirstWrite(0777, 'refused-without-fflush.log');
        $result = $this->logInChild(
            $log,
            array_merge(self::CHILD_ERRORS_TO_STDERR, ['-d', 'disable_functions=fflush']),
            ['the line'],
            ['refuse' => ['ab']],
        );
        $this->assertEquals(
            [],
            $this->reportsOf($result),
            'Without fflush() nothing is reported or thrown: ' . $result['err'],
        );
        $this->assertEquals("probe\nthe line\n", $this->messagesOf($log), 'Without fflush() the line is appended');
    }

    // A write-only open of a FIFO blocks until a reader appears.
    public function testAFifoLogDoesNotWaitForAReader()
    {
        if (!function_exists('posix_mkfifo')) {
            return;
        }
        $fifo = $this->dir . '/fifo.log';
        posix_mkfifo($fifo, 0600);
        try {
            $result = $this->logInChild($fifo, self::CHILD_ERRORS_TO_STDERR, ['the line']);
        } finally {
            unlink($fifo);
        }
        $this->assertTrue(!$result['timedOut'] && $result['code'] === 0, 'A FIFO log is written without a reader');
        $this->assertEquals([], $this->reportsOf($result), 'A FIFO log reports nothing: ' . $result['err']);
    }

    // A writer that stops while holding the lock must not hang every request
    // that logs: toLog() waits a bounded time and writes the line anyway.
    public function testAHeldLockDoesNotHangTheWriter()
    {
        $log = $this->logAfterFirstWrite(0777, 'held-lock.log');
        $holder = fopen($log, 'rb');
        flock($holder, LOCK_EX);
        try {
            $result = $this->logInChild($log, [], ['past the held lock']);
        } finally {
            fclose($holder);
        }
        $this->assertTrue(!$result['timedOut'] && $result['code'] === 0, 'A held lock does not hang the writer');
        $this->assertTrue(
            strpos(file_get_contents($log), 'past the held lock') !== false,
            'The line is written after the bounded wait',
        );
    }

    // A write that throws (fputs() disabled is an Error on PHP 8) must still
    // release the lock, even when the Error outlives the call; under Xdebug
    // it keeps the open handle alive too.
    public function testAThrowingWriteReleasesTheLock()
    {
        $log = $this->logAfterFirstWrite(0777, 'throwing-write.log');
        // PHP 7.4 warns for each call of the disabled fputs(). The warnings
        // go to the log only, so the child's output is just the time it took.
        $result = ExpectedDiagnostics::expect(
            (PHP_VERSION_ID < 80000) ? ['/^Warning: fputs\(\) has been disabled for security reasons /'] : [],
            function () use ($log) {
                return $this->logInChild(
                    $log,
                    ['-d', 'display_errors=0', '-d', 'disable_functions=fputs'],
                    ['first', 'second'],
                );
            },
        );
        $this->assertTrue(!$result['timedOut'] && $result['code'] === 0, 'A second line after a throwing write does not hang');
        $this->assertTrue(
            (int) $result['out'] < FileUtil::LOG_LOCK_ATTEMPTS * FileUtil::LOG_LOCK_WAIT_US / 2000,
            'The lock is released at once, not after the bounded wait: ' . $result['out'] . ' ms',
        );
    }

    public function testAThrowingWriteClosesTheStreamWhileTheExceptionIsKept()
    {
        LogFileModeStream::reset(0010000);
        LogFileModeStream::$throwOnWrite = true;
        $GLOBALS['log_file'] = 'rutorrent-log-test://sink';
        $exception = null;
        try {
            FileUtil::toLog('probe');
        } catch (RuntimeException $exception) {
            $this->assertEquals('write failed', $exception->getMessage(), 'The write threw');
        }
        $this->assertTrue($exception !== null && LogFileModeStream::$closed, 'The stream is closed while the exception is retained');
    }

    public function testANonRegularLogKeepsTheNonBlockingReadWriteMode()
    {
        LogFileModeStream::reset(0010000); // FIFO
        $GLOBALS['log_file'] = 'rutorrent-log-test://sink';
        FileUtil::toLog('probe');
        $this->assertEquals(
            ['ab+'],
            LogFileModeStream::$openModes,
            'A non-regular log keeps the mode that does not wait forever for a FIFO reader',
        );
    }

    public function testARelativeLogPathIsRejectedBeforeItCanSplitByWorkingDirectory()
    {
        $this->clean();
        $GLOBALS['log_file'] = 'relative.log';
        $oldDirectory = getcwd();
        $warning = '';
        chdir($this->dir);
        set_error_handler(function ($number, $message) use (&$warning) {
            $warning = $message;
            return true;
        });
        try {
            FileUtil::toLog('probe');
        } finally {
            restore_error_handler();
            chdir($oldDirectory);
        }
        $this->assertTrue(
            !file_exists($this->dir . '/relative.log'),
            'A relative log path cannot create different files from different entry-point directories',
        );
        $this->assertTrue(
            strpos($warning, '$log_file must be an absolute path') !== false,
            'An invalid $log_file names the configuration error and its consequence',
        );
    }

    public function testAnUnstatableStreamSkipsFilesystemMetadataAndOpensWriteOnly()
    {
        LogFileModeStream::reset(0100000, false);
        $GLOBALS['log_file'] = 'rutorrent-log-test://sink';
        FileUtil::toLog('probe');
        $this->assertEquals(
            [],
            LogFileModeStream::$metadataCalls,
            'A stream URI is not touched or chmodded like a filesystem path',
        );
        $this->assertEquals(
            ['ab'],
            LogFileModeStream::$openModes,
            'A stream URI only needs write access to append a line',
        );
    }

    public function testBuiltinStreamDoesNotEmitFilesystemMetadataWarnings()
    {
        $GLOBALS['log_file'] = 'php://temp';
        $warning = '';
        set_error_handler(function ($number, $message) use (&$warning) {
            $warning .= $message;
            return true;
        });
        try {
            FileUtil::toLog('probe');
        } finally {
            restore_error_handler();
        }
        $this->assertEquals('', $warning, 'A built-in stream log emits no touch or chmod warning');
    }

    public function testFileStreamHonorsTheSameMaskAsAPlainPath()
    {
        $target = $this->dir . '/file-stream.log';
        $GLOBALS['log_file'] = 'file://' . $target;
        $GLOBALS['profileMask'] = 0700;
        $oldMask = umask(0);
        try {
            FileUtil::toLog('probe');
        } finally {
            umask($oldMask);
        }
        $this->assertTrue(is_file($target), 'A file URI creates its local log target');
        $this->assertEquals(
            0600,
            $this->modeOf($target),
            'A file URI obeys the same profile mask as a plain filesystem path',
        );
    }

    public function testLocalhostFileStreamUsesAnAbsoluteLocalTarget()
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return;
        }
        $target = $this->dir . '/localhost-file-stream.log';
        $GLOBALS['log_file'] = 'file://localhost' . $target;
        $GLOBALS['profileMask'] = 0700;
        FileUtil::toLog('probe');
        $this->assertTrue(is_file($target), 'A localhost file URI writes to its absolute local target');
        $this->assertEquals(0600, $this->modeOf($target), 'A localhost file URI obeys the profile mask');
    }

    public function testRelativeFileStreamIsRejectedAtRuntime()
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return;
        }
        $GLOBALS['log_file'] = 'file://relative/path';
        $warning = '';
        set_error_handler(function ($number, $message) use (&$warning) {
            $warning = $message;
            return true;
        });
        try {
            FileUtil::toLog('probe');
        } finally {
            restore_error_handler();
        }
        $this->assertTrue(
            strpos($warning, '$log_file must be an absolute path') !== false,
            'A relative file URI is visibly rejected by the runtime parser',
        );
    }

    public function testAWindowsPathIsRelativeOnUnix()
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return;
        }
        $this->clean();
        $GLOBALS['log_file'] = 'C:\\logs\\rutorrent.log';
        $oldDirectory = getcwd();
        chdir($this->dir);
        set_error_handler(function () {
            return true;
        });
        try {
            FileUtil::toLog('probe');
        } finally {
            restore_error_handler();
            chdir($oldDirectory);
        }
        $this->assertTrue(
            !file_exists($this->dir . '/C:\\logs\\rutorrent.log'),
            'A Windows drive path cannot become a relative filename on Unix',
        );
    }

    private function clean()
    {
        foreach (glob($this->dir . '/*') as $path) {
            unlink($path);
        }
    }

    // toLog() only creates and chmods when the file is absent, so every case
    // starts from a path that does not exist yet.
    private function logAfterFirstWrite($mask, $name)
    {
        $this->clean();
        $GLOBALS['log_file'] = $this->dir . '/' . $name;
        if (is_null($mask)) {
            unset($GLOBALS['profileMask']);
        } else {
            $GLOBALS['profileMask'] = $mask;
        }
        FileUtil::toLog('probe');
        clearstatcache();
        return $GLOBALS['log_file'];
    }

    private function modeOf($file)
    {
        clearstatcache(true, $file);
        return fileperms($file) & 0777;
    }

    // With $wrapper, the options of LogFileWrapperFixture, the child logs
    // through that stand-in for the plain-file wrapper.
    private function logInChild($log, $ini, $lines, $wrapper = null)
    {
        $script = is_null($wrapper) ? realpath(__DIR__ . '/../../php/utility/fileutil.php')
            : __DIR__ . '/LogFileWrapperFixture.php';
        return PhpProcess::run(
            array_merge(PhpProcess::sameIni(), $ini, ['-r', self::LOG_CHILD, $script, $log], $lines),
            ['timeout' => 10, 'env' => ['XDEBUG_MODE' => 'develop', 'RUTORRENT_LOG_WRAPPER' => json_encode($wrapper)]],
        );
    }

    // The log's messages, one per line, without toLog()'s timestamps.
    private function messagesOf($log)
    {
        return preg_replace('/^\[[0-9-]+ [0-9:]+\] /m', '', file_get_contents($log));
    }

    // The child's warnings and what it threw, without the startup diagnostics
    // of the PHP build.
    private function reportsOf($result)
    {
        return array_values(preg_grep('/^((PHP )?Warning: (?!.* in Unknown on line 0$)|Thrown: )/', explode("\n", $result['err'])));
    }

    // Exactly one report: the original open's warning.
    private function assertOnlyTheOriginalOpenReports($result, $label)
    {
        $reports = $this->reportsOf($result);
        $this->assertTrue(
            count($reports) === 1 && strpos($reports[0], 'fopen(') !== false,
            $label . ': ' . $result['err'],
        );
    }
}

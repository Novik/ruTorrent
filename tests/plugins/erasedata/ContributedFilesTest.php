<?php

require_once(__DIR__ . '/../../php/TestCase.php');

/**
 * Files a plugin made inside a download's own directory, deleted with it.
 *
 * A plugin that writes into a download's directory -- an archive extracted in
 * place, say -- leaves files there that no list names, so "Remove and delete
 * data" deletes the download's files and leaves the directory standing with
 * the plugin's files in it. The collector asks plugins, through the event
 * "EraseDataFiles", for files of their own to add to a list it is applying.
 *
 * What a plugin answers is held to the rules a list entry is held to: it has
 * to lie under the download's base path, without a symlink on the way down.
 * And it is asked only about a multi-file download whose base is a directory
 * of its own: a directory the download was added to holds files that are not
 * its own, the plugin's among them.
 *
 * update.php is copied and run as its own process, as in ListCollectorTest,
 * with its requires answered by stubs. The stub of the event layer adds what
 * ERASEDATA_TEST_EXTRA names to every "EraseDataFiles" event and records each
 * event it is given.
 */
class ContributedFilesTest extends TestCase
{
    private $tree;
    private $listPath;
    private $log;
    private $events;

    public function setUp()
    {
        $this->tree = sys_get_temp_dir() . '/rutorrent-contributed-' . getmypid();
        $this->wipe();
        mkdir($this->tree . '/plugins/erasedata', 0777, true);
        mkdir($this->tree . '/php', 0777, true);
        mkdir($this->tree . '/settings/erasedata', 0777, true);
        $this->listPath = $this->tree . '/settings/erasedata';
        $this->log = $this->tree . '/collector.log';
        $this->events = $this->tree . '/events.log';

        foreach (['update.php', 'shared.php'] as $name) {
            $source = dirname(dirname(dirname(__DIR__))) . '/plugins/erasedata/' . $name;
            $target = $this->tree . '/plugins/erasedata/' . $name;
            copy($source, $target);
            if (hash_file('sha256', $source) !== hash_file('sha256', $target)) {
                throw new Exception('could not copy ' . $name);
            }
        }
        // rtorrent holds no downloads, so every list is applied and no file is
        // kept for another download.
        file_put_contents($this->tree . '/php/xmlrpc.php', '<?php
			class rXMLRPCCommand
			{
				public $command; public $params;
				public function __construct($c, $p = null) { $this->command = $c; $this->params = $p; }
			}
			class rXMLRPCRequest
			{
				public $val = array(); public $important = true;
				public function __construct($cmds = null) {}
				public function success() { $this->val = array(); return(true); }
			}
			function getCmd($c) { return($c); }
			class rTorrentSettings
			{
				private static $one = null;
				public static function get() { return(self::$one ?: (self::$one = new rTorrentSettings())); }
				public function pushEvent($ename, $prm)
				{
					$copy = $prm;
					unset($copy["files"]);
					file_put_contents(getenv("ERASEDATA_TEST_EVENTS"), $ename . " " . json_encode($copy) . "\n", FILE_APPEND);
					if ($ename === "EraseDataFiles") {
						foreach (json_decode(getenv("ERASEDATA_TEST_EXTRA"), true) as $path) {
							$prm["files"][] = $path;
						}
					}
				}
			}
		');
        file_put_contents($this->tree . '/php/util.php', '<?php
			class FileUtil
			{
				public static function getSettingsPath() { return(getenv("ERASEDATA_TEST_SETTINGS")); }
				public static function makeDirectory($dir) { return(@mkdir($dir, 0777, true)); }
				public static function getPluginConf($name)
				{
					return(\'$erasedebug_enabled = true; $enableForceDeletion = false;\');
				}
				public static function toLog($msg)
				{
					@file_put_contents(getenv("ERASEDATA_TEST_LOG"), $msg."\n", FILE_APPEND);
				}
			}
		');
    }

    public function tearDown()
    {
        $this->wipe();
    }

    public function testAContributedFileIsDeletedWithTheDownload()
    {
        $this->reset();
        $base = $this->tree . '/data/Pack';
        $own = $this->file($base . '/pack.rar');
        $made = $this->file($base . '/extracted/movie.mkv');

        $this->queue('A', [$own], $base, '1');
        $this->collect([$made]);

        $this->assertTrue(!is_file($own), 'the download\'s own file is deleted');
        $this->assertTrue(!is_file($made), 'and so is the file the plugin made in its directory');
        $this->assertTrue(!is_dir($base . '/extracted'), 'the directory the plugin\'s file emptied is removed');
        $this->assertTrue(!is_dir($base), 'and so is the download\'s own directory, now empty');
    }

    public function testThePluginIsToldWhichDownload()
    {
        $this->reset();
        $base = $this->tree . '/data/Told';
        $own = $this->file($base . '/a.rar');

        $this->queue('B', [$own], $base, '1');
        $this->collect([]);

        $events = $this->eventsSeen();
        $this->assertEquals(1, count($events), 'one event for one list: ' . json_encode($events));
        $this->assertEquals('EraseDataFiles', $events[0][0] ?? '', 'named EraseDataFiles');
        $prm = $events[0][1] ?? [];
        $this->assertEquals('B', $prm['hash'] ?? null, 'with the hash of the download');
        $this->assertEquals($base, $prm['base'] ?? null, 'its base path as the list names it');
        $this->assertEquals(realpath($this->tree) . '/data/Told', $prm['real_base'] ?? null, 'and as it is on disk');
        $this->assertEquals('Told', $prm['name'] ?? null, 'and its name');
    }

    public function testAContributedFileOutsideTheDownloadIsNotDeleted()
    {
        $this->reset();
        $base = $this->tree . '/data/Out';
        $own = $this->file($base . '/a.rar');
        $victim = $this->file($this->tree . '/victim/keep.txt', 'must survive');
        $sibling = $this->file($this->tree . '/data/Outside/keep.txt', 'must survive');

        $this->queue('C', [$own], $base, '1');
        $this->collect([$victim, $sibling, $base . '/../victim/keep.txt', 'relative/keep.txt']);

        $this->assertTrue(is_file($victim), 'a file outside the download is not deleted');
        $this->assertTrue(is_file($sibling), 'nor one in a directory whose name starts with the download\'s');
        $this->assertTrue(!is_file($own), 'and the download\'s own files are still deleted');
        $this->assertTrue(
            strpos($this->logged(), 'REFUSED, not under ' . $base . ': ' . $victim) !== false,
            'the collector says what it refused: ' . $this->logged(),
        );
    }

    public function testAContributedFileThroughASymlinkIsNotDeleted()
    {
        $this->reset();
        $base = $this->tree . '/data/Link';
        $own = $this->file($base . '/a.rar');
        $victim = $this->file($this->tree . '/elsewhere/keep.txt', 'must survive');
        symlink($this->tree . '/elsewhere', $base . '/out');

        $this->queue('D', [$own], $base, '1');
        $this->collect([$base . '/out/keep.txt']);

        $this->assertTrue(is_file($victim), 'a file reached through a symlink in the download is not deleted');
        $this->assertTrue(!is_file($own), 'the download\'s own file is');
    }

    public function testADirectoryTheDownloadWasAddedToIsNotAskedAbout()
    {
        $this->reset();
        // No name line: the base is a directory the download was added to.
        $base = $this->tree . '/data/Shared';
        $own = $this->file($base . '/a.rar');
        $other = $this->file($base . '/someone-elses.mkv');

        $this->queue('E', [$own], $base, '1', '1', false);
        $this->collect([$other]);

        $this->assertTrue(is_file($other), 'a file in a directory the download was added to is not deleted');
        $this->assertEquals(0, count($this->eventsSeen()), 'and no plugin is asked about that directory');
    }

    public function testASingleFileDownloadIsNotAskedAbout()
    {
        $this->reset();
        $movie = $this->file($this->tree . '/data/single/movie.rar');
        $beside = $this->file($this->tree . '/data/single/movie.mkv');

        $this->queue('F', [$movie], $movie, '0');
        $this->collect([$beside]);

        $this->assertTrue(!is_file($movie), 'a single-file download is deleted');
        $this->assertTrue(is_file($beside), 'what lies beside it is not');
        $this->assertEquals(0, count($this->eventsSeen()), 'and no plugin is asked about it');
    }

    public function testTheBaseItselfIsNotAContribution()
    {
        $this->reset();
        $base = $this->tree . '/data/Base';
        $own = $this->file($base . '/a.rar');
        $bystander = $this->file($base . '/notes.txt');

        $this->queue('G', [$own], $base, '1');
        $this->collect([$base, $base . '/']);

        $this->assertTrue(is_file($bystander), 'naming the base does not delete what is in it');
        $this->assertTrue(
            strpos($this->logged(), 'REFUSED, not under ' . $base . ': ' . $base . "\n") !== false,
            'and the collector refuses the base as a file of its own: ' . $this->logged(),
        );
        $this->assertTrue(!is_file($own), 'the download\'s own file is deleted');
    }

    // -- helpers ------------------------------------------------------------

    private function wipe()
    {
        if (is_dir($this->tree)) {
            exec('rm -rf ' . escapeshellarg($this->tree));
        }
    }

    private function reset()
    {
        foreach (glob($this->listPath . '/*') as $f) {
            @unlink($f);
        }
        @unlink($this->log);
        @unlink($this->events);
    }

    private function file($path, $content = 'x')
    {
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $content);
        return $path;
    }

    /** A list as removewithdata.php writes one. */
    private function queue($hash, $files, $base, $multi, $force = '1', $named = true)
    {
        $lines = $files;
        if (($multi == '1') && $named) {
            array_unshift($lines, 'name:' . basename($base));
        }
        $lines[] = $base;
        $lines[] = $multi;
        $lines[] = $force;
        file_put_contents($this->listPath . '/' . $hash . '.list2', implode("\n", $lines) . "\n");
    }

    /** The shipped collector, in its own process; plugins answer $extra. */
    private function collect($extra)
    {
        $process = proc_open(
            escapeshellarg(PHP_BINARY) . ' -d display_errors=1 update.php',
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->tree . '/plugins/erasedata',
            [
                'ERASEDATA_TEST_SETTINGS' => $this->tree . '/settings',
                'ERASEDATA_TEST_LOG' => $this->log,
                'ERASEDATA_TEST_EVENTS' => $this->events,
                'ERASEDATA_TEST_EXTRA' => json_encode($extra),
                'PATH' => getenv('PATH'),
            ],
        );
        if (!is_resource($process)) {
            throw new Exception('could not start the collector');
        }
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $this->assertTrue($out === '', 'the collector runs without a diagnostic: ' . $out);
        return $out;
    }

    private function logged()
    {
        return is_file($this->log) ? file_get_contents($this->log) : '';
    }

    private function eventsSeen()
    {
        $ret = [];
        foreach (is_file($this->events) ? file($this->events, FILE_IGNORE_NEW_LINES) : [] as $line) {
            $sp = strpos($line, ' ');
            $ret[] = [substr($line, 0, $sp), json_decode(substr($line, $sp + 1), true)];
        }
        return $ret;
    }
}

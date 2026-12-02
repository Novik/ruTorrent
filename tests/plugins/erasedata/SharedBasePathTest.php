<?php

require_once(__DIR__ . '/../../php/TestCase.php');

// The writer runs here, against a stub of the RPC layer that answers each
// command the way rtorrent would for the download a case describes, so the
// list it records is the one production records, whatever it asks for.
if (!class_exists('FileUtil')) {
    class FileUtil
    {
        public static $settingsPath = null;
        public static $log = [];
        public static function getSettingsPath()
        {
            return self::$settingsPath;
        }
        public static function makeDirectory($dir)
        {
            return @mkdir($dir, 0777, true);
        }
        public static function toLog($msg)
        {
            self::$log[] = $msg;
        }
    }
}
if (!class_exists('rXMLRPCCommand')) {
    class rXMLRPCCommand
    {
        public $command;
        public $params;
        public function __construct($command, $params = null)
        {
            $this->command = $command;
            $this->params = $params;
        }
    }
}
if (!class_exists('rXMLRPCRequest')) {
    class rXMLRPCRequest
    {
        /**
         * The download rtorrent holds: base (d.base_path, '' when it has not
         * been opened this session), directory (d.directory), multi, name and
         * files (paths relative to the directory).
         */
        public static $download = null;

        public $val = [];
        private $commands = [];

        public function __construct($commands = null)
        {
            if (is_array($commands)) {
                $this->commands = $commands;
            } elseif (!is_null($commands)) {
                $this->commands = [$commands];
            }
        }
        public static function unescapeValue($value)
        {
            return($value);
        }
        public function addCommand($command)
        {
            $this->commands[] = $command;
        }
        public function success($trusted = true)
        {
            $d = self::$download;
            $this->val = [];
            foreach ($this->commands as $c) {
                switch ($c->command) {
                    case 'd.get_base_path':
                        $this->val[] = $d['base'];
                        break;
                    case 'd.get_directory':
                        $this->val[] = $d['directory'];
                        break;
                    case 'd.is_multi_file':
                        $this->val[] = $d['multi'];
                        break;
                    case 'd.get_name':
                        $this->val[] = $d['name'];
                        break;
                    case 'f.multicall':
                        foreach ($d['files'] as $path) {
                            if ($c->params[2] === 'f.get_path=') {
                                $this->val[] = $path;
                            } else {
                                $this->val[] = ($d['base'] === '') ? '' : $d['directory'] . '/' . $path;
                            }
                        }
                        break;
                    default:
                        $this->val[] = 0;
                }
            }
            return(true);
        }
    }
}
if (!function_exists('getCmd')) {
    function getCmd($cmd)
    {
        return($cmd);
    }
}

require_once(__DIR__ . '/../../../plugins/erasedata/removewithdata.php');

/**
 * Remove with data for a multi-file download whose base path is not a
 * directory of its own.
 *
 * Added with "Don't add the torrent's name to the path", a multi-file
 * download has the directory it was added to as its base path, rather than
 * <directory>/<name>: a downloads directory that also holds whatever else was
 * downloaded or put there. Deleting the download's files must leave that
 * directory and everything else in it, and "Delete data (with path)", which
 * removes the base whole, must fall back to deleting the download's own files.
 * A download in a directory of its own is deleted as before.
 *
 * Each case records the list through the real writer (removewithdata.php) and
 * applies it with the real collector (update.php), in a process of its own as
 * production runs it.
 */
class SharedBasePathTest extends TestCase
{
    public const HASH = '0123456789ABCDEF0123456789ABCDEF01234567';

    private $tree;
    private $listPath;
    private $log;
    private $areas = 0;

    public function setUp()
    {
        $this->tree = sys_get_temp_dir() . '/rutorrent-sharedbase-' . getmypid();
        $this->wipe();
        mkdir($this->tree . '/plugins/erasedata', 0777, true);
        mkdir($this->tree . '/php', 0777, true);
        mkdir($this->tree . '/settings/erasedata', 0777, true);
        $this->listPath = $this->tree . '/settings/erasedata';
        $this->log = $this->tree . '/collector.log';
        FileUtil::$settingsPath = $this->tree . '/settings';

        foreach (['update.php', 'shared.php'] as $file) {
            $source = dirname(dirname(dirname(__DIR__))) . '/plugins/erasedata/' . $file;
            $target = $this->tree . '/plugins/erasedata/' . $file;
            copy($source, $target);
            if (hash_file('sha256', $source) !== hash_file('sha256', $target)) {
                throw new Exception('could not copy ' . $file);
            }
        }
        // The collector's daemon holds no other download.
        file_put_contents($this->tree . '/php/xmlrpc.php', '<?php
			require_once(' . var_export(__DIR__ . '/LoadedDownloads.php', true) . ');
			class rXMLRPCCommand
			{
				public $command; public $params;
				public function __construct($c, $p = null) { $this->command = $c; $this->params = (array) $p; }
			}
			class rXMLRPCRequest
			{
				public $val = array(); public $important = true; private $calls = array();
				public function __construct($cmd = null) { if ($cmd) { $this->addCommand($cmd); } }
				public function addCommand($cmd) { $this->calls[] = array($cmd->command, $cmd->params); }
				public function success()
				{
					$this->val = array_map("strval", LoadedDownloads::answer(array(), $this->calls) ?: array());
					return(true);
				}
				public static function unescapeValue($v) { return($v); }
			}
			function getCmd($c) { return($c); }
		');
        file_put_contents($this->tree . '/php/util.php', '<?php
			class FileUtil
			{
				public static function getSettingsPath()
				{
					return(getenv("ERASEDATA_TEST_SETTINGS"));
				}
				public static function makeDirectory($dir)
				{
					return(@mkdir($dir, 0777, true));
				}
				public static function getPluginConf($name)
				{
					return(\'$erasedebug_enabled = true; $enableForceDeletion = \'.
						(getenv("ERASEDATA_TEST_FORCE") === "1" ? "true" : "false").\';\');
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

    // -- added without its name: the base is the directory it was added to --

    public function testOnlyTheOwnFilesAreDeletedFromASharedDirectory()
    {
        $shared = $this->area() . '/shared';
        $bystanders = $this->bystanders($shared);
        $own = $this->download($shared, 'Pack', ['a.bin', 'sub/b.bin'], false);

        $this->removeAndCollect($own, '1', false);

        $this->assertGone($own);
        $this->assertTrue(!is_dir($shared . '/sub'), 'the subdirectory the download emptied is removed');
        $this->assertKept($bystanders);
        $this->assertTrue(is_dir($shared), 'and the directory it was added to is kept');
    }

    public function testTheDirectoryItWasAddedToIsKeptEvenWhenEmpty()
    {
        $shared = $this->area() . '/shared';
        $own = $this->download($shared, 'Pack', ['a.bin', 'sub/b.bin'], false);

        $this->removeAndCollect($own, '1', false);

        $this->assertGone($own);
        $this->assertTrue(is_dir($shared), 'the directory it was added to is kept although nothing is left in it');
    }

    public function testDeleteWithPathKeepsWhatElseIsInTheSharedDirectory()
    {
        $shared = $this->area() . '/shared';
        $bystanders = $this->bystanders($shared);
        $own = $this->download($shared, 'Pack', ['a.bin', 'sub/b.bin'], false);

        $this->removeAndCollect($own, '2', true);

        $this->assertGone($own);
        $this->assertKept($bystanders);
        $this->assertTrue(is_dir($shared), 'and the directory it was added to is kept');
        $this->assertTrue(
            strpos($this->logged(), 'is not a directory of its own; only its own files are deleted') !== false,
            'the fallback is logged: ' . $this->logged(),
        );
    }

    public function testDeleteWithPathKeepsThemForADownloadNotOpenedThisSession()
    {
        // d.base_path is empty until rtorrent opens the download, so the
        // writer reads d.directory and f.path instead.
        $shared = $this->area() . '/shared';
        $bystanders = $this->bystanders($shared);
        $own = $this->download($shared, 'Pack', ['a.bin', 'sub/b.bin'], false);
        $own['base'] = '';

        $this->removeAndCollect($own, '2', true);

        $this->assertGone($own);
        $this->assertKept($bystanders);
        $this->assertTrue(is_dir($shared), 'and the directory it was added to is kept');
    }

    public function testDeleteWithPathKeepsThemWhenTheNameCannotBeRecorded()
    {
        // A name the list cannot carry on one line is left out of it, and a
        // list without a name has no directory of its own.
        $shared = $this->area() . '/shared';
        $bystanders = $this->bystanders($shared);
        $own = $this->download($shared, "Pa\nck", ['a.bin', 'sub/b.bin'], false);

        $this->removeAndCollect($own, '2', true);

        $this->assertGone($own);
        $this->assertKept($bystanders);
        $this->assertTrue(is_dir($shared), 'and the directory it was added to is kept');
    }

    // -- a directory of its own: unchanged --------------------------------

    public function testADirectoryOfItsOwnIsRemovedOnceEmptied()
    {
        $dir = $this->area() . '/downloads';
        $bystanders = $this->bystanders($dir);
        $own = $this->download($dir, 'Pack', ['a.bin', 'sub/b.bin'], true);

        $this->removeAndCollect($own, '1', false);

        $this->assertGone($own);
        $this->assertTrue(!is_dir($dir . '/Pack'), 'its own directory is removed');
        $this->assertKept($bystanders);
    }

    public function testADirectoryOfItsOwnBehindASymlinkIsRemovedOnceEmptied()
    {
        // The downloads directory is a link into a storage pool, the usual
        // layout: the base resolves to another path with the same name.
        $area = $this->area();
        $pool = $area . '/pool';
        @mkdir($pool, 0777, true);
        symlink($pool, $area . '/link');
        $own = $this->download($area . '/link', 'Pack', ['a.bin', 'sub/b.bin'], true);

        $this->removeAndCollect($own, '1', false);

        $this->assertGone($own);
        $this->assertTrue(!is_dir($pool . '/Pack'), 'its own directory is removed');
        $this->assertTrue(is_dir($pool), 'and the pool is kept');
    }

    public function testDeleteWithPathRemovesADirectoryOfItsOwnWhole()
    {
        $dir = $this->area() . '/downloads';
        $bystanders = $this->bystanders($dir);
        $own = $this->download($dir, 'Pack', ['a.bin', 'sub/b.bin'], true);
        // What the download's directory holds besides its files -- something
        // unpacked there -- is what "with path" is for.
        $this->file($dir . '/Pack/unpacked/extra.mkv');

        $this->removeAndCollect($own, '2', true);

        $this->assertTrue(!file_exists($dir . '/Pack'), 'its own directory is removed with everything in it');
        $this->assertKept($bystanders);
    }

    public function testASingleFileDownloadIsUnchanged()
    {
        foreach (['1' => false, '2' => true] as $mode => $force) {
            $shared = $this->area() . '/single';
            $bystanders = $this->bystanders($shared);
            $own = $this->download($shared, 'movie.mkv', ['movie.mkv'], false, false);

            $this->removeAndCollect($own, $mode, $force);

            $this->assertTrue(!file_exists($shared . '/movie.mkv'), 'the file is deleted (mode ' . $mode . ')');
            $this->assertKept($bystanders);
            $this->assertTrue(is_dir($shared), 'and the directory holding it is kept (mode ' . $mode . ')');
        }
    }

    // -- a base that does not carry the name fails safe -------------------

    public function testABaseWithAnotherNameIsNotRemovedWhole()
    {
        // Moved to a directory of another name: what else is there is not
        // known to be the download's.
        $dir = $this->area() . '/finished';
        $own = $this->download($dir . '/Renamed', 'Pack', ['a.bin', 'sub/b.bin'], false);
        $other = $this->file($dir . '/Renamed/not-of-this-download.bin');

        $this->removeAndCollect($own, '2', true);

        $this->assertGone($own);
        $this->assertTrue(is_file($other), 'a file the download does not list is kept');
        $this->assertTrue(is_dir($dir . '/Renamed'), 'and so is the directory');
    }

    public function testAListWithoutANameDeletesOnlyTheFilesItNames()
    {
        // A list queued by an earlier version does not name its download.
        $shared = $this->area() . '/shared';
        $bystanders = $this->bystanders($shared);
        $own = $this->download($shared, 'Pack', ['a.bin', 'sub/b.bin'], false);
        $this->queueUnnamed($own, '2');
        $this->collect(true);

        $this->assertGone($own);
        $this->assertKept($bystanders);
        $this->assertTrue(is_dir($shared), 'and the directory it names as its base is kept');
    }

    public function testAListWithoutANameKeepsEvenADirectoryOfItsOwn()
    {
        // Fewer deletions, never more: the emptied directory is left.
        $dir = $this->area() . '/downloads';
        $own = $this->download($dir, 'Pack', ['a.bin', 'sub/b.bin'], true);
        $this->queueUnnamed($own, '1');
        $this->collect(false);

        $this->assertGone($own);
        $this->assertTrue(is_dir($dir . '/Pack'), 'the directory is kept');
        $this->assertTrue(count(glob($this->listPath . '/*.list2')) === 0, 'and the list is consumed');
    }

    // -- helpers ------------------------------------------------------------

    /** setUp() runs once per file, so each case works in a directory of its own. */
    private function area()
    {
        return $this->tree . '/data/' . (++$this->areas);
    }

    /**
     * Creates the files of a download in $dir and answers what rtorrent would
     * report for it: with $addName, the base is $dir/$name.
     */
    private function download($dir, $name, $files, $addName, $multi = true)
    {
        $root = $addName ? $dir . '/' . $name : $dir;
        $paths = [];
        foreach ($files as $path) {
            $paths[] = $this->file($root . '/' . $path);
        }
        return [
            'base' => $multi ? $root : $root . '/' . $files[0],
            'directory' => $root,
            'multi' => $multi ? 1 : 0,
            'name' => $name,
            'files' => $files,
            'paths' => $paths,
        ];
    }

    private function bystanders($dir)
    {
        return [
            $this->file($dir . '/other.mkv', 'another download'),
            $this->file($dir . '/OtherPack/x.bin', 'another download'),
            $this->file($dir . '/.hidden', 'the owner\'s'),
        ];
    }

    private function removeAndCollect($download, $mode, $force)
    {
        $this->reset();
        rXMLRPCRequest::$download = $download;
        $result = erasedataRemoveWithData([self::HASH], $mode);
        $this->assertTrue($result !== false, 'the writer records the removal: ' . implode(' | ', FileUtil::$log));
        $this->assertTrue(is_file($this->listPath . '/' . self::HASH . '.list2'), 'and publishes its list');
        $this->collect($force);
    }

    /** A list as the writer before this change recorded it. */
    private function queueUnnamed($download, $mode)
    {
        $this->reset();
        $lines = $download['paths'];
        $lines[] = $download['base'];
        $lines[] = (string) $download['multi'];
        $lines[] = $mode;
        file_put_contents($this->listPath . '/' . self::HASH . '.list2', implode("\n", $lines) . "\n");
    }

    private function assertGone($download)
    {
        foreach ($download['paths'] as $path) {
            $this->assertTrue(!file_exists($path), 'a file of the download is deleted: ' . $path);
        }
    }

    private function assertKept($paths)
    {
        foreach ($paths as $path) {
            $this->assertTrue(is_file($path), 'a file of something else is kept: ' . $path);
        }
    }

    private function reset()
    {
        foreach (glob($this->listPath . '/*') as $f) {
            @unlink($f);
        }
        @unlink($this->log);
        FileUtil::$log = [];
    }

    private function file($path, $content = 'x')
    {
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $content);
        return $path;
    }

    /** Run the shipped collector the way production runs it: its own process. */
    private function collect($force)
    {
        $process = proc_open(
            escapeshellarg(PHP_BINARY) . ' -d display_errors=1 update.php',
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->tree . '/plugins/erasedata',
            [
                'ERASEDATA_TEST_SETTINGS' => $this->tree . '/settings',
                'ERASEDATA_TEST_LOG' => $this->log,
                'ERASEDATA_TEST_FORCE' => $force ? '1' : '0',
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
    }

    private function logged()
    {
        return is_file($this->log) ? file_get_contents($this->log) : '';
    }

    private function wipe()
    {
        if (!is_dir($this->tree)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->tree, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($this->tree);
    }
}

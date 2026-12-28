<?php

// Plugin helper scripts run under the command-line PHP that Utility::getPHP()
// names, a binary of its own beside the PHP serving the request, and it can be
// older than the code it is handed. A PHP before 7.4 stops at the first line
// it cannot parse, and its parse error is all the user would see. This finds
// out which version that binary is, so a launcher can refuse with a message
// that names it.
//
// When rTorrent is linked, rTorrent starts the helpers -- tasks, schedules,
// event handlers -- with its own PATH and as its own user, so the PHP that
// counts is the one rTorrent's shell finds, and rTorrent is asked. Only when
// tasks run as the web server's user is the PHP this process finds the one.
//
// Apart from current() and problem(), the class depends on nothing else in
// ruTorrent: env_check.php loads it without loading the application.
class CliPHP
{
    public const MIN_VERSION_ID = 70400;
    public const MIN_VERSION = '7.4';

    // It ran and reported MIN_VERSION or newer.
    public const OK = 'ok';
    // It ran and reported an older version.
    public const OLD = 'old';
    // It is an executable file, but did not report a version.
    public const BROKEN = 'broken';
    // A path that is not an executable file, or, asked of rTorrent, a name
    // its PATH does not find.
    public const MISSING = 'missing';
    // A bare name this process's PATH does not find, exec() is unavailable,
    // or rTorrent gave no answer: nothing is concluded.
    public const UNKNOWN = 'unknown';

    // How long an answer from rTorrent about a binary this host cannot stat
    // is kept. Such a binary -- on another host, or where the web server's
    // user may not look -- has no file to tell a replacement by, so the
    // answer is asked again after this many seconds: one request to rTorrent
    // every five minutes, and a fixed PHP is seen within five minutes.
    public const TTL = 300;

    // Run by rTorrent's sh with the program, as the helpers name it, in $1:
    // where that shell finds it, and the version it reports. It always exits
    // 0, since execute.capture answers a failing command with a fault.
    public const PROBE_SCRIPT = 'p=$1; case $p in */*) r=$p ;; *) r=$(command -v "$p") || r= ;; esac; '
        . 'echo "cliphp-path=$r"; '
        . 'if [ -z "$r" ] || [ ! -f "$r" ] || [ ! -x "$r" ]; then echo cliphp-state=missing; exit 0; fi; '
        . 'v=$("$p" -n -r \'echo PHP_VERSION;\' 2>/dev/null); echo "cliphp-rc=$?"; echo "cliphp-version=$v"; exit 0';

    // What current() found, per binary and runner, for the rest of the request.
    private static $current = [];

    // The program a name stands for: a path is taken as it is, a bare name is
    // looked up in PATH the way the shell that runs the helper looks it up.
    public static function resolve($php)
    {
        $php = (string) $php;
        if (($php === '') || (strpos($php, '/') !== false)) {
            return($php);
        }
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            $candidate = (($dir === '') ? '.' : rtrim($dir, '/')) . '/' . $php;
            if (@is_file($candidate) && @is_executable($candidate)) {
                return($candidate);
            }
        }
        return(null);
    }

    // The version of the PHP that $php names, as this process finds and runs
    // it: array('state' => one of the constants, 'path' => what was checked,
    // 'version' => the version it reported, or null, 'name' => $php,
    // 'via' => 'web').
    //
    // With $cacheFile, an answer is kept there for the binary it came from,
    // keyed by the binary's real path, inode, size and modification time: a
    // helper is launched often and the PHP behind it changes rarely, and the
    // key changes whenever the binary is replaced. Only answers that came
    // from running it are kept.
    public static function inspect($php, $cacheFile = null)
    {
        $path = self::resolve($php);
        if ($path === null) {
            return(self::result(self::UNKNOWN, (string) $php, null, $php, 'web'));
        }
        clearstatcache(true, $path);
        if (($path === '') || !@is_file($path) || !@is_executable($path)) {
            return(self::result(self::MISSING, $path, null, $php, 'web'));
        }
        if (!self::canExec()) {
            return(self::result(self::UNKNOWN, $path, null, $php, 'web'));
        }
        $key = self::statKey($path);
        if (($cacheFile !== null) && ($key !== null)) {
            $entry = self::readCache($cacheFile)[$path] ?? null;
            if (self::validEntry($entry) && ($entry['key'] === $key)) {
                return(self::result($entry['state'], $path, $entry['version'], $php, 'web'));
            }
        }
        $version = self::probe($path);
        $id = self::versionId($version);
        $state = ($id === null) ? self::BROKEN : (($id < self::MIN_VERSION_ID) ? self::OLD : self::OK);
        if (($cacheFile !== null) && ($key !== null)) {
            self::storeCache($cacheFile, $path, ['key' => $key, 'state' => $state, 'version' => $version]);
        }
        return(self::result($state, $path, $version, $php, 'web'));
    }

    // The version of the PHP that $php names, as rTorrent's shell finds and
    // runs it. $run($script, $php) has rTorrent run $script with $php as its
    // argument and answers what it printed, or null. $instance tells one run
    // of rTorrent from the next, whose PATH may differ.
    //
    // An answer is kept in $cacheFile keyed by the binary as this host sees it
    // when it can stat that path, and for TTL seconds when it cannot. With
    // $sameHost false rTorrent runs elsewhere, a file here at the same path is
    // not the one it found, and every answer is kept for TTL seconds. No
    // answer is not kept.
    public static function inspectThroughRtorrent($php, $run, $cacheFile = null, $instance = '', $sameHost = true)
    {
        $id = 'rtorrent:' . $instance . ':' . $php;
        if ($cacheFile !== null) {
            $entry = self::readCache($cacheFile)[$id] ?? null;
            if (self::validEntry($entry) && is_string($entry['path'] ?? null) && is_int($entry['time'] ?? null)
                && (($entry['key'] === null)
                    ? ((time() - $entry['time']) < self::TTL)
                    : ($sameHost && ($entry['key'] === self::statKey($entry['path']))))) {
                return(self::result($entry['state'], $entry['path'], $entry['version'], $php, 'rtorrent'));
            }
        }
        $result = self::parseProbe($run(self::PROBE_SCRIPT, $php), $php);
        if (($cacheFile !== null) && ($result['state'] !== self::UNKNOWN)) {
            self::storeCache($cacheFile, $id, ['key' => $sameHost ? self::statKey($result['path']) : null, 'time' => time(),
                'state' => $result['state'], 'path' => $result['path'], 'version' => $result['version']]);
        }
        return($result);
    }

    // What PROBE_SCRIPT printed, as inspect() answers. Anything it would not
    // have printed is no answer.
    public static function parseProbe($output, $php)
    {
        if (!is_string($output) || !preg_match('/^cliphp-path=(.*)$/m', $output, $path)) {
            return(self::result(self::UNKNOWN, (string) $php, null, $php, 'rtorrent'));
        }
        $found = $path[1];
        if (preg_match('/^cliphp-state=missing$/m', $output)) {
            return(self::result(self::MISSING, $found, null, $php, 'rtorrent'));
        }
        if (!preg_match('/^cliphp-rc=(\d+)$/m', $output, $code) || !preg_match('/^cliphp-version=(.*)$/m', $output, $version)) {
            return(self::result(self::UNKNOWN, (string) $php, null, $php, 'rtorrent'));
        }
        $id = ($code[1] === '0') ? self::versionId($version[1]) : null;
        if ($id === null) {
            return(self::result(self::BROKEN, $found, null, $php, 'rtorrent'));
        }
        return(self::result(($id < self::MIN_VERSION_ID) ? self::OLD : self::OK, $found, trim($version[1]), $php, 'rtorrent'));
    }

    // What the binary at $path says PHP_VERSION is, or null when it does not
    // run or says something else. -n keeps a php.ini meant for another PHP out
    // of the answer.
    public static function probe($path)
    {
        $output = [];
        $code = -1;
        @exec(escapeshellarg($path) . ' -n -r ' . escapeshellarg('echo PHP_VERSION;') . ' 2>/dev/null', $output, $code);
        $version = trim(implode("\n", $output));
        return((($code === 0) && (self::versionId($version) !== null)) ? $version : null);
    }

    // "7.0.33" and "8.4.0-dev" as PHP_VERSION_ID would read them.
    public static function versionId($version)
    {
        if (!is_string($version) || !preg_match('/^(\d+)\.(\d+)\.(\d+)/', trim($version), $matches)) {
            return(null);
        }
        return(intval($matches[1]) * 10000 + intval($matches[2]) * 100 + intval($matches[3]));
    }

    // The message for a result that rules the binary out, or null when it does not.
    public static function describe($result)
    {
        $fix = " Set \$pathToExternals['php'] in conf/config.php.";
        $needs = 'ruTorrent needs PHP ' . self::MIN_VERSION . ' or newer for its background tasks.';
        $rtorrent = (($result['via'] ?? 'web') === 'rtorrent');
        switch ($result['state']) {
            case self::OLD:
                return('PHP at ' . $result['path'] . ($rtorrent ? ', the php rTorrent runs,' : '')
                    . ' is ' . $result['version'] . '; ' . $needs . $fix);
            case self::BROKEN:
                return('PHP at ' . $result['path'] . ' did not run' . ($rtorrent ? ' for the rTorrent user' : '')
                    . ' or did not report its version; ' . $needs . $fix);
            case self::MISSING:
                if ($rtorrent && ($result['path'] === '')) {
                    return('rTorrent finds no ' . $result['name'] . ' in its PATH; ' . $needs . $fix);
                }
                return('PHP at ' . $result['path'] . ' is not an executable file' . ($rtorrent ? ' for the rTorrent user' : '')
                    . '; ' . $needs . $fix);
        }
        return(null);
    }

    // The PHP Utility::getPHP() names, as the helpers will run it: rTorrent's
    // when rTorrent is linked and $asWeb is false, else this process's.
    // Inspected once per request and cached in the user's settings directory
    // across requests.
    public static function current($asWeb = false)
    {
        $php = Utility::getPHP();
        $settings = class_exists('rTorrentSettings') ? rTorrentSettings::get() : null;
        $viaRtorrent = !$asWeb && ($settings !== null) && $settings->linkExist;
        $memo = ($viaRtorrent ? 'rtorrent:' : 'web:') . $php;
        if (!isset(self::$current[$memo])) {
            $dir = FileUtil::getSettingsPath();
            $cache = (is_dir($dir) && is_writable($dir)) ? $dir . '/cliphp.json' : null;
            self::$current[$memo] = $viaRtorrent
                ? self::inspectThroughRtorrent($php, [self::class, 'runInRtorrent'], $cache, (string) $settings->started, User::isLocalMode())
                : self::inspect($php, $cache);
        }
        return(self::$current[$memo]);
    }

    // Why helpers must not be launched with the current PHP, or null.
    public static function problem($asWeb = false)
    {
        return(self::describe(self::current($asWeb)));
    }

    // Runs $script in rTorrent's sh with $php as its argument.
    public static function runInRtorrent($script, $php)
    {
        $req = new rXMLRPCRequest(new rXMLRPCCommand('execute_capture', ['sh', '-c', $script, 'sh', $php]));
        $req->important = false;
        if (!$req->run() || $req->fault || !isset($req->val[0]) || !is_string($req->val[0])) {
            return(null);
        }
        return(implode("\n", array_map(['rXMLRPCRequest', 'unescapeValue'], explode("\n", $req->val[0]))));
    }

    public static function canExec()
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        return(function_exists('exec') && !in_array('exec', $disabled, true));
    }

    private static function result($state, $path, $version, $name, $via)
    {
        return(['state' => $state, 'path' => $path, 'version' => $version, 'name' => (string) $name, 'via' => $via]);
    }

    private static function validEntry($entry)
    {
        return(is_array($entry) && array_key_exists('key', $entry)
            && (($entry['key'] === null) || is_string($entry['key']))
            && in_array($entry['state'] ?? null, [self::OK, self::OLD, self::BROKEN, self::MISSING], true)
            && (is_string($entry['version'] ?? null) || (($entry['version'] ?? null) === null)));
    }

    private static function statKey($path)
    {
        $real = (is_string($path) && ($path !== '')) ? @realpath($path) : false;
        $stat = ($real === false) ? false : @stat($real);
        return(($stat === false) ? null : $real . ':' . $stat['ino'] . ':' . $stat['size'] . ':' . $stat['mtime']);
    }

    private static function readCache($file)
    {
        $data = @file_get_contents($file);
        $data = is_string($data) ? json_decode($data, true) : null;
        return(is_array($data) ? $data : []);
    }

    private static function storeCache($file, $id, $entry)
    {
        $data = self::readCache($file);
        $data[$id] = $entry;
        $temporary = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($temporary, json_encode($data)) !== false) {
            if (!@rename($temporary, $file)) {
                @unlink($temporary);
            }
        }
    }
}

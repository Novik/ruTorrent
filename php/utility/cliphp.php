<?php

// Plugin helper scripts run under the command-line PHP that Utility::getPHP()
// names, a binary of its own beside the PHP serving the request, and it can be
// older than the code it is handed. A PHP before 7.4 stops at the first line
// it cannot parse, and its parse error is all the user would see. This finds
// out which version that binary is, so a launcher can refuse with a message
// that names it.
//
// The class depends on nothing else in ruTorrent: env_check.php loads it
// without loading the application.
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
    // A path that is not an executable file.
    public const MISSING = 'missing';
    // A bare name this process's PATH does not find, or exec() is unavailable:
    // the PHP rTorrent starts may still be fine, so nothing is concluded.
    public const UNKNOWN = 'unknown';

    // What current() found, per binary, for the rest of the request.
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

    // The version of the PHP that $php names, as
    // array('state' => one of the constants, 'path' => what was checked,
    // 'version' => the version it reported, or null).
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
            return(['state' => self::UNKNOWN, 'path' => (string) $php, 'version' => null]);
        }
        clearstatcache(true, $path);
        if (($path === '') || !@is_file($path) || !@is_executable($path)) {
            return(['state' => self::MISSING, 'path' => $path, 'version' => null]);
        }
        if (!self::canExec()) {
            return(['state' => self::UNKNOWN, 'path' => $path, 'version' => null]);
        }
        $key = self::cacheKey($path);
        if (($cacheFile !== null) && ($key !== null)) {
            $cached = self::readCache($cacheFile);
            if (isset($cached[$path]) && is_array($cached[$path])
                && (($cached[$path]['key'] ?? null) === $key)
                && in_array($cached[$path]['state'] ?? null, [self::OK, self::OLD, self::BROKEN], true)
                && (is_string($cached[$path]['version'] ?? null) || (($cached[$path]['version'] ?? null) === null))) {
                return(['state' => $cached[$path]['state'], 'path' => $path, 'version' => $cached[$path]['version']]);
            }
        }
        $version = self::probe($path);
        $id = self::versionId($version);
        $state = ($id === null) ? self::BROKEN : (($id < self::MIN_VERSION_ID) ? self::OLD : self::OK);
        if (($cacheFile !== null) && ($key !== null)) {
            $cached = self::readCache($cacheFile);
            $cached[$path] = ['key' => $key, 'state' => $state, 'version' => $version];
            self::writeCache($cacheFile, $cached);
        }
        return(['state' => $state, 'path' => $path, 'version' => $version]);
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
        if (!is_string($version) || !preg_match('/^(\d+)\.(\d+)\.(\d+)/', $version, $matches)) {
            return(null);
        }
        return(intval($matches[1]) * 10000 + intval($matches[2]) * 100 + intval($matches[3]));
    }

    // The message for a result that rules the binary out, or null when it does not.
    public static function describe($result)
    {
        $fix = " Set \$pathToExternals['php'] in conf/config.php.";
        $needs = 'ruTorrent needs PHP ' . self::MIN_VERSION . ' or newer for its background tasks.';
        switch ($result['state']) {
            case self::OLD:
                return('PHP at ' . $result['path'] . ' is ' . $result['version'] . '; ' . $needs . $fix);
            case self::BROKEN:
                return('PHP at ' . $result['path'] . ' did not run or did not report its version; ' . $needs . $fix);
            case self::MISSING:
                return('PHP at ' . $result['path'] . ' is not an executable file; ' . $needs . $fix);
        }
        return(null);
    }

    // The PHP Utility::getPHP() names, inspected once per request and cached
    // in the user's settings directory across requests.
    public static function current()
    {
        $php = Utility::getPHP();
        if (!isset(self::$current[$php])) {
            $settings = FileUtil::getSettingsPath();
            $cache = (is_dir($settings) && is_writable($settings)) ? $settings . '/cliphp.json' : null;
            self::$current[$php] = self::inspect($php, $cache);
        }
        return(self::$current[$php]);
    }

    // Why helpers must not be launched with the current PHP, or null. rTorrent
    // starts most of them, so the PHP on this host stands for theirs only when
    // rTorrent runs here too; otherwise nothing is concluded.
    public static function problem()
    {
        return(User::isLocalMode() ? self::describe(self::current()) : null);
    }

    public static function canExec()
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        return(function_exists('exec') && !in_array('exec', $disabled, true));
    }

    private static function cacheKey($path)
    {
        $real = @realpath($path);
        $stat = ($real === false) ? false : @stat($real);
        return(($stat === false) ? null : $real . ':' . $stat['ino'] . ':' . $stat['size'] . ':' . $stat['mtime']);
    }

    private static function readCache($file)
    {
        $data = @file_get_contents($file);
        $data = is_string($data) ? json_decode($data, true) : null;
        return(is_array($data) ? $data : []);
    }

    private static function writeCache($file, $data)
    {
        $temporary = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($temporary, json_encode($data)) !== false) {
            if (!@rename($temporary, $file)) {
                @unlink($temporary);
            }
        }
    }
}

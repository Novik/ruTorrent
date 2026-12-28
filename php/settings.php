<?php

require_once('xmlrpc.php');
require_once('cache.php');

class rTorrentSettings
{
    // rtorrent 0.16.21. system.sockets.available_alloc and the per-category
    // limits do not exist before it, so the whole probe is gated on this.
    public const SOCKET_ALLOC_VERSION = 0x1015;
    // NAME_MAX and PATH_MAX as Linux counts them, in bytes. PATH_MAX includes
    // the terminating NUL, so the longest path a call can name is one less.
    public const DIRECTORY_NAME_MAX = 255;
    public const DIRECTORY_PATH_MAX = 4095;
    public $hash = "rtorrent.dat";
    public $modified = false;
    public $linkExist = false;
    public $badXMLRPCVersion = true;
    public $directory = '/tmp';
    public $session = null;
    public $gid = [];
    public $uid = -1;
    public $iVersion = null;
    public $version;
    public $libVersion;
    public $apiVersion = 0;
    // Whether the daemon has load.edited, load.start_edited, load.raw_edited
    // and load.raw_start_edited. See obtain().
    public $editedLoads = false;
    public $trackerStatusCommands = [];

    public $socketAllocBudget = 0;
    public $socketHttpAllocMax = 0;
    public $socketFilesAllocMax = 0;
    public $socketFilesAllocMin = 0;
    public $plugins = [];
    public $hooks = [];
    public $aliases = [];
    public $started = 0;
    public $server = '';
    public $portRange = '6890-6999';
    public $port = '6890';
    public $bind = '0.0.0.0';
    public $idNotFound = false;
    public $home = '';
    public $tz = null;
    public $ip = '0.0.0.0';

    private static $theSettings = null;

    private function __construct()
    {
        if (array_key_exists("browser_timezone", $_COOKIE)) {
            $this->tz = $_COOKIE["browser_timezone"];
        }
    }

    private function __clone() {}

    public function registerPlugin($plugin, $data = true)
    {
        $this->plugins[$plugin] = $data;
    }
    public function unregisterPlugin($plugin)
    {
        unset($this->plugins[$plugin]);
    }
    public function getPluginData($plugin)
    {
        $ret = null;
        if (array_key_exists($plugin, $this->plugins)) {
            $ret = $this->plugins[$plugin];
        }
        return($ret);
    }
    public function isPluginRegistered($plugin)
    {
        return(array_key_exists($plugin, $this->plugins));
    }

    public function registerEventHook($plugin, $ename, $level = 10, $save = false)
    {
        $subject
        = [
            "name" => $plugin,
            "level" => $level,
        ];

        $sort = function ($a, $b) {
            $lvl1 = (float) $a["level"];
            $lvl2 = (float) $b["level"];
            return($lvl1 > $lvl2 ? 1
                : ($lvl1 < $lvl2 ? -1 : strcmp($a["name"], $b["name"])));
        };

        if (is_array($ename)) {
            foreach ($ename as $name) {
                $this->hooks[$name][] = $subject;
                usort($this->hooks[$name], $sort);
            }
        } else {
            $this->hooks[$ename][] = $subject;
            usort($this->hooks[$ename], $sort);
        }
        // hooks with lesser level runs first
        if ($save) {
            $this->store();
        }
    }
    public function unregisterEventHook($plugin, $ename, $save = true)
    {
        if (is_array($ename)) {
            foreach ($ename as $name) {
                $this->unregisterEventHookPrim($plugin, $name);
            }
        } else {
            $this->unregisterEventHookPrim($plugin, $ename);
        }
        if ($save) {
            $this->store();
        }
    }
    public function pushEvent($ename, $prm)
    {
        if (array_key_exists($ename, $this->hooks)) {
            $prm = [$prm];
            foreach ($this->hooks[$ename] as $hook) {
                $file = dirname(__FILE__) . '/../plugins/' . $hook['name'] . '/hooks.php';
                if (is_file($file)) {
                    require_once($file);
                    $func = str_replace('-', '_', $hook['name']) . 'Hooks::On' . $ename;
                    if (is_callable($func)
                        && (call_user_func_array($func, $prm) == true)) {
                        break;
                    }
                }
            }
        }
    }

    public function store()
    {
        // Only obtain() sets linkExist, and only getplugins.php and
        // initplugins.php call it. Every other entry point reads this cache
        // and takes it at its word, so caching an object whose probe failed
        // makes one unanswered request speak for the install: the alias map is
        // empty, and getCommand() then hands back the pre-0.9 spelling of every
        // renamed command until something probes again.
        if (!$this->linkExist) {
            return(false);
        }
        $cache = new rCache();
        return($cache->set($this));
    }
    public static function get($create = false)
    {
        if (is_null(self::$theSettings)) {
            self::$theSettings = new rTorrentSettings();
            if ($create) {
                self::$theSettings->obtain();
            } else {
                $cache = new rCache();
                $cache->get(self::$theSettings);
                // Nothing was read: the first request of a profile's life, a
                // profile the web server cannot write, a cache file removed.
                // An unprobed object reports no version and an empty alias
                // map, and every caller takes it at its word -- getCommand()
                // answers with the pre-0.9 spelling of each renamed command,
                // and patchDeprecatedCommand() leaves out the target argument
                // d.multicall has taken since 0.16.16. So probe here as well,
                // rather than let what one entry point sends depend on
                // another having run first.
                //
                // Inside the guard above, not after it: obtain() builds
                // commands of its own, and every command asks get() for the
                // settings again.
                if (empty(self::$theSettings->iVersion)) {
                    self::$theSettings->obtain();
                }
            }
        }
        return(self::$theSettings);
    }
    public function obtain()
    {
        $req = new rXMLRPCRequest(new rXMLRPCCommand("system.client_version"));
        if ($req->run() && count($req->val)) {
            $this->linkExist = true;
            $this->version = $req->val[0];
            $parts = explode('.', $this->version);
            $this->iVersion = 0;
            for ($i = 0; $i < count($parts); $i++) {
                // A part such as "8-dev" counts for the number it starts with.
                $this->iVersion = ($this->iVersion << 8) + (int) $parts[$i];
            }

            if ($this->iVersion > 0x806) {
                $this->aliases
                = [
                    "d.set_peer_exchange" => [ "name" => "d.peer_exchange.set", "prm" => 0 ],
                    "d.set_connection_seed" => [ "name" => "d.connection_seed.set", "prm" => 0 ],
                ];
            }
            if ($this->iVersion == 0x808) {
                $req = new rXMLRPCRequest(new rXMLRPCCommand("file.prioritize_toc"));
                $req->important = false;
                if ($req->success()) {
                    $this->iVersion = 0x809;
                }
            }
            if ($this->iVersion < 0x900) {
                require_once('methods-pre-0.9.0.php');
            }
            if ($this->iVersion >= 0x904) {
                require_once('methods-0.9.4.php');
            }
            // iVersion packs one version component per byte, so 0.10.2 is
            // 0x0a02 (0x1002 would be 0.16.2). Newer daemons inherit these.
            if ($this->iVersion >= 0x0a02) {
                require_once('methods-0.10.2.php');
            }
            if ($this->iVersion >= 0x1000) {
                require_once('methods-0.16.0.php');
            }
            if ($this->iVersion >= 0x1010) {
                require_once('methods-0.16.16.php');
            }
            if ($this->iVersion >= 0x1012) {
                require_once('methods-0.16.18.php');
            }
            $this->apiVersion = 0;
            if ($this->iVersion >= 0x901) {
                $req = new rXMLRPCRequest(new rXMLRPCCommand("system.api_version"));
                $req->important = false;
                if ($req->success()) {
                    $this->apiVersion = $req->val[0];
                }
            }
            // rtorrent 0.16.29 discards the libtorrent_resume progress of a
            // torrent any plain load.* command adds; only the command's
            // *_edited form, new in that release, keeps it. Asked of the
            // daemon by name rather than read off its version, because a
            // daemon given a name it does not have loads nothing, and a build
            // can carry these under an older version number.
            $this->editedLoads = false;
            $this->trackerStatusCommands = [];
            $req = new rXMLRPCRequest(new rXMLRPCCommand("system.listMethods"));
            $req->important = false;
            if ($req->success()) {
                $this->editedLoads = self::hasEditedLoads($req->val);
                $this->trackerStatusCommands = self::getTrackerStatusCommands($req->val);
            }
            // system.sockets.available_alloc is the total the configurable
            // categories may share. internal and rpc are not exposed on the
            // settings page, so what is left is what open files and HTTP
            // connections have between them. Absent before rtorrent 0.16.21.
            if (self::socketAllocSupported($this->iVersion)) {
                $req = new rXMLRPCRequest([
                    new rXMLRPCCommand("system.sockets.available_alloc"),
                    new rXMLRPCCommand("system.sockets.internal.max_size"),
                    new rXMLRPCCommand("system.sockets.rpc.max_size"),
                    new rXMLRPCCommand("system.sockets.http.max_alloc.limit"),
                    new rXMLRPCCommand("system.sockets.files.max_alloc.limit"),
                    new rXMLRPCCommand("system.sockets.files.min_alloc.limit") ]);
                $req->important = false;
                if ($req->success()) {
                    $this->applySocketAllocLimits($req->val);
                }
            }

            $req = new rXMLRPCRequest(new rXMLRPCCommand(
                "convert.kb",
                ['',floatval(1024)],
            ));
            if ($req->run()) {
                if (!$req->fault) {
                    $this->badXMLRPCVersion = false;
                }
                // The size limit is a request, not a reading. Sent inside the
                // batch below, a refusal would take every reading with it.
                //
                // 16777216 is SCgiTask::max_content_size, which the SCGI
                // transport applies to CONTENT_LENGTH: a request larger than
                // that is refused whatever this limit says, so asking for more
                // buys nothing and from 0.16.22 rtorrent refuses to set it.
                // Worth asking for at all because the default, 524288, is
                // smaller than plenty of torrent files, and load.raw_start
                // carries them through here.
                $req = new rXMLRPCRequest(new rXMLRPCCommand("set_xmlrpc_size_limit", 16777216));
                $req->important = false;
                $req->success();

                $req = new rXMLRPCRequest([
                    new rXMLRPCCommand("get_directory"),
                    new rXMLRPCCommand("get_session"),
                    new rXMLRPCCommand("system.library_version"),
                    new rXMLRPCCommand("get_name"),
                    new rXMLRPCCommand("get_port_range"),
                    new rXMLRPCCommand("get_bind"),
                    new rXMLRPCCommand("get_ip"),
                ]);
                if ($req->success()) {
                    // As rtorrent reported them: the plugins compare these with
                    // the paths rtorrent passes them and use them as paths.
                    $this->directory = rXMLRPCRequest::unescapeValue($req->val[0]);
                    $this->session = rXMLRPCRequest::unescapeValue($req->val[1]);
                    $this->libVersion = $req->val[2];
                    $this->server = $req->val[3];
                    $this->portRange = $req->val[4];
                    $this->port = intval($this->portRange);
                    $this->bind = $req->val[5];
                    $this->ip = $req->val[6];

                    if ($this->iVersion >= 0x809) {
                        $req = new rXMLRPCRequest(new rXMLRPCCommand("network.listen.port"));
                        $req->important = false;
                        if ($req->success()) {
                            $this->port = intval($req->val[0]);
                        }
                    }

                    if (User::isLocalMode()) {
                        if (!empty($this->session)) {
                            $this->started = @filemtime($this->session . '/rtorrent.lock');
                            if ($this->started === false) {
                                $this->started = 0;
                            }
                        }
                        $id = Utility::getExternal('id');
                        $req = new rXMLRPCRequest(
                            new rXMLRPCCommand("execute_capture", ["sh","-c",$id . " -u ; " . $id . " -G ; echo ~ "]),
                        );
                        if ($req->run() && !$req->fault && (($line = explode("\n", $req->val[0])) !== false) && (count($line) > 2)) {
                            $this->uid = intval(trim($line[0]));
                            $this->gid = explode(' ', trim($line[1]));
                            $this->home = rXMLRPCRequest::unescapeValue(trim($line[2]));
                            if (!empty($this->directory)
                                && ($this->directory[0] == '~')) {
                                $this->directory = $this->home . substr($this->directory, 1);
                            }
                        } else {
                            $this->idNotFound = true;
                        }
                    }
                    $this->store();
                }
            }
        }
    }
    public function getCommand($cmd)
    {
        $add = '';
        $len = strlen($cmd);
        if ($len && ($cmd[$len - 1] == '=')) {
            $cmd = substr($cmd, 0, -1);
            $add = '=';
        }
        return(array_key_exists($cmd, $this->aliases) ? $this->aliases[$cmd]["name"] . $add : $cmd . $add);
    }
    public function getRatioGroupCommand($ratio, $cmd, $args)
    {
        // The limits of a ratio group are not reached the same way on
        // every rtorrent:
        //
        // Below 0.15 they are group2.NAME.ratio.{min,max,upload}[.set].
        // Some 0.9.8 builds also define group.NAME.ratio.*, others do
        // not, so group2.* is the name that works on all of them. It
        // takes (target, value); patchDeprecatedCommand() prepends the
        // target.
        //
        // 0.15.x stubs group2.*, and group.NAME.*.set takes a bare value,
        // rejecting (target, value) with "Wrong object type".
        //
        // 0.16+ removed group2.*, and group.NAME.*.set requires
        // (target, value), rejecting a bare value with "invalid
        // parameters: target must be a string".
        //
        // ratio.enable, ratio.disable and ratio.command are group.NAME.*
        // on every version.
        if (($this->iVersion >= 0x904) && ($this->iVersion < 0x0f00)
            && preg_match('/^ratio\.(min|max|upload)(\.set)?$/', $cmd)) {
            return(new rXMLRPCCommand("group2." . $ratio . "." . $cmd, $args));
        }
        if (($this->iVersion >= 0x1000) && (substr($cmd, -4) === ".set")) {
            if (!is_array($args)) {
                $args = [$args];
            }
            array_unshift($args, "");
        }
        return(new rXMLRPCCommand("group." . $ratio . "." . $cmd, $args));
    }
    public function getEventCommand($cmd1, $cmd2, $args)
    {
        if ($this->iVersion < 0x804) {
            $cmd = new rXMLRPCCommand($cmd1);
        } else {
            $cmd = new rXMLRPCCommand('system.method.set_key', 'event.download.' . $cmd2);
        }
        $cmd->addParameters($args);
        return($cmd);
    }
    /**
     * Whether a system.listMethods answer holds the four *_edited loads
     * rTorrent::sendTorrent() may send: all of them, or the daemon is treated
     * as having none.
     *
     * @param array $methods the method names the daemon listed
     */
    public static function hasEditedLoads($methods)
    {
        return(is_array($methods)
            && !array_diff(['load.edited', 'load.start_edited', 'load.raw_edited', 'load.raw_start_edited'], $methods));
    }

    /**
     * Select the required counters and timestamps, plus available message getters.
     *
     * @param array|null $methods the method names the daemon listed
     * @return string[]
     */
    public static function getTrackerStatusCommands($methods)
    {
        $commands = ['t.success_counter', 't.failed_counter', 't.success_time_last', 't.failed_time_last'];
        if (!is_array($methods) || array_diff($commands, $methods)) {
            return [];
        }
        foreach (['t.error_message', 't.warning_message'] as $getter) {
            if (in_array($getter, $methods, true)) {
                $commands[] = $getter;
            }
        }
        return $commands;
    }

    /**
     * Whether the daemon reports its socket allocation limits at all.
     *
     * @param int|null $iVersion packed rtorrent version, or null when unknown
     */
    public static function socketAllocSupported($iVersion)
    {
        // null before the version has been read, and 0 is the sentinel
        // php/getplugins.php emits while the daemon is unreachable. Both
        // compare below the threshold, so neither is asked.
        return($iVersion >= self::SOCKET_ALLOC_VERSION);
    }

    /**
     * Take the limits out of the answer to the six-command probe.
     *
     * The budget is what the two categories the settings page offers have
     * between them: the total, less the two categories it does not offer. A
     * daemon that answered with anything else leaves the defaults alone --
     * a zero budget is read as "unknown" by the settings page, and a wrong
     * one would be offered to the user as a limit to type against.
     *
     * @param array $val the six values, in the order they were asked for
     */
    public function applySocketAllocLimits($val)
    {
        if (!is_array($val) || (count($val) != 6)) {
            return(false);
        }
        foreach ($val as $v) {
            if (!is_numeric($v)) {
                return(false);
            }
        }
        $this->socketAllocBudget = max(0, $val[0] - $val[1] - $val[2]);
        $this->socketHttpAllocMax = $val[3];
        $this->socketFilesAllocMax = $val[4];
        $this->socketFilesAllocMin = $val[5];
        return(true);
    }

    public function getOnInsertCommand($args)
    {
        return($this->getEventCommand('on_insert', 'inserted_new', $args));
    }
    public function getOnEraseCommand($args)
    {
        return($this->getEventCommand('on_erase', 'erased', $args));
    }
    public function getOnFinishedCommand($args)
    {
        return($this->getEventCommand('on_finished', 'finished', $args));
    }
    public function getOnResumedCommand($args)
    {
        return($this->getEventCommand('on_start', 'resumed', $args));
    }
    public function getOnHashdoneCommand($args)
    {
        return($this->getEventCommand('on_hash_done', 'hash_done', $args));
    }
    public function getAbsScheduleCommand($name, $interval, $cmd)	// $interval in seconds
    {
        global $schedule_rand;
        if (!isset($schedule_rand)) {
            $schedule_rand = 10;
        }
        $startAt = $interval + rand(0, $schedule_rand);
        return(new rXMLRPCCommand("schedule", [ $name . User::getUser(), $startAt . "", $interval . "", $cmd ]));
    }
    public function getScheduleCommand($name, $interval, $cmd, &$startAt = null, $now = null)	// $interval in minutes
    {
        // The start has to be deterministic, not jittered with rand().
        // php/getplugins.php re-runs every enabled plugin's init.php on each
        // full load of the web interface, and rTorrent's scheduler replaces an
        // entry that reuses a key, restarting its countdown at now+start
        // (CommandScheduler::insert). With a random offset a reload landing in
        // the jitter window -- after the wall-clock boundary but before the
        // task actually fired -- recomputed to the *next* boundary, so a user
        // who kept refreshing cost the task a whole interval each time.
        // getAlignedStart spreads the tasks over that same window by the crc32
        // of their key instead, so every re-registration of one task resolves
        // to the same absolute instant; it counts in seconds, hence the
        // conversion first. It also never returns 0, so a reload cannot fire
        // the task at once, and $startAt stays the seconds-until-fire that
        // callers such as plugins/rss report as the next update time.
        //
        // $now is the same clock seam getAlignedStart already carries, and it
        // is here for the same reason: what this function has to promise is
        // that two registrations made at *different* instants resolve to the
        // same fire time, and a caller that can only read the clock samples a
        // single instant. Production callers pass nothing and get time().
        $interval = $interval * 60;
        $startAt = self::getAlignedStart($name, $interval, $now);
        return(new rXMLRPCCommand("schedule", [ $name . User::getUser(), $startAt . "", $interval . "", $cmd ]));
    }
    public static function getAlignedStart($name, $interval, $now = null)	// $interval in seconds
    {
        global $schedule_rand;
        if (!isset($schedule_rand)) {
            $schedule_rand = 10;
        }
        if ($interval < 1) {
            return(0);
        }
        if (is_null($now)) {
            $now = time();
        }
        $offset = ($schedule_rand > 0) ? (abs(crc32($name . User::getUser())) % ($schedule_rand + 1)) : 0;
        $startAt = (($offset - $now) % $interval + $interval) % $interval;
        return($startAt < 1 ? $interval : $startAt);
    }
    public function getAlignedScheduleCommand($name, $interval, $cmd)	// $interval in seconds
    {
        return(new rXMLRPCCommand("schedule", [ $name . User::getUser(),
            self::getAlignedStart($name, $interval) . "", $interval . "", $cmd ]));
    }
    public function getRemoveScheduleCommand($name)
    {
        return(new rXMLRPCCommand("schedule_remove", $name . User::getUser()));
    }

    /**
     * The absolute directory a user's typed directory names, or false.
     *
     * A relative value is joined to $default, rtorrent's default directory,
     * or to $top when $default is not inside $top. An absolute value inside
     * $top is kept; one outside it is read as relative to $top, so "/x" is
     * <top>/x. "//", "." and ".." are folded, and a value that would end
     * outside $top is put under it the same way, so ".." cannot leave it.
     * "~" is an ordinary character.
     *
     * Refused before anything is joined: a URL or a magnet link, which
     * folding would turn into an ordinary looking path; a NUL byte; and a
     * name no filesystem holds. The result is refused when it is longer than
     * a path can be.
     */
    public static function userDirectory($dir, $top, $default = '')
    {
        if (!is_string($dir) || (strpos($dir, "\0") !== false)
            || preg_match('`[A-Za-z][A-Za-z0-9+.-]*://`', $dir) || (stripos($dir, 'magnet:?') !== false)) {
            return(false);
        }
        foreach (explode('/', $dir) as $name) {
            if (strlen($name) > self::DIRECTORY_NAME_MAX) {
                return(false);
            }
        }
        $top = FileUtil::fullpath('/' . $top);
        $rooted = FileUtil::fullpath('/' . $dir);
        if (($dir !== '') && ($dir[0] === '/')) {
            $path = $rooted;
        } else {
            $base = FileUtil::fullpath('/' . $default);
            if (!is_string($default) || ($default === '') || !self::isUnder($base, $top)) {
                $base = $top;
            }
            $path = FileUtil::fullpath($base . '/' . $dir);
        }
        if (!self::isUnder($path, $top)) {
            $path = FileUtil::fullpath($top . $rooted);
        }
        if (strlen($path) > self::DIRECTORY_PATH_MAX) {
            return(false);
        }
        return($path);
    }

    /**
     * Resolve a directory a user typed, in place, under $topDirectory and
     * against the default directory; see userDirectory(). False when it is refused. With $resolve_links the
     * result is also resolved through symbolic links and has to stay inside.
     */
    public function correctDirectory(&$dir, $resolve_links = false)
    {
        global $topDirectory;
        $resolved = self::userDirectory($dir, $topDirectory, $this->directory);
        if ($resolved === false) {
            return(false);
        }
        $dir = $resolved;
        if ($resolve_links) {
            $path = realpath($dir);
            if (!$path) {
                $dir = FileUtil::addslash(realpath(dirname($dir))) . basename($dir);
            } else {
                $dir = $path;
            }
        }
        return(strpos(FileUtil::addslash($dir), FileUtil::addslash($topDirectory)) === 0);
    }

    /**
     * Judge a directory rtorrent reported for one of its downloads, as a
     * reload sends it back: relative to the default directory, "~" as
     * rtorrent's home, and accepted only when it is already inside
     * $topDirectory. Nothing is moved under the top directory, because the
     * download's data is where rtorrent said it is.
     */
    public function correctReportedDirectory(&$dir)
    {
        global $topDirectory;
        if (strlen($dir) && ($dir[0] == '~')) {
            $dir = $this->home . substr($dir, 1);
        }
        $dir = FileUtil::fullpath($dir, $this->directory);
        return(strpos(FileUtil::addslash($dir), $topDirectory) === 0);
    }
    // The file and HTTP socket limits belong to libtorrent's socket manager:
    // network.max_open_files.set is an inert stub, and
    // system.sockets.<category>.max_alloc is a ceiling that can only lower the
    // allocation. Landing on the exact requested value therefore needs both
    // min_alloc and max_alloc, followed by a system.sockets.adjust_alloc
    // recompute -- nothing takes effect until adjust_alloc runs.
    //
    // Restricted to 0.16.19+. Earlier versions abort the process on an
    // over-budget adjust_alloc, and the budget cannot be checked beforehand
    // because its reserve and min_generic terms are not exposed over RPC.
    // 0.16.19 reports a regular XMLRPC fault instead.
    public function getSocketAllocCategory($name)
    {
        if ($this->iVersion < 0x1013) {
            return(null);
        }
        if ($name == "nmax_open_files") {
            return("files");
        }
        if ($name == "nmax_open_http") {
            return("http");
        }
        return(null);
    }
    public function patchDeprecatedCommand($cmd, $name)
    {
        if ((array_key_exists($name, $this->aliases) && $this->aliases[$name]["prm"])
            || (($this->iVersion >= 0x904) && (strpos($cmd->command, "group2.") === 0))) {
            $cmd->addParameter("");
        }
    }
    public function maxContentSize()
    {
        return 2 << (20 + 3 * ($this->apiVersion >= 11));
    }
    public function patchDeprecatedRequest($commands)
    {
        if ($this->iVersion >= 0x904) {
            foreach ($commands as $cmd) {
                $prefix = '';
                if (strpos($cmd->command, 't.') === 0) {
                    $prefix = ':t';
                } elseif (strpos($cmd->command, 'p.') === 0) {
                    $prefix = ':p';
                } elseif (strpos($cmd->command, 'f.') === 0) {
                    $prefix = ':f';
                }
                if (!empty($prefix)
                    && (count($cmd->params) > 1)
                    && (substr($cmd->command, -10) !== '.multicall')
                    && (strpos($cmd->params[0]->value, ':') === false)) {
                    $cmd->params[0]->value = $cmd->params[0]->value . $prefix . $cmd->params[1]->value;
                    array_splice($cmd->params, 1, 1);
                }
            }
        }
    }
    protected function unregisterEventHookPrim($plugin, $ename)
    {
        if (array_key_exists($ename, $this->hooks)) {
            foreach ($this->hooks[$ename] as $i => $subject) {
                // A cache written before 63f15c6c holds the plugin name alone
                // where a subject array sits now, and either shape answers for
                // the same registration.
                if (($subject["name"] ?? $subject) === $plugin) {
                    unset($this->hooks[$ename][$i]);
                    if (empty($this->hooks[$ename])) {
                        unset($this->hooks[$ename]);
                    }
                    break;
                }
            }
        }
    }

    /** Whether the normalised absolute $path is $top or under it. */
    private static function isUnder($path, $top)
    {
        return(($top === '/') || ($path === $top) || (strpos($path, $top . '/') === 0));
    }
}

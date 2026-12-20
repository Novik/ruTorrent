<?php

require_once(dirname(__FILE__) . '/../../php/cache.php');
require_once(dirname(__FILE__) . '/../../php/util.php');
require_once(dirname(__FILE__) . '/../../php/settings.php');
require_once(dirname(__FILE__) . '/../../php/Snoopy.class.inc');
eval(FileUtil::getPluginConf('history'));

class rHistoryData
{
    public $hash = 'history_data.dat';
    public $modified = false;
    public $data = [];

    // What this process itself changed since it loaded the file. Kept apart
    // from $data so that merge() can replay exactly these changes on top of a
    // file another process has moved on in the meantime. Deliberately left out
    // of __sleep(): the stored format stays byte for byte what it always was.
    protected $ownAdditions = [];
    protected $ownRemovals = [];
    protected $limit = 0;

    public function __sleep()
    {
        return(['hash', 'modified', 'data']);
    }

    public static function load()
    {
        $cache = new rCache();
        $ar = new rHistoryData();
        $cache->get($ar);
        return($ar);
    }
    public function store()
    {
        $cache = new rCache();
        return($cache->set($this));
    }
    public function delete($hashes)
    {
        foreach ($hashes as $hash) {
            unset($this->data[$hash], $this->ownAdditions[$hash]);
            $this->ownRemovals[$hash] = true;
        }
        $this->store();
    }

    // Reconciles this process's own changes with a file that another one has
    // written since load(). Every history event is recorded by its own
    // detached update.php, and replacing a torrent fires three of them within
    // the same second -- the old download erased, its metadata stub erased and
    // the replacement inserted. Each process runs load(), add(), store(), so
    // whoever wrote last used to publish a file without the rows the others
    // had just added; measured on a live fleet, the "added" row of every
    // replacement was the one that vanished. rCache::set() already re-reads a
    // file that moved under the writer, but it only reconciles classes that
    // define this method, and this one did not.
    //
    // Records are keyed by a hash of their own content, so replaying this
    // process's additions and removals onto the fresher copy is exact: a row
    // another process added stays, and one this process deleted does not come
    // back from the dead.
    public function merge($instance, $arg)
    {
        $data = (is_object($instance) && is_array($instance->data)) ? $instance->data : [];
        foreach ($this->ownAdditions as $key => $record) {
            $data[$key] = $record;
        }
        foreach ($this->ownRemovals as $key => $ignored) {
            unset($data[$key]);
        }
        // Only a recorded event knows the configured cap; a delete carries no
        // limit and must not fall back to the default one, which would trim a
        // longer history the user deliberately asked for.
        $this->data = $this->limit ? self::ordered($data, $this->limit)
            : self::ordered($data, count($data));
        return(true);
    }

    // True for the placeholder rTorrent gives a magnet that has no metadata
    // yet: it names such a download <INFOHASH>.meta and replaces it with the
    // real one the moment the metainfo arrives. rTorrent::sendMagnet() hands
    // the magnet straight to load/load_start, so this is what every magnet
    // added through ruTorrent looks like for as long as the fetch takes --
    // one magnet, an arrival and a removal of a torrent named after its own
    // hash, neither of which the user did.
    //
    // The name is the whole test on purpose. An entry whose name merely ends
    // in .meta, or a hash-named file with any other extension, is a real
    // download and stays in the log.
    public static function isMagnetPlaceholder($name)
    {
        return(preg_match('/^[0-9A-Fa-f]{40}\.meta$/', (string) $name) === 1);
    }

    public function add($e, $limit)
    {
        $e["action_time"] = time();
        $e["hash"] = md5(serialize($e));
        $this->data[$e["hash"]] = $e;
        $this->ownAdditions[$e["hash"]] = $e;
        unset($this->ownRemovals[$e["hash"]]);
        $this->limit = $limit;
        $this->data = self::ordered($this->data, $limit);
        $this->store();
    }
    public function get($mark)
    {
        $ret = [];
        foreach ($this->data as $hash => $e) {
            if ($e["action_time"] > $mark) {
                $ret[] = $e;
            } else {
                break;
            }
        }
        return([ "items" => $ret, "mode" => ($mark == 0) ]);
    }
    protected static function sortByActionTime($a, $b)
    {
        return($b["action_time"] - $a["action_time"]);
    }
    // Newest first, then capped: unchanged from what add() always did, lifted
    // out so merge() orders a reconciled set exactly the same way.
    protected static function ordered($data, $limit)
    {
        uasort($data, [__CLASS__,"sortByActionTime"]);
        $count = count($data);
        if ($limit < 3) {
            $limit = 500;
        }
        if ($count > $limit) {
            $keys = array_keys($data);
            $values = array_values($data);
            $offset = $limit / 2;
            $data = array_combine(array_splice($keys, 0, $offset), array_splice($values, 0, $offset));
        }
        return($data);
    }
}

class rHistory
{
    public $hash = "history.dat";
    public $modified = false;
    public $log
        = [
            "addition" => 1,
            "finish" => 1,
            "deletion" => 1,
            "limit" => 300,
            "desktop_enabled" => 1,
            "autoclose" => 1,
            "closeinterval" => 5,
            "pushbullet_enabled" => 0,
            "pushbullet_addition" => 0,
            "pushbullet_finish" => 0,
            "pushbullet_deletion" => 0,
            "pushbullet_key" => '',
        ];

    public static function load()
    {
        $cache = new rCache();
        $ar = new rHistory();
        if ($cache->get($ar)) {
            if (!array_key_exists("desktop_enabled", $ar->log)) {
                $ar->log["desktop_enabled"] = 1;
            }
            if (!array_key_exists("autoclose", $ar->log)) {
                $ar->log["autoclose"] = 1;
                $ar->log["closeinterval"] = 5;
            }
            if (!array_key_exists("pushbullet_enabled", $ar->log)) {
                $ar->log["pushbullet_enabled"] = 0;
                $ar->log["pushbullet_addition"] = 0;
                $ar->log["pushbullet_finish"] = 0;
                $ar->log["pushbullet_deletion"] = 0;
                $ar->log["pushbullet_key"] = '';
            }
        }
        return($ar);
    }
    public function store()
    {
        $cache = new rCache();
        return($cache->set($this));
    }
    public function set()
    {
        if (!isset($HTTP_RAW_POST_DATA)) {
            $HTTP_RAW_POST_DATA = file_get_contents("php://input");
        }
        if (isset($HTTP_RAW_POST_DATA)) {
            $vars = explode('&', $HTTP_RAW_POST_DATA);
            foreach ($vars as $var) {
                $parts = explode("=", $var);
                $this->log[$parts[0]] = ($parts[0] == 'pushbullet_key') ? $parts[1] : intval($parts[1]);
            }
            $this->store();
            $this->setHandlers();
        }
    }
    public function get()
    {
        return("theWebUI.history = " . JSON::safeEncode($this->log) . ";");
    }
    public function setHandlers()
    {
        global $rootPath;
        if ($this->log["addition"] || ($this->log["pushbullet_enabled"] && $this->log["pushbullet_addition"])) {
            $addCmd = getCmd('execute.nothrow') . '={sh,-c,\"$0\" \"$@\" </dev/null >/dev/null 2>&1 &,' . Utility::getPHP() . ',' . $rootPath . '/plugins/history/update.php' . ',1,$'
                . getCmd('d.get_name') . '=,$' . getCmd('d.get_size_bytes') . '=,$' . getCmd('d.get_bytes_done') . '=,$'
                . getCmd('d.get_up_total') . '=,$' . getCmd('d.get_ratio') . '=,$' . getCmd('d.get_creation_date') . '=,$'
                . getCmd('d.get_custom') . '=addtime,$' . getCmd('d.get_custom') . '=seedingtime'
                . ',"$' . getCmd('t.multicall') . '=$' . getCmd('d.get_hash') . '=,' . getCmd('t.get_url') . '=,' . getCmd('cat') . '=#",$'
                . getCmd('d.get_custom1') . "=,$" . getCmd('d.get_custom') . "=x-pushbullet,"
                . User::getUser() . '}';
        } else {
            $addCmd = getCmd('cat=');
        }
        if ($this->log["finish"] || ($this->log["pushbullet_enabled"] && $this->log["pushbullet_finish"])) {
            $finCmd = getCmd('execute.nothrow') . '={sh,-c,\"$0\" \"$@\" </dev/null >/dev/null 2>&1 &,' . Utility::getPHP() . ',' . $rootPath . '/plugins/history/update.php' . ',2,$'
                . getCmd('d.get_name') . '=,$' . getCmd('d.get_size_bytes') . '=,$' . getCmd('d.get_bytes_done') . '=,$'
                . getCmd('d.get_up_total') . '=,$' . getCmd('d.get_ratio') . '=,$' . getCmd('d.get_creation_date') . '=,$'
                . getCmd('d.get_custom') . '=addtime,$' . getCmd('d.get_custom') . '=seedingtime'
                . ',"$' . getCmd('t.multicall') . '=$' . getCmd('d.get_hash') . '=,' . getCmd('t.get_url') . '=,' . getCmd('cat') . '=#",$'
                . getCmd('d.get_custom1') . "=,$" . getCmd('d.get_custom') . "=x-pushbullet,"
                . User::getUser() . '}';
        } else {
            $finCmd = getCmd('cat=');
        }
        if ($this->log["deletion"] || ($this->log["pushbullet_enabled"] && $this->log["pushbullet_deletion"])) {
            $delCmd = getCmd('execute.nothrow') . '={sh,-c,\"$0\" \"$@\" </dev/null >/dev/null 2>&1 &,' . Utility::getPHP() . ',' . $rootPath . '/plugins/history/update.php' . ',3,$'
                . getCmd('d.get_name') . '=,$' . getCmd('d.get_size_bytes') . '=,$' . getCmd('d.get_bytes_done') . '=,$'
                . getCmd('d.get_up_total') . '=,$' . getCmd('d.get_ratio') . '=,$' . getCmd('d.get_creation_date') . '=,$'
                . getCmd('d.get_custom') . '=addtime,$' . getCmd('d.get_custom') . '=seedingtime'
                . ',"$' . getCmd('t.multicall') . '=$' . getCmd('d.get_hash') . '=,' . getCmd('t.get_url') . '=,' . getCmd('cat') . '=#",$'
                . getCmd('d.get_custom1') . "=,$" . getCmd('d.get_custom') . "=x-pushbullet,"
                . User::getUser() . '}';
        } else {
            $delCmd = getCmd('cat=');
        }
        $req = new rXMLRPCRequest([
            rTorrentSettings::get()->getOnInsertCommand(['thistory' . User::getUser(), $addCmd ]),
            rTorrentSettings::get()->getOnFinishedCommand(['thistory' . User::getUser(), $finCmd ]),
            rTorrentSettings::get()->getOnEraseCommand(['thistory' . User::getUser(), $delCmd ]),
        ]);
        return($req->success());
    }

    public function pushBulletNotify($data)
    {
        global $pushBulletNotifications, $pushBulletEndpoint;
        $actions
        = [
            1 => 'addition',
            2 => 'finish',
            3 => 'deletion',
        ];
        $section = $pushBulletNotifications[$actions[$data['action']]];
        $fields
        = [
            '{name}', '{label}', '{size}', '{downloaded}', '{uploaded}', '{ratio}',
            '{creation}', '{added}', '{finished}', '{tracker}',
        ];
        if (!is_null(rTorrentSettings::get()->tz)) {
            $tz = date_default_timezone_get();
            date_default_timezone_set(rTorrentSettings::get()->tz);
        }
        $values
        = [
            $data['name'],
            $data['label'],
            self::bytes($data['size']),
            self::bytes($data['downloaded']),
            self::bytes($data['uploaded']),
            $data['ratio'],
            TimeFormat::strftime('%c', $data['creation']),
            TimeFormat::strftime('%c', $data['added']),
            TimeFormat::strftime('%c', $data['finished']),
            $data['tracker'],
        ];
        if (!is_null(rTorrentSettings::get()->tz)) {
            date_default_timezone_set($tz);
        }
        $title = str_replace($fields, $values, $section['title']);
        $body = str_replace($fields, $values, $section['body']);
        $client = new Snoopy();
        $client->user = $this->log["pushbullet_key"];
        $client->fetch($pushBulletEndpoint, "POST", "application/json", JSON::safeEncode(
            [
                'type' => 'note',
                'title' => $title,
                'body' => $body,
            ],
        ));
    }

    protected static function bytes($bt)
    {
        $a = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB'];
        $ndx = 0;
        if ($bt == 0) {
            $ndx = 1;
        } else {
            if ($bt < 1024) {
                $bt = $bt / 1024;
                $ndx = 1;
            } else {
                while ($bt >= 1024) {
                    $bt = $bt / 1024;
                    $ndx++;
                }
            }
        }
        return((floor($bt * 10) / 10) . " " . $a[$ndx]);
    }
}

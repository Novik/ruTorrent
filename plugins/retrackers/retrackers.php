<?php

require_once(dirname(__FILE__) . "/../../php/cache.php");
require_once(__DIR__ . "/suppression.php");

class rRetrackers
{
    public $hash = "retrackers.dat";
    public $modified = false;
    public $list = [];
    public $todelete = [];
    // null until the setting is first switched on, then 0 or 1.
    public $suppress = null;
    public $tosuppress = [];
    // Raised by each save: a download whose check mark holds another number
    // is read again by the next page load.
    public $suppressCheck = 0;
    public $dontAddPrivate = 1;
    public $addToBegin = 0;

    public static function load()
    {
        $cache = new rCache();
        $rt = new rRetrackers();
        $cache->get($rt);
        if (!isset($rt->todelete)) {
            $rt->todelete = [];
        }
        return($rt);
    }
    // Before the setting is first switched on, there is nothing to apply or
    // undo.
    public function suppressionUsed()
    {
        return(!is_null($this->suppress));
    }
    public function store()
    {
        $cache = new rCache();
        return($cache->set($this));
    }
    // The POST is the whole form, except for the suppression fields, which
    // older clients do not send. Returns null once the form is stored, or the
    // failure for RetrackersSuppression::notice().
    public function set()
    {
        if (!isset($HTTP_RAW_POST_DATA)) {
            $HTTP_RAW_POST_DATA = file_get_contents("php://input");
        }
        if (isset($HTTP_RAW_POST_DATA)) {
            $vars = explode('&', $HTTP_RAW_POST_DATA);
            $this->list = [];
            $this->todelete = [];
            $this->dontAddPrivate = 0;
            $this->addToBegin = 0;
            $suppress = null;
            $patterns = [];
            $trackers = [];
            foreach ($vars as $var) {
                $parts = explode("=", $var);
                if ($parts[0] == "dont_private") {
                    $this->dontAddPrivate = $parts[1];
                } elseif ($parts[0] == "add_begin") {
                    $this->addToBegin = $parts[1];
                } elseif ($parts[0] == "suppress") {
                    $suppress = $parts[1];
                } elseif ($parts[0] == "tosuppress") {
                    $patterns[] = trim(rawurldecode($parts[1]));
                } elseif ($parts[0] == "todelete") {
                    $this->todelete[] = trim(rawurldecode($parts[1]));
                } elseif ($parts[0] == "tracker") {
                    $value = trim(rawurldecode($parts[1]));
                    if (strlen($value)) {
                        $trackers[] = $value;
                    } else {
                        if (count($trackers) > 0) {
                            $this->list[] = $trackers;
                            $trackers = [];
                        }
                    }
                }
            }
            if (count($trackers) > 0) {
                $this->list[] = $trackers;
            }
            if (!is_null($suppress)) {
                if (!in_array($suppress, ['0', '1'], true)
                    || !RetrackersSuppression::validPatterns($patterns)) {
                    return(RetrackersSuppression::INVALID);
                }
                if (($suppress === '1') || $this->suppressionUsed()) {
                    $this->suppress = (int) $suppress;
                }
                $this->tosuppress = $patterns;
            }
        }
        return($this->store() ? null : RetrackersSuppression::FAILED);
    }
    public function get()
    {
        return("theWebUI.retrackers = " . JSON::safeEncode($this) . ";\n");
    }
}

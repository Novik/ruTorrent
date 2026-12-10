<?php

require_once(dirname(__FILE__) . '/pluginflags.php');
require_once(dirname(__FILE__) . '/cache.php');

// A gateway is a plugin that answers ruTorrent's own request vocabulary
// (mode=list, mode=fls, ...) in its action.php, in place of raw XMLRPC: httprpc
// is one, and third-party gateways may offer others. A plugin says it is one
// with a line in its plugin.info:
//
//     plugin.gateway: yes
//
// The browser talks to whichever gateway's init.js loads last, so with two of
// them enabled each serves a different part of the same page, and a client
// that wants the vocabulary cannot know which to ask. Exactly one may be
// enabled; this finds which one that is, with the same rule getplugins.php
// applies to decide what the page loads.
class RPCGateways
{
    // The enabled plugins that declare themselves gateways, sorted by name.
    public static function enabled($root = null)
    {
        $root = is_null($root) ? dirname(__FILE__) . '/..' : $root;
        $file = FileUtil::getConfFile('plugins.ini');
        if (!$file) {
            $file = $root . '/conf/plugins.ini';
        }
        $permissions = (is_file($file) && is_readable($file)) ? parse_ini_file($file, true) : false;
        $userPermissions = null;
        $names = [];
        $entries = @scandir($root . '/plugins');
        foreach (($entries === false) ? [] : $entries as $name) {
            if (($name === '.') || ($name === '..') || !is_dir($root . '/plugins/' . $name)) {
                continue;
            }
            $info = self::info($root . '/plugins/' . $name . '/plugin.info');
            if (($info === false) || !$info['gateway']) {
                continue;
            }
            if ($permissions !== false) {
                if (!getFlag($permissions, $name, "enabled")) {
                    continue;
                }
                // getplugins.php compares loosely too: a flag nobody set is
                // true, and true == "user-defined".
                if ($info['may_be_launched'] && (getFlag($permissions, $name, "enabled") == "user-defined")) {
                    if (is_null($userPermissions)) {
                        $userPermissions = [ "__hash__" => "plugins.dat" ];
                        $cache = new rCache();
                        $cache->get($userPermissions);
                    }
                    $launched = array_key_exists($name, $userPermissions)
                        ? $userPermissions[$name]
                        : (bool) getFlag($permissions, $name, "enabledByDefault");
                    if (!$launched) {
                        continue;
                    }
                }
            }
            $names[] = $name;
        }
        sort($names, SORT_STRING);
        return($names);
    }

    // The one enabled gateway, as [ 'name' => ..., 'action' => path to its
    // action.php ], or null with $error saying why there is not exactly one.
    public static function active(&$error = null, $root = null)
    {
        $root = is_null($root) ? dirname(__FILE__) . '/..' : $root;
        $names = self::enabled($root);
        $error = null;
        if (count($names) === 1) {
            return([ 'name' => $names[0], 'action' => $root . '/plugins/' . $names[0] . '/action.php' ]);
        }
        $error = (count($names) === 0) ? self::noneMessage() : self::conflictMessage($names);
        return(null);
    }

    public static function noneMessage()
    {
        return("No RPC gateway plugin is enabled; enable exactly one in conf/plugins.ini.");
    }

    public static function conflictMessage($names)
    {
        $last = array_pop($names);
        $list = (count($names) ? implode(", ", $names) . " and " : "") . $last;
        return("RPC gateway plugins " . $list . " are " . (count($names) > 1 ? "all" : "both")
            . " enabled; enable exactly one in conf/plugins.ini.");
    }

    // What getplugins.php reads out of plugin.info that matters here, or
    // false where getplugins.php would not see a plugin at all: no readable
    // plugin.info, or one without a version.
    private static function info($file)
    {
        if (!is_readable($file)) {
            return(false);
        }
        $info = [ 'gateway' => false, 'may_be_launched' => 1, 'version' => false ];
        foreach (file($file) as $line) {
            $fields = explode(":", $line, 2);
            if (count($fields) != 2) {
                continue;
            }
            $value = trim($fields[1]);
            switch (trim($fields[0])) {
                case "plugin.gateway":
                    $info['gateway'] = in_array(strtolower($value), [ "yes", "true", "1" ], true);
                    break;
                case "plugin.may_be_launched":
                    $info['may_be_launched'] = intval($value);
                    break;
                case "plugin.version":
                case "version":
                    $info['version'] = true;
                    break;
            }
        }
        return($info['version'] ? $info : false);
    }
}

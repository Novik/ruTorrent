<?php

require_once('which.php');
require_once('pluginflags.php');
require_once("settings.php");
require_once('rpcgateways.php');

function pluginsSort($a, $b)
{
    $lvl1 = (float) $a["info"]["plugin.runlevel"];
    $lvl2 = (float) $b["info"]["plugin.runlevel"];
    if ($lvl1 > $lvl2) {
        return(1);
    }
    if ($lvl1 < $lvl2) {
        return(-1);
    }
    return(strcmp($a["name"], $b["name"]));
}


function getPluginInfo($name, $permissions)
{
    $info = [
        'rtorrent.need' => 1,
        'rtorrent.remote' => 'ok',
        'rtorrent.external.warning' => [],
        'rtorrent.external.error' => [],
        'rtorrent.script.error' => [],
        'rtorrent.php.error' => [],
        'rtorrent.version' => 0x802,
        'rtorrent.version.readable' => '0.8.2',
        'plugin.may_be_shutdowned' => 1,
        'plugin.may_be_launched' => 1,
        'plugin.runlevel' => 10.0,
        'plugin.description' => '',
        'plugin.author' => 'unknown',
        'plugin.dependencies' => [],
        'php.version' => 0x50000,
        'php.version.readable' => '5.0.0',
        'php.extensions.warning' => [],
        'php.extensions.error' => [],
        'web.external.warning' => [],
        'web.external.error' => [],
        'plugin.help' => '',
    ];
    $fname = "../plugins/" . $name . "/plugin.info";
    if (is_readable($fname)) {
        $lines = file($fname);
        foreach ($lines as $line) {
            $fields = explode(":", $line, 2);
            if (count($fields) == 2) {
                $value = addcslashes(trim($fields[1]), "\\\'\"\n\r\t");
                $field = trim($fields[0]);
                switch ($field) {
                    case "plugin.help":
                    case "plugin.author":
                    case "plugin.description":
                    case "rtorrent.remote":
                        {
                            $info[$field] = $value;
                            break;
                        }
                    case "plugin.may_be_shutdowned":
                    case "plugin.may_be_launched":
                    case "rtorrent.need":
                        {
                            $info[$field] = intval($value);
                            break;
                        }
                    case "plugin.version":
                    case "plugin.runlevel":
                        {
                            $info[$field] = floatval($value);
                            break;
                        }
                    case "rtorrent.version":
                    case "php.version":
                        {
                            $version = explode('.', $value);
                            $info[$field] = (intval($version[0]) << 16) + (intval($version[1]) << 8) + intval($version[2]);
                            $info[$field . '.readable'] = $value;
                            break;
                        }
                    case "plugin.dependencies":
                    case "rtorrent.external.warning":
                    case "rtorrent.external.error":
                    case "rtorrent.script.error":
                    case "rtorrent.php.error":
                    case "web.external.warning":
                    case "web.external.error":
                    case "php.extensions.warning":
                    case "php.extensions.error":
                        {
                            $info[$field] = explode(',', $value);
                            break;
                        }
                        // for compatibility
                    case "author":
                    case "description":
                        {
                            $info['plugin.' . $field] = $value;
                            break;
                        }
                    case "remote":
                        {
                            $info['rtorrent.remote'] = $value;
                            break;
                        }
                    case "need_rtorrent":
                        {
                            $info['rtorrent.need'] = intval($value);
                            break;
                        }
                    case "version":
                    case "runlevel":
                        {
                            $info['plugin.' . $field] = floatval($value);
                            break;
                        }
                }
            }
        }
        $perms = 0;
        if ($permissions !== false) {
            if (!getFlag($permissions, $name, "enabled")) {
                return(false);
            }
            $flags = [
                "canChangeToolbar" => 0x0001,
                "canChangeMenu" => 0x0002,
                "canChangeOptions" => 0x0004,
                "canChangeTabs" => 0x0008,
                "canChangeColumns" => 0x0010,
                "canChangeStatusBar" => 0x0020,
                "canChangeCategory" => 0x0040,
                "canBeShutdowned" => 0x0080,
                /*	"canBeLaunched"		=> 0x0100, */
            ];
            foreach ($flags as $flagName => $flagVal) {
                if (!getFlag($permissions, $name, $flagName)) {
                    $perms |= $flagVal;
                }
            }

            if (!$info["plugin.may_be_shutdowned"]) {
                $perms |= $flags["canBeShutdowned"];
            }

        }
        $info["perms"] = $perms;
    }
    return(array_key_exists("plugin.version", $info) ? $info : false);
}

function findRemoteEXE($exe, $err, &$remoteRequests)
{
    $st = FileUtil::getSettingsPath() . '/' . rand();
    if (!array_key_exists($exe, $remoteRequests)) {
        $path = realpath(dirname('.'));
        global $pathToExternals;
        $cmd = [ "sh", FileUtil::addslash($path) . "test.sh", $exe, $st ];
        if (isset($pathToExternals[$exe]) && !empty($pathToExternals[$exe])) {
            $cmd[] = $pathToExternals[$exe];
        }
        $req = new rXMLRPCRequest(new rXMLRPCCommand("execute", $cmd));
        $req->run();
        $remoteRequests[$exe] = [ "path" => $st, "err" => [] ];
    }
    $remoteRequests[$exe]["err"][] = $err;
}

// Why the command-line PHP cannot run plugin helper scripts, as a JavaScript
// string naming the binary and what it reported, or null. With rTorrent
// linked it is rTorrent's answer, naming what its shell found. A PHP that this
// process alone cannot find is left to the checks for missing programs.
function cliPHPTrouble()
{
    $found = CliPHP::current();
    $rtorrent = ($found['via'] === 'rtorrent');
    if ($found['state'] === CliPHP::OLD) {
        $detail = $found['path'] . ' is ' . $found['version'];
    } elseif ($found['state'] === CliPHP::BROKEN) {
        $detail = $found['path'] . ' did not run';
    } elseif ($rtorrent && ($found['state'] === CliPHP::MISSING)) {
        $detail = ($found['path'] === '') ? 'no ' . $found['name'] . ' in its PATH' : $found['path'] . ' is not an executable file';
    } else {
        return(null);
    }
    return(json_encode(
        ($rtorrent ? 'rTorrent: ' : '') . $detail,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
    ));
}

// Whether rTorrent has said which PHP it runs. Its answer covers what the
// test for a missing program would find, and says more.
function cliPHPAnswered()
{
    $found = CliPHP::current();
    return(($found['via'] === 'rtorrent') && ($found['state'] !== CliPHP::UNKNOWN));
}

function testRemoteRequests($remoteRequests)
{
    $ret = "";
    foreach ($remoteRequests as $exe => $info) {
        $file = $info["path"] . $exe . ".found";
        if (!is_file($file)) {
            foreach ($info["err"] as $err) {
                $ret .= $err;
            }
        } else {
            @unlink($file);
        }
    }
    return($ret);
}

$jResult = "theWebUI.deltaTime = 0;\n";
$access = FileUtil::getConfFile('access.ini');
if (!$access) {
    $access = "../conf/access.ini";
}
$permissions = parse_ini_file($access);
$settingsFlags = [
    "showDownloadsPage" => 0x0001,
    "showConnectionPage" => 0x0002,
    "showBittorentPage" => 0x0004,
    "showAdvancedPage" => 0x0008,
    "showPluginsTab" => 0x0010,
    "canChangeULRate" => 0x0020,
    "canChangeDLRate" => 0x0040,
    "canChangeTorrentProperties" => 0x0080,
    "canAddTorrentsWithoutPath" => 0x0100,
    "canAddTorrentsWithoutStarting" => 0x0200,
    "canAddTorrentsWithResume" => 0x0400,
    "canAddTorrentsWithRandomizeHash" => 0x0800,
    "canChangeTorrentOptions" => 0x1000,
];
$perms = 0;
foreach ($settingsFlags as $flagName => $flagVal) {
    if (!array_key_exists($flagName, $permissions) || $permissions[$flagName]) {
        $perms |= $flagVal;
    }
}
$jResult .= "theWebUI.showFlags = " . $perms . ";\n";
$jResult .= "theURLs.XMLRPCMountPoint = '" . $XMLRPCMountPoint . "';\n";
$jResult .= "theWebUI.systemInfo = {};\ntheWebUI.systemInfo.php = { canHandleBigFiles : " . ((PHP_INT_SIZE <= 4) ? "false" : "true") . " };\n";

// Advice rather than a fault, so it goes to the log only, once per load.
// PHP 7 has had no security fixes since 7.4 reached its end of life.
if ($do_diagnostic && (PHP_VERSION_ID < 80000)) {
    $jResult .= "log(theUILang.insecurePHPVersion+' (" . PHP_VERSION . ")');";
}

// The first rTorrent release with every security fix published so far:
// 0.16.27, as (major << 16) + (minor << 8) + patch, like iVersion.
$rtorrentFirstSafeVersion = 0x101B;

if ($handle = opendir('../plugins')) {
    ignore_user_abort(true);
    set_time_limit(0);

    // Check/init: $tempDirectory.
    $tmp = FileUtil::getTempDirectory();
    if (!is_dir($tmp) || !@file_exists($tmp . '.') || !is_readable($tmp) || !is_writable($tmp)) {
        $jResult .= "noty(theUILang.badTempPath+' (" . $tempDirectory . ")','error');";
    } else {
        // Sticky, and only sticky, is what keeps a shared temp directory safe:
        // without it any user on the box may rename or delete a file another
        // user left there. /tmp is 1777 and is what an install that configures
        // nothing gets, so world-writable on its own would report every install.
        $tmpPerms = @fileperms($tmp);
        if (($tmpPerms !== false) && (($tmpPerms & 0002) != 0) && (($tmpPerms & 01000) == 0)) {
            $jResult .= "noty(theUILang.worldWritableTempPath+' (" . $tempDirectory . ")','error');";
        }
    }

    if (!function_exists('preg_match_all')) {
        $jResult .= "noty(theUILang.PCRENotFound,'error');";
        $jResult .= "theWebUI.systemInfo.rTorrent = { started: false, iVersion : 0, version : '?', libVersion : '?' };\n";
    } else {
        global $localHostedMode;
        $remoteRequests = [];
        $theSettings = rTorrentSettings::get(true);
        if (!$theSettings->linkExist) {
            $jResult .= "noty(theUILang.badLinkTorTorrent,'error');";
            $jResult .= "theWebUI.systemInfo.rTorrent = { started: false, iVersion : 0, version : '?', libVersion : '?', apiVersion : 0 };\n";
        } else {
            if ($theSettings->idNotFound) {
                $jResult .= "noty(theUILang.idNotFound,'error');";
            }
            $jResult .= "theWebUI.systemInfo.rTorrent = { started: true, iVersion : " . $theSettings->iVersion . ", version : '"
                . $theSettings->version . "', libVersion : '" . $theSettings->libVersion . "', apiVersion : " . $theSettings->apiVersion
                . ", trackerStatusCommands : " . json_encode($theSettings->trackerStatusCommands)
                . ", socketAllocBudget : " . $theSettings->socketAllocBudget
                . ", socketHttpAllocMax : " . $theSettings->socketHttpAllocMax
                . ", socketFilesAllocMax : " . $theSettings->socketFilesAllocMax
                . ", socketFilesAllocMin : " . $theSettings->socketFilesAllocMin . " };\n";
            if ($do_diagnostic) {
                if ($theSettings->iVersion < $rtorrentFirstSafeVersion) {
                    $jResult .= "log(theUILang.vulnerableRTorrentVersion+' (" . $theSettings->version . ")');";
                }
                global $phpUseGzip;
                $up = FileUtil::getUploadsPath();
                $st = FileUtil::getSettingsPath();
                @chmod($up, $profileMask);
                @chmod($st, $profileMask);
                @chmod('./test.sh', $profileMask & 0755);
                if ($phpUseGzip && (findEXE('gzip') === false)) {
                    $phpUseGzip = false;
                    $jResult .= "noty(theUILang.gzipNotFound,'error');";
                }
                if (PHP_INT_SIZE <= 4) {
                    $statEXE = findEXE('stat');
                    if ($statEXE === false) {
                        $jResult .= "noty(theUILang.statNotFoundW,'error');";
                    }
                    if (!$localHostedMode || $statEXE === false || !FileUtil::getMinFilePerms($statEXE)) {
                        findRemoteEXE('stat', "noty(theUILang.statNotFound,'error');", $remoteRequests);
                    }
                }
                if (!@file_exists($up . '/.') || !is_readable($up) || !is_writable($up)) {
                    $jResult .= "noty(theUILang.badUploadsPath+' (" . $up . ")','error');";
                }
                if (!@file_exists($st . '/.') || !is_readable($st) || !is_writable($st)) {
                    $jResult .= "noty(theUILang.badSettingsPath+' (" . $st . ")','error');";
                }
                if (User::isLocalMode() && !$theSettings->idNotFound) {
                    if ($theSettings->uid < 0) {
                        $jResult .= "noty(theUILang.cantObtainUser,'error');";
                    } else {
                        if (!Permission::doesUserHave($theSettings->uid, $theSettings->gid, $tempDirectory, 0x0007)) {
                            $jResult .= "noty(theUILang.badTempPath2+' (" . $tempDirectory . ")','error');";
                        }
                        if (!Permission::doesUserHave($theSettings->uid, $theSettings->gid, $up, 0x0007)) {
                            $jResult .= "noty(theUILang.badUploadsPath2+' (" . $up . ")','error');";
                        }
                        if (!Permission::doesUserHave($theSettings->uid, $theSettings->gid, $st, 0x0007)) {
                            $jResult .= "noty(theUILang.badSettingsPath2+' (" . $st . ")','error');";
                        }
                        if (!Permission::doesUserHave($theSettings->uid, $theSettings->gid, './test.sh', 0x0005)) {
                            $jResult .= "noty(theUILang.badTestPath+' (" . realpath('./test.sh') . ")','error');";
                        }
                    }
                }
                if ($theSettings->badXMLRPCVersion) {
                    $jResult .= "noty(theUILang.badXMLRPCVersion,'error');";
                }
            }
        }
        $plg = FileUtil::getConfFile('plugins.ini');
        if (!$plg) {
            $plg = "../conf/plugins.ini";
        }
        $permissions = parse_ini_file($plg, true);
        $init = [];
        $names = [];
        $disabled = [];
        $phpVersion = phpversion();
        if (($pos = strpos($phpVersion, '-')) !== false) {
            $phpVersion = substr($phpVersion, 0, $pos);
        }
        $phpIVersion = explode('.', $phpVersion);
        $phpIVersion = (intval($phpIVersion[0]) << 16) + (intval($phpIVersion[1]) << 8) + intval($phpIVersion[2]);
        $phpRequired = false;

        $userPermissions = [ "__hash__" => "plugins.dat" ];
        $cache = new rCache();
        $cache->get($userPermissions);

        $cantBeShutdowned = 0x0080;
        $canBeLaunched = 0x0100;
        $disabledByUser = 0x8000;

        $loadedExtensions = array_map("strtolower", get_loaded_extensions());

        while (false !== ($file = readdir($handle))) {
            if ($file != "." && $file != ".." && is_dir('../plugins/' . $file)) {
                if (!array_key_exists($file, $userPermissions)) {
                    $userPermissions[$file] = (bool) getFlag($permissions, $file, "enabledByDefault");
                }
                $info = getPluginInfo($file, $permissions);
                if ($info) {
                    if ($info["plugin.may_be_launched"]
                        && getFlag($permissions, $file, "enabled") == "user-defined") {
                        $info["perms"] |= $canBeLaunched;
                        if (!$userPermissions[$file]) {
                            $info["perms"] |= $disabledByUser;
                            $disabled[$file] = $info;
                            $info = false;
                        }
                    } else {
                        $info["perms"] |= $cantBeShutdowned;
                    }
                }
                if ($info !== false) {
                    if (!$theSettings->linkExist && $info["rtorrent.need"]) {
                        $disabled[$file] = $info;
                        continue;
                    }
                    if ($info['php.version'] > $phpIVersion) {
                        $jResult .= "noty('" . $file . ": '+theUILang.badPHPVersion+' '+'" . $info['php.version.readable'] . "'+'.','error');";
                        $disabled[$file] = $info;
                        continue;
                    }
                    $extError = false;

                    foreach ($info['php.extensions.error'] as $extension) {
                        if (!in_array($extension, $loadedExtensions)) {
                            $jResult .= "noty('" . $file . ": '+theUILang.phpExtensionNotFoundError+' ('+'" . $extension . "'+').','error');";
                            $extError = true;
                        }
                    }
                    if ($extError) {
                        $disabled[$file] = $info;
                        continue;
                    }
                    if (count($info['web.external.error'])
                        || count($info['web.external.warning'])
                        || count($info['rtorrent.external.error'])
                        || count($info['rtorrent.external.warning'])) {
                        eval(FileUtil::getPluginConf($file));
                    }
                    foreach ($info['web.external.error'] as $external) {
                        if (findEXE($external) == false) {
                            $jResult .= "noty('" . $file . ": '+theUILang.webExternalNotFoundError+' ('+'" . $external . "'+').','error');";
                            $extError = true;
                        } elseif ($external == 'php') {
                            $phpRequired = true;
                        }
                    }
                    if (in_array('php', $info['web.external.warning'], true) && (findEXE('php') !== false)) {
                        $phpRequired = true;
                    }
                    if ($extError) {
                        $disabled[$file] = $info;
                        continue;
                    }
                    // A plugin whose helper scripts need the command-line PHP is
                    // not started when that PHP cannot run them, and one that only
                    // loses a feature without it is warned about.
                    $needsPHP = in_array('php', $info['web.external.error'], true)
                        || in_array('php', $info['rtorrent.external.error'], true);
                    $wantsPHP = in_array('php', $info['web.external.warning'], true)
                        || in_array('php', $info['rtorrent.external.warning'], true);
                    if (($needsPHP || ($wantsPHP && $do_diagnostic)) && (($trouble = cliPHPTrouble()) !== null)) {
                        $jResult .= "noty('" . $file . ": '+theUILang." . ($needsPHP ? 'cliPHPUnusableError' : 'cliPHPUnusableWarning')
                            . "+' ('+" . $trouble . "+').','error');";
                        if ($needsPHP) {
                            $disabled[$file] = $info;
                            continue;
                        }
                    }
                    if ($theSettings->linkExist) {
                        if ($info['rtorrent.version'] > $theSettings->iVersion) {
                            $jResult .= "noty('" . $file . ": '+theUILang.badrTorrentVersion+' '+'" . $info['rtorrent.version.readable'] . "'+'.','error');";
                            $disabled[$file] = $info;
                            continue;
                        }
                        foreach ($info['rtorrent.external.error'] as $external) {
                            if (($external == 'php') && cliPHPAnswered()) {
                                $phpRequired = true;
                                continue;
                            }
                            $remoteStr = "noty('" . $file . ": '+theUILang.rTorrentExternalNotFoundError+' ('+'" . $external . "'+').','error');";
                            $remoteStr .= "thePlugins.get('" . $file . "').disable();";
                            if ($localHostedMode) {
                                $externelEXE = findEXE($external);
                                if ($externelEXE === false || !FileUtil::getMinFilePerms($externelEXE)) {
                                    findRemoteEXE($external, $remoteStr, $remoteRequests);
                                }
                            } else {
                                findRemoteEXE($external, $remoteStr, $remoteRequests);
                            }

                            if ($external == 'php') {
                                $phpRequired = true;
                            }
                        }
                        foreach ($info['rtorrent.script.error'] as $external) {
                            $fname = $rootPath . '/plugins/' . $file . '/' . $external;
                            @chmod($fname, $profileMask & 0755);
                            if (!Permission::doesUserHave($theSettings->uid, $theSettings->gid, $fname, 0x0005)) {
                                $jResult .= "noty('" . $file . ": '+theUILang.rTorrentBadScriptPath+' ('+'" . $fname . "'+').','error');";
                                $extError = true;
                            }
                        }
                        if ($extError) {
                            $disabled[$file] = $info;
                            continue;
                        }
                        foreach ($info['rtorrent.php.error'] as $external) {
                            $fname = $rootPath . '/plugins/' . $file . '/' . $external;
                            @chmod($fname, $profileMask & 0644);
                            if (!Permission::doesUserHave($theSettings->uid, $theSettings->gid, $fname, 0x0004)) {
                                $jResult .= "noty('" . $file . ": '+theUILang.rTorrentBadPHPScriptPath+' ('+'" . $fname . "'+').','error');";
                                $extError = true;
                            }
                        }
                        if ($extError) {
                            $disabled[$file] = $info;
                            continue;
                        }
                        if (!User::isLocalMode()) {
                            if ($info["rtorrent.remote"] == "error") {
                                $jResult .= "noty('" . $file . ": '+theUILang.errMustBeInSomeHost,'error');";
                                $disabled[$file] = $info;
                                continue;
                            }
                            if ($do_diagnostic && ($info["rtorrent.remote"] == "warning")) {
                                $jResult .= "noty('" . $file . ": '+theUILang.warnMustBeInSomeHost,'error');";
                            }
                        }
                    }
                    if ($do_diagnostic) {
                        if ($theSettings->linkExist) {
                            foreach ($info['rtorrent.external.warning'] as $external) {
                                if (($external == 'php') && cliPHPAnswered()) {
                                    continue;
                                }
                                $remoteStr = "noty('" . $file . ": '+theUILang.rTorrentExternalNotFoundWarning+' ('+'" . $external . "'+').','error');";
                                if ($localHostedMode) {
                                    $externelEXE = findEXE($external);
                                    if ($externelEXE === false || !FileUtil::getMinFilePerms($externelEXE)) {
                                        findRemoteEXE($external, $remoteStr, $remoteRequests);
                                    }
                                } else {
                                    findRemoteEXE($external, $remoteStr, $remoteRequests);
                                }
                            }
                        }
                        foreach ($info['web.external.warning'] as $external) {
                            if (findEXE($external) == false) {
                                $jResult .= "noty('" . $file . ": '+theUILang.webExternalNotFoundWarning+' ('+'" . $external . "'+').','error');";
                            }
                        }
                        foreach ($info['php.extensions.warning'] as $extension) {
                            if (!in_array($extension, $loadedExtensions)) {
                                $jResult .= "noty('" . $file . ": '+theUILang.phpExtensionNotFoundWarning+' ('+'" . $extension . "'+').','error');";
                            }
                        }
                    }
                    $js = "../plugins/" . $file . "/init.js";
                    if (!is_readable($js)) {
                        $js = null;
                    }
                    $php = "../plugins/" . $file . "/init.php";
                    if (!is_readable($php)) {
                        $php = null;
                    }
                    $init[] = [ "js" => $js, "php" => $php, "info" => $info, "name" => $file ];
                    $names[] = $file;
                }
            }
        }
        // From PHP 8.5 a script run from the command line gets $argv whatever
        // register_argc_argv says, and the directive defaults to 0.
        if ($phpRequired && PHP_VERSION_ID < 80500) {
            $val = strtoupper(ini_get("register_argc_argv"));
            if ($val !== '' && $val != 'ON' && $val != '1' && $val != 'TRUE') {
                $jResult .= "noty(theUILang.phpParameterUnavailable,'error');";
            }
        }
        foreach ($disabled as $name => $pInfo) {
            $init[] = [ "info" => $pInfo, "name" => $name, "disabled" => true ];
        }
        usort($init, "pluginsSort");
        foreach ($init as $plugin) {
            $jEnd = '';
            $pInfo = $plugin["info"];

            if (!isset($plugin["disabled"])) {
                $deps = array_diff($pInfo["plugin.dependencies"], $names);
                if (count($deps)) {
                    $jResult .= "noty('" . $plugin["name"] . ": '+theUILang.dependenceError+' " . implode(",", $deps) . "','error');";
                    $plugin["disabled"] = true;
                }
            }
            if (isset($plugin["disabled"])) {
                $jResult .= "(function () { var plugin = new rPlugin( '" . $plugin["name"] . "'," . $pInfo["plugin.version"]
                    . ",'" . $pInfo["plugin.author"] . "','" . $pInfo["plugin.description"] . "'," . $pInfo["perms"] . ",'" . $pInfo["plugin.help"] . "' );\n";
                $jResult .= "plugin.disable(); ";
                if ($pInfo["perms"] & $disabledByUser) {
                    $jResult .= "plugin.unlaunch(); ";
                }
                $jResult .= "\n})();";
                continue;
            }

            $jResult .= "(function () { var plugin = new rPlugin( '" . $plugin["name"] . "'," . $pInfo["plugin.version"]
                . ",'" . $pInfo["plugin.author"] . "','" . $pInfo["plugin.description"] . "'," . $pInfo["perms"] . ",'" . $pInfo["plugin.help"] . "' );\n";
            if ($plugin["php"]) {
                require_once($plugin["php"]);
            } else {
                $theSettings->registerPlugin($plugin["name"], $pInfo["perms"]);
            }
            if ($plugin["js"]) {
                $js = file_get_contents($plugin["js"]);
                if ($theSettings->isPluginRegistered($plugin["name"])) {
                    $jResult .= $js;
                } else {
                    if (strpos($js, "plugin.loadLang()") !== false) {
                        $jResult .= "plugin.loadLang();";
                    }
                }
                $jResult .= "\n";
            }
            $jResult .= $jEnd;
            $jResult .= "\n})();";
        }
        $jResult .= testRemoteRequests($remoteRequests);
        $theSettings->store();
        WhichInstance::save();
    }
    closedir($handle);

    // Each gateway's init.js points the page at itself, so with two enabled
    // the page is split between them. Said on every load until one is off.
    $gateways = RPCGateways::enabled();
    if (count($gateways) > 1) {
        FileUtil::toLog(RPCGateways::conflictMessage($gateways));
        $jResult .= "theWebUI.reportRPCGatewayConflict(" . json_encode($gateways) . ");\n";
    }
}

global $cachedPluginLoading;
$cacheResults = (isset($cachedPluginLoading) && $cachedPluginLoading);

global $pluginMinification;
if (isset($pluginMinification) && $pluginMinification) {
    $jResult = \JShrink\Minifier::minify($jResult);
}

CachedEcho::send($jResult, "application/javascript", $cacheResults);

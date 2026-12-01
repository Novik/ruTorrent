<?php

if (count($argv) > 2) {
    $_SERVER['REMOTE_USER'] = $argv[2];
}

require_once('retrackers.php');
require_once(dirname(__FILE__) . "/../../php/xmlrpc.php");
require_once(dirname(__FILE__) . "/../../php/rtorrent.php");

function clearTracker($addition, $tracker)
{
    foreach ($addition as $kg => $group) {
        foreach ($group as $kt => $trk) {
            if ($trk == $tracker) {
                unset($addition[$kg][$kt]);
            }
        }
        if (!count($addition[$kg])) {
            unset($addition[$kg]);
        }
    }
    return($addition);
}

function deleteTrackers(&$lst, $todelete)
{
    $ret = false;
    foreach ($lst as $kg => $group) {
        foreach ($group as $kt => $trk) {
            foreach ($todelete as $kd) {
                if (stristr($trk, $kd)) {
                    unset($lst[$kg][$kt]);
                    if (!count($lst[$kg])) {
                        unset($lst[$kg]);
                    }
                    $ret = true;
                }
            }
        }
    }
    return($ret);
}

$processed = false;
$directoryRefused = false;
$reloadFailure = null;
$trks = rRetrackers::load();
if (count($argv) > 1) {
    $hash = $argv[1];
    $req = new rXMLRPCRequest([
        new rXMLRPCCommand("get_session"),
        new rXMLRPCCommand("d.get_custom4", $hash),
        new rXMLRPCCommand("d.get_tied_to_file", $hash),
        new rXMLRPCCommand("d.get_custom1", $hash),
        new rXMLRPCCommand("d.get_directory_base", $hash),
        new rXMLRPCCommand("d.is_private", $hash),
        new rXMLRPCCommand("d.get_name", $hash),
    ]);
    if ($req->success()) {
        $isStart = ($req->val[1] != 0);
        if ((count($trks->list) || count($trks->todelete)) && !($req->val[5] && $trks->dontAddPrivate)
            && ($req->val[6] != $hash . ".meta")) {
            $paths = array_map(['rXMLRPCRequest', 'unescapeValue'], [$req->val[0], $req->val[2]]);
            // rtorrent 0.16 queues the session copy for a thread of its own,
            // so the insert event that started this script can come before
            // the file is written. Wait for it a little, then take what there is.
            $copy = $paths[0] . $hash . ".torrent";
            for ($i = 0; ($paths[0] !== '') && !is_readable($copy) && ($i < 50); $i++) {
                usleep(100000);
            }
            $fname = rTorrent::getSourceFile($hash, $paths);
            if ($fname) {
                $torrent = new Torrent($fname);
                if (!$torrent->errors()) {
                    $wasAddition = true;
                    $lst = $torrent->announce_list();
                    if (!$lst) {
                        if (count($trks->list)) {
                            if ($torrent->announce()) {
                                $torrent->announce_list($trks->addToBegin ? array_merge($trks->list, [[$torrent->announce()]])
                                    : array_merge([[$torrent->announce()]], $trks->list));
                            } else {
                                $torrent->announce($trks->list[0][0]);
                                $torrent->announce_list($trks->list);
                            }
                        } else {
                            $wasAddition = false;
                        }
                    } else {
                        $addition = $trks->list;
                        foreach ($lst as $group) {
                            foreach ($group as $tracker) {
                                $addition = clearTracker($addition, $tracker);
                            }
                        }
                        if (count($addition)) {
                            $torrent->announce_list($trks->addToBegin ? array_merge($addition, $lst) : array_merge($lst, $addition));
                        } else {
                            $wasAddition = false;
                        }
                    }

                    $wasDeletion = false;
                    $lst = $torrent->announce_list();
                    if ($lst && count($trks->todelete) && deleteTrackers($lst, $trks->todelete)) {
                        $wasDeletion = true;
                        $torrent->announce_list($lst);
                    }

                    if ($wasAddition || $wasDeletion) {
                        if (isset($torrent->{'rtorrent'})) {
                            unset($torrent->{'rtorrent'});
                        }
                        $reloadAddition = [getCmd("d.set_custom3") . "=1"];
                        $directory = rXMLRPCRequest::unescapeValue($req->val[4]);
                        $label = rawurldecode(rXMLRPCRequest::unescapeValue($req->val[3]));
                        $reload = function ($reloadAddition) use ($hash, $torrent, $isStart, $directory, $label, &$processed) {
                            // Asked before the erase, not after: sendTorrent()
                            // refuses an addition list whole, and by then the
                            // download it would have reloaded is gone.
                            if (!rTorrent::areValidAdditions($reloadAddition)
                                || !(new rXMLRPCRequest(new rXMLRPCCommand("d.erase", $hash)))->success()) {
                                return(false);
                            }
                            $processed = true;
                            return(rTorrent::sendTorrent(
                                $torrent,
                                $isStart,
                                false,
                                $directory,
                                $label,
                                true,
                                false,
                                false,
                                $reloadAddition,
                            ));
                        };
                        if (!rTorrent::acceptsReloadDirectory($directory, false)) {
                            $directoryRefused = true;
                        } elseif (!$trks->suppressionUsed()) {
                            $reload($reloadAddition);
                        } else {
                            // The suppression setting must see either this
                            // download or its replacement, with the tracker
                            // flags and the ownership it set.
                            $reloaded = RetrackersSuppression::whileReloading(function () use ($hash, $torrent, $reload, $reloadAddition) {
                                $transfer = RetrackersSuppression::carryForReload($hash, $torrent, User::getUser());
                                if ($transfer === false) {
                                    return(false);
                                }
                                if ($transfer !== '') {
                                    $reloadAddition[] = rTorrent::additionCommand(
                                        'd.set_custom',
                                        RetrackersSuppression::marker(User::getUser()),
                                        $transfer,
                                    );
                                }
                                $loaded = $reload($reloadAddition);
                                return(($loaded !== false) && RetrackersSuppression::awaitReload($loaded));
                            }, $lockFailure);
                            if (!$reloaded) {
                                $reloadFailure = $processed
                                    ? 'reload-unconfirmed: ' . $hash . '; the download was erased and its replacement was not seen'
                                    : 'reload-refused: ' . $hash . '; trackers not updated' . ($lockFailure ? '; ' . $lockFailure : '');
                            }
                        }
                    }
                }
            } else {
                FileUtil::toLog('retrackers: source-unavailable: ' . $hash . '; trackers not updated');
            }
        }
        if (!$processed && $isStart) {
            $req = new rXMLRPCRequest(new rXMLRPCCommand("d.start", $hash));
            $req->run();
        }
        if ($directoryRefused) {
            FileUtil::toLog('retrackers: directory-not-reusable: ' . $hash . '; trackers not updated');
        }
        if ($reloadFailure !== null) {
            FileUtil::toLog('retrackers: ' . $reloadFailure);
        }
    }
}

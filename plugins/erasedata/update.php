<?php

if (count($argv) > 1) {
    $_SERVER['REMOTE_USER'] = $argv[1];
}

require_once(dirname(__FILE__) . "/../../php/util.php");
require_once(dirname(__FILE__) . "/../../php/xmlrpc.php");
// For erasedataLoadedDownloads(), erasedataClaimedFiles() and
// erasedataDownloadsUnder(): the downloads rtorrent holds, which of a list's
// files they still use, and which lie in its base path.
require_once(dirname(__FILE__) . "/shared.php");
eval(FileUtil::getPluginConf('erasedata'));

function eLog($str)
{
    global $erasedebug_enabled;
    if ($erasedebug_enabled) {
        FileUtil::toLog("erasedata: " . $str);
    }
}

function sortByLevel($a, $b)
{
    return(strrpos($b, "/") - strrpos($a, "/"));
}

// The base path is the download's own root directory, or, for a single-file
// download, the file itself. Everything else in the list is measured against
// it, and with force deletion it is removed whole, so a value that is not a
// usable base path stops the item rather than being worked around. "/" is not
// one: a list claiming it would put every path on the host inside the download.
function isUsableBasePath($base)
{
    $base = rtrim($base, '/');
    return(($base !== '') && ($base[0] == '/')
        && (strpos($base, '/../') === false) && (substr($base, -3) != '/..'));
}

// The base as it really is on disk. Everything else in the list is measured
// against this, so a symlink above the download -- a downloads directory
// pointing into a storage pool, which is the usual layout -- is resolved once
// here instead of being walked through for every entry.
//
// The base itself may not be a symlink. With force deletion it is removed
// whole, and a link is a name that belongs to whatever it points at.
function resolveBasePath($base)
{
    $base = rtrim($base, '/');
    if (($base === '') || is_link($base)) {
        return('');
    }
    $real = realpath($base);
    if ($real === false) {
        return('');
    }
    $real = rtrim($real, '/');
    return($real === '' ? '' : $real);
}

// The path $file names under the download, resolved against $real_base, or ''
// when it cannot be reached without leaving the download.
//
// A list entry names a file to unlink, and what it names came from the torrent
// -- from path elements its publisher chose. Every file of a download lies
// under that download's base path, so an entry that does not lie under it is
// not a file of this download and is not unlinked.
//
// Lying under it is not a question about the text of the path. unlink() and
// rmdir() are handed the path as one string and follow every symlink in it, so
// each element of the way down is checked with lstat(), which reports a
// symlink as a symlink instead of as whatever it points at. Without that, one
// directory of the download being a link is a name inside the download
// deciding what is deleted outside it.
//
// This is checked here rather than only where the list is written because a
// list already queued when this collector replaces the previous one is read by
// this code, and its entries are as suspect as any: the writer that produced
// them did not refuse a path carrying a line break.
function containedPathUnderBase($file, $base, $real_base)
{
    $base = rtrim($base, '/');
    $real_base = rtrim($real_base, '/');
    if (($base === '') || ($real_base === '')) {
        return('');
    }
    if ($file === $base) {
        return($real_base);
    }
    if (strncmp($file, $base . '/', strlen($base) + 1) !== 0) {
        return('');
    }
    $parts = explode('/', substr($file, strlen($base) + 1));
    $leaf = array_pop($parts);
    if (($leaf === '') || ($leaf === '.') || ($leaf === '..')) {
        return('');
    }
    $path = $real_base;
    foreach ($parts as $part) {
        if (($part === '') || ($part === '.') || ($part === '..')) {
            return('');
        }
        $path .= '/' . $part;
        $st = @lstat($path);
        // Not there, so no file of the download is below it either.
        if ($st === false) {
            return('');
        }
        if (($st['mode'] & 0170000) != 0040000) {
            return('');
        }
    }
    return($path . '/' . $leaf);
}

// A ".list" is a list the previous writer produced, and that writer did not
// refuse a path carrying a line break. The last three lines of a list are the
// base path, the multi-file flag and the deletion mode -- the base being the
// path force deletion removes whole, and the path every other entry is
// measured against -- so one line break in one path element moves all three,
// and the publisher of the torrent chose them. A list is also just a file in a
// directory a local account can write.
//
// Nothing in the file separates such a list from an honest one, and there is
// nothing left to check it against: by the time this runs, removewithdata.php
// has issued d.delete_tied and d.erase, so neither rtorrent nor the session
// directory still holds the download it describes.
//
// So it is not acted on -- and not discarded either, because the files it
// names are still on disk and it is the only thing that still names them. It
// is moved to a name this collector does not read, and the move is logged
// outside the debug channel, because someone has to be told that a deletion
// they asked for did not happen.
//
// A request that was queued but whose torrent was not erased yet costs
// nothing: pending.php looks for a ".list2", does not find one, and collects
// the download from rtorrent again through the current writer.
function quarantineLegacyList($item)
{
    // One already put aside is never replaced. The previous writer keeps
    // running until the upgrade reaches it, so it can queue the same hash
    // again after one of its lists has been moved aside, and rename() would
    // put the second on top of the first -- destroying the only remaining
    // description of one set of orphaned files, which is the whole reason the
    // first was kept. The second takes a name of its own instead.
    $aside = $item . '.unverified';
    for ($n = 2; file_exists($aside); $n++) {
        if ($n > 1000) {
            FileUtil::toLog('erasedata: ' . basename($item) . ' was queued by an earlier version and '
                . 'could not be moved aside; it was not acted on');
            return;
        }
        $aside = $item . '.unverified.' . $n;
    }
    if (@rename($item, $aside)) {
        FileUtil::toLog('erasedata: ' . basename($item) . ' was queued by an earlier version and '
            . 'cannot be told apart from a planted list; moved to ' . basename($aside)
            . ' and its data left in place');
    } else {
        FileUtil::toLog('erasedata: ' . basename($item) . ' was queued by an earlier version and '
            . 'could not be moved aside; it was not acted on');
    }
}

// The downloads that use the files of $claimed, as erasedataClaimedFiles()
// answers it, hash => true.
function usersOf($claimed)
{
    $users = [];
    foreach ($claimed as $hashes) {
        $users += $hashes;
    }
    return($users);
}

// The line a list starts with when it names its download, followed by the
// name rtorrent reported for it (d.name).
define('ERASEDATA_NAME_TAG', 'name:');

// Whether the base path of a multi-file download is a directory of its own.
//
// rtorrent puts a multi-file download in <directory>/<name>, but a download
// added with "Don't add the torrent's name to the path" (d.directory_base) has
// the directory it was added to as its base: a downloads directory shared with
// whatever else lies in it. Nothing rtorrent records tells the two apart
// except the name, so the base is the download's own only when it carries the
// download's name. A list that does not name its download -- one queued by an
// earlier version -- has no own directory: its files are deleted and the
// directory that held them is left. The base is never a symlink
// (resolveBasePath()), so its last element is the name it has on disk.
function isOwnDirectory($name, $base)
{
    return(($name !== null) && ($name !== '') && (basename(rtrim($base, '/')) === $name));
}

// The files plugins add to the list of a multi-file download whose base is a
// directory of its own: files they made there for the download -- an archive
// of it extracted in place, say -- which rtorrent does not know of. A plugin
// takes the event "EraseDataFiles" and appends paths to "files"; "base" is the
// base path as the list names it, "real_base" as it is on disk. What it
// answers is checked by the caller like any entry of the list.
function contributedFiles($hash, $base, $real_base, $name)
{
    $files = [];
    // php/xmlrpc.php loads the event layer (php/settings.php).
    if (class_exists('rTorrentSettings')) {
        rTorrentSettings::get()->pushEvent('EraseDataFiles', [
            'hash' => $hash,
            'base' => rtrim($base, '/'),
            'real_base' => $real_base,
            'name' => $name,
            'files' => &$files,
        ]);
    }
    return(array_values(array_filter($files, 'is_string')));
}

// False when rtorrent did not say which files are in use: nothing was
// deleted, and the list is kept.
function parseOneItem($item, $hash, $downloads, &$sizes, &$why)
{
    global $enableForceDeletion;
    eLog('*** Parse item ' . $item);
    $lines = file($item, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    // Every entry of a list is an absolute path, so a first line carrying the
    // tag is never one of them.
    $name = null;
    if (is_array($lines) && count($lines)
        && (strncmp($lines[0], ERASEDATA_NAME_TAG, strlen(ERASEDATA_NAME_TAG)) === 0)) {
        $name = substr(array_shift($lines), strlen(ERASEDATA_NAME_TAG));
    }
    $cnt = count($lines);
    if ($cnt <= 3) {
        return;
    }
    $dirs = [];
    $force_delete = (intval($lines[$cnt - 1]) == 2) && $enableForceDeletion;
    $is_multi = intval($lines[$cnt - 2]);
    $base_path = $lines[$cnt - 3];
    unset($lines[$cnt - 3]);
    unset($lines[$cnt - 2]);
    unset($lines[$cnt - 1]);
    if (!isUsableBasePath($base_path)) {
        eLog('REFUSED, not a usable base path: ' . $base_path);
        return;
    }
    $real_base = resolveBasePath($base_path);
    if ($real_base === '') {
        eLog('REFUSED, base path does not resolve to a path of its own: ' . $base_path);
        return;
    }

    // Every entry is resolved before anything is deleted, force deletion
    // included. Force deletion removes the base whole and never visits the
    // entries, so this is also what ties the base the list declares to the
    // files it declares: a list whose entries are not files of its own base is
    // not the list of one download, and none of it is acted on.
    $files = [];
    foreach ($lines as $file) {
        $path = containedPathUnderBase($file, $base_path, $real_base);
        if ($path !== '') {
            $files[] = $path;
            continue;
        }
        eLog('REFUSED, not under ' . $base_path . ': ' . $file);
        if ($force_delete) {
            eLog('REFUSED, force delete of ' . $base_path . ' abandoned');
            return;
        }
    }
    if ($force_delete && !count($files)) {
        eLog('REFUSED, force delete of ' . $base_path . ' names no files of its own');
        return;
    }

    $own_dir = $is_multi && isOwnDirectory($name, $base_path);
    // Files plugins made in the download's own directory go with it. They are
    // held to what an entry is held to; one that is not under the base is
    // left alone, and does not stop the rest of the list.
    if ($own_dir) {
        foreach (contributedFiles($hash, $base_path, $real_base, $name) as $file) {
            $path = containedPathUnderBase($file, $base_path, $real_base);
            if (($path === '') || ($path === $real_base)) {
                eLog('REFUSED, not under ' . $base_path . ': ' . $file);
            } elseif (!in_array($path, $files, true)) {
                $files[] = $path;
            }
        }
    }

    // What another download rtorrent holds still uses is kept.
    $kept = erasedataClaimedFiles($files, $downloads, $sizes, $why);
    if (!is_array($kept)) {
        return(false);
    }
    if (count($kept)) {
        FileUtil::toLog('erasedata: kept ' . count($kept) . ' file(s) of ' . $hash . ' that '
            . count(usersOf($kept)) . ' other loaded torrent(s) still use');
    }
    // Force deletion removes the base whole, so only a base that is the
    // download's own directory. Any other base is a directory the download
    // was added to, and what else lies in it is not the download's.
    if ($force_delete && $is_multi && !$own_dir) {
        $force_delete = false;
        FileUtil::toLog('erasedata: the base path of ' . $hash . ' is not a directory of its own'
            . '; only its own files are deleted');
    }
    // Force deletion removes the base whole. While another download lies
    // under the base or uses a file of it, it deletes the download's own
    // files instead.
    if ($force_delete && $is_multi) {
        $users = erasedataDownloadsUnder($real_base, $base_path, $downloads) + usersOf($kept);
        if (count($users)) {
            $force_delete = false;
            FileUtil::toLog('erasedata: ' . count($users) . ' other loaded torrent(s) lie in the base path of ' . $hash
                . ' or use its files; only its own files are deleted');
        }
    }

    if (!$force_delete || !$is_multi) {
        foreach ($files as $file) {
            if (isset($kept[$file])) {
                eLog('Kept file ' . $file . ', another loaded torrent uses it');
            } elseif (@unlink($file)) {
                eLog('Successfully delete file ' . $file);
            } else {
                eLog('FAIL Delete file ' . $file);
            }
            if ($is_multi && (strlen($file) > strlen($real_base) + 1)) {
                $dir = $real_base;
                $pieces = explode('/', substr($file, strlen($real_base) + 1));
                for ($i = 0; $i < count($pieces) - 1; $i++) {
                    $dir .= '/';
                    $dir .= $pieces[$i];
                    $dirs[] = $dir;
                }
            }
        }
    }
    if ($is_multi) {
        if ($force_delete) {
            if (@deleteDir($real_base)) {
                eLog('Successfully forced delete dir ' . $real_base);
            } else {
                eLog('FAIL force delete dir ' . $real_base);
            }
        } else {
            $dirs = array_unique($dirs);
            usort($dirs, "sortByLevel");
            foreach ($dirs as $dir) {
                if (@rmdir($dir)) {
                    eLog('Successfully delete dir ' . $dir);
                } else {
                    eLog('FAIL delete dir ' . $dir);
                }
            }
            if (!$own_dir) {
                eLog('Kept dir ' . $real_base . ', not a directory of its own');
            } elseif (@rmdir($real_base)) {
                eLog('Successfully delete dir ' . $real_base);
            } else {
                eLog('FAIL delete dir ' . $real_base);
            }
        }
    }
}

define('MAX_DURATION_OF_CHECK', 3600);

// A fatal error -- PHP's memory_limit, say -- ends a pass with nothing in the
// log, and its lists then wait for the lock to expire. Some PHP builds end
// the process at memory_limit before any shutdown function runs, this one
// included.
function logFatalError()
{
    global $list, $n, $fatalReserve;
    // A script stopped at memory_limit can have no memory left to write the
    // line with. Released first, the reserve is what the line is written in.
    $fatalReserve = null;
    $error = error_get_last();
    if (($error !== null) && ($error['type'] === E_ERROR)) {
        FileUtil::toLog('erasedata: the collector stopped on a PHP fatal error ('
            . ((stripos($error['message'], 'memory') !== false) ? 'memory' : 'other') . '), '
            . (count($list) - $n) . ' list(s) kept for a pass an hour later');
    }
}

$listPath = FileUtil::getSettingsPath() . "/erasedata";
@FileUtil::makeDirectory($listPath);
$lock = $listPath . '/scheduler.lock';
if (!is_file($lock) || (time() - filemtime($lock) > MAX_DURATION_OF_CHECK)) {
    touch($lock);
    $list = [];
    $legacy = [];
    if ($handle = @opendir($listPath)) {
        while (false !== ($file = readdir($handle))) {
            $fname = $listPath . '/' . $file;
            if ($file == "." || $file == ".." || !is_file($fname)) {
                continue;
            }
            $ext = pathinfo($file, PATHINFO_EXTENSION);
            if ($ext == "list2") {
                $list[] = $fname;
            }
            // Moved aside after the directory has been read rather than during
            // it, so the scan is not walking a directory it is changing.
            elseif ($ext == "list") {
                $legacy[] = $fname;
            }
        }
        closedir($handle);
    }
    foreach ($legacy as $item) {
        quarantineLegacyList($item);
    }
    // A list is published once rtorrent has confirmed the erase, but the same
    // hash can be loaded again before this pass -- by hand, from a watch
    // directory, from an RSS rule -- and rtorrent then finds the files on
    // disk and seeds them. Another download can also hold the same files
    // under another hash. So before each list is applied, rtorrent is asked
    // which downloads it holds: a list whose hash it holds is withdrawn with
    // its data left in place, and the files the others still use are kept.
    // Asked before each list rather than once per pass, because a pass over
    // many lists on slow storage takes long enough for a download to be
    // loaded in the middle of it; the sizes of their files are asked for once
    // a pass. When rtorrent does not answer, the pass stops and the
    // remaining lists wait for the next one: nothing is deleted on an unknown
    // answer.
    //
    // What is left is the moment between one answer and that list's unlinks;
    // only rtorrent itself could close it.
    $fatalReserve = str_repeat(' ', 1 << 20);
    register_shutdown_function('logFatalError');
    $says = ['fault' => 'answered with a fault', 'unreadable' => 'gave an answer that could not be read'];
    $sizes = null;
    foreach ($list as $n => $item) {
        $hash = basename($item, '.list2');
        $downloads = erasedataLoadedDownloads($why);
        if (is_array($downloads) && array_key_exists(strtoupper($hash), $downloads)) {
            FileUtil::toLog('erasedata: ' . $hash . ' is loaded again; list withdrawn, data kept');
            unlink($item);
            continue;
        }
        if (!is_array($downloads) || (parseOneItem($item, $hash, $downloads, $sizes, $why) === false)) {
            FileUtil::toLog('erasedata: rtorrent ' . ($says[$why] ?? 'did not answer')
                . ', ' . (count($list) - $n) . ' list(s) kept for the next pass');
            break;
        }
        unlink($item);
    }
    unlink($lock);
} else {
    eLog('Busy, wait for next time.');
}

function deleteDir($dir)
{
    if (empty($dir)) {
        return(false);
    }
    // lstat(), so a symlink is seen as a symlink. is_dir() follows one, and
    // recursing through it empties whatever it points at: one directory of the
    // download being a link then decides what is deleted outside the download.
    // A link is removed as the name it is, and what it points at is left.
    $st = @lstat($dir);
    if ($st === false) {
        return(false);
    }
    if (($st['mode'] & 0170000) != 0040000) {
        return(@unlink($dir));
    }
    $files = @scandir($dir);
    if ($files === false) {
        return(false);
    }
    $empty = true;
    foreach (array_diff($files, ['.','..']) as $file) {
        $path = $dir . '/' . $file;
        $s = @lstat($path);
        if (($s !== false) && (($s['mode'] & 0170000) == 0040000)) {
            if (!deleteDir($path)) {
                $empty = false;
            }
        } elseif (!@unlink($path)) {
            $empty = false;
        }
    }
    $gone = @rmdir($dir);
    return($gone && $empty);
}

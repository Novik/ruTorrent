<?php

require_once(__DIR__ . '/../../php/rtorrent.php');

// How long a reload worker waits for the suppression lock, in seconds. It
// runs in the background with its download stopped, while a save or a
// switch-off holds the lock for as long as it takes to go through the
// torrents.
if (!defined('RETRACKERS_RELOAD_LOCK_WAIT')) {
    define('RETRACKERS_RELOAD_LOCK_WAIT', 300);
}
// How long a save waits for reload workers to let go of the lock, in
// seconds. Applying the form takes a few more seconds on a large session,
// and the page gives up on a request after webui.reqtimeout, 10 s by default.
if (!defined('RETRACKERS_SAVE_LOCK_WAIT')) {
    define('RETRACKERS_SAVE_LOCK_WAIT', 3);
}

final class RetrackersSuppression
{
    // Each failure is named by its theUILang key.
    public const FAILED = 'retrackersSuppressFailed';
    public const BUSY = 'retrackersSuppressBusy';
    public const INVALID = 'retrackersSuppressInvalid';
    public const UNSUPPORTED = 'retrackersSuppressUnsupported';
    private const INSERT_EXCLUSIONS = 'retrackers.suppression.exclusions';
    // The marker of the download apply() is reading, for its tracker rows.
    private const READ_MARKER = 'retrackers.suppression.marker';
    private const READ_BATCH = 500;
    // Each user's command that tells whether its argument holds a pattern.
    // apply()'s read calls it, so the patterns are parsed once per call
    // instead of once per tracker row.
    private const MATCH_PREFIX = 'retrackers.suppression.match.';
    private const MARKER_PREFIX = 'retrackers-suppressed-';
    // A download's check mark: the profile's suppressCheck once the insert
    // handler or a pass has applied the setting to it.
    private const CHECK_PREFIX = 'retrackers-checked-';
    private const SCHEMES = ['http://', 'https://', 'udp://'];
    // The insert handler and apply() compare URLs with these, never with a
    // regular expression: rTorrent's match runs std::regex, which recurses
    // once per character and overflows the stack on a long tracker URL.
    private const LITERAL_COMMANDS = ['string.contains', 'string.contains_i', 'string.equals',
        'string.starts_with', 'string.substr'];
    // One value per tracker: its enabled flag, then its URL.
    private const TRACKER_ROW = 'cat=(t.is_enabled),(t.url)';

    public static function validPatterns(array $patterns)
    {
        if (count($patterns) > 64) {
            return(false);
        }
        foreach ($patterns as $pattern) {
            if (!is_string($pattern) || $pattern === '' || strlen($pattern) > 256
                || preg_match('/[\x00-\x1f\x7f]/', $pattern) === 1) {
                return(false);
            }
        }
        return(true);
    }

    public static function marker($user)
    {
        return(self::MARKER_PREFIX . hash('sha256', $user));
    }

    public static function notice($failure)
    {
        return($failure === null ? '' : 'thePlugins.get("retrackers").showError("theUILang.' . $failure . '");');
    }

    public static function carryForReload($hash, Torrent $torrent, $user)
    {
        $marker = self::marker($user);
        $read = new rXMLRPCRequest([
            new rXMLRPCCommand('d.get_custom', [$hash, $marker]),
            new rXMLRPCCommand('t.multicall', [$hash, '', self::TRACKER_ROW]),
        ]);
        if (!$read->success()) {
            return(false);
        }
        $values = array_map(['rXMLRPCRequest', 'unescapeValue'], $read->val);
        $saved = array_shift($values);
        $states = self::trackerStates($values);
        if ($states === false) {
            return(false);
        }
        $urls = [];
        // update.php has set the list it reloads with.
        foreach ($torrent->announce_list() ?: [] as $tier) {
            foreach ($tier as $url) {
                // libtorrent trims each URL it reads.
                $url = trim($url);
                $urls[$url] = ($urls[$url] ?? 0) + 1;
            }
        }
        $resume = $torrent->libtorrent_resume ?? [];
        if (!is_array($resume) || !is_array($resume['trackers'] ?? [])) {
            return(false);
        }
        $source = $candidate = [];
        foreach ($states as $url => $flags) {
            if (!isset($urls[$url])) {
                continue;
            }
            // The resume data keeps one flag per URL.
            if (count(array_unique($flags)) !== 1
                || !is_array($resume['trackers'][$url] ?? [])) {
                return(false);
            }
            $source[$url] = ['state' => $flags[0], 'multiplicity' => count($flags)];
            $candidate[$url] = $urls[$url];
            $torrent->libtorrent_resume['trackers'][$url]['enabled'] = (int) $flags[0];
        }
        return(self::projectOwnership($saved, $source, $candidate));
    }

    public static function awaitReload($hash)
    {
        $deadline = microtime(true) + 5;
        do {
            $request = new rXMLRPCRequest(new rXMLRPCCommand('d.get_hash', $hash));
            $request->important = false;
            if ($request->success() && $request->val === [$hash]) {
                return(true);
            }
            usleep(100000);
        } while (microtime(true) < $deadline);
        return(false);
    }

    /**
     * Applies the saved setting, or switches it off when $stop is set: on, to
     * the downloads not checked yet; off, to those with a marker. Returns
     * null, or the failure for notice().
     */
    public static function refresh($stop = false)
    {
        // Asked before the lock too: a profile that never used the setting
        // takes none.
        if (!rRetrackers::load()->suppressionUsed()) {
            return(null);
        }
        // A page load does not wait: the insert handler covers new downloads,
        // and the next page load tries again. Switching off is reported.
        return(self::locked(function () use ($stop) {
            return(self::apply(rRetrackers::load(), $stop));
        }, $stop ? self::FAILED : null, $stop ? [rCache::class, 'flock'] : function ($lock) {
            return(self::waitForLock($lock, LOCK_EX, 0));
        }));
    }

    /**
     * Stores the posted Retrackers form and applies it to every download.
     * Returns null, or the failure for notice(). While reload workers keep
     * the lock, nothing is stored.
     */
    public static function save()
    {
        return(self::locked(function () {
            $settings = rRetrackers::load();
            // Stored with the form, so that no download is taken as checked
            // under it until a pass or the insert handler has applied it.
            $settings->suppressCheck++;
            return($settings->set() ?? self::apply($settings, false, true));
        }, self::BUSY, function ($lock) {
            return(self::waitForLock($lock, LOCK_EX, RETRACKERS_SAVE_LOCK_WAIT));
        }));
    }

    /**
     * Runs a reload worker's $callback under the profile's suppression lock
     * and returns its result, or false without the lock, with $failure
     * saying why. Workers share the lock, as each reloads a download of its
     * own, and wait RETRACKERS_RELOAD_LOCK_WAIT seconds for it; apply() holds
     * it alone.
     */
    public static function whileReloading(callable $callback, &$failure = null)
    {
        return(self::withLock($callback, false, $failure, function ($lock) {
            return(self::waitForLock($lock, LOCK_SH, RETRACKERS_RELOAD_LOCK_WAIT));
        }, false));
    }

    // Linux gives a waiting exclusive lock no precedence over new shared
    // ones, so each caller tries without blocking until its deadline.
    private static function waitForLock($lock, $operation, $seconds)
    {
        $deadline = microtime(true) + $seconds;
        while (!flock($lock, $operation | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                return(false);
            }
            usleep(100000);
        }
        return(true);
    }

    /**
     * Disables the trackers the setting matches and enables again the ones it
     * disabled and no longer matches, in the downloads not checked yet or, with
     * $all, in every download; switched off or with $stop, in those with a
     * marker. Returns null, or the failure for notice().
     */
    private static function apply(rRetrackers $settings, $stop = false, $all = false)
    {
        if (!$settings->suppressionUsed()) {
            return(null);
        }
        $user = User::getUser();
        $marker = self::marker($user);
        $checkKey = self::CHECK_PREFIX . hash('sha256', $user);
        $check = (string) $settings->suppressCheck;
        // rTorrent keeps a name of at most 63 bytes.
        $match = self::MATCH_PREFIX . substr(hash('sha256', $user), 0, 32);
        $patterns = (!$stop && $settings->suppress === 1) ? $settings->tosuppress : [];
        if (!is_array($patterns) || !self::validPatterns($patterns)) {
            return(self::FAILED);
        }
        if ($patterns !== []) {
            $failure = self::literalFailure();
            if ($failure !== null) {
                return($failure);
            }
            if (!self::ensureScratch(self::INSERT_EXCLUSIONS, 'multi') || !self::setMatch($match, $patterns)) {
                return(self::FAILED);
            }
        }
        $install = new rXMLRPCRequest(rTorrentSettings::get()->getOnInsertCommand([
            'retrackers_suppress' . $user,
            self::insertAction($marker, $patterns, $checkKey, $check),
        ]));
        if (!$install->success()) {
            return(self::FAILED);
        }
        // The downloads to read. Switched off, only those with a marker need a
        // look; that is asked with commands an older rTorrent has too. Switched
        // on, a page load reads only the downloads not checked yet.
        $columns = ['main', getCmd('d.get_hash=')];
        if ($patterns === []) {
            $columns[] = 'not=(d.custom,' . $marker . ')';
        } elseif (!$all) {
            $columns[] = 'string.equals=(d.custom,' . $checkKey . '),' . self::quote($check);
        }
        $list = new rXMLRPCRequest(new rXMLRPCCommand('d.multicall', $columns));
        if (!$list->success() || count($list->val) % (count($columns) - 1) !== 0) {
            return(self::FAILED);
        }
        $ok = true;
        $hashes = [];
        foreach (array_chunk($list->val, count($columns) - 1) as $row) {
            if (preg_match('/^[0-9A-F]{40}$/iD', $row[0]) !== 1) {
                $ok = false;
            } elseif (($row[1] ?? '0') === '0') {
                $hashes[] = $row[0];
            }
        }
        if ($hashes === []) {
            return($ok ? null : self::FAILED);
        }
        if ($patterns === []) {
            $failure = self::literalFailure();
            if ($failure !== null) {
                return($failure);
            }
        }
        if (!self::ensureScratch(self::READ_MARKER, 'string')) {
            return(self::FAILED);
        }
        $column = self::readColumn($match, $patterns);
        // A request per READ_BATCH downloads, so neither the reply nor the
        // time rTorrent's main thread spends on it grows with the session.
        foreach (array_chunk($hashes, self::READ_BATCH) as $batch) {
            $read = self::readBatch($batch, $marker, $column);
            if ($read === false) {
                // A download removed since the list fails its whole batch, so
                // the ones rTorrent still has are read again.
                $rest = self::stillLoaded($batch);
                if ($rest !== false && $rest !== $batch) {
                    $batch = $rest;
                    $read = $rest === [] ? [] : self::readBatch($rest, $marker, $column);
                }
            }
            if ($read === false) {
                FileUtil::toLog('retrackers: suppression-read-failed: ' . $batch[0]);
                $ok = false;
                continue;
            }
            $checked = [];
            foreach ($read as $i => [$saved, $trackers]) {
                if (self::reconcile($batch[$i], $marker, $checkKey, $saved, $trackers)) {
                    $checked[] = $batch[$i];
                } else {
                    $ok = false;
                }
            }
            if ($patterns !== []) {
                self::markChecked($checked, $checkKey, $check);
            }
        }
        return($ok ? null : self::FAILED);
    }

    // A mark that is not written only has its download read again by the
    // next page load, so a failure, as for a download removed meanwhile, is
    // not logged.
    private static function markChecked(array $hashes, $checkKey, $check)
    {
        $request = new rXMLRPCRequest();
        $request->important = false;
        foreach ($hashes as $hash) {
            $request->addCommand(new rXMLRPCCommand('d.custom.set', [$hash, $checkKey, $check]));
        }
        $request->run();
    }

    // For each download of $batch its marker, then the trackers $column
    // picks, or false. branch's condition puts the marker into READ_MARKER
    // and is never empty.
    private static function readBatch(array $batch, $marker, $column)
    {
        $request = new rXMLRPCRequest();
        // apply() logs a failure in a line of its own, not with the reply,
        // which holds tracker URLs.
        $request->important = false;
        foreach ($batch as $hash) {
            $request->addCommand(new rXMLRPCCommand('d.get_custom', [$hash, $marker]));
            $request->addCommand(new rXMLRPCCommand('branch', [
                $hash, 'cat=(' . self::READ_MARKER . '.set,(d.custom,' . $marker . ')),1', $column,
            ]));
        }
        if (!$request->success() || count($request->val) !== 2 * count($batch)) {
            return(false);
        }
        return(array_chunk(array_map(['rXMLRPCRequest', 'unescapeValue'], $request->val), 2));
    }

    // The downloads of $hashes rTorrent still has, or false: an empty list
    // may be a failure, so it does not show that all are gone.
    private static function stillLoaded(array $hashes)
    {
        $known = rTorrent::loadedHashes();
        if ($known === []) {
            return(false);
        }
        return(array_values(array_filter($hashes, function ($hash) use ($known) {
            return(isset($known[strtoupper($hash)]));
        })));
    }

    private static function locked(callable $callback, $busy, callable $take)
    {
        $result = self::withLock($callback, self::FAILED, $failure, $take, $busy);
        if ($failure !== null) {
            FileUtil::toLog('retrackers: ' . $failure);
        }
        return($result);
    }

    // Runs $callback once $take has the profile's suppression lock and
    // returns its result. Without the lock it returns $refused, or $busy
    // when another holder has it, and $failure says why.
    private static function withLock(callable $callback, $refused, &$failure, callable $take, $busy)
    {
        $path = FileUtil::getSettingsPath() . '/retrackers-suppression.lock';
        $lock = self::openLock($path);
        if ($lock === false) {
            $failure = 'suppression-lock-unavailable: ' . $path;
            return($refused);
        }
        try {
            if (!$take($lock)) {
                $failure = 'suppression-lock-busy: ' . $path;
                return($busy);
            }
            return($callback());
        } finally {
            fclose($lock);
        }
    }

    private static function projectOwnership($saved, array $source, array $candidate)
    {
        $owned = self::ownership($saved);
        if ($owned === false) {
            return(false);
        }
        $next = '';
        foreach ($candidate as $url => $count) {
            if (($source[$url]['state'] ?? null) === '0'
                && ($owned[$url] ?? 0) === $source[$url]['multiplicity']) {
                $next .= str_repeat($url . ' ', $count);
            }
        }
        return($next);
    }

    private static function insertAction($marker, array $patterns, $checkKey, $check)
    {
        if ($patterns === []) {
            return('cat=');
        }
        $match = self::suppressible([self::patternMatch('(t.url)', $patterns)]);
        $enabled = 'and=$t.is_enabled=,' . self::quote($match);
        $hasMatch = 'branch=' . self::quote($enabled) . ',cat=1';
        $notExcluded = 'not=(method.has_key,' . self::INSERT_EXCLUSIONS . ',(t.url))';
        $eligible = 'and=' . self::quote($enabled) . ',' . self::quote($notExcluded);
        $clear = self::trackerCommand('branch=' . self::quote($match) . ','
            . self::quote('method.set_key=' . self::INSERT_EXCLUSIONS . ',(t.url)'));
        $exclude = self::trackerCommand('branch='
            . self::quote('and=' . self::quote('not=$t.is_enabled=') . ',' . self::quote($match)) . ','
            . self::quote('method.set_key=' . self::INSERT_EXCLUSIONS . ',(t.url),cat=1'));
        $disable = 'branch=' . self::quote($eligible) . ','
            . self::quote('cat=$t.disable=,$t.url=,' . self::quote(' '));
        $apply = 'branch=' . self::quote('cat=' . self::trackerCommand(
            'branch=' . self::quote($eligible) . ',cat=1',
        )) . ',' . self::quote('d.custom.set=' . $marker . ',(cat,(d.custom,' . $marker . '),'
            . self::trackerCommand($disable) . ')');
        // The scratch keys live in this synchronous callback. Clear matching
        // keys on entry too, in case a previous callback was interrupted. The
        // check mark comes last, after the trackers are changed.
        return('branch=' . self::quote('cat=' . self::trackerCommand($hasMatch)) . ',{'
            . self::quote('cat=' . $clear . ',' . $exclude) . ','
            . self::quote($apply) . ',' . self::quote('cat=' . $clear) . '},cat= ; '
            . 'd.custom.set=' . $checkKey . ',' . self::quote($check));
    }

    // rTorrent command text, true for a tracker URL the setting may disable
    // that also passes each of $conditions.
    private static function suppressible(array $conditions)
    {
        $schemes = implode(',', array_map([self::class, 'quote'], self::SCHEMES));
        return('and=(string.starts_with,(t.url),' . $schemes . '),' . implode(',', array_map([self::class, 'quote'], array_merge([
            'not=(string.equals,(t.url),' . $schemes . ')',
            'not=(string.contains,(t.url),' . self::quote(' ') . ')',
        ], $conditions))));
    }

    // rTorrent command text, true when $subject holds one of $patterns,
    // ignoring the case of ASCII letters.
    private static function patternMatch($subject, array $patterns)
    {
        $needles = [];
        foreach ($patterns as $pattern) {
            // rTorrent runs an argument that starts with '$', quoted or not.
            $needles[] = $pattern[0] === '$' ? '(string.substr,' . self::quote(' ' . $pattern) . ',1)' : self::quote($pattern);
        }
        return('string.contains_i=' . $subject . ',' . implode(',', $needles));
    }

    // The trackers column of apply()'s read: each tracker the patterns match
    // or the read marker names, as a match bit, its enabled flag, its URL
    // and a space. The patterns are asked of each tracker only in a download
    // where an enabled tracker holds one; elsewhere only of the named ones.
    // branch runs a condition that comes out as text, so each condition here
    // comes out as a number.
    private static function readColumn($match, array $patterns)
    {
        $matches = '(' . $match . ',(t.url))';
        $owned = 'branch=(string.equals,(' . self::READ_MARKER . '),' . self::quote('') . '),cat=,'
            . self::quote('cat=' . self::trackerCommand(self::readNamed($patterns === [] ? '0' : '(branch,' . $matches . ',cat=1,cat=0)')));
        if ($patterns === []) {
            return($owned);
        }
        $row = 'branch=' . $matches . ',' . self::quote('branch=' . self::quote(self::suppressible([])) . ',' . self::quote(self::readValue('1')))
            . ',' . self::quote(self::readNamed('0'));
        $enabled = '(cat,' . self::trackerCommand('branch=(t.is_enabled),' . self::quote('cat=(t.url),' . self::quote(' '))) . ')';
        return('branch=(' . $match . ',' . $enabled . '),' . self::quote('cat=' . self::trackerCommand($row)) . ',' . self::quote($owned));
    }

    // A URL the marker names has no space, and the marker has a space after
    // it. A shorter URL that ends a named one comes along too; ownership()
    // counts whole words, so it is not taken for a named one.
    private static function readNamed($matched)
    {
        return('branch=(string.contains,(' . self::READ_MARKER . '),(cat,(t.url),' . self::quote(' ') . ')),'
            . self::quote('branch=(string.contains,(t.url),' . self::quote(' ') . '),cat=,' . self::quote(self::readValue($matched))));
    }

    private static function readValue($matched)
    {
        return('cat=' . $matched . ',(t.is_enabled),(t.url),' . self::quote(' '));
    }

    private static function openLock($path)
    {
        global $profileMask;
        // Opening a known file without O_CREAT also works for a different
        // writer in a sticky, shared settings directory.
        $lock = @fopen($path, 'r+');
        if ($lock !== false) {
            return($lock);
        }
        $mask = umask(0666 & ~($profileMask ?? 0777));
        try {
            $lock = @fopen($path, 'x+');
        } finally {
            umask($mask);
        }
        return($lock !== false ? $lock : @fopen($path, 'r+'));
    }

    // Null when rTorrent has the string.* commands the setting needs, or the
    // failure for notice().
    private static function literalFailure()
    {
        $methods = new rXMLRPCRequest(new rXMLRPCCommand('system.listMethods'));
        if (!$methods->success()) {
            return(self::FAILED);
        }
        return(array_diff(self::LITERAL_COMMANDS, $methods->val) === [] ? null : self::UNSUPPORTED);
    }

    private static function setMatch($match, array $patterns)
    {
        $body = self::patternMatch('(argument.0)', $patterns);
        $set = new rXMLRPCRequest(new rXMLRPCCommand('method.set', ['', $match, $body]));
        $set->important = false;
        if ($set->success()) {
            return(true);
        }
        $create = new rXMLRPCRequest(new rXMLRPCCommand('method.insert', ['', $match, 'simple|private', $body]));
        return($create->success());
    }

    private static function ensureScratch($name, $type)
    {
        $check = new rXMLRPCRequest(new rXMLRPCCommand('method.get', ['', $name]));
        $check->important = false;
        if ($check->success()) {
            return(true);
        }
        $create = new rXMLRPCRequest(new rXMLRPCCommand('method.insert', ['', $name, $type . '|private']));
        return($create->success());
    }

    private static function trackerCommand($row)
    {
        return('(t.multicall,,' . self::quote($row) . ')');
    }

    private static function quote($value)
    {
        return(rTorrent::quoteCommandArg($value));
    }

    private static function equals($getter, $value)
    {
        return('equal=' . self::quote($getter) . ',' . self::quote('cat=' . self::quote($value)));
    }

    // The URLs the insert handler and apply() may disable. The ownership
    // marker separates URLs with a space.
    private static function validUrl($url)
    {
        foreach (self::SCHEMES as $scheme) {
            if (strlen($url) > strlen($scheme) && strncmp($url, $scheme, strlen($scheme)) === 0) {
                return(strpos($url, ' ') === false);
            }
        }
        return(false);
    }

    // The words of $text, each followed by a space, or false.
    private static function words($text)
    {
        if ($text === '') {
            return([]);
        }
        if (!is_string($text) || substr($text, -1) !== ' ') {
            return(false);
        }
        return(explode(' ', substr($text, 0, -1)));
    }

    // The URLs the setting disabled, each as often as it disabled it.
    private static function ownership($saved)
    {
        $urls = self::words($saved);
        if ($urls === false) {
            return(false);
        }
        foreach ($urls as $url) {
            if (!self::validUrl($url)) {
                return(false);
            }
        }
        return(array_count_values($urls));
    }

    // The flags of each URL from rows of an enabled flag and a URL.
    private static function trackerStates(array $rows)
    {
        $states = [];
        foreach ($rows as $row) {
            if (!is_string($row) || !in_array(substr($row, 0, 1), ['0', '1'], true)) {
                return(false);
            }
            $url = substr($row, 1);
            if (self::validUrl($url)) {
                $states[$url][] = $row[0];
            }
        }
        return($states);
    }

    // The flags of each URL in a readColumn() value, and whether the patterns
    // match it, or false.
    private static function readStates($trackers)
    {
        $words = self::words($trackers);
        if ($words === false) {
            return([false, []]);
        }
        $matched = [];
        foreach ($words as $word) {
            if (!in_array(substr($word, 0, 1), ['0', '1'], true)) {
                return([false, []]);
            }
            $matched[substr($word, 2)] = $word[0] === '1';
        }
        return([self::trackerStates(array_map(fn($word) => substr($word, 1), $words)), $matched]);
    }

    private static function reconcile($hash, $marker, $checkKey, $saved, $trackers)
    {
        $owned = self::ownership($saved);
        [$states, $matched] = self::readStates($trackers);
        if ($owned === false || $states === false) {
            FileUtil::toLog('retrackers: suppression-state-unreadable: ' . $hash);
            return(false);
        }
        $next = '';
        $ambiguous = false;
        $commands = [];
        $checked = $owned;
        foreach ($states as $url => $flags) {
            $enabled = count(array_keys($flags, '1', true));
            if ($matched[$url] && $enabled > 0 && $enabled < count($flags)) {
                // Ownership is per URL and cannot name one copy of it: a copy
                // that announces next to a disabled one is left as it is.
                $ambiguous = true;
            } elseif ($enabled < count($flags) && ($owned[$url] ?? 0) === count($flags)) {
                if ($matched[$url]) {
                    $next .= str_repeat($url . ' ', count($flags));
                } else {
                    $commands['t.enable='][] = self::equals('t.url=', $url);
                }
            } elseif ($enabled === count($flags) && $matched[$url]) {
                $next .= str_repeat($url . ' ', count($flags));
                $commands['t.disable='][] = self::equals('t.url=', $url);
                $checked[$url] = true;
            }
        }
        if ($ambiguous) {
            FileUtil::toLog('retrackers: suppression-ownership-ambiguous: ' . $hash);
        }
        if ($commands === [] && $saved === $next) {
            return(!$ambiguous);
        }
        $body = [];
        foreach ($commands as $command => $conditions) {
            $match = count($conditions) === 1 ? $conditions[0]
                : 'or=' . implode(',', array_map([self::class, 'quote'], $conditions));
            $stateGuard = $command === 't.enable=' ? 'not=$t.is_enabled=' : 't.is_enabled=';
            $change = 'and=' . self::quote($stateGuard) . ',' . self::quote($match);
            $action = 'branch=' . self::quote($change) . ',' . $command . ',cat=';
            $body[] = self::trackerCommand($action);
        }
        $body[] = '(d.custom.set,' . $marker . ',' . self::quote($next) . ')';
        // A change also drops the check mark. Switched on, apply() marks the
        // download again if it got through; switched off, as when the plugin
        // is removed, the next page load with the setting on reads it.
        $body[] = '(d.custom.set,' . $checkKey . ',' . self::quote('') . ')';
        // Recheck the marker and the flags of every URL it names or this
        // changes: a recreated download or a change in the Trackers tab can
        // land between the read and this call.
        $guard = [self::equals('d.custom=' . $marker, $saved)];
        foreach (array_keys($checked) as $url) {
            $flags = 'cat=' . self::trackerCommand('branch=' . self::quote(self::equals('t.url=', $url)) . ',t.is_enabled=,cat=');
            $guard[] = self::equals($flags, implode('', $states[$url] ?? []));
        }
        $request = new rXMLRPCRequest(new rXMLRPCCommand('branch', [
            $hash, 'and=' . implode(',', array_map([self::class, 'quote'], $guard)), 'cat=' . implode(',', $body), 'cat=changed',
        ]));
        // A failure is logged in a line of its own, not with the request,
        // which holds tracker URLs.
        $request->important = false;
        if (!$request->success()) {
            // A download removed since its batch was read is left out.
            if (self::stillLoaded([$hash]) !== []) {
                FileUtil::toLog('retrackers: suppression-change-failed: ' . $hash);
                return(false);
            }
        } elseif ($request->val !== ['']) {
            FileUtil::toLog('retrackers: suppression-state-changed: ' . $hash);
            return(false);
        }
        return(!$ambiguous);
    }
}

<?php

/**
 * Kinozal handler: every answer that only proves "could not check" must stay
 * retryable, and only the tracker's own "no such torrent" may end as a
 * deletion. Fixtures are the bodies the live site returned on 2026-08-07.
 */

define('TESTLIB_HANDLER_STUBS', 1);
require_once(__DIR__ . '/TestLib.php');
require_once(testFindRepoRoot() . '/plugins/rutracker_check/trackers/kinozal.php');

function kinozalReset()
{
    ruTrackerChecker::reset();
    // The latch is per-process, and one test process stands in for many
    // production cycles, so it is cleared between them the same way the
    // other private statics in this suite are.
    strictSetPrivateStatic('KinozalCheckImpl', 'sessionDead', false);
    strictSetPrivateStatic('KinozalCheckImpl', 'guestAnswers', 0);
}

function kinozalTopicUrl($id)
{
    return 'https://kinozal.me/details.php?id=' . $id;
}

function kinozalDetailsUrl($id)
{
    return 'https://kinozal.guru/get_srv_details.php?action=2&id=' . $id;
}

function kinozalDownloadUrl($id)
{
    return 'https://dl.kinozal.guru/download.php?id=' . $id;
}

// get_srv_details.php answers in UTF-8 (Content-Type: text/html; charset=UTF-8)
// even though the rest of the site is windows-1251.
function kinozalDetailsBody($hash)
{
    return '<ul><li>Инфо хеш: ' . $hash . '</li><li>Размер части торрента: 2 МБ</li>'
        . '<li><div class=\'b ing\'>movie.mkv <i>26.75 ГБ (28721509590)</i></div></li></ul>';
}

function kinozalUnauthorizedBody()
{
    return 'Вы не зарегистрированный пользователь или не авторизированы, чтобы '
        . 'зарегистрироваться пройдите <a href=\'/signup.php\' class=\'sba\'>сюда</a>.';
}

function kinozalMissingBody()
{
    return 'Торрент файл не найден.';
}

function kinozalLoginPage()
{
    return '<ul class=lis><li class=mn><a href="/login.php">Вход</a></li>'
        . '<li><a href="/signup.php">Регистрация в Кинозал.GURU</a></li></ul>'
        . '<form method=post action="/takelogin.php">'
        . '<input type=password size=35 id="password" name="password" value=""></form>';
}

// Builds a parseable Kinozal torrent plus its hash and topic URL.
function kinozalTorrent($name, $id)
{
    $raw = strictTorrentRaw($name, 'http://tr2.torrent4me.com/ann?uk=K0I5ZrJ6If1', kinozalTopicUrl($id));
    $torrent = @new Torrent($raw);
    strictAssertTrue(!$torrent->errors(), 'torrent fixture must parse');
    return [$raw, (string) $torrent->hash_info(), $torrent];
}

$suite = new StrictTestSuite();

$suite->test('a guest answer from the details endpoint is a reachability error', function (): void {
    kinozalReset();
    list($raw, $hash, $torrent) = kinozalTorrent('current.mkv', 2148020);
    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalUnauthorizedBody());

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $hash, $torrent);

    strictAssertSame(
        ruTrackerChecker::STE_CANT_REACH_TRACKER,
        $result,
        'a login wall proves nothing about the topic',
    );
    strictAssertSame(
        [['fetchComplex', kinozalDetailsUrl(2148020)]],
        Snoopy::$requests,
        'the chain stops at the details request',
    );
    strictAssertSame(0, ruTrackerChecker::$createCalls, 'the replacement path is never entered');
});

$suite->test('two guest answers in a row stop the rest of the cycle from asking again', function (): void {
    kinozalReset();
    list($rawA, $hashA, $torrentA) = kinozalTorrent('first.mkv', 2148020);
    list($rawB, $hashB, $torrentB) = kinozalTorrent('second.mkv', 2144802);
    list($rawC, $hashC, $torrentC) = kinozalTorrent('third.mkv', 2144913);
    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalUnauthorizedBody());
    Snoopy::queue(kinozalDetailsUrl(2144802), 200, kinozalUnauthorizedBody());

    $first = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $hashA, $torrentA);
    $second = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2144802), $hashB, $torrentB);
    $third = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2144913), $hashC, $torrentC);

    strictAssertSame(ruTrackerChecker::STE_CANT_REACH_TRACKER, $first, 'a login wall proves nothing');
    strictAssertSame(ruTrackerChecker::STE_CANT_REACH_TRACKER, $second, 'and neither does the second one');
    strictAssertSame(
        ruTrackerChecker::STE_CANT_REACH_TRACKER,
        $third,
        'a skipped topic keeps the same retryable verdict it would have got the hard way',
    );
    strictAssertSame(
        [
            ['fetchComplex', kinozalDetailsUrl(2148020)],
            ['fetchComplex', kinozalDetailsUrl(2144802)],
        ],
        Snoopy::$requests,
        'the third topic costs no request: the session is by then known to be gone',
    );
});

$suite->test('a single guest answer is a blink and does not cost the cycle', function (): void {
    kinozalReset();
    list($rawA, $hashA, $torrentA) = kinozalTorrent('blinked.mkv', 2148020);
    list($rawB, $hashB, $torrentB) = kinozalTorrent('healthy.mkv', 2144802);
    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalUnauthorizedBody());
    Snoopy::queue(kinozalDetailsUrl(2144802), 200, kinozalDetailsBody($hashB));

    strictAssertSame(
        ruTrackerChecker::STE_CANT_REACH_TRACKER,
        KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $hashA, $torrentA),
        'the blink itself is still unproven, so it stays retryable',
    );
    strictAssertSame(
        ruTrackerChecker::STE_UPTODATE,
        KinozalCheckImpl::download_torrent(kinozalTopicUrl(2144802), $hashB, $torrentB),
        'the next topic is checked for real: one answer is not proof of a lost session',
    );
    strictAssertSame(2, count(Snoopy::$requests), 'both topics were asked about');
});

$suite->test('an authenticated answer between two guest ones clears the count', function (): void {
    kinozalReset();
    list($rawA, $hashA, $torrentA) = kinozalTorrent('first.mkv', 2148020);
    list($rawB, $hashB, $torrentB) = kinozalTorrent('healthy.mkv', 2144802);
    list($rawC, $hashC, $torrentC) = kinozalTorrent('third.mkv', 2144913);
    list($rawD, $hashD, $torrentD) = kinozalTorrent('fourth.mkv', 2130523);
    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalUnauthorizedBody());
    Snoopy::queue(kinozalDetailsUrl(2144802), 200, kinozalDetailsBody($hashB));
    Snoopy::queue(kinozalDetailsUrl(2144913), 200, kinozalUnauthorizedBody());
    Snoopy::queue(kinozalDetailsUrl(2130523), 200, kinozalDetailsBody($hashD));

    KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $hashA, $torrentA);
    KinozalCheckImpl::download_torrent(kinozalTopicUrl(2144802), $hashB, $torrentB);
    KinozalCheckImpl::download_torrent(kinozalTopicUrl(2144913), $hashC, $torrentC);

    strictAssertSame(
        ruTrackerChecker::STE_UPTODATE,
        KinozalCheckImpl::download_torrent(kinozalTopicUrl(2130523), $hashD, $torrentD),
        'two guest answers separated by a healthy one are two blinks, not a lost session',
    );
    strictAssertSame(4, count(Snoopy::$requests), 'every topic was asked about on its own merits');
});

$suite->test('a live session checks every topic on its own merits', function (): void {
    kinozalReset();
    list($rawA, $hashA, $torrentA) = kinozalTorrent('first.mkv', 2148020);
    list($rawB, $hashB, $torrentB) = kinozalTorrent('second.mkv', 2144802);
    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalDetailsBody($hashA));
    Snoopy::queue(kinozalDetailsUrl(2144802), 200, kinozalDetailsBody($hashB));

    strictAssertSame(
        ruTrackerChecker::STE_UPTODATE,
        KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $hashA, $torrentA),
        'first topic',
    );
    strictAssertSame(
        ruTrackerChecker::STE_UPTODATE,
        KinozalCheckImpl::download_torrent(kinozalTopicUrl(2144802), $hashB, $torrentB),
        'the latch must not trip on an authenticated answer',
    );
    strictAssertSame(2, count(Snoopy::$requests), 'both topics were asked about');
});

$suite->test('the login page served with status 200 is a reachability error', function (): void {
    kinozalReset();
    list($raw, $hash, $torrent) = kinozalTorrent('current.mkv', 2148020);
    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalLoginPage());

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $hash, $torrent);

    strictAssertSame(
        ruTrackerChecker::STE_CANT_REACH_TRACKER,
        $result,
        'a followed redirect that lands on login.php is not a verdict',
    );
    strictAssertSame(1, count(Snoopy::$requests), 'the chain stops at the details request');
});

$suite->test('the tracker\'s own "no such torrent" is a deletion', function (): void {
    kinozalReset();
    list($raw, $hash, $torrent) = kinozalTorrent('gone.mkv', 2148020);
    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalMissingBody());

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $hash, $torrent);

    strictAssertSame(
        ruTrackerChecker::STE_DELETED,
        $result,
        'an authenticated "not found" is the only authoritative deletion signal',
    );
    strictAssertSame(1, count(Snoopy::$requests), 'a deleted topic needs no download attempt');
});

$suite->test('a windows-1251 "no such torrent" answer is recognised too', function (): void {
    kinozalReset();
    list($raw, $hash, $torrent) = kinozalTorrent('gone-cp1251.mkv', 2148020);
    Snoopy::queue(kinozalDetailsUrl(2148020), 200, strictCp1251(kinozalMissingBody()));

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $hash, $torrent);

    strictAssertSame(
        ruTrackerChecker::STE_DELETED,
        $result,
        'the site\'s own legacy charset must not hide the deletion signal',
    );
});

$suite->test('a matching info hash is up to date without a download', function (): void {
    kinozalReset();
    list($raw, $hash, $torrent) = kinozalTorrent('current.mkv', 2148020);
    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalDetailsBody($hash));

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $hash, $torrent);

    strictAssertSame(ruTrackerChecker::STE_UPTODATE, $result, 'the tracker still lists our hash');
    strictAssertSame(
        [['fetchComplex', kinozalDetailsUrl(2148020)]],
        Snoopy::$requests,
        'an up-to-date topic is never downloaded',
    );
});

$suite->test('a changed info hash hands valid metainfo to the replacement', function (): void {
    kinozalReset();
    list($oldRaw, $oldHash, $oldTorrent) = kinozalTorrent('old.mkv', 2148020);
    list($newRaw, $newHash, $newTorrent) = kinozalTorrent('new.mkv', 2148020);
    strictAssertTrue($oldHash !== $newHash, 'the fixtures must represent an update');

    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalDetailsBody($newHash));
    Snoopy::queue(kinozalDownloadUrl(2148020), 200, $newRaw);

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $oldHash, $oldTorrent);

    strictAssertSame(null, $result, 'a successful replacement propagates createTorrent\'s result');
    strictAssertSame(1, ruTrackerChecker::$createCalls, 'the new torrent is handed over once');
    strictAssertSame($newRaw, ruTrackerChecker::$created[0]['payload'], 'the downloaded bytes are passed through');
    strictAssertSame($oldHash, ruTrackerChecker::$created[0]['old_hash'], 'the replacement targets the old hash');
});

$suite->test('a download redirected to the login page is a reachability error', function (): void {
    kinozalReset();
    list($oldRaw, $oldHash, $oldTorrent) = kinozalTorrent('old.mkv', 2148020);
    list($newRaw, $newHash, $newTorrent) = kinozalTorrent('new.mkv', 2148020);

    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalDetailsBody($newHash));
    // What dl.kinozal.guru answers without a session, as seen when the
    // redirect chain does not end in a 200: the 302 itself, with the
    // login.php Location it carries on the live site.
    Snoopy::queue(
        kinozalDownloadUrl(2148020),
        302,
        '',
        ['Location: //kinozal.guru/login.php?to=%2Fdownload.php%3Fid%3D2148020'],
    );

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $oldHash, $oldTorrent);

    strictAssertSame(
        ruTrackerChecker::STE_CANT_REACH_TRACKER,
        $result,
        'a redirect to the login wall is not proof of deletion',
    );
    strictAssertSame(0, ruTrackerChecker::$createCalls, 'createTorrent is never reached');
});

$suite->test('a login page instead of a torrent is a reachability error', function (): void {
    kinozalReset();
    list($oldRaw, $oldHash, $oldTorrent) = kinozalTorrent('old.mkv', 2148020);
    list($newRaw, $newHash, $newTorrent) = kinozalTorrent('new.mkv', 2148020);

    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalDetailsBody($newHash));
    Snoopy::queue(kinozalDownloadUrl(2148020), 200, kinozalLoginPage());

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $oldHash, $oldTorrent);

    strictAssertSame(
        ruTrackerChecker::STE_CANT_REACH_TRACKER,
        $result,
        'HTML where metainfo was expected is not proof of deletion',
    );
    strictAssertSame(
        0,
        ruTrackerChecker::$createCalls,
        'createTorrent\'s "unparseable means deleted" contract is never invoked',
    );
});

$suite->test('an unparseable download body is a reachability error', function (): void {
    kinozalReset();
    list($oldRaw, $oldHash, $oldTorrent) = kinozalTorrent('old.mkv', 2148020);
    list($newRaw, $newHash, $newTorrent) = kinozalTorrent('new.mkv', 2148020);

    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalDetailsBody($newHash));
    Snoopy::queue(kinozalDownloadUrl(2148020), 200, 'not a torrent at all');

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $oldHash, $oldTorrent);

    strictAssertSame(
        ruTrackerChecker::STE_CANT_REACH_TRACKER,
        $result,
        'bytes that are not metainfo are validated before the replacement',
    );
    strictAssertSame(0, ruTrackerChecker::$createCalls, 'nothing is handed over');
});

$suite->test('an empty download body is a reachability error', function (): void {
    kinozalReset();
    list($oldRaw, $oldHash, $oldTorrent) = kinozalTorrent('old.mkv', 2148020);
    list($newRaw, $newHash, $newTorrent) = kinozalTorrent('new.mkv', 2148020);

    Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalDetailsBody($newHash));
    Snoopy::queue(kinozalDownloadUrl(2148020), 200, '');

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $oldHash, $oldTorrent);

    strictAssertSame(ruTrackerChecker::STE_CANT_REACH_TRACKER, $result, 'an empty body carries no verdict');
    strictAssertSame(0, ruTrackerChecker::$createCalls, 'nothing is handed over');
});

$suite->test('a transport failure is a reachability error', function (): void {
    kinozalReset();
    list($raw, $hash, $torrent) = kinozalTorrent('current.mkv', 2148020);
    // The https path stores curl's exit code (6 = DNS failure) as the status.
    Snoopy::queue(kinozalDetailsUrl(2148020), 6, '');

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $hash, $torrent);

    strictAssertSame(ruTrackerChecker::STE_CANT_REACH_TRACKER, $result, 'a dead socket is retryable');
});

$suite->test('a server error on the details endpoint is a reachability error', function (): void {
    kinozalReset();
    list($raw, $hash, $torrent) = kinozalTorrent('current.mkv', 2148020);
    Snoopy::queue(kinozalDetailsUrl(2148020), 503, '<html>maintenance</html>');

    $result = KinozalCheckImpl::download_torrent(kinozalTopicUrl(2148020), $hash, $torrent);

    strictAssertSame(
        ruTrackerChecker::STE_CANT_REACH_TRACKER,
        $result,
        'an HTTP error is never a deletion',
    );
});

$suite->test('every Kinozal mirror in the comment is handled', function (): void {
    foreach (['kinozal.tv', 'kinozal.me', 'kinozal.guru'] as $host) {
        kinozalReset();
        list($raw, $hash, $torrent) = kinozalTorrent('current.mkv', 2148020);
        $url = 'https://' . $host . '/details.php?id=2148020';
        Snoopy::queue(kinozalDetailsUrl(2148020), 200, kinozalDetailsBody($hash));

        $result = KinozalCheckImpl::download_torrent($url, $hash, $torrent);

        strictAssertSame(ruTrackerChecker::STE_UPTODATE, $result, $host . ' must be recognised');
    }
});

$suite->test('a URL this handler does not own triggers no request', function (): void {
    kinozalReset();
    list($raw, $hash, $torrent) = kinozalTorrent('current.mkv', 2148020);

    $result = KinozalCheckImpl::download_torrent('http://tr2.torrent4me.com/ann?uk=K0I5ZrJ6If1', $hash, $torrent);

    strictAssertSame(ruTrackerChecker::STE_NOT_NEED, $result, 'an announce URL carries no topic id');
    strictAssertSame(0, count(Snoopy::$requests), 'no request is made');
});

exit($suite->run());

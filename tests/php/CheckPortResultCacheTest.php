<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/PhpProcess.php');
require_once(__DIR__ . '/../../plugins/check_port/result-cache.php');

class CheckPortResultCacheTest extends TestCase
{
    public function testActionReusesOnlyAnIdenticalInit()
    {
        $this->withProfile(function ($root): void {
            $cases = [
                ['alice', 6881, '192.0.2.1', 'a', 1],
                ['alice', 6881, '192.0.2.1', 'a', 1],
                ['alice', 6882, '192.0.2.1', 'a', 2],
                ['alice', 6882, '192.0.2.2', 'a', 3],
                ['alice', 6882, '192.0.2.2', 'b', 4],
                ['bob', 6882, '192.0.2.2', 'b', 5],
                ['alice', 6882, '192.0.2.2', 'b', 5],
            ];
            foreach ($cases as [$login, $port, $ip, $provider, $count]) {
                [$response] = $this->action(
                    $root,
                    'init',
                    ['FALLBACK_PORT' => '6000', 'FALLBACK_IP' => '198.51.100.1'],
                    '',
                    $login,
                    $port,
                    $ip,
                    $provider,
                );
                $this->assertTrue($response['ipv4_status'] === 2, 'init status is definitive');
                $this->assertTrue($response['ipv4_port'] === $port, 'init uses the live listening port');
                $this->assertTrue($response['ipv4'] === $ip, 'init uses the live configured IP');
                $this->assertEquals($count, $this->providerCalls($root), 'reuse follows live settings and user');
            }
        });
    }

    public function testUpdateAndForcePortBypassMatchingCache()
    {
        foreach (['init-setport', 'update', 'setport'] as $mode) {
            $this->withProfile(function ($root) use ($mode): void {
                $this->action($root);
                $this->action($root, $mode);
                $this->assertEquals(2, $this->providerCalls($root), "$mode checks the provider again");
                $this->action($root);
                $this->assertEquals(2, $this->providerCalls($root), 'the successful fresh result is reused');
            });
        }
    }

    public function testClosedResultIsCheckedAgainOnInit()
    {
        foreach ([[], ['PRIMARY_IPV6' => 'v6']] as $settings) {
            $this->withProfile(function ($root) use ($settings): void {
                $calls = $settings === [] ? 1 : 2;
                $closed = ['CLOSED_IPV4' => '1'] + $settings;
                [$response] = $this->action($root, 'init', $closed);
                $this->assertTrue($response['ipv4_status'] === 1, 'a Closed result reaches the caller');
                $this->assertTrue(!array_key_exists('response', $this->readEntry($root)), 'a Closed result is not stored');
                $this->action($root, 'init', $closed);
                $this->assertEquals(2 * $calls, $this->providerCalls($root), 'a Closed result is checked again on init');
                [$open] = $this->action($root, 'init', $settings);
                $this->assertTrue($open['ipv4_status'] === 2, 'the port opened since');
                $this->action($root, 'init', $settings);
                $this->assertEquals(3 * $calls, $this->providerCalls($root), 'an Open result is reused on init');
            });
        }
    }

    public function testFailedRefreshDoesNotLeaveTheOlderResult()
    {
        $this->withProfile(function ($root): void {
            $this->action($root);
            $this->assertTrue(array_key_exists('response', $this->readEntry($root)), 'the first result is stored');
            unlink($this->cachePath($root) . '.lock');
            mkdir($this->cachePath($root) . '.lock');
            [, $log] = $this->action($root, 'update');
            $this->assertTrue($this->messages($log) === [basename($this->cachePath($root)) . ' could not store generation; checking without result cache'], 'the failed refresh is logged');
            $this->assertTrue(!file_exists($this->cachePath($root)), 'the older result is removed');
            rmdir($this->cachePath($root) . '.lock');
            $this->action($root);
            $this->assertEquals(3, $this->providerCalls($root), 'the next init checks again instead of serving the older result');
        });
    }

    public function testGuardFollowsProfileMask()
    {
        $this->withCacheProfile(function (): void {
            $previous = $GLOBALS['profileMask'];
            $GLOBALS['profileMask'] = 0640;
            try {
                $cache = new rCache();
                $key = check_port_cache_key(6881, '192.0.2.1', ['provider', false], [[], []], 15, ['ipv4' => false, 'ipv6' => true]);
                [, $token] = check_port_cache_begin($cache, 'mode.dat', $key, 3600, false);
                check_port_cache_finish($cache, 'mode.dat', $key, $token, [
                    'ipv4' => '192.0.2.1', 'ipv4_port' => 6881, 'ipv4_status' => 2,
                    'ipv6' => '-', 'ipv6_port' => 6881, 'ipv6_status' => -1,
                ]);
                $dir = FileUtil::getSettingsPath() . '/';
                clearstatcache();
                $this->assertTrue((fileperms($dir . 'mode.dat') & 0777) === 0640, 'the result follows profileMask');
                $this->assertTrue((fileperms($dir . 'mode.dat.guard') & 0777) === 0640, 'the guard follows profileMask');
            } finally {
                $GLOBALS['profileMask'] = $previous;
            }
        });
    }

    public function testResultExpiresAtConfiguredAge()
    {
        $this->withProfile(function ($root): void {
            $this->action($root);
            $path = $this->cachePath($root);
            $entry = $this->readEntry($root);
            $entry['time'] = time() - 3550;
            file_put_contents($path, serialize($entry));
            $this->action($root);
            $this->assertEquals(1, $this->providerCalls($root), 'default TTL reuses a result over 59 minutes old');
            $this->action($root, 'init', ['TEST_TTL' => '100']);
            $this->assertEquals(2, $this->providerCalls($root), 'a shorter configured TTL expires the same result');
        });
    }

    public function testZeroTTLLeavesExistingCacheUntouched()
    {
        $this->withProfile(function ($root): void {
            $this->action($root);
            $path = $this->cachePath($root);
            $before = file_get_contents($path);
            $this->action($root, 'init', ['TEST_TTL' => '0']);
            $this->assertEquals(2, $this->providerCalls($root), 'zero TTL does not read a matching cached response');
            $this->assertTrue($before === file_get_contents($path), 'zero TTL preserves the existing cache record');
            $this->action($root, 'init', ['TEST_TTL' => '0'], '', 'bob');
            $this->assertEquals(3, $this->providerCalls($root), 'zero TTL checks directly for a new user');
            $this->assertTrue(!file_exists($this->cachePath($root, 'bob') . '.guard'), 'zero TTL creates no cache guard');
            $this->assertTrue(!file_exists($this->cachePath($root, 'bob')), 'zero TTL creates no cache record');
        });
    }

    public function testOmittedTTLUsesTheOneHourDefault()
    {
        $this->withProfile(function ($root): void {
            $this->action($root);
            $path = $this->cachePath($root);
            $entry = $this->readEntry($root);
            $settings = ['TEST_TTL' => 'unset'];

            $entry['time'] = time() - 3550;
            file_put_contents($path, serialize($entry));
            $this->action($root, 'init', $settings);
            $this->assertEquals(1, $this->providerCalls($root), 'omitting TTL reuses a result over 59 minutes old');

            $entry['time'] = time() - 3600;
            file_put_contents($path, serialize($entry));
            $this->action($root, 'init', $settings);
            $this->assertEquals(2, $this->providerCalls($root), 'omitting TTL expires a result at one hour');
            $this->action($root, 'init', $settings);
            $this->assertEquals(2, $this->providerCalls($root), 'the refreshed response is stored when TTL is omitted');
        });
    }

    public function testUnknownFamilyIsNeverPublished()
    {
        $this->withProfile(function ($root): void {
            $settings = ['PRIMARY_IPV6' => 'v6'];
            [$result] = $this->action($root, 'init', ['UNKNOWN_IPV6' => '1'] + $settings);
            $this->assertTrue($result['ipv4_status'] === 2 && $result['ipv6_status'] === 0, 'mixed result reaches caller');
            $this->assertTrue(!array_key_exists('response', $this->readEntry($root)), 'unknown family prevents cache publication');
            [$result] = $this->action($root, 'init', $settings);
            $this->assertTrue($result['ipv6_status'] === 2, 'next request checks the unknown family again');
            $this->assertEquals(4, $this->providerCalls($root), 'both families were rechecked');
            $this->action($root, 'init', $settings);
            $this->assertEquals(4, $this->providerCalls($root), 'both definitive statuses are reusable');
        });
    }

    public function testFailedLookupIsReusedOnlyForIPv6WithoutARoute()
    {
        $this->withProfile(function ($root): void {
            $settings = ['PRIMARY_IPV6' => 'v6'];
            [$failed] = $this->action($root, 'init', $settings, '', 'alice', 6882, '');
            $this->assertTrue($failed === [
                'ipv4' => '-', 'ipv4_port' => 6882, 'ipv4_status' => -1,
                'ipv6' => '2001:db8::1', 'ipv6_port' => 6882, 'ipv6_status' => 2,
            ], 'a failed IPv4 lookup reaches the caller');
            $this->assertTrue(!array_key_exists('response', $this->readEntry($root)), 'a failed IPv4 lookup is not published');
            [$found] = $this->action($root, 'init', ['IPV4_ADDRESS' => '198.51.100.7'] + $settings, '', 'alice', 6882, '');
            $this->assertTrue($found['ipv4'] === '198.51.100.7' && $found['ipv4_status'] === 2, 'next init looks up IPv4 again');
            $this->assertEquals(3, $this->providerCalls($root), 'the failed lookup was not reused');
        });
        $this->withProfile(function ($root): void {
            $failedIPv6 = ['PRIMARY_IPV6' => 'v6', 'IPV6_ADDRESS' => '198.51.100.7'];
            $expected = [
                'ipv4' => '192.0.2.2', 'ipv4_port' => 6882, 'ipv4_status' => 2,
                'ipv6' => '-', 'ipv6_port' => 6882, 'ipv6_status' => -1,
            ];
            [$routed] = $this->action($root, 'init', $failedIPv6);
            $this->assertTrue($routed === $expected, 'a failed IPv6 lookup reaches the caller');
            $this->assertTrue(!array_key_exists('response', $this->readEntry($root)), 'a failed IPv6 lookup with a route is not published');
            [$unrouted] = $this->action($root, 'init', ['NO_IPV6_ROUTE' => '1'] + $failedIPv6);
            $this->assertTrue($unrouted === $expected && $this->readEntry($root)['response'] === $expected, 'IPv6 without a route is published as unavailable');
            [$cached] = $this->action($root, 'init', ['NO_IPV6_ROUTE' => '1'] + $failedIPv6);
            $this->assertTrue($cached === $expected, 'IPv6 without a route is reused');
            $this->assertEquals(2, $this->providerCalls($root), 'only IPv4 was checked so far');
            [$recovered] = $this->action($root, 'init', ['PRIMARY_IPV6' => 'v6']);
            $this->assertTrue($recovered['ipv6'] === '2001:db8::1' && $recovered['ipv6_status'] === 2, 'a new IPv6 route checks again');
            $this->assertEquals(4, $this->providerCalls($root), 'the result without a route was not reused');
            $this->assertTrue($this->readEntry($root)['response'] === $recovered, 'the result with a route is published');
            [$lost] = $this->action($root, 'init', ['NO_IPV6_ROUTE' => '1'] + $failedIPv6);
            $this->assertTrue($lost === $expected, 'a lost IPv6 route checks again');
            $this->assertEquals(5, $this->providerCalls($root), 'the result with a route was not reused');
        });
        $this->withProfile(function ($root): void {
            $this->action($root, 'init', ['PRIMARY_IPV6' => 'v6'], '', 'alice', 6882, '192.0.2.2', '');
            [$cached] = $this->action($root, 'init', ['PRIMARY_IPV6' => 'v6'], '', 'alice', 6882, '192.0.2.2', '');
            $this->assertTrue($cached === [
                'ipv4' => '-', 'ipv4_port' => 6882, 'ipv4_status' => -1,
                'ipv6' => '2001:db8::1', 'ipv6_port' => 6882, 'ipv6_status' => 2,
            ], 'disabled IPv4 is reused as unavailable');
            $this->assertEquals(1, $this->providerCalls($root), 'the result with disabled IPv4 was reused');
        });
    }

    public function testSkippedFamilyWithDisabledErrorLogHasNoPhpDiagnostic()
    {
        $this->withProfile(function ($root): void {
            $settings = ['PRIMARY_IPV6' => 'v6', 'CHECK_TIMEOUT' => '2', 'SPEND_IPV4_BUDGET' => '1'];
            [$response, $log] = $this->action($root, 'init', $settings, 'error_log');
            $this->assertTrue($response === [
                'ipv4' => '192.0.2.2', 'ipv4_port' => 6882, 'ipv4_status' => 2,
                'ipv6' => '-', 'ipv6_port' => 6882, 'ipv6_status' => 0,
            ], 'IPv6 skipped by the shared deadline stays Unknown');
            $this->assertTrue($log === '', 'the skipped family is not logged and raises no diagnostic');
        });
    }

    public function testEveryProviderSettingChangesCacheIdentity()
    {
        foreach ([
            ['PRIMARY_IPV6' => 'v6-alternate'],
            ['FAILOVER_IPV4' => 'v6-alternate'],
            ['FAILOVER_IPV6' => 'v6-alternate'],
            ['CHECK_TIMEOUT' => '5'],
        ] as $change) {
            $this->withProfile(function ($root) use ($change): void {
                $settings = ['PRIMARY_IPV6' => 'v6'];
                $this->action($root, 'init', $settings);
                $this->action($root, 'init', $settings);
                $this->assertEquals(2, $this->providerCalls($root), 'matching provider settings reuse both families');
                $this->action($root, 'init', $change + $settings);
                $this->assertEquals(4, $this->providerCalls($root), key($change) . ' changes the cache identity');
            });
        }
    }

    public function testDeadlineSkippedFamilyIsNeverReused()
    {
        $this->withProfile(function ($root): void {
            $settings = ['PRIMARY_IPV6' => 'v6', 'CHECK_TIMEOUT' => '2'];
            [$partial, $log] = $this->action($root, 'init', ['SPEND_IPV4_BUDGET' => '1'] + $settings);
            $this->assertTrue($partial['ipv4_status'] === 2, 'IPv4 completed successfully before IPv6 was skipped');
            $this->assertTrue($partial['ipv6_status'] === 0 && $partial['ipv6'] === '-', 'skipped IPv6 is unknown with no discovered IP');
            $this->assertTrue(strpos($log, 'IPv6 skipped: shared deadline exhausted') !== false, 'IPv6 was skipped because of the shared deadline');
            $this->assertEquals(1, $this->providerCalls($root), 'first request calls only the IPv4 provider');
            $this->assertTrue(!array_key_exists('response', $this->readEntry($root)), 'budget-skipped family prevents persistence');

            [$complete] = $this->action($root, 'init', ['LIVE_DELAY_MS' => '1100'] + $settings);
            $this->assertTrue($complete['ipv4_status'] === 2 && $complete['ipv6_status'] === 2, 'live RPC wait does not consume the shared timeout and next init checks both families');
            $this->assertEquals(3, $this->providerCalls($root), 'next init called both providers instead of reusing the partial result');
            $this->assertTrue(($this->readEntry($root)['response'] ?? null) === $complete, 'only the complete result is stored');

            [$cached] = $this->action($root, 'init', $settings);
            $this->assertTrue($cached === $complete, 'the next matching init reuses the complete result');
            $this->assertEquals(3, $this->providerCalls($root), 'a complete result avoids further provider calls');
        });
    }

    public function testLiveFailureWithMatchingFallbackBypassesAndInvalidatesCache()
    {
        $this->withProfile(function ($root): void {
            $this->action($root);
            [$response, $log] = $this->action($root, 'init', ['FAIL_LIVE' => '1']);
            $this->assertTrue($response['ipv4_port'] === 6882, 'failed RPC uses the matching settings fallback');
            $this->assertTrue(strpos($log, 'connect-failed') !== false, 'failed live RPC reports the transport reason');
            $this->assertEquals(2, $this->providerCalls($root), 'failed live RPC uses no matching cached response');
            $this->assertTrue(!array_key_exists('response', $this->readEntry($root)), 'failed live RPC publishes no result');
            [, $log] = $this->action($root);
            $this->assertTrue(strpos($log, 'connect-failed') === false, 'recovery log contains only the current child diagnostics');
            $this->assertEquals(3, $this->providerCalls($root), 'recovery checks again after the failure');
        });
    }

    public function testMalformedLiveResponseFallsBackToConfiguredPort()
    {
        foreach (['partial' => 'unexpected RPC response', 'port' => 'invalid listen port'] as $invalid => $reason) {
            $this->withProfile(function ($root) use ($invalid, $reason): void {
                [$response, $log] = $this->action($root, 'init', ['BAD_LIVE' => $invalid]);
                $this->assertTrue($response['ipv4_port'] === 6882, "$invalid response falls back to settings");
                $this->assertTrue(strpos($log, $reason) !== false, "$invalid response has a classified diagnostic");
                $this->assertEquals(1, $this->providerCalls($root), 'an ordinary check remains available');
                $this->assertTrue(!array_key_exists('response', $this->readEntry($root)), 'malformed live values are not cached');
            });
        }
    }

    public function testForcePortUsesReadbackAfterEverySetterReply()
    {
        foreach (['success' => '7000', 'denied' => '6882', 'lost' => '7000'] as $outcome => $port) {
            $this->withProfile(function ($root) use ($outcome, $port): void {
                [$response, $log] = $this->action($root, 'setport', ['SET_OUTCOME' => $outcome, 'READBACK_PORT' => $port]);
                $this->assertTrue($response['ipv4_port'] === (int) $port, "$outcome setter reply uses readback");
                $this->assertTrue(file_get_contents($root . '/rpc-trace') === 'SR', 'one setter followed by one quiet live read');
                if ($outcome === 'lost') {
                    $this->assertTrue(strpos($log, 'closed-before-headers') !== false, 'lost setter reply has a transport diagnostic');
                } elseif ($outcome === 'denied') {
                    $this->assertTrue(strpos($log, 'set port failed (RPC fault)') !== false, 'denied setter has a fault diagnostic');
                }
            });
        }
    }

    public function testUnavailableReadbackDoesNotCheckAnOldPort()
    {
        $this->withProfile(function ($root): void {
            $this->action($root);
            [$response, $log] = $this->action($root, 'setport', ['READBACK_FAIL' => '1']);
            $this->assertTrue($response === [
                'ipv4' => '-', 'ipv4_port' => 0, 'ipv4_status' => 0,
                'ipv6' => '-', 'ipv6_port' => 0, 'ipv6_status' => -1,
            ], 'unavailable readback marks the enabled family unknown and preserves disabled IPv6');
            $this->assertEquals(1, $this->providerCalls($root), 'unavailable readback does not check an old port');
            $this->assertTrue(!array_key_exists('response', $this->readEntry($root)), 'unavailable readback invalidates the cached response');
            $this->assertTrue(strpos($log, 'port not checked') !== false, 'diagnostic records the unavailable check');

            $this->action($root);
            $this->assertEquals(2, $this->providerCalls($root), 'next init checks again instead of reusing pre-setport cache');

            [$ipv6Only] = $this->action($root, 'setport', ['READBACK_FAIL' => '1', 'PRIMARY_IPV6' => 'v6'], '', 'alice', 6882, '192.0.2.2', '');
            $this->assertTrue($ipv6Only === [
                'ipv4' => '-', 'ipv4_port' => 0, 'ipv4_status' => -1,
                'ipv6' => '-', 'ipv6_port' => 0, 'ipv6_status' => 0,
            ], 'unavailable readback marks enabled IPv6 unknown and preserves disabled IPv4');
            $this->assertEquals(2, $this->providerCalls($root), 'IPv6-only unavailable readback calls no provider');
        });
    }

    public function testCachePathFailuresAreVisibleAndKeepChecksUsable()
    {
        foreach ([
            ['.guard', 'directory', '.guard is a directory'],
            ['', 'directory', ' is a directory'],
            ['.lock', 'directory', ' could not store generation'],
            ['.guard', 'dangling link', '.guard could not be opened'],
        ] as [$suffix, $blocker, $reason]) {
            $this->withProfile(function ($root) use ($suffix, $blocker, $reason): void {
                mkdir($root . '/settings');
                $blocked = $this->cachePath($root) . $suffix;
                if ($blocker === 'directory') {
                    mkdir($blocked);
                } else {
                    symlink($root . '/missing/guard', $blocked);
                }
                [$response, $log] = $this->action($root);
                $this->assertTrue($response['ipv4_status'] === 2, "$suffix $blocker: storage failure still returns the provider result");
                $this->assertTrue($this->messages($log) === [basename($this->cachePath($root)) . "$reason; checking without result cache"], "$suffix $blocker: one diagnostic names the path, the cause and the direct check");
                $this->assertEquals(1, $this->providerCalls($root), "$suffix $blocker: the provider is checked");
            });
        }
    }

    public function testCacheFailuresKeepTheirCause()
    {
        $this->withProfile(function ($root): void {
            [$response, $log] = $this->action($root, 'init', ['CACHE_ERROR' => 'settings unreadable']);
            $this->assertTrue($response['ipv4_status'] === 2, 'a failed cache setup still returns the provider result');
            $this->assertTrue($this->messages($log) === [basename($this->cachePath($root)) . ' could not initialize result cache (settings unreadable); checking without result cache'], 'the setup failure keeps its cause');
            $this->assertTrue(!file_exists($this->cachePath($root)), 'a failed cache setup stores nothing');
        });
        $this->withCacheProfile(function ($log): void {
            $cache = new class {
                public function get(&$entry)
                {
                    throw new RuntimeException('cache read failed');
                }
            };
            $key = check_port_cache_key(6881, '192.0.2.1', ['provider', false], [[], []], 15, ['ipv4' => false, 'ipv6' => true]);
            $this->assertTrue(check_port_cache_begin($cache, 'test.dat', $key, 3600, true) === [null, null], 'a throwing cache operation refuses the cache');
            $this->assertTrue($this->messages(file_get_contents($log)) === ['test.dat cache operation failed (cache read failed); checking without result cache'], 'the failed cache operation keeps its cause');
        });
    }

    public function testDisabledFunctionsBypassStorageWithoutPhpDiagnostics()
    {
        $name = basename($this->cachePath(''));
        // PHP 8 throws on a call to a disabled function; PHP 7.4 returns null.
        $fopen = PHP_VERSION_ID >= 80000
            ? "$name could not initialize result cache (Call to undefined function fopen())"
            : "$name.guard could not be opened";
        foreach ([
            'hash' => ['hash unavailable'],
            'hash,error_log' => [],
            'flock' => ["$name.guard cannot lock: flock unavailable"],
            'fopen' => [$fopen],
            'random_bytes' => ["$name cannot create generation: random_bytes unavailable"],
            'bin2hex' => ["$name cannot create generation: bin2hex unavailable"],
        ] as $disabled => $reasons) {
            $this->withProfile(function ($root) use ($disabled, $reasons): void {
                [$response, $log] = $this->action($root, 'init', [], $disabled);
                $this->assertTrue($response['ipv4_status'] === 2, "$disabled leaves the provider check usable");
                $expected = array_map(function ($reason) {
                    return "$reason; checking without result cache";
                }, $reasons);
                $this->assertTrue($this->messages($log) === $expected, "$disabled has exactly the expected diagnostics");
                $this->assertTrue(strpos($log, 'PHP ') === false, "$disabled emits no PHP diagnostic");
                $this->assertTrue(!file_exists($this->cachePath($root)), "$disabled does not publish cache metadata");
                $this->assertEquals(1, $this->providerCalls($root), "$disabled still invokes the provider");
            });
        }
    }

    public function testResultStoreFailureIsVisibleAndAllowsRetry()
    {
        foreach ([
            'lock' => ['', 'could not store result'],
            'guard' => ['.guard', 'is a directory'],
        ] as $target => [$suffix, $reason]) {
            $this->withProfile(function ($root) use ($target, $suffix, $reason): void {
                [$response, $log] = $this->action($root, 'init', ['BLOCK_RESULT_STORE' => $target]);
                $this->assertTrue($response['ipv4_status'] === 2, "$target publication failure preserves the provider response");
                $this->assertTrue(!array_key_exists('response', $this->readEntry($root)), "$target refused publication leaves no cached response");
                $this->assertTrue(strpos($log, basename($this->cachePath($root)) . $suffix . " $reason; next check will run directly") !== false, "$target publication failure names the cache document and consequence");
                $this->assertTrue(strpos($log, 'checking without result cache') === false, "$target publication failure does not claim the completed check ran uncached");
                rmdir($this->cachePath($root) . '.' . $target);
                $this->action($root);
                $this->assertEquals(2, $this->providerCalls($root), "$target: the next request checks again");
            });
        }
    }

    public function testAnOlderCheckCannotOverwriteANewerRefresh()
    {
        $this->withCacheProfile(function (): void {
            $cache = new rCache();
            mkdir(FileUtil::getSettingsPath() . '/unavailable.dat.guard');
            $key = check_port_cache_key(6881, '192.0.2.1', ['provider', false], [[], []], 15, ['ipv4' => false, 'ipv6' => true]);
            [$missing, $missingToken] = check_port_cache_begin($cache, 'unavailable.dat', $key, 3600, false);
            $this->assertTrue($missing === null && $missingToken === null, 'unavailable guard refuses the check');
            $held = fopen(FileUtil::getSettingsPath() . '/busy.dat.guard', 'c');
            flock($held, LOCK_EX);
            try {
                [$busy, $busyToken] = check_port_cache_begin($cache, 'busy.dat', $key, 3600, false);
                $this->assertTrue($busy === null && $busyToken === null, 'busy guard refuses the check');
            } finally {
                flock($held, LOCK_UN);
                fclose($held);
            }
            [$old, $oldToken] = check_port_cache_begin($cache, 'test.dat', $key, 3600, false);
            [$new, $newToken] = check_port_cache_begin($cache, 'test.dat', $key, 3600, false);
            $this->assertTrue($old === null && $new === null && $oldToken !== $newToken, 'requests have distinct generations');
            $response = [
                'ipv4' => '192.0.2.1', 'ipv4_port' => 6881, 'ipv4_status' => 2,
                'ipv6' => '-', 'ipv6_port' => 6881, 'ipv6_status' => -1,
            ];
            check_port_cache_finish($cache, 'test.dat', $key, $newToken, $response);
            check_port_cache_finish($cache, 'test.dat', $key, $oldToken, ['ipv4' => '192.0.2.9'] + $response);
            $entry = ['__hash__' => 'test.dat'];
            $this->assertTrue($cache->get($entry), 'result is stored');
            $this->assertTrue(($entry['response'] ?? null) === $response, 'older response cannot replace newer');
        });
    }

    public function testIdentityAndAgeGateReuse()
    {
        $now = 1000;
        $key = check_port_cache_key(6881, '192.0.2.1', ['provider', false], [['fallback'], []], 15, ['ipv4' => false, 'ipv6' => true]);
        $response = ['ipv4' => '192.0.2.1', 'ipv4_port' => 6881, 'ipv4_status' => 2,
            'ipv6' => '-', 'ipv6_port' => 6881, 'ipv6_status' => -1];
        $entry = ['key' => $key, 'time' => $now, 'response' => $response];
        $this->assertTrue(check_port_cached_result($entry, $key, $now + 3599, 3600) === $response, 'result is reused until the one-hour boundary');
        $this->assertTrue(check_port_cached_result($entry, $key, $now + 3600, 3600) === null, 'result expires after one hour');
        $unknown = $entry;
        $unknown['response']['ipv6_status'] = 0;
        $unknown['response']['ipv6'] = '2001:db8::1';
        $this->assertTrue(check_port_cached_result($unknown, $key, $now, 3600) === null, 'a mixed result with an unknown family cannot be reused');
        $this->assertTrue(check_port_cached_result($entry, ['other'], $now + 1, 3600) === null, 'different identity misses');
        $this->assertTrue(check_port_cached_result($entry, $key, $now - 1, 3600) === null, 'future entry misses');
        $this->assertTrue(check_port_cached_result([], $key, $now, 3600) === null, 'invalid entry misses');
        $badTime = $entry;
        $badTime['time'] = (string) $now;
        $this->assertTrue(check_port_cached_result($badTime, $key, $now, 3600) === null, 'a time that is not an integer misses');
        $routed = check_port_cache_key(6881, '192.0.2.1', ['provider', 'provider'], [['fallback'], []], 15, ['ipv4' => false, 'ipv6' => false]);
        $this->assertTrue(check_port_cached_result(['key' => $routed] + $entry, $routed, $now, 3600) === null, 'unavailable IPv6 with a route misses');
        $badPort = $entry;
        $badPort['response']['ipv4_port'] = 7000;
        $this->assertTrue(check_port_cached_result($badPort, $key, $now, 3600) === null, 'wrong response port misses');
        $badIp = $entry;
        $badIp['response']['ipv4'] = 'not-an-ip';
        $this->assertTrue(check_port_cached_result($badIp, $key, $now, 3600) === null, 'invalid response IP misses');
        $missingIp = $entry;
        $missingIp['response']['ipv4'] = '-';
        $this->assertTrue(check_port_cached_result($missingIp, $key, $now, 3600) === null, 'confirmed status requires an IP');
        $unexpectedIp = $entry;
        $unexpectedIp['response']['ipv6'] = '2001:db8::1';
        $this->assertTrue(check_port_cached_result($unexpectedIp, $key, $now, 3600) === null, 'unavailable status has no IP');
        $closed = $entry;
        $closed['response']['ipv4_status'] = 1;
        $this->assertTrue(check_port_cached_result($closed, $key, $now, 3600) === null, 'a Closed result is not reused');
        $noResult = $entry;
        $noResult['response']['ipv4_status'] = 0;
        $this->assertTrue(check_port_cached_result($noResult, $key, $now, 3600) === null, 'no confirmed result misses');
        $unavailable = $entry;
        $unavailable['response']['ipv4'] = '-';
        $unavailable['response']['ipv4_status'] = -1;
        $this->assertTrue(check_port_cached_result($unavailable, $key, $now, 3600) === null, 'two unavailable families are not reusable');
        $extra = $entry;
        $extra['response']['extra'] = 'not in the check response';
        $this->assertTrue(check_port_cached_result($extra, $key, $now, 3600) === $response, 'only ordinary response fields are returned');
    }

    private function withProfile($check)
    {
        $root = sys_get_temp_dir() . '/' . uniqid('check-port-cache-', true);
        mkdir($root, 0700);
        try {
            $check($root);
        } finally {
            $this->removeTree($root);
        }
    }

    // Runs $check with rCache in a private profile and error_log() in a private file.
    private function withCacheProfile($check)
    {
        $root = sys_get_temp_dir() . '/check-port-generation-' . getmypid();
        mkdir($root, 0700, true);
        $_ENV['RU_PROFILE_PATH'] = $root;
        require_once(__DIR__ . '/../../php/cache.php');
        $GLOBALS['profilePath'] = $root;
        $GLOBALS['profileMask'] = 0777;
        mkdir($root . '/settings');
        $profile = new ReflectionProperty('FileUtil', 'profilePathInstance');
        if (PHP_VERSION_ID < 80100) {
            $profile->setAccessible(true);
        }
        $profile->setValue(null, null);
        $previousLog = ini_set('error_log', $root . '/error.log');
        try {
            touch($root . '/error.log');
            $check($root . '/error.log');
        } finally {
            ini_set('error_log', $previousLog);
            $this->removeTree($root);
        }
    }

    // The check_port lines of a log, without the time stamp error_log() adds to a file.
    private function messages($log)
    {
        preg_match_all('/check_port: (.*)$/m', $log, $matches);
        return $matches[1];
    }

    private function action($root, $mode = 'init', $env = [], $disabled = '', $login = 'alice', $port = 6882, $ip = '192.0.2.2', $provider = 'a')
    {
        // php-test.sh directs child diagnostics to a file shared by this test.
        // Inspect only what this child adds and leave the file for the runner.
        $logPath = (string) getenv('PHP_TEST_ERROR_LOG');
        $offset = 0;
        if ($logPath !== '') {
            clearstatcache(true, $logPath);
            $offset = is_file($logPath) ? (int) filesize($logPath) : 0;
        }
        $run = PhpProcess::run(array_merge(PhpProcess::sameIni(), [
            '-d', 'disable_functions=' . $disabled, __DIR__ . '/CheckPortCacheActionFixture.php',
            $root, $login, $mode, (string) $port, $ip, $provider,
        ]), ['timeout' => 10, 'env' => $env + ['FALLBACK_PORT' => (string) $port, 'FALLBACK_IP' => $ip]]);
        $this->assertTrue($run['code'] === 0, "$mode child exits successfully: " . $run['err']);
        $response = json_decode($run['out'], true);
        if (!is_array($response)) {
            throw new RuntimeException("$mode child returned no port status");
        }
        $log = $run['err'];
        if ($logPath !== '' && is_file($logPath)) {
            $log .= file_get_contents($logPath, false, null, $offset);
        }
        return [$response, $log];
    }

    private function cachePath($root, $login = 'alice')
    {
        return $root . '/settings/check-port-' . hash('sha256', $login) . '.dat';
    }

    private function readEntry($root)
    {
        return unserialize(file_get_contents($this->cachePath($root)), ['allowed_classes' => false]);
    }

    private function providerCalls($root)
    {
        $path = $root . '/calls';
        return is_file($path) ? strlen(file_get_contents($path)) : 0;
    }

    private function removeTree($path)
    {
        if (!is_dir($path)) {
            @unlink($path);
            return;
        }
        foreach (array_diff(scandir($path), ['.', '..']) as $name) {
            $this->removeTree($path . '/' . $name);
        }
        rmdir($path);
    }
}

<?php

function check_port_log($message)
{
    if (function_exists('error_log')) {
        @error_log('check_port: ' . $message);
    }
}

// A cached rTorrentSettings object can predate a change made by another client.
function check_port_live_settings()
{
    $request = new rXMLRPCRequest([new rXMLRPCCommand("network.listen.port"), new rXMLRPCCommand("get_ip")]);
    $request->important = false;
    if (!$request->success()) {
        $reason = $request->transportFailure ?? 'RPC fault';
    } elseif (count($request->val) !== 2) {
        $reason = 'unexpected RPC response';
    } else {
        $port = filter_var($request->val[0], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port !== false) {
            return [$port, rXMLRPCRequest::unescapeValue($request->val[1])];
        }
        $reason = 'invalid listen port';
    }
    check_port_log("live settings unavailable ($reason)");
    return null;
}

// $unavailable names the families this server cannot check: ['ipv4' => bool, 'ipv6' => bool].
function check_port_cache_key($port, $ip, $providers, $failovers, $timeout, $unavailable)
{
    return ['port' => (int) $port, 'ip' => $ip, 'providers' => $providers, 'failovers' => $failovers,
        'timeout' => $timeout, 'unavailable' => $unavailable];
}

function check_port_cached_result($entry, $key, $now, $ttl)
{
    if (!is_array($entry) || !isset($entry['key'], $entry['time'], $entry['response'])
        || $entry['key'] !== $key || !is_int($entry['time'])
        || $entry['time'] > $now || $now - $entry['time'] >= $ttl) {
        return null;
    }
    return check_port_cache_response($entry['response'], $key);
}

// Only Open is reused: a Closed port is checked again on every page initialization.
// Unavailable is a result only for a family this server cannot check; after a failed address lookup it is not.
function check_port_cache_response($response, $key)
{
    $result = [];
    foreach (['ipv4' => FILTER_FLAG_IPV4, 'ipv6' => FILTER_FLAG_IPV6] as $version => $flag) {
        $ip = $response[$version] ?? null;
        $status = $response[$version . '_status'] ?? null;
        if (($response[$version . '_port'] ?? null) !== $key['port']
            || !in_array($status, [-1, 2], true)
            || ($status === -1
                ? $ip !== '-' || !$key['unavailable'][$version]
                : filter_var($ip, FILTER_VALIDATE_IP, $flag) === false)) {
            return null;
        }
        $result[$version] = $ip;
        $result[$version . '_port'] = $key['port'];
        $result[$version . '_status'] = $status;
    }
    return ($result['ipv4_status'] > 0 || $result['ipv6_status'] > 0) ? $result : null;
}

function check_port_cache_unavailable($name, $reason, $consequence = 'checking without result cache')
{
    check_port_log("$name $reason; $consequence");
}

// The guard only covers cache metadata, never the external checks.
function check_port_cache_locked($name, $callback, $consequence = 'checking without result cache')
{
    global $profileMask;
    $guard = $name . '.guard';
    if (!function_exists('flock')) {
        check_port_cache_unavailable($guard, 'cannot lock: flock unavailable', $consequence);
        return null;
    }
    $path = FileUtil::getSettingsPath() . '/' . $guard;
    $handle = @fopen($path, 'c');
    if (!is_resource($handle)) {
        check_port_cache_unavailable($guard, is_dir($path) ? 'is a directory' : 'could not be opened', $consequence);
        return null;
    }
    @chmod($path, $profileMask & 0666);
    try {
        if (!rCache::flock($handle)) {
            check_port_cache_unavailable($guard, 'lock busy', $consequence);
            return null;
        }
        return $callback();
    } catch (Throwable $error) {
        check_port_cache_unavailable($name, 'cache operation failed (' . $error->getMessage() . ')', $consequence);
        return null;
    } finally {
        fclose($handle);
    }
}

function check_port_cache_begin($cache, $name, $key, $ttl, $reuse)
{
    $result = check_port_cache_locked($name, function () use ($cache, $name, $key, $ttl, $reuse) {
        $entry = ['__hash__' => $name];
        if ($reuse && $cache->get($entry)) {
            $response = check_port_cached_result($entry, $key, time(), $ttl);
            if ($response !== null) {
                return [$response, null];
            }
        }
        if (!function_exists('random_bytes') || !function_exists('bin2hex')) {
            $missing = !function_exists('random_bytes') ? 'random_bytes' : 'bin2hex';
            check_port_cache_unavailable($name, "cannot create generation: $missing unavailable");
            return [null, null];
        }
        $token = bin2hex(random_bytes(16));
        if (!$cache->set(['__hash__' => $name, 'generation' => $token])) {
            $path = FileUtil::getSettingsPath() . '/' . $name;
            // An older result must not be served after a refresh that could not record itself.
            if (is_file($path)) {
                @unlink($path);
            }
            check_port_cache_unavailable($name, is_dir($path) ? 'is a directory' : 'could not store generation');
            return [null, null];
        }
        return [null, $token];
    });
    return $result ?? [null, null];
}

function check_port_cache_finish($cache, $name, $key, $token, $response)
{
    $response = check_port_cache_response($response, $key);
    if ($response === null) {
        return;
    }
    $consequence = 'next check will run directly';
    check_port_cache_locked($name, function () use ($cache, $name, $key, $token, $response, $consequence): void {
        $entry = ['__hash__' => $name];
        if ($cache->get($entry) && ($entry['generation'] ?? null) === $token) {
            if (!$cache->set(['__hash__' => $name, 'generation' => $token,
                'key' => $key, 'time' => time(), 'response' => $response])) {
                check_port_cache_unavailable($name, 'could not store result', $consequence);
            }
        }
    }, $consequence);
}

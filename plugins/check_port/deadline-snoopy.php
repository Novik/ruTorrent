<?php

// The focused provider tests substitute the transport, keeping this deadline implementation.
if (!class_exists('Snoopy', false)) {
    require_once(dirname(__FILE__) . '/../../php/Snoopy.class.inc');
}

function check_port_now()
{
    if (function_exists('hrtime')) {
        $time = hrtime();
        if ($time !== false) {
            return (float) $time[0] + $time[1] / 1000000000.0;
        }
    }
    return microtime(true);
}

// Connecting a UDP socket only looks up a route; nothing is sent.
// Without stream_socket_client() the route is unknown and assumed to exist.
function check_port_has_ipv6_route()
{
    if (!function_exists('stream_socket_client')) {
        return true;
    }
    $socket = @stream_socket_client('udp://[2001:db8::1]:9');
    if ($socket === false) {
        return false;
    }
    fclose($socket);
    return true;
}

// Snoopy follows redirects by calling fetch again. Every hop shares the same deadline.
class CheckPortSnoopy extends Snoopy
{
    private const DEADLINE_EXPIRED = 'port-check-deadline-expired';
    private const HTTPS_REQUIRED = 'port-check-https-required';
    // As in rSCGITransport::MAX_TRANSFER_TIMEOUT, keep seconds within signed 32-bit milliseconds.
    private const MAX_TIMEOUT = 2147483;

    private $deadline;
    private $maxTimeout;

    public function __construct($deadline, $maxTimeout = self::MAX_TIMEOUT)
    {
        parent::__construct();
        $this->proxy_host = '';
        $this->deadline = $deadline;
        $this->maxTimeout = min($maxTimeout, self::MAX_TIMEOUT);
    }

    public function fetch($URI, $method = 'GET', $content_type = '', $body = '')
    {
        if (!$this->prepareRequest($URI)) {
            return false;
        }
        return parent::fetch($URI, $method, $content_type, $body);
    }

    public function _httpsrequest($url, $content_type = '', $body = '', $http_method = 'GET')
    {
        if (!$this->prepareRequest($url)) {
            return false;
        }
        return parent::_httpsrequest($url, $content_type, $body, $http_method);
    }

    private function prepareRequest($URI)
    {
        $remaining = $this->deadline - check_port_now();
        if ($remaining < 1) {
            return $this->refuseRequest(self::DEADLINE_EXPIRED);
        }
        if (strtolower((string) parse_url($URI, PHP_URL_SCHEME)) !== 'https') {
            return $this->refuseRequest(self::HTTPS_REQUIRED);
        }
        $this->read_timeout = (int) min($this->maxTimeout, floor($remaining));
        return true;
    }
}

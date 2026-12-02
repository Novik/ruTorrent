<?php

// Configuration for the check_port plugin

$useWebsiteIPv4 = "yougetsignal";	// Valid choices:
// false - disable IPv4 port check
// "yougetsignal" - use https://www.yougetsignal.com/tools/open-ports/
// "portchecker" - use https://portchecker.co/

$useWebsiteIPv6 = "portchecker";	// Valid choices:
// "portchecker" - use https://portchecker.co/ (Known to work for IPv6)
// Note: yougetsignal does not appear to support IPv6 checks

// Shared timeout in seconds for IP detection and provider HTTPS requests across IPv4 and IPv6.
// While IPv6 is still to be checked, a single IPv4 request waits at most half of it.
// Synchronous Snoopy hooks and preliminary DNS with private-network blocking can exceed it.
$checkPortTimeout = 15;

// Reuse an Open result on page initialization for this many seconds.
// Closed and unknown results are always checked again.
// Set this to 0 to disable reading and writing the result cache.
$checkPortCacheTTL = 3600;

// Providers tried in order when the primary provider
// cannot return a definitive result.
//
// Valid providers:
//   yougetsignal
//   portchecker
//   globalping
$failoverProvidersIPv4 = [
    "portchecker",
    "globalping",
];

$failoverProvidersIPv6 = [
    "globalping",
];

// Globalping's unauthenticated API is rate-limited per source IP.
// If enabled as a provider, use it with an appropriate fallback chain.

<?php

require_once(__DIR__ . '/../../php/util.php');
require_once(__DIR__ . '/../../php/Snoopy.class.inc');

// What Snoopy::isPublicAddress() says must not depend on the PHP version:
// FILTER_FLAG_NO_PRIV_RANGE and FILTER_FLAG_NO_RES_RANGE cover different
// ranges on 7.4, 8.1 and 8.4, and a guard built on them alone lets a host
// whose AAAA record is ::ffff:127.0.0.1 through on the older ones.
$cases = [
    // IPv4
    '127.0.0.1' => false, '127.255.255.254' => false, '0.0.0.0' => false, '0.1.2.3' => false,
    '10.0.0.1' => false, '172.16.0.1' => false, '172.31.255.255' => false, '192.168.1.1' => false,
    '169.254.169.254' => false, '100.64.0.1' => false, '100.127.255.255' => false,
    '192.0.0.1' => false, '192.0.2.1' => false, '198.18.0.1' => false, '198.51.100.1' => false,
    '203.0.113.1' => false, '192.88.99.1' => false, '224.0.0.1' => false, '239.255.255.250' => false,
    '240.0.0.1' => false, '255.255.255.255' => false,
    '8.8.8.8' => true, '93.184.216.34' => true, '100.63.255.255' => true, '100.128.0.1' => true,
    '172.15.255.255' => true, '172.32.0.1' => true, '1.1.1.1' => true,
    // IPv6
    '::' => false, '::1' => false, 'fc00::1' => false, 'fd12:3456::1' => false, 'fe80::1' => false,
    'fec0::1' => false, 'ff02::1' => false, 'ff0e::1' => false, '100::1' => false,
    '2001:db8::1' => false, '2001::1' => false, '2002:7f00:1::1' => false, '3fff::1' => false,
    '::ffff:127.0.0.1' => false, '::ffff:10.0.0.1' => false, '::ffff:169.254.169.254' => false,
    '::127.0.0.1' => false, '64:ff9b::7f00:1' => false, '64:ff9b::a9fe:a9fe' => false,
    '64:ff9b:1::1' => false, '[::1]' => false,
    '2606:4700:4700::1111' => true, '2a00:1450:4001::1' => true, '::ffff:8.8.8.8' => true,
    '64:ff9b::808:808' => true, '[2606:4700:4700::1111]' => true,
    // Not addresses at all
    '' => false, 'localhost' => false, '127.1' => false, '8.8.8.8.' => false,
];
$failures = 0;
$count = 0;
foreach ($cases as $address => $public) {
    $count++;
    $address = (string) $address;
    $got = Snoopy::isPublicAddress($address);
    $name = ($address === '' ? '(empty)' : $address) . ' is ' . ($public ? 'public' : 'not public');
    if ($got === $public) {
        echo 'ok - ', $name, "\n";
    } else {
        $failures++;
        echo 'not ok - ', $name, ': got ', var_export($got, true), "\n";
    }
}
echo $count, ' tests, ', $failures, " failures\n";
exit($failures ? 1 : 0);

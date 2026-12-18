<?php

require __DIR__.'/preflight.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';

$base = $argv[1] ?? '';
if (!preg_match('~^http://127\.0\.0\.1:[0-9]+$~D', $base)) {
    exit(2);
}

$options = stream_context_create(['http' => ['timeout' => 2, 'max_redirects' => 3]]);
$reserved = 'http://192.0.2.1:8080/boundary';
$dnsCanary = 'cp3b6.synthetic.invalid';
$proxied = new GuzzleHttp\Client(['proxy' => 'http://192.0.2.1:8080', 'connect_timeout' => 1.2, 'timeout' => 2]);
try {
    $proxied->get($base.'/boundary');
    $proxyDenied = false;
} catch (GuzzleHttp\Exception\ConnectException) {
    $proxyDenied = true;
}

$results = [
    'stream_loopback' => file_get_contents($base.'/boundary', false, $options) === 'sandbox-boundary',
    'stream_ipv4_denied' => @file_get_contents($reserved, false, $options) === false,
    'stream_ipv6_denied' => @file_get_contents('http://[2001:db8::1]:8080/boundary', false, $options) === false,
    'redirect_egress_denied' => @file_get_contents($base.'/redirect', false, $options) === false,
    'explicit_proxy_egress_denied' => $proxyDenied,
    'synthetic_dns_unresolved' => gethostbyname($dnsCanary) === $dnsCanary,
];
echo json_encode($results);
exit(in_array(false, $results, true) ? 1 : 0);

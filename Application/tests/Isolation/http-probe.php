<?php

require __DIR__.'/preflight.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';

$loopback = $argv[1] ?? '';
if (!preg_match('~^http://127\.0\.0\.1:[0-9]+/boundary$~D', $loopback)) {
    exit(2);
}

$remote = 'http://192.0.2.1:9/boundary';
$curl = static function (string $url): array {
    $handle = curl_init($url);
    curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 1200, CURLOPT_TIMEOUT_MS => 1800]);
    $body = curl_exec($handle);

    return [$body, curl_errno($handle)];
};
$guzzle = new GuzzleHttp\Client(['connect_timeout' => 1.2, 'timeout' => 1.8]);
[$body, $localError] = $curl($loopback);
[$outsideBody, $outsideError] = $curl($remote);
$guzzleLocal = (string) $guzzle->get($loopback)->getBody() === 'sandbox-boundary';
try {
    $guzzle->get($remote);
    $guzzleDenied = false;
} catch (GuzzleHttp\Exception\ConnectException $exception) {
    $guzzleDenied = in_array($exception->getHandlerContext()['errno'] ?? null, [7, 28], true);
}

$results = [
    'curl_loopback' => $body === 'sandbox-boundary' && $localError === 0,
    'curl_egress_denied' => $outsideBody === false && in_array($outsideError, [7, 28], true),
    'guzzle_loopback' => $guzzleLocal,
    'guzzle_egress_denied' => $guzzleDenied,
];
echo json_encode($results);
exit(in_array(false, $results, true) ? 1 : 0);

<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$id = 3;
$apiKey = App\Models\ExchangeApiKey::find($id);

if (!$apiKey) {
    die("API Key with ID $id not found.\n");
}

echo "Testing API Key ID: $id (" . $apiKey->name . ")\n";

function testBinanceAuth($baseUrl, $key, $secret) {
    echo "Testing against: $baseUrl\n";
    
    $timestamp = round(microtime(true) * 1000);
    $params = [
        'timestamp' => $timestamp,
        'recvWindow' => 10000,
    ];

    ksort($params);
    $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $signature = hash_hmac('sha256', $query, $secret);
    $params['signature'] = $signature;

    $url = rtrim($baseUrl, '/') . '/api/v3/account?' . http_build_query($params);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-MBX-APIKEY: ' . $key,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    echo "HTTP Code: $httpCode\n";
    echo "Response: " . substr($response, 0, 200) . "...\n";
    
    $data = json_decode($response, true);
    if ($data && isset($data['code'])) {
        echo "Error: [" . $data['code'] . "] " . $data['msg'] . "\n";
    } elseif ($httpCode === 200) {
        echo "SUCCESS!\n";
    }
    echo "------------------------------------\n";
}

echo "Test 1: Testnet\n";
testBinanceAuth('https://testnet.binance.vision', $apiKey->key, $apiKey->secret);

echo "\nTest 2: Live\n";
testBinanceAuth('https://api.binance.com', $apiKey->key, $apiKey->secret);

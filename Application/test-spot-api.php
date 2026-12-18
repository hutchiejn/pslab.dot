<?php

require __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Get the API key from database
$targetId = $argv[1] ?? 1;
$apiKey = DB::table('exchange_api_keys')->where('id', $targetId)->first();

echo "Testing Binance Spot API Connection\n";
echo "====================================\n\n";

echo "API Key ID: " . $apiKey->id . "\n";
echo "Name: " . $apiKey->name . "\n";
echo "Is Live: " . ($apiKey->is_live ? 'Yes (Live)' : 'No (Testnet)') . "\n";
echo "Exchange ID: " . $apiKey->exchange_id . "\n";
echo "Key: " . substr($apiKey->key, 0, 10) . "...\n\n";

// Determine base URL
$baseUrl = $apiKey->is_live ? 'https://api.binance.com' : 'https://testnet.binance.vision';
echo "Base URL: " . $baseUrl . "\n\n";

// Test 1: Public endpoint (no auth)
echo "Test 1: Public Endpoint (/api/v3/ping)\n";
echo "----------------------------------------\n";

$ch = curl_init($baseUrl . '/api/v3/ping');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: " . $httpCode . "\n";
echo "Response: " . $response . "\n\n";

// Test 2: Account endpoint (with auth)
echo "Test 2: Account Endpoint (/api/v3/account)\n";
echo "-------------------------------------------\n";

$timestamp = round(microtime(true) * 1000);
$params = [
    'timestamp' => $timestamp,
    'recvWindow' => 5000,
];

ksort($params);
$query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
$signature = hash_hmac('sha256', $query, $apiKey->secret);
$params['signature'] = $signature;

$url = $baseUrl . '/api/v3/account?' . http_build_query($params);

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'X-MBX-APIKEY: ' . $apiKey->key,
]);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

echo "HTTP Code: " . $httpCode . "\n";
if ($error) {
    echo "cURL Error: " . $error . "\n";
}
echo "Response: " . $response . "\n\n";

// Decode and show error details
$data = json_decode($response, true);
if ($data && isset($data['code'])) {
    echo "Error Code: " . $data['code'] . "\n";
    echo "Error Message: " . $data['msg'] . "\n\n";
}

// Test 3: Try with different timestamp
if ($httpCode !== 200) {
    echo "Test 3: Retry with server time\n";
    echo "--------------------------------\n";
    
    // Get server time first
    $ch = curl_init($baseUrl . '/api/v3/time');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $timeResponse = curl_exec($ch);
    curl_close($ch);
    
    $timeData = json_decode($timeResponse, true);
    $serverTime = $timeData['serverTime'] ?? $timestamp;
    
    echo "Server Time: " . $serverTime . "\n";
    echo "Local Time: " . $timestamp . "\n";
    echo "Difference: " . ($serverTime - $timestamp) . " ms\n\n";
    
    $params = [
        'timestamp' => $serverTime,
        'recvWindow' => 60000,
    ];
    
    ksort($params);
    $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $signature = hash_hmac('sha256', $query, $apiKey->secret);
    $params['signature'] = $signature;
    
    $url = $baseUrl . '/api/v3/account?' . http_build_query($params);
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-MBX-APIKEY: ' . $apiKey->key,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    echo "HTTP Code: " . $httpCode . "\n";
    echo "Response: " . substr($response, 0, 500) . "\n\n";
}

echo "====================================\n";
echo "Test Complete\n";

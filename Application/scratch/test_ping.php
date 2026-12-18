<?php

function testPing($url) {
    echo "Ping $url\n";
    $ch = curl_init($url . '/api/v3/ping');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    echo "HTTP $httpCode: $response\n\n";
}

testPing('https://testnet.binance.vision');
testPing('https://api.binance.com');
testPing('https://api1.binance.com');
testPing('https://api2.binance.com');
testPing('https://api3.binance.com');

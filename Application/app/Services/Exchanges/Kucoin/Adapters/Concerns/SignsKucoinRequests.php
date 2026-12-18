<?php

namespace App\Services\Exchanges\Kucoin\Adapters\Concerns;

use App\Models\ExchangeApiKey;

trait SignsKucoinRequests
{
    protected function kucoinTimestampMs(?int $timestamp = null): string
    {
        $timestamp = $timestamp ?? (int) round(microtime(true) * 1000);

        return (string) $timestamp;
    }

    protected function kucoinSignature(string $secret, string $prehash): string
    {
        return base64_encode(hash_hmac('sha256', $prehash, $secret, true));
    }

    protected function kucoinPassphraseHeader(string $secret, string $passphrase): string
    {
        return base64_encode(hash_hmac('sha256', $passphrase, $secret, true));
    }

    protected function kucoinSignedHeaders(
        ExchangeApiKey $account,
        string $method,
        string $endpoint,
        string $body = '',
        ?int $timestamp = null
    ): array {
        $apiKey = trim((string) $account->key);
        $apiSecret = trim((string) $account->secret);
        $passphrase = trim((string) ($account->passphrase ?? ''));

        $timestamp = $this->kucoinTimestampMs($timestamp);
        $method = strtoupper(trim($method));
        $endpoint = '/' . ltrim(trim($endpoint), '/');
        $body = (string) $body;

        $prehash = $timestamp . $method . $endpoint . $body;

        return [
            'KC-API-KEY' => $apiKey,
            'KC-API-SIGN' => $this->kucoinSignature($apiSecret, $prehash),
            'KC-API-TIMESTAMP' => $timestamp,
            'KC-API-PASSPHRASE' => $this->kucoinPassphraseHeader($apiSecret, $passphrase),
            'KC-API-KEY-VERSION' => '3',
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
    }

    protected function canonicalJson(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);

        return $json === false ? '' : $json;
    }

    protected function queryString(array $params): string
    {
        if ($params === []) {
            return '';
        }

        return http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}


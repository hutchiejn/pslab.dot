<?php

namespace App\Services\Exchanges\Okx\Adapters\Concerns;

use App\Models\ExchangeApiKey;
use DateTimeImmutable;
use DateTimeZone;

trait SignsOkxRequests
{
    protected function okxTimestamp(?DateTimeImmutable $now = null): string
    {
        $now = $now ?: new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return $now->format('Y-m-d\\TH:i:s.v\\Z');
    }

    protected function okxSignature(string $secret, string $prehash): string
    {
        return base64_encode(hash_hmac('sha256', $prehash, $secret, true));
    }

    protected function canonicalJson(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);

        return $json === false ? '' : $json;
    }

    protected function sortedParams(array $params): array
    {
        ksort($params);

        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $params[$key] = $this->sortedParams($value);
            }
        }

        return $params;
    }

    protected function queryString(array $params): string
    {
        if ($params === []) {
            return '';
        }

        return http_build_query($this->sortedParams($params), '', '&', PHP_QUERY_RFC3986);
    }

    protected function okxSignedHeaders(
        ExchangeApiKey $account,
        string $method,
        string $requestPath,
        string $body = ''
    ): array {
        $apiKey = trim((string) $account->key);
        $apiSecret = trim((string) $account->secret);
        $passphrase = trim((string) ($account->passphrase ?? ''));
        $timestamp = $this->okxTimestamp();
        $method = strtoupper(trim($method));
        $requestPath = '/' . ltrim(trim($requestPath), '/');
        $prehash = $timestamp . $method . $requestPath . (string) $body;

        $headers = [
            'OK-ACCESS-KEY' => $apiKey,
            'OK-ACCESS-SIGN' => $this->okxSignature($apiSecret, $prehash),
            'OK-ACCESS-TIMESTAMP' => $timestamp,
            'OK-ACCESS-PASSPHRASE' => $passphrase,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        if (!$account->is_live) {
            // OKX demo trading requires this header even when using demo API credentials.
            $headers['x-simulated-trading'] = '1';
        }

        return $headers;
    }
}


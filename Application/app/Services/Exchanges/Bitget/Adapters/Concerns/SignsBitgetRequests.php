<?php

namespace App\Services\Exchanges\Bitget\Adapters\Concerns;

use App\Models\ExchangeApiKey;

trait SignsBitgetRequests
{
    protected function bitgetTimestampMs(?int $timestamp = null): string
    {
        $timestamp = $timestamp ?? (int) round(microtime(true) * 1000);

        return (string) $timestamp;
    }

    protected function bitgetSignature(string $secret, string $prehash): string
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

    protected function bitgetSignedHeaders(
        ExchangeApiKey $account,
        string $method,
        string $requestPath,
        string $body = '',
        ?int $timestamp = null
    ): array {
        $apiKey = trim((string) $account->key);
        $apiSecret = trim((string) $account->secret);
        $passphrase = trim((string) ($account->passphrase ?? ''));

        $timestamp = $this->bitgetTimestampMs($timestamp);
        $method = strtoupper(trim($method));
        $requestPath = '/' . ltrim(trim($requestPath), '/');
        $body = (string) $body;

        $prehash = $timestamp . $method . $requestPath . $body;

        return [
            'ACCESS-KEY' => $apiKey,
            'ACCESS-SIGN' => $this->bitgetSignature($apiSecret, $prehash),
            'ACCESS-TIMESTAMP' => $timestamp,
            'ACCESS-PASSPHRASE' => $passphrase,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'locale' => 'en-US',
        ];
    }

    protected function stepSizeForPrecision(int $precision): string
    {
        if ($precision <= 0) {
            return '1';
        }

        return '0.' . str_repeat('0', max(0, $precision - 1)) . '1';
    }
}


<?php

namespace App\Services\Exchanges\Support;

use DomainException;

/**
 * TESTNET-only, side-effect-free signing of an exact native order draft.
 * A signed request is NOT execution authorization. Never log its headers.
 * Future transport MUST commit the irreversible dispatch fence before POST.
 */
final class ManualCoinOneShotSignedRequestFactory
{
    public const SUBMISSION_ENABLED = false;

    private const HOSTS = [
        'binance_futures' => ['testnet.binancefuture.com', 'demo-fapi.binance.com'],
        'bybit_futures' => ['api-testnet.bybit.com', 'api-demo.bybit.com'],
        'bitget_futures' => ['api.bitget.com'],
        'okx_futures' => ['openapi.okx.com', 'us.okx.com', 'eea.okx.com'],
        'kucoin_futures' => ['api-sandbox-futures.kucoin.com'],
    ];
    private const PATHS = [
        'binance_futures' => '/fapi/v1/order',
        'bybit_futures' => '/v5/order/create',
        'bitget_futures' => '/api/v2/mix/order/place-order',
        'okx_futures' => '/api/v5/trade/order',
        'kucoin_futures' => '/api/v1/orders',
    ];

    /**
     * @param array<string,mixed> $draft Output of BotManualCoinNativeOrderPayloadCompiler::compile.
     * @return array{method:string,url:string,headers:array<string,string>,body:string,verify_tls:bool,allow_redirects:bool,automatic_retry:bool,submission_enabled:bool}
     */
    public function sign(
        array $draft,
        string $baseUrl,
        string $apiKey,
        string $secret,
        ?string $passphrase,
        string $timestampMs,
        ?string $timestampIso = null
    ): array {
        $driver = $draft['driver'] ?? null;
        if (!is_string($driver) || !isset(self::HOSTS[$driver])) {
            throw new DomainException('Unsupported Futures TESTNET venue.');
        }
        ManualCoinDemoEndpointPolicy::requireExactHttpsHost($baseUrl, self::HOSTS[$driver], $driver);
        $operation = $draft['operation'] ?? 'market';
        $path = match ($operation) {
            'protection' => match ($driver) {
                'binance_futures' => '/fapi/v1/algoOrder',
                'okx_futures' => '/api/v5/trade/order-algo',
                'bitget_futures' => '/api/v2/mix/order/place-tpsl-order',
                default => throw new DomainException('Unsupported native protection endpoint.'),
            },
            'cancel_protection' => match ($driver) {
                'bybit_futures' => '/v5/order/cancel',
                'binance_futures' => '/fapi/v1/algoOrder',
                'okx_futures' => '/api/v5/trade/cancel-algos',
                'bitget_futures' => '/api/v2/mix/order/cancel-plan-order',
                default => throw new DomainException('Unsupported native protective cancellation endpoint.'),
            },
            'market' => self::PATHS[$driver],
            'cancel_protection_child' => match ($driver) {
                'binance_futures' => '/fapi/v1/order', 'bitget_futures' => '/api/v2/mix/order/cancel-order', 'okx_futures' => '/api/v5/trade/cancel-order',
                default => throw new DomainException('Unsupported protective child cancellation.'),
            },
            'cancel_protection_children' => $driver === 'okx_futures' ? '/api/v5/trade/cancel-batch-orders'
                : throw new DomainException('Only bounded OKX protective children support aggregate cancellation.'),
            default => throw new DomainException('Unsupported native operation.'),
        };
        $method = in_array($operation, ['cancel_protection', 'cancel_protection_child'], true) && $driver === 'binance_futures' ? 'DELETE' : 'POST';
        if (($draft['path'] ?? null) !== $path || ($draft['method'] ?? null) !== $method
            || ($draft['submission_enabled'] ?? null) !== false
            || ($draft['quantity_source_verified'] ?? null) !== false
            || ($draft['account_certified'] ?? null) !== false
            || ($draft['position_accounted'] ?? null) !== false
            || !is_array($draft['body'] ?? null)
            || !(in_array($operation, ['cancel_protection', 'cancel_protection_children'], true) && $driver === 'okx_futures'
                ? array_is_list($draft['body']) && count($draft['body']) >= 1 && count($draft['body']) <= ($operation === 'cancel_protection' ? 1 : 20)
                    && count(array_filter($draft['body'], fn ($row) => is_array($row) && $this->isListFree($row))) === count($draft['body'])
                : $this->isListFree($draft['body']))) {
            throw new DomainException('Native draft does not have the expected offline-only identity and method.');
        }
        $payload = $draft['body'];
        $digest = hash('sha256', json_encode([$driver, $path, $payload], JSON_THROW_ON_ERROR));
        if (!is_string($draft['payload_digest'] ?? null)
            || !hash_equals($digest, $draft['payload_digest'])) {
            throw new DomainException('Native order draft was altered since compilation.');
        }
        if (!preg_match('/^[1-9][0-9]{12}$/D', $timestampMs)
            || $apiKey === '' || $secret === '' || $apiKey === 'INVALID_PAYLOAD'
            || $secret === 'INVALID_PAYLOAD') {
            throw new DomainException('Invalid signing identity or millisecond timestamp.');
        }
        if (in_array($driver, ['bitget_futures', 'okx_futures', 'kucoin_futures'], true)
            && (!$passphrase || $passphrase === 'INVALID_PAYLOAD')) {
            throw new DomainException('Venue requires a valid API passphrase.');
        }
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $headers = ['Accept' => 'application/json'];
        $body = $json;
        if ($driver === 'binance_futures') {
            // Form-urlencoded Binance signed POST, not a JSON order payload.
            $params = $payload;
            $params['recvWindow'] = 5000;
            $params['timestamp'] = $timestampMs;
            $body = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
            $body .= '&signature=' . hash_hmac('sha256', $body, $secret);
            $headers += ['X-MBX-APIKEY' => $apiKey, 'Content-Type' => 'application/x-www-form-urlencoded'];
        } elseif ($driver === 'bybit_futures') {
            $headers += [
                'Content-Type' => 'application/json',
                'X-BAPI-API-KEY' => $apiKey,
                'X-BAPI-TIMESTAMP' => $timestampMs,
                'X-BAPI-RECV-WINDOW' => '5000',
                'X-BAPI-SIGN-TYPE' => '2',
                'X-BAPI-SIGN' => hash_hmac('sha256', $timestampMs . $apiKey . '5000' . $body, $secret),
            ];
        } elseif ($driver === 'bitget_futures') {
            $headers += [
                'Content-Type' => 'application/json',
                'ACCESS-KEY' => $apiKey,
                'ACCESS-TIMESTAMP' => $timestampMs,
                'ACCESS-PASSPHRASE' => (string) $passphrase,
                'ACCESS-SIGN' => base64_encode(hash_hmac('sha256', $timestampMs . 'POST' . $path . $body, $secret, true)),
                'paptrading' => '1',
            ];
        } elseif ($driver === 'okx_futures') {
            if (!is_string($timestampIso)
                || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/D', $timestampIso)) {
                throw new DomainException('OKX signing requires a precise UTC ISO timestamp.');
            }
            $headers += [
                'Content-Type' => 'application/json',
                'OK-ACCESS-KEY' => $apiKey,
                'OK-ACCESS-PASSPHRASE' => (string) $passphrase,
                'OK-ACCESS-TIMESTAMP' => $timestampIso,
                'OK-ACCESS-SIGN' => base64_encode(hash_hmac('sha256', $timestampIso . 'POST' . $path . $body, $secret, true)),
                'x-simulated-trading' => '1',
            ];
        } else {
            $headers += [
                'Content-Type' => 'application/json',
                'KC-API-KEY' => $apiKey,
                'KC-API-TIMESTAMP' => $timestampMs,
                'KC-API-KEY-VERSION' => '2',
                'KC-API-SIGN' => base64_encode(hash_hmac('sha256', $timestampMs . 'POST' . $path . $body, $secret, true)),
                'KC-API-PASSPHRASE' => base64_encode(hash_hmac('sha256', (string) $passphrase, $secret, true)),
            ];
        }
        return [
            'method' => $method,
            'url' => rtrim($baseUrl, '/') . $path,
            'headers' => $headers,
            'body' => $body,
            'verify_tls' => true,
            'allow_redirects' => false,
            'automatic_retry' => false,
            'submission_enabled' => false,
            'operation' => $draft['operation'] ?? 'market',
        ];
    }

    private function isListFree(array $data): bool
    {
        foreach (array_keys($data) as $key) {
            if (!is_string($key) || $key === '') {
                return false;
            }
        }
        return $data !== [];
    }
}

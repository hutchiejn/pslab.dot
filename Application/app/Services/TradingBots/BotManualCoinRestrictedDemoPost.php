<?php

namespace App\Services\TradingBots;

use App\Services\Exchanges\Support\ManualCoinDemoEndpointPolicy;
use App\Services\Exchanges\Support\ManualCoinDemoOrderAcknowledgement;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use LogicException;
use Psr\Http\Message\ResponseInterface;

/**
 * Unscoped signed arrays remain blocked. The separate certified DEMO path
 * requires an allow-listed owner/account and two committed, irreversible claims.
 * Mock rehearsal remains test-only; no scheduler or worker initiates orders.
 */
final class BotManualCoinRestrictedDemoPost
{
    public const SUBMISSION_ENABLED = false;

    private const ENDPOINTS = [
        'binance_futures' => ['testnet.binancefuture.com', 'demo-fapi.binance.com', '/fapi/v1/order'],
        'bybit_futures' => ['api-testnet.bybit.com', 'api-demo.bybit.com', '/v5/order/create'],
        'bitget_futures' => ['api.bitget.com', null, '/api/v2/mix/order/place-order'],
        'okx_futures' => ['openapi.okx.com', 'us.okx.com', '/api/v5/trade/order'],
        'kucoin_futures' => ['api-sandbox-futures.kucoin.com', null, '/api/v1/orders'],
    ];

    public function __construct(private ManualCoinDemoOrderAcknowledgement $acknowledgements) {}

    /**
     * A signed draft or HTTP acknowledgement is NOT permission to place an order.
     * Even DEMO cannot run until exchange-authenticated certification and the
     * authoritative fill-booking lifecycle are ready.
     */
    public function submit(array $signedRequest): never
    {
        throw new LogicException('Real Manual Multi-Coin DEMO POST is disabled pending certified account/market data and authoritative fill accounting.');
    }

    /** @internal The executor supplies the atomic claim; a signed array alone cannot send. */
    public function dispatchCertified(\App\Models\BotManualCoinExecutionAttempt $attempt, int $operatorId, array $signedRequest, \Closure $commitBeforeSend): array
    {
        $policy = app(BotSettingsService::class)->manualCoinDemoSettings();
        if ($policy['demo_enabled'] !== true
            || \Illuminate\Support\Facades\DB::transactionLevel() !== 0) {
            throw new LogicException('DEMO execution is disabled or dispatch is inside an uncommitted transaction.');
        }
        $driver = (string) $attempt->exchange_driver;
        $clientOrderId = (string) $attempt->client_order_id;
        $this->validateSignedRequest($driver, $signedRequest);
        $commitBeforeSend();
        if (\Illuminate\Support\Facades\DB::transactionLevel() !== 0) {
            throw new LogicException('Write-ahead dispatch must commit before sending.');
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($attempt, $operatorId, $signedRequest): void {
            $attempt = $attempt->fresh();
            \App\Models\Bot::query()->whereKey($attempt->bot_id)->lockForUpdate()->firstOrFail();
            if ($attempt->intent->bot->is_child_bot) { app(BotManualCoinCopyExecutionService::class)->assertChildIntent($attempt->intent); }
            $account = \App\Models\ExchangeApiKey::query()->whereKey($attempt->exchange_api_key_id)->lockForUpdate()->firstOrFail();
            if (!$attempt->reduce_only && ($restriction = app(SymbolStatusService::class)->entryRestriction($account, $attempt->symbol))) {
                throw new LogicException($restriction);
            }
            $row = \App\Models\BotManualCoinDemoExecution::query()->where('attempt_id', $attempt->id)->lockForUpdate()->firstOrFail();
            $fence = $attempt->dispatchFence()->lockForUpdate()->firstOrFail();
            $protection = \Illuminate\Support\Facades\Schema::hasTable('bot_manual_coin_protection_orders')
                ? \App\Models\BotManualCoinProtectionOrder::query()->where('attempt_id', $attempt->id)->first() : null;
            if ($protection) {
                $grant = \Illuminate\Support\Facades\DB::table('bot_manual_coin_protection_configs')->where('id', $protection->config_id)->lockForUpdate()->first();
                if (!$grant || !$grant->authorized || (int) $grant->operator_id !== $operatorId
                    || (int) $grant->position_id !== (int) $row->position_id
                    || !hash_equals($grant->credential_digest, $row->credential_digest)) {
                    throw new LogicException('Protection authorization was revoked before its native POST.');
                }
            }
            $policy = app(BotSettingsService::class)->manualCoinDemoSettings();
            if ($policy['demo_enabled'] !== true
                || !in_array($operatorId, $policy['operator_ids'], true)
                || !in_array((int) $account->id, $policy['account_ids'], true)
                || (int) $account->user_id !== $operatorId || (int) $attempt->intent?->bot?->user_id !== $operatorId
                || (int) $row->operator_id !== $operatorId || $account->is_live !== false
                || $account->exchange?->driverKey() !== $attempt->exchange_driver
                || $row->wire_claimed_at !== null || $row->status !== 'send_uncertain'
                || $fence->status !== 'send_uncertain' || $attempt->intent?->status !== 'unknown'
                || now()->getTimestampMs() - (int) $row->certified_at_ms > 5000
                || (int) $row->certified_at_ms > now()->getTimestampMs()
                || !hash_equals($row->credential_digest, \App\Models\BotManualCoinDemoExecution::credentialDigest($account))
                || !hash_equals($row->fence_digest, $fence->identity_digest)
                || !hash_equals($row->fence_digest, app(BotManualCoinDispatchFenceService::class)->identityDigest($attempt))
                || !hash_equals($row->signed_request_digest, hash('sha256', json_encode($signedRequest, JSON_THROW_ON_ERROR)))) {
                throw new LogicException('The authorized, certified, immutable DEMO dispatch is expired or already claimed. No resend permitted.');
            }
            $row->wire_claimed_at = now();
            $row->save();
        }, 3);
        try {
            $response = \App\Services\Exchanges\Support\ManualCoinAuthenticatedDemoRead::http()->withHeaders($signedRequest['headers'])
                ->withBody($signedRequest['body'], $signedRequest['headers']['Content-Type'] ?? 'application/json')
                ->withoutRedirecting()->timeout(8)->connectTimeout(3)
                ->withOptions(['verify' => true, 'proxy' => '', 'cookies' => false])
                ->send('POST', $signedRequest['url']);
            return $this->acknowledgements->assess($driver, $clientOrderId, $response->status(),
                strlen($response->body()) <= 16384 ? $response->body() : '');
        } catch (\Throwable) {
            return ['outcome' => 'delivery_uncertain', 'acknowledged' => false, 'retry_allowed' => false, 'position_accounted' => false];
        }
    }

    /** A cancellation also has one durable wire claim; uncertain cancellation is queried, never retried. */
    public function cancelProtection(\App\Models\BotManualCoinProtectionOrder $protection, int $operatorId, array $signed): array
    {
        $policy = app(BotSettingsService::class)->manualCoinDemoSettings();
        if (\Illuminate\Support\Facades\DB::transactionLevel() !== 0 || $policy['demo_enabled'] !== true) {
            throw new LogicException('Protection cancellation requires an enabled DEMO gate and an outermost commit.');
        }
        $attempt = \App\Models\BotManualCoinExecutionAttempt::query()->findOrFail($protection->attempt_id);
        if (!in_array($signed['operation'] ?? null, ['cancel_protection', 'cancel_protection_child', 'cancel_protection_children'], true)) {
            throw new LogicException('Unsupported native protective cancellation operation.');
        }
        $this->validateSignedRequest($attempt->exchange_driver, $signed);
        $claimed = \Illuminate\Support\Facades\DB::transaction(function () use ($protection, $operatorId, $attempt, $signed): bool {
            \App\Models\Bot::query()->whereKey($attempt->bot_id)->lockForUpdate()->firstOrFail();
            $account = \App\Models\ExchangeApiKey::query()->whereKey($attempt->exchange_api_key_id)->lockForUpdate()->firstOrFail();
            $row = \App\Models\BotManualCoinProtectionOrder::query()->whereKey($protection->id)->lockForUpdate()->firstOrFail();
            $execution = \App\Models\BotManualCoinDemoExecution::query()->where('attempt_id', $attempt->id)->lockForUpdate()->firstOrFail();
            if ($attempt->exchange_driver === 'binance_futures') {
                parse_str($signed['body'], $payload);
                unset($payload['recvWindow'], $payload['timestamp'], $payload['signature']);
            } else { $payload = json_decode($signed['body'], true, 16, JSON_THROW_ON_ERROR); }
            $client = app(\App\Services\Exchanges\ExchangeManager::class)->manualCoinDemoForAccount($account);
            if (!$client instanceof \App\Services\Exchanges\Contracts\ManualCoinDemoProtectionClient || $row->native_order_id === null) {
                throw new LogicException('No original native protection identity is available to cancel.');
            }
            $expected = $client->cancellationDraft($attempt, $row->native_order_id);
            $policy = app(BotSettingsService::class)->manualCoinDemoSettings();
            if ($policy['demo_enabled'] !== true || !in_array($operatorId, $policy['operator_ids'], true)
                || !in_array((int) $account->id, $policy['account_ids'], true)
                || (int) $account->user_id !== $operatorId || (int) $attempt->intent?->bot?->user_id !== $operatorId
                || $account->is_live !== false || $account->exchange?->driverKey() !== $attempt->exchange_driver
                || !hash_equals($execution->credential_digest, \App\Models\BotManualCoinDemoExecution::credentialDigest($account))
                || $payload !== $expected['body']
                || ($signed['operation'] ?? null) !== $expected['operation'] || $signed['method'] !== $expected['method']
                || parse_url($signed['url'], PHP_URL_PATH) !== $expected['path']
                || $execution->wire_claimed_at === null) {
                throw new LogicException('Cancellation is not bound to the original authorized DEMO position/order.');
            }
            if ($row->cancel_claimed_at !== null) { return false; }
            $row->update(['cancel_claimed_at' => now(), 'cancel_request_digest' => hash('sha256', json_encode($signed, JSON_THROW_ON_ERROR)),
                'status' => 'cancel_uncertain']);
            return true;
        }, 3);
        if (!$claimed) { return ['attempted' => false, 'retry_allowed' => false, 'position_accounted' => false]; }
        try {
            $response = \App\Services\Exchanges\Support\ManualCoinAuthenticatedDemoRead::http()->withHeaders($signed['headers'])
                ->withBody($signed['body'], $signed['headers']['Content-Type'])->withoutRedirecting()->timeout(8)->connectTimeout(3)
                ->withOptions(['verify' => true, 'proxy' => '', 'cookies' => false])->send($signed['method'], $signed['url']);
            return ['attempted' => true, 'http_status' => $response->status(), 'retry_allowed' => false, 'position_accounted' => false];
        } catch (\Throwable) {
            return ['attempted' => true, 'http_status' => null, 'retry_allowed' => false, 'position_accounted' => false];
        }
    }

    /**
     * @internal PHPUnit-only, never accepts a real network handler.
     * @return array{attempted:bool,http_status:int|null,outcome:string,acknowledged:bool,order_identity_consistent:bool,retry_allowed:bool,position_accounted:bool,submission_enabled:bool}
     */
    public function simulateSignedPost(
        string $driver,
        string $clientOrderId,
        array $signedRequest,
        MockHandler $handler
    ): array {
        if (!function_exists('app') || !app()->environment('testing')) {
            throw new LogicException('The single-attempt signed POST rehearsal requires PHPUnit testing environment.');
        }
        $this->validateSignedRequest($driver, $signedRequest);
        $client = new Client([
            'handler' => $handler,
            'http_errors' => false,
            'allow_redirects' => false,
            'cookies' => false,
            'timeout' => 8,
            'connect_timeout' => 3,
        ]);
        $default = [
            'attempted' => true, 'http_status' => null,
            'outcome' => 'delivery_uncertain', 'acknowledged' => false,
            'order_identity_consistent' => false, 'retry_allowed' => false,
            'position_accounted' => false, 'submission_enabled' => false,
        ];
        try {
            // Exactly one POST; never use a retrying legacy ExchangeAdapter.
            $response = $client->request('POST', $signedRequest['url'], [
                'headers' => $signedRequest['headers'],
                'body' => $signedRequest['body'],
                'verify' => true, 'allow_redirects' => false, 'http_errors' => false,
                'cookies' => false, 'proxy' => '',
            ]);
            $status = $response->getStatusCode();
            $result = $this->acknowledgements->assess(
                $driver, $clientOrderId, $status, $this->readBoundedBody($response)
            );
            return array_merge($default, $result, ['http_status' => $status]);
        } catch (\Throwable $e) {
            // Signed request, exchange response and exception are never returned/logged.
            return $default;
        }
    }

    private function readBoundedBody(ResponseInterface $response): string
    {
        $body = $response->getBody();
        $contents = $body->read(16385);
        // Stream may not be finished, which is a non-authoritative response.
        return strlen($contents) > 16384 || !$body->eof() ? '' : $contents;
    }

    /** @param array<string,mixed> $signed */
    private function validateSignedRequest(string $driver, array $signed): void
    {
        $settings = self::ENDPOINTS[$driver] ?? null;
        if ($settings && $driver === 'bybit_futures' && ($signed['operation'] ?? null) === 'cancel_protection') {
            $settings[2] = '/v5/order/cancel';
        }
        if ($settings && $driver === 'binance_futures' && in_array($signed['operation'] ?? null, ['protection', 'cancel_protection'], true)) {
            $settings[2] = '/fapi/v1/algoOrder';
        }
        if ($settings && $driver === 'okx_futures' && in_array($signed['operation'] ?? null, ['protection', 'cancel_protection'], true)) {
            $settings[2] = $signed['operation'] === 'protection' ? '/api/v5/trade/order-algo' : '/api/v5/trade/cancel-algos';
        }
        if ($settings && $driver === 'bitget_futures' && in_array($signed['operation'] ?? null, ['protection', 'cancel_protection'], true)) {
            $settings[2] = $signed['operation'] === 'protection' ? '/api/v2/mix/order/place-tpsl-order' : '/api/v2/mix/order/cancel-plan-order';
        }
        if ($settings && ($signed['operation'] ?? null) === 'cancel_protection_child') {
            $settings[2] = match ($driver) {
                'binance_futures' => '/fapi/v1/order', 'bitget_futures' => '/api/v2/mix/order/cancel-order', 'okx_futures' => '/api/v5/trade/cancel-order',
                default => throw new LogicException('Unsupported protective child cancellation.'),
            };
        }
        if ($settings && ($signed['operation'] ?? null) === 'cancel_protection_children') {
            if ($driver !== 'okx_futures') { throw new LogicException('Unsupported aggregate protection cancellation.'); }
            $settings[2] = '/api/v5/trade/cancel-batch-orders';
        }
        $method = $driver === 'binance_futures' && in_array($signed['operation'] ?? null, ['cancel_protection', 'cancel_protection_child'], true) ? 'DELETE' : 'POST';
        if (!$settings || !in_array($signed['submission_enabled'] ?? null, [false], true)
            || ($signed['method'] ?? null) !== $method
            || ($signed['automatic_retry'] ?? null) !== false
            || ($signed['allow_redirects'] ?? null) !== false
            || ($signed['verify_tls'] ?? null) !== true
            || !is_string($signed['url'] ?? null)
            || !is_string($signed['body'] ?? null)
            || $signed['body'] === ''
            || strlen($signed['body']) > 8192
            || !is_array($signed['headers'] ?? null)) {
            throw new LogicException('Unsafe or incomplete signed DEMO order request.');
        }
        $url = $signed['url'];
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $hosts = array_values(array_filter([$settings[0], $settings[1]]));
        // Additionally allow official EEA OKX DEMO endpoint.
        if ($driver === 'okx_futures') { $hosts[] = 'eea.okx.com'; }
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || !in_array($host, $hosts, true)
            || ($parts['path'] ?? null) !== $settings[2]
            || isset($parts['port']) || isset($parts['query']) || isset($parts['fragment'])
            || isset($parts['user']) || isset($parts['pass'])
            || $url !== 'https://' . $host . $settings[2]) {
            throw new LogicException('Signed DEMO order destination does not exactly match the approved native endpoint.');
        }
        ManualCoinDemoEndpointPolicy::requireExactHttpsHost('https://' . $host, $hosts, $driver);
        $headers = $signed['headers'];
        foreach ($headers as $name => $value) {
            if (!is_string($name) || !preg_match('/^[A-Za-z0-9-]+$/D', $name)
                || !is_string($value) || $value === '' || preg_match('/[\r\n\x00]/', $value)) {
                throw new LogicException('Signed headers are malformed or injectable.');
            }
        }
        $required = match ($driver) {
            'binance_futures' => ['X-MBX-APIKEY', 'Content-Type'],
            'bybit_futures' => ['X-BAPI-API-KEY', 'X-BAPI-SIGN', 'Content-Type'],
            'bitget_futures' => ['ACCESS-KEY', 'ACCESS-SIGN', 'ACCESS-PASSPHRASE', 'paptrading'],
            'okx_futures' => ['OK-ACCESS-KEY', 'OK-ACCESS-SIGN', 'OK-ACCESS-PASSPHRASE', 'x-simulated-trading'],
            'kucoin_futures' => ['KC-API-KEY', 'KC-API-SIGN', 'KC-API-PASSPHRASE', 'KC-API-KEY-VERSION'],
        };
        foreach ($required as $name) {
            if (!isset($headers[$name])) {
                throw new LogicException('Required exchange-native authentication or DEMO mode header missing.');
            }
        }
        if (($driver === 'bitget_futures' && $headers['paptrading'] !== '1')
            || ($driver === 'okx_futures' && $headers['x-simulated-trading'] !== '1')
            || ($driver === 'kucoin_futures' && $headers['KC-API-KEY-VERSION'] !== '2')) {
            throw new LogicException('Exchange DEMO mode or API key version is not authorized.');
        }
    }
}

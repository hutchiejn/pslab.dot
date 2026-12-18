<?php

namespace App\Services\Exchanges\Binance\Adapters;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Binance\Adapters\Concerns\ResolvesBinanceHosts;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Cache;

class BinanceSpotAdapter implements ExchangeAdapter
{
    use ResolvesBinanceHosts;

    public function __construct(
        private ExchangeSettingsService $settings,
        private ?Client $client = null
    ) {
        $this->client = $this->client ?: new Client([
            'timeout' => 15,
            'connect_timeout' => 8,
            'http_errors' => false,
        ]);
    }

    public function supportsNativeProtectionOrders(): bool
    {
        // Binance Spot protection stays application-managed until native
        // protection can be tracked and cancelled by order identity. Separate
        // STOP_LOSS / TAKE_PROFIT orders can otherwise duplicate on each
        // evaluator pass and symbol-wide cancellation may affect manual orders.
        return false;
    }

    public function testConnection(ExchangeApiKey $account): array
    {
        $response = null;

        foreach ($this->connectionTestCandidates($account) as $candidate) {
            $response = $this->signedRequest($account, 'GET', $candidate['path'], [], $candidate['base_url']);
            $response['base_url'] = $candidate['base_url'];
            $response['endpoint'] = $candidate['path'];

            if (($response['ok'] ?? false) === true) {
                break;
            }
        }

        if (($response['ok'] ?? false) !== true) {
            $diagnostic = $this->publicRequest($account->is_live ? 'live' : 'testnet', 'GET', '/api/v3/ping');

            if (($diagnostic['ok'] ?? false) === true) {
                $response['connectivity_ok'] = true;
            }

            $response['message'] = $this->connectionFailureMessage($response);
        }

        return $response ?: [
            'ok' => false,
            'status' => 'failed',
            'message' => 'Connection test failed before Binance returned a response.',
            'data' => null,
        ];
    }

    public function symbols(string $mode = 'testnet'): array
    {
        $cacheKey = 'binance-spot-symbols-' . $mode;

        return Cache::remember($cacheKey, now()->addHour(), function () use ($mode) {
            $response = $this->publicRequest($mode, 'GET', '/api/v3/exchangeInfo');
            $symbols = $response['data']['symbols'] ?? [];

            return collect($symbols)
                ->filter(fn ($symbol) => ($symbol['status'] ?? null) === 'TRADING')
                ->filter(fn ($symbol) => ($symbol['quoteAsset'] ?? null) === 'USDT')
                ->filter(fn ($symbol) => ($symbol['isSpotTradingAllowed'] ?? false) === true)
                ->map(fn ($symbol) => $symbol['symbol'])
                ->values()
                ->all();
        });
    }

    public function symbolInfo(string $symbol, string $mode = 'testnet'): array
    {
        $symbol = strtoupper($symbol);
        $cacheKey = 'binance-spot-symbol-info-' . $mode . '-' . $symbol;

        $cached = Cache::get($cacheKey);

        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $response = $this->publicRequest($mode, 'GET', '/api/v3/exchangeInfo', [
            'symbol' => $symbol,
        ]);

        if (($response['ok'] ?? false) !== true) {
            return [];
        }

        foreach ($response['data']['symbols'] ?? [] as $item) {
            if (($item['symbol'] ?? null) === $symbol) {
                Cache::put($cacheKey, $item, now()->addHour());

                return $item;
            }
        }

        return [];
    }

    public function latestPrice(string $symbol, string $mode = 'testnet'): string
    {
        $response = $this->publicRequest($mode, 'GET', '/api/v3/ticker/price', [
            'symbol' => strtoupper($symbol),
        ]);

        return (string) data_get($response, 'data.price', '0');
    }

    /**
     * Spot trading doesn't use leverage. This is a no-op that returns success.
     */
    public function changeLeverage(ExchangeApiKey $account, string $symbol, int $leverage, ?string $marginMode = null): array
    {
        return [
            'ok' => true,
            'status' => 'fulfilled',
            'message' => 'Spot trading does not use leverage.',
            'data' => [
                'leverage' => 1,
                'maxNotionalValue' => null,
            ],
        ];
    }

    public function addPositionMargin(ExchangeApiKey $account, string $symbol, string $amount, ?string $positionSide = null): array
    {
        return [
            'ok' => false,
            'status' => 'unsupported',
            'message' => 'Spot trading does not support manual position margin.',
            'data' => null,
        ];
    }

    /**
     * For Spot, return the balances of the trading pair components.
     * Returns holdings format compatible with position-like checks.
     * For compatibility with futures flows, positionAmt represents the base asset balance.
     */
    public function position(ExchangeApiKey $account, string $symbol): array
    {
        $response = $this->signedRequest($account, 'GET', '/api/v3/account', []);

        if (($response['ok'] ?? false) !== true) {
            return [
                'ok' => false,
                'data' => [],
                'raw' => $response,
                'message' => $response['message'] ?? null,
            ];
        }

        $balances = $response['data']['balances'] ?? [];
        $symbol = strtoupper($symbol);

        // Extract base asset from symbol (e.g., "BTCUSDT" -> "BTC")
        $baseAsset = $this->extractBaseAsset($symbol);
        $quoteAsset = 'USDT';

        // Find the base and quote asset holdings
        $baseBalance = collect($balances)->firstWhere('asset', $baseAsset) ?: [];
        $quoteBalance = collect($balances)->firstWhere('asset', $quoteAsset) ?: [];

        $baseFree = (float) ($baseBalance['free'] ?? 0);
        $baseLocked = (float) ($baseBalance['locked'] ?? 0);
        $baseTotal = $baseFree + $baseLocked;

        return [
            'ok' => true,
            'data' => [
                'symbol' => $symbol,
                'positionAmt' => $baseFree,  // Legacy compatibility; normalized_position uses total held quantity.
                'baseAsset' => $baseAsset,
                'quoteAsset' => $quoteAsset,
                'baseAmount' => $baseFree,
                'quoteAmount' => (float) ($quoteBalance['free'] ?? 0),
                'baseLocked' => $baseLocked,
                'quoteLocked' => (float) ($quoteBalance['locked'] ?? 0),
                'normalized_position' => NormalizedExchangeData::position($baseTotal),
            ],
            'raw' => $response,
            'message' => $response['message'] ?? null,
        ];
    }

    /**
     * Place a spot market order.
     */
    public function placeMarketOrder(ExchangeApiKey $account, array $order): array
    {
        $response = $this->signedRequest($account, 'POST', '/api/v3/order', array_filter([
            'symbol' => strtoupper($order['symbol']),
            'side' => strtoupper($order['side']),
            'type' => 'MARKET',
            'quantity' => $order['quantity'],
            'newClientOrderId' => $order['client_order_id'],
            'newOrderRespType' => 'FULL',
        ], fn ($value) => $value !== null && $value !== ''));

        return $this->normalizeOrderResponse($response);
    }

    /**
     * Query a spot market order status.
     */
    public function queryOrder(ExchangeApiKey $account, string $symbol, string $clientOrderId): array
    {
        return $this->normalizeOrderResponse($this->signedRequest($account, 'GET', '/api/v3/order', [
            'symbol' => strtoupper($symbol),
            'origClientOrderId' => $clientOrderId,
        ]));
    }

    protected function normalizeOrderResponse(array $response): array
    {
        $data = $response['data'] ?? null;
        if (!is_array($data)) {
            return $response;
        }

        $executedQuantity = (float) ($data['executedQty'] ?? 0);
        $quoteQuantity = (float) ($data['cummulativeQuoteQty'] ?? 0);
        $averageFillPrice = $executedQuantity > 0 && $quoteQuantity > 0
            ? $quoteQuantity / $executedQuantity
            : (float) ($data['avgPrice'] ?? 0);
        $fees = [];
        foreach (is_array($data['fills'] ?? null) ? $data['fills'] : [] as $fill) {
            if (!is_array($fill)) {
                continue;
            }

            $fees[] = [
                'asset' => (string) ($fill['commissionAsset'] ?? ''),
                'amount' => (float) ($fill['commission'] ?? 0),
            ];
        }

        $data['normalized_order'] = NormalizedExchangeData::order(
            (string) ($data['status'] ?? ''),
            $executedQuantity,
            $averageFillPrice,
            isset($data['orderId']) ? (string) $data['orderId'] : null,
            isset($data['clientOrderId']) ? (string) $data['clientOrderId'] : null,
            $quoteQuantity,
            $fees
        );
        $response['data'] = $data;

        return $response;
    }

    public function closeOrderDetails(
        ExchangeApiKey $account,
        string $symbol,
        ?string $clientOrderId,
        ?string $exchangeOrderId = null
    ): array {
        $symbol = strtoupper($symbol);
        $lookup = [];

        if ($exchangeOrderId) {
            $lookup['orderId'] = $exchangeOrderId;
        } elseif ($clientOrderId) {
            $lookup['origClientOrderId'] = $clientOrderId;
        } else {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Missing close order reference.',
                'data' => null,
            ];
        }

        $orderResponse = $this->signedRequest($account, 'GET', '/api/v3/order', array_merge([
            'symbol' => $symbol,
        ], $lookup));

        if (($orderResponse['ok'] ?? false) !== true || !is_array($orderResponse['data'] ?? null)) {
            return $orderResponse;
        }

        $order = $orderResponse['data'];
        $status = strtoupper((string) ($order['status'] ?? ''));

        if (!in_array($status, ['FILLED', 'PARTIALLY_FILLED'], true)) {
            return [
                'ok' => true,
                'status' => 'pending',
                'message' => 'Close order is not finalized on the exchange yet.',
                'data' => [
                    'order' => $order,
                    'trades' => [],
                    'exchange_order_id' => (string) ($order['orderId'] ?? $exchangeOrderId),
                    'client_order_id' => (string) ($order['clientOrderId'] ?? $clientOrderId),
                    'order_status' => $status,
                ],
            ];
        }

        $orderId = $order['orderId'] ?? $exchangeOrderId;
        $tradesResponse = $orderId
            ? $this->signedRequest($account, 'GET', '/api/v3/myTrades', [
                'symbol' => $symbol,
                'orderId' => $orderId,
            ])
            : ['ok' => true, 'data' => []];

        if (($tradesResponse['ok'] ?? false) !== true || !is_array($tradesResponse['data'] ?? null)) {
            return $tradesResponse;
        }

        $trades = $tradesResponse['data'];
        $executedQty = collect($trades)->sum(fn ($trade) => (float) ($trade['qty'] ?? 0));
        $notional = collect($trades)->sum(fn ($trade) => (float) ($trade['price'] ?? 0) * (float) ($trade['qty'] ?? 0));
        $avgPrice = $executedQty > 0
            ? $notional / $executedQty
            : ((float) ($order['cummulativeQuoteQty'] ?? 0) > 0 && (float) ($order['executedQty'] ?? 0) > 0
                ? (float) $order['cummulativeQuoteQty'] / (float) $order['executedQty']
                : 0.0);
        $feeTotal = collect($trades)->sum(fn ($trade) => (float) ($trade['commission'] ?? 0));
        $feeAsset = collect($trades)
            ->pluck('commissionAsset')
            ->filter()
            ->map(fn ($asset) => strtoupper((string) $asset))
            ->unique()
            ->values()
            ->all();

        return [
            'ok' => true,
            'status' => 'success',
            'message' => null,
            'data' => [
                'order' => $order,
                'trades' => $trades,
                'exchange_order_id' => (string) ($order['orderId'] ?? $exchangeOrderId),
                'client_order_id' => (string) ($order['clientOrderId'] ?? $clientOrderId),
                'order_status' => $status,
                'price_exit' => $avgPrice > 0 ? $avgPrice : null,
                'executed_qty' => $executedQty > 0 ? $executedQty : (float) ($order['executedQty'] ?? 0),
                'quote_qty' => (float) ($order['cummulativeQuoteQty'] ?? 0),
                'net_pnl' => null,
                'fee_total' => $feeTotal > 0 ? $feeTotal : null,
                'fee_asset' => count($feeAsset) === 1 ? $feeAsset[0] : null,
            ],
        ];
    }

    public function signedPayload(array $params, string $secret): array
    {
        $params['timestamp'] = $params['timestamp'] ?? (int) floor(microtime(true) * 1000);
        $params['recvWindow'] = $params['recvWindow'] ?? 5000;
        ksort($params);

        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $params['signature'] = hash_hmac('sha256', $query, $secret);

        return $params;
    }

    protected function extractBaseAsset(string $symbol): string
    {
        // Try to extract from known patterns (BTCUSDT -> BTC, ETHUSDT -> ETH, etc.)
        if (str_ends_with($symbol, 'USDT')) {
            return substr($symbol, 0, -4);
        }

        if (str_ends_with($symbol, 'BUSD')) {
            return substr($symbol, 0, -4);
        }

        if (str_ends_with($symbol, 'USDC')) {
            return substr($symbol, 0, -4);
        }

        // Fallback: assume 3-char base asset
        return substr($symbol, 0, -4) ?: $symbol;
    }

    protected function publicRequest(string $mode, string $method, string $path, array $params = []): array
    {
        $lastResponse = null;

        foreach ($this->publicBaseUrlCandidates($mode) as $baseUrl) {
            $url = $baseUrl . $path;
            $options = $method === 'GET' ? ['query' => $params] : ['form_params' => $params];
            $options['verify'] = true;
            $options['allow_redirects'] = false;
            $options = $this->withPublicDnsResolution($url, $options);

            try {
                $response = $this->client->request($method, $url, $options);
                $lastResponse = $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), [], $mode === 'live');
            } catch (RequestException $e) {
                $lastResponse = $this->exceptionResponse($e, [], $mode === 'live');
            } catch (\Throwable $e) {
                $lastResponse = [
                    'ok' => false,
                    'status' => 'failed',
                    'message' => $e->getMessage(),
                    'data' => null,
                ];
            }

            if (($lastResponse['ok'] ?? false) === true || $mode !== 'testnet') {
                return $lastResponse;
            }
        }

        return $lastResponse ?: [
            'ok' => false,
            'status' => 'failed',
            'message' => 'Binance Spot public request failed.',
            'data' => null,
        ];
    }

    protected function signedRequest(ExchangeApiKey $account, string $method, string $path, array $params = [], ?string $baseUrl = null): array
    {
        $payload = $this->signedPayload($params, (string) $account->secret);
        $url = rtrim($baseUrl ?: $this->baseUrlForAccount($account), '/') . $path;
        $options = [
            'headers' => [
                'X-MBX-APIKEY' => (string) $account->key,
                'Accept' => 'application/json',
            ],
            'verify' => true,
            'allow_redirects' => false,
        ];

        if ($method === 'GET') {
            $options['query'] = $payload;
        } else {
            $options['form_params'] = $payload;
        }

        $options = $this->withPublicDnsResolution($url, $options);

        try {
            $response = $this->client->request($method, $url, $options);

            return $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $payload, $account->is_live);
        } catch (RequestException $e) {
            return $this->exceptionResponse($e, $payload, $account->is_live);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $e->getMessage(),
                'data' => null,
                'request' => $this->redact($payload),
            ];
        }
    }

    protected function formatResponse(int $statusCode, string $body, array $request = [], ?bool $isLive = null): array
    {
        $data = json_decode($body, true);
        $jsonResponse = json_last_error() === JSON_ERROR_NONE && is_array($data);
        $unknown = $statusCode === 503 && str_contains(strtolower($body), 'unknown error');
        $ok = $statusCode >= 200 && $statusCode < 300 && $jsonResponse;
        $message = $this->responseMessage($statusCode, $body, $jsonResponse ? $data : null, $unknown, $isLive);

        return [
            'ok' => $ok,
            'status' => $unknown ? 'unknown' : ($ok ? 'fulfilled' : 'failed'),
            'http_status' => $statusCode,
            'message' => $message,
            'data' => $data,
            'request' => $this->redact($request),
        ];
    }

    protected function exceptionResponse(RequestException $e, array $request = [], ?bool $isLive = null): array
    {
        $response = $e->getResponse();

        if (!$response) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $e->getMessage(),
                'data' => null,
                'request' => $this->redact($request),
            ];
        }

        return $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $request, $isLive);
    }

    protected function baseUrlForAccount(ExchangeApiKey $account): string
    {
        $metadata = $account->metadata ?: [];
        $baseUrl = $metadata['binance_spot_base_url'] ?? null;

        return $baseUrl
            ? rtrim($baseUrl, '/')
            : $this->settings->baseUrlForExchangeName('Binance Spot', $account->is_live ? 'live' : 'testnet');
    }

    protected function demoBaseUrl(): string
    {
        return $this->settings->demoBaseUrlForExchangeName('Binance Spot') ?: 'https://demo-api.binance.com';
    }

    protected function legacyTestnetBaseUrl(): ?string
    {
        $baseUrl = $this->settings->legacyTestnetBaseUrlForExchangeName('Binance Spot');

        if ($baseUrl === '' || $baseUrl === $this->demoBaseUrl()) {
            return null;
        }

        return $baseUrl;
    }

    protected function connectionTestCandidates(ExchangeApiKey $account): array
    {
        $baseUrls = [$this->baseUrlForAccount($account)];

        if (!$account->is_live) {
            $baseUrls[] = $this->demoBaseUrl();

            if ($legacyBaseUrl = $this->legacyTestnetBaseUrl()) {
                $baseUrls[] = $legacyBaseUrl;
            }
        }

        $baseUrls = array_values(array_unique(array_filter(array_map(fn ($url) => rtrim((string) $url, '/'), $baseUrls))));
        $candidates = [];

        foreach ($baseUrls as $baseUrl) {
            $candidates[] = [
                'base_url' => $baseUrl,
                'path' => '/api/v3/account',
            ];
        }

        return $candidates;
    }

    protected function publicBaseUrlCandidates(string $mode): array
    {
        $baseUrls = [$this->settings->baseUrlForExchangeName('Binance Spot', $mode)];

        if ($mode === 'testnet') {
            $baseUrls[] = $this->demoBaseUrl();

            if ($legacyBaseUrl = $this->legacyTestnetBaseUrl()) {
                $baseUrls[] = $legacyBaseUrl;
            }
        }

        return array_values(array_unique(array_filter(array_map(fn ($url) => rtrim((string) $url, '/'), $baseUrls))));
    }

    protected function connectionFailureMessage(?array $response): string
    {
        if (!$response) {
            return 'Connection test failed before Binance returned a response.';
        }

        $baseUrl = $response['base_url'] ?? $this->settings->legacyTestnetBaseUrlForExchangeName('Binance Spot');
        $endpoint = $response['endpoint'] ?? '';
        $message = $response['message'] ?? 'Connection test failed.';

        return trim($message . ' URL: ' . $baseUrl . $endpoint);
    }

    protected function responseMessage(int $statusCode, string $body, ?array $data, bool $unknown, ?bool $isLive = null): ?string
    {
        if ($unknown) {
            return 'Execution status unknown.';
        }

        if ($data && array_key_exists('msg', $data)) {
            $code = array_key_exists('code', $data) ? 'Binance ' . $data['code'] . ': ' : '';

            if (isset($data['code']) && $data['code'] == -2015) {
                $tip = $isLive
                    ? " (Tip: Ensure these are LIVE SPOT keys from binance.com, not Demo Mode keys from demo.binance.com)"
                    : " (Tip: Ensure these are SPOT Demo keys from demo.binance.com. Legacy Spot Testnet keys require an explicit testnet base URL override)";
                return $code . $data['msg'] . $tip . ' (HTTP ' . $statusCode . ')';
            }

            if (isset($data['code']) && $data['code'] == -1022) {
                $tip = $isLive
                    ? ' (Tip: Re-copy the API key and secret without spaces or line breaks. This app currently supports HMAC Spot API credentials only; RSA/Ed25519 Binance Spot keys will fail signature validation on binance.com)'
                    : ' (Tip: Re-copy the API key and secret without spaces or line breaks. This app currently supports HMAC Spot Demo credentials only; RSA/Ed25519 Binance Spot keys will fail signature validation on demo.binance.com)';
                return $code . $data['msg'] . $tip . ' (HTTP ' . $statusCode . ')';
            }

            return $code . $data['msg'] . ' (HTTP ' . $statusCode . ')';
        }

        if ($statusCode >= 200 && $statusCode < 300 && $data) {
            return null;
        }

        $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
        $excerpt = $excerpt !== '' ? substr($excerpt, 0, 300) : 'Binance Spot request failed.';

        return 'HTTP ' . $statusCode . ': ' . $excerpt;
    }

    public function placeStopLossOrder(ExchangeApiKey $account, array $params): array
    {
        return $this->normalizeProtectionOrderResponse($this->signedRequest($account, 'POST', '/api/v3/order', array_filter([
            'symbol' => strtoupper($params['symbol']),
            'side' => strtoupper($params['side']),
            'type' => 'STOP_LOSS',
            'quantity' => $params['quantity'],
            'stopPrice' => $params['stopPrice'] ?? null,
        ], fn ($value) => $value !== null && $value !== '')));
    }

    public function placeTakeProfitOrder(ExchangeApiKey $account, array $params): array
    {
        return $this->normalizeProtectionOrderResponse($this->signedRequest($account, 'POST', '/api/v3/order', array_filter([
            'symbol' => strtoupper($params['symbol']),
            'side' => strtoupper($params['side']),
            'type' => 'TAKE_PROFIT',
            'quantity' => $params['quantity'],
            'stopPrice' => $params['stopPrice'] ?? null,
        ], fn ($value) => $value !== null && $value !== '')));
    }

    public function cancelOpenOrders(ExchangeApiKey $account, string $symbol): array
    {
        $symbol = strtoupper($symbol);
        $response = $this->signedRequest($account, 'DELETE', '/api/v3/openOrders', [
            'symbol' => $symbol,
        ]);

        if (($response['ok'] ?? false) === true
            || (int) data_get($response, 'data.code') !== -2011
        ) {
            return $response;
        }

        $verification = $this->signedRequest($account, 'GET', '/api/v3/openOrders', [
            'symbol' => strtoupper($symbol),
        ]);

        if (($verification['ok'] ?? false) !== true
            || !is_array($verification['data'] ?? null)
            || $verification['data'] !== []
        ) {
            return $response;
        }

        return [
            'ok' => true,
            'status' => 'fulfilled',
            'http_status' => $verification['http_status'] ?? 200,
            'message' => 'No open Binance Spot orders remained to cancel.',
            'data' => [],
            'verified_no_open_orders' => true,
        ];
    }

    protected function normalizeProtectionOrderResponse(array $response): array
    {
        $message = strtoupper((string) data_get($response, 'data.msg', $response['message'] ?? ''));

        if (($response['ok'] ?? false) === true
            || (int) data_get($response, 'data.code') !== -1013
            || (!str_contains($message, 'PERCENT_PRICE')
                && !str_contains($message, 'PERCENT_PRICE_BY_SIDE'))
        ) {
            return $response;
        }

        $response['status'] = 'not_supported';
        $response['message'] = 'Native Binance Spot SL/TP price is outside the current exchange percent-price band; Tradeless price evaluation remains active.';

        return $response;
    }

    protected function redact(array $payload): array
    {
        unset($payload['signature']);

        return $payload;
    }
}

<?php

namespace App\Services\Exchanges\Kucoin\Adapters;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use App\Services\Exchanges\Kucoin\Adapters\Concerns\SignsKucoinRequests;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Cache;

class KucoinSpotAdapter implements ExchangeAdapter
{
    use SignsKucoinRequests;

    private const EXCHANGE_NAME = 'KuCoin Spot';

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
        return false;
    }

    public function testConnection(ExchangeApiKey $account): array
    {
        return $this->signedRequest($account, 'GET', '/api/v1/accounts', [
            'type' => 'trade',
        ]);
    }

    public function symbols(string $mode = 'testnet'): array
    {
        $cacheKey = 'kucoin-spot-symbols-' . $mode;

        return $this->cacheRemember($cacheKey, now()->addHour(), function () use ($mode) {
            $response = $this->publicRequest($mode, 'GET', '/api/v2/symbols');

            if (($response['ok'] ?? false) !== true) {
                return [];
            }

            $symbols = [];

            foreach (data_get($response, 'data.data', []) as $row) {
                if (!is_array($row)) {
                    continue;
                }

                if (!$this->isUsdtTradingSymbolRow($row)) {
                    continue;
                }

                $symbols[] = $this->canonicalSymbolFromKucoin((string) ($row['symbol'] ?? ''));
            }

            return array_values(array_unique(array_filter($symbols)));
        });
    }

    public function symbolInfo(string $symbol, string $mode = 'testnet'): array
    {
        $symbol = strtoupper(trim($symbol));
        $cacheKey = 'kucoin-spot-symbol-info-' . $mode . '-' . $symbol;

        $cached = $this->cacheGet($cacheKey);

        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $response = $this->publicRequest($mode, 'GET', '/api/v2/symbols');

        if (($response['ok'] ?? false) !== true) {
            return [];
        }

        foreach (data_get($response, 'data.data', []) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $canonical = $this->canonicalSymbolFromKucoin((string) ($row['symbol'] ?? ''));

            if ($canonical === $symbol) {
                $normalized = $this->normalizeSymbolInfo($row, $symbol);
                $this->cachePut($cacheKey, $normalized, now()->addHour());

                return $normalized;
            }
        }

        return [];
    }

    public function latestPrice(string $symbol, string $mode = 'testnet'): string
    {
        $kucoinSymbol = $this->kucoinSymbolFromCanonical($symbol);
        $response = $this->publicRequest($mode, 'GET', '/api/v1/market/orderbook/level1', [
            'symbol' => $kucoinSymbol,
        ]);

        return (string) data_get($response, 'data.data.price', '0');
    }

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

    public function position(ExchangeApiKey $account, string $symbol): array
    {
        $symbol = strtoupper($symbol);
        $baseAsset = $this->extractBaseAsset($symbol);
        $quoteAsset = $this->extractQuoteAsset($symbol);

        $response = $this->signedRequest($account, 'GET', '/api/v1/accounts', [
            'type' => 'trade',
        ]);

        if (($response['ok'] ?? false) !== true) {
            return [
                'ok' => false,
                'data' => [],
                'raw' => $response,
                'message' => $response['message'] ?? null,
            ];
        }

        $accounts = data_get($response, 'data.data', []);
        $baseBalance = $this->findTradeAccountBalance($accounts, $baseAsset);
        $quoteBalance = $this->findTradeAccountBalance($accounts, $quoteAsset);
        $baseAvailable = (float) ($baseBalance['available'] ?? 0);
        $baseHeld = (float) ($baseBalance['holds'] ?? 0);

        return [
            'ok' => true,
            'data' => [
                'symbol' => $symbol,
                'positionAmt' => $baseAvailable,
                'baseAsset' => $baseAsset,
                'quoteAsset' => $quoteAsset,
                'baseAmount' => $baseAvailable,
                'quoteAmount' => (float) ($quoteBalance['available'] ?? 0),
                'baseLocked' => $baseHeld,
                'quoteLocked' => (float) ($quoteBalance['holds'] ?? 0),
                'baseWalletBalance' => (float) ($baseBalance['balance'] ?? 0),
                'normalized_position' => NormalizedExchangeData::position(max((float) ($baseBalance['balance'] ?? 0), $baseAvailable + $baseHeld)),
                'quoteWalletBalance' => (float) ($quoteBalance['balance'] ?? 0),
            ],
            'raw' => $response,
            'message' => $response['message'] ?? null,
        ];
    }

    public function placeMarketOrder(ExchangeApiKey $account, array $order): array
    {
        $payload = [
            'clientOid' => (string) ($order['client_order_id'] ?? ''),
            'side' => strtolower((string) ($order['side'] ?? '')),
            'symbol' => $this->kucoinSymbolFromCanonical((string) ($order['symbol'] ?? '')),
            'type' => 'market',
            'size' => (string) ($order['quantity'] ?? '0'),
            'tradeType' => 'TRADE',
        ];

        $response = $this->signedRequest($account, 'POST', '/api/v1/hf/orders/sync', $payload);
        $response = NormalizedExchangeData::markRejectedSubmission($response, 'data.code', ['200004']);

        if (($response['ok'] ?? false) !== true) {
            return $response;
        }

        $orderData = data_get($response, 'data.data', []);

        if (!is_array($orderData)) {
            $response['data'] = [];

            return $response;
        }

        $response['data'] = $this->normalizeOrderSummary($orderData, $payload['symbol']);

        return $response;
    }

    public function queryOrder(ExchangeApiKey $account, string $symbol, string $clientOrderId): array
    {
        $kucoinSymbol = $this->kucoinSymbolFromCanonical($symbol);
        $endpoint = '/api/v1/hf/orders/client-order/' . rawurlencode($clientOrderId);

        $response = $this->signedRequest($account, 'GET', $endpoint, [
            'symbol' => $kucoinSymbol,
        ]);

        if (($response['ok'] ?? false) !== true) {
            return $response;
        }

        $orderData = data_get($response, 'data.data', []);

        if (!is_array($orderData)) {
            $response['data'] = [];

            return $response;
        }

        $response['data'] = $this->normalizeOrderSummary($orderData, $kucoinSymbol);

        return $response;
    }

    public function closeOrderDetails(
        ExchangeApiKey $account,
        string $symbol,
        ?string $clientOrderId,
        ?string $exchangeOrderId = null
    ): array {
        if (!$clientOrderId && !$exchangeOrderId) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Missing close order reference.',
                'data' => null,
            ];
        }

        $kucoinSymbol = $this->kucoinSymbolFromCanonical($symbol);

        if ($exchangeOrderId) {
            $orderResponse = $this->signedRequest(
                $account,
                'GET',
                '/api/v1/hf/orders/' . rawurlencode($exchangeOrderId),
                ['symbol' => $kucoinSymbol]
            );

            if (($orderResponse['ok'] ?? false) !== true) {
                return $orderResponse;
            }

            $orderData = data_get($orderResponse, 'data.data', []);

            if (!is_array($orderData)) {
                $orderResponse['data'] = [];

                return $orderResponse;
            }

            $orderResponse['data'] = $this->normalizeOrderSummary($orderData, $kucoinSymbol);
        } else {
            $orderResponse = $this->queryOrder($account, $symbol, (string) $clientOrderId);
        }

        if (($orderResponse['ok'] ?? false) !== true || !is_array($orderResponse['data'] ?? null)) {
            return $orderResponse;
        }

        $order = $orderResponse['data'];
        $orderStatus = strtoupper((string) ($order['status'] ?? ''));

        if (!in_array($orderStatus, ['FILLED', 'PARTIALLY_FILLED'], true)) {
            return [
                'ok' => true,
                'status' => 'pending',
                'message' => 'Close order is not finalized on the exchange yet.',
                'data' => [
                    'order' => $order,
                    'trades' => [],
                    'exchange_order_id' => (string) ($order['orderId'] ?? $exchangeOrderId),
                    'client_order_id' => (string) ($order['clientOrderId'] ?? $clientOrderId),
                    'order_status' => $orderStatus,
                ],
            ];
        }

        $orderId = (string) ($order['orderId'] ?? $exchangeOrderId ?? '');
        $clientOid = (string) ($order['clientOrderId'] ?? $clientOrderId ?? '');

        $fillsResponse = $this->signedRequest($account, 'GET', '/api/v1/hf/fills', array_filter([
            'orderId' => $orderId !== '' ? $orderId : null,
            'symbol' => $kucoinSymbol,
            'limit' => 100,
        ], fn ($value) => $value !== null && $value !== ''));

        if (($fillsResponse['ok'] ?? false) !== true || !is_array(data_get($fillsResponse, 'data.data.items'))) {
            return $fillsResponse;
        }

        $fills = $this->normalizeFills(data_get($fillsResponse, 'data.data.items', []));
        $executedQty = $this->sum($fills, 'qty');
        $quoteQty = $this->sumNotional($fills);
        $avgPrice = $executedQty > 0 && $quoteQty > 0 ? ($quoteQty / $executedQty) : (float) ($order['avgPrice'] ?? 0);
        $feeTotal = round($this->sum($fills, 'commission'), 8);
        $feeAsset = $this->singleValue($fills, 'commissionAsset');

        return [
            'ok' => true,
            'status' => 'success',
            'message' => null,
            'data' => [
                'order' => $order,
                'trades' => $fills,
                'exchange_order_id' => $orderId,
                'client_order_id' => $clientOid,
                'order_status' => $orderStatus,
                'price_exit' => $avgPrice > 0 ? $avgPrice : null,
                'executed_qty' => $executedQty,
                'quote_qty' => $quoteQty,
                'fee_total' => $feeTotal > 0 ? $feeTotal : null,
                'fee_asset' => $feeAsset,
            ],
        ];
    }

    protected function publicRequest(string $mode, string $method, string $endpoint, array $params = []): array
    {
        $baseUrl = $this->baseUrlForMode($mode);
        $url = rtrim($baseUrl, '/') . '/' . ltrim($endpoint, '/');

        $options = [
            'headers' => [
                'Accept' => 'application/json',
            ],
            'verify' => true,
            'allow_redirects' => false,
        ];

        if (strtoupper($method) === 'GET') {
            $options['query'] = $params;
        } else {
            $options['json'] = $params;
        }

        try {
            $response = $this->client->request($method, $url, $options);

            return $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $params);
        } catch (RequestException $e) {
            return $this->exceptionResponse($e, $params);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $e->getMessage(),
                'data' => null,
                'request' => $params,
            ];
        }
    }

    protected function signedRequest(
        ExchangeApiKey $account,
        string $method,
        string $endpoint,
        array $payload = []
    ): array {
        $baseUrl = $this->baseUrlForAccount($account);
        $method = strtoupper(trim($method));
        $query = $method === 'GET' ? $payload : [];
        $bodyPayload = $method === 'GET' ? [] : $payload;
        $body = $method === 'GET' ? '' : $this->canonicalJson($bodyPayload);
        $queryString = $this->queryString($query);
        $requestPath = $endpoint . ($queryString !== '' ? '?' . $queryString : '');

        $url = rtrim($baseUrl, '/') . '/' . ltrim($endpoint, '/');

        $options = [
            'headers' => $this->kucoinSignedHeaders($account, $method, $requestPath, $body),
            'verify' => true,
            'allow_redirects' => false,
        ];

        if ($method === 'GET') {
            $options['query'] = $query;
        } else {
            $options['body'] = $body;
        }

        try {
            $response = $this->client->request($method, $url, $options);

            return $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $payload);
        } catch (RequestException $e) {
            return $this->exceptionResponse($e, $payload);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $e->getMessage(),
                'data' => null,
                'request' => $payload,
            ];
        }
    }

    protected function formatResponse(int $statusCode, string $body, array $request = []): array
    {
        $decoded = json_decode($body, true);
        $jsonResponse = json_last_error() === JSON_ERROR_NONE && is_array($decoded);
        $code = $jsonResponse ? (string) ($decoded['code'] ?? '') : '';
        $ok = $statusCode >= 200 && $statusCode < 300 && $jsonResponse && $code === '200000';
        $message = $this->responseMessage($statusCode, $body, $jsonResponse ? $decoded : null);

        return [
            'ok' => $ok,
            'status' => $ok ? 'fulfilled' : 'failed',
            'http_status' => $statusCode,
            'message' => $message,
            'data' => $decoded,
            'request' => $request,
        ];
    }

    protected function responseMessage(int $statusCode, string $body, ?array $data): ?string
    {
        if ($data && array_key_exists('msg', $data)) {
            $code = (string) ($data['code'] ?? '');
            $prefix = $code !== '' ? 'KuCoin ' . $code . ': ' : 'KuCoin: ';

            if ($code === '400002') {
                return $prefix
                    . 'Invalid API timestamp. Sync this server or PC date and time with internet time, then try again. '
                    . 'KuCoin rejects signed requests when the local clock is too far from KuCoin server time. '
                    . '(HTTP ' . $statusCode . ')';
            }

            return $prefix . (string) $data['msg'] . ' (HTTP ' . $statusCode . ')';
        }

        if ($statusCode >= 200 && $statusCode < 300 && $data) {
            return null;
        }

        $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
        $excerpt = $excerpt !== '' ? substr($excerpt, 0, 300) : 'KuCoin request failed.';

        return 'HTTP ' . $statusCode . ': ' . $excerpt;
    }

    protected function exceptionResponse(RequestException $e, array $request = []): array
    {
        $response = $e->getResponse();

        if (!$response) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $e->getMessage(),
                'data' => null,
                'request' => $request,
            ];
        }

        return $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $request);
    }

    protected function baseUrlForAccount(ExchangeApiKey $account): string
    {
        return $this->baseUrlForMode($account->is_live ? 'live' : 'testnet');
    }

    protected function baseUrlForMode(string $mode): string
    {
        return $this->settings->baseUrlForExchangeName(self::EXCHANGE_NAME, $mode);
    }

    protected function normalizeSymbolInfo(array $row, string $canonicalSymbol): array
    {
        $baseCurrency = strtoupper((string) ($row['baseCurrency'] ?? ''));
        $quoteCurrency = strtoupper((string) ($row['quoteCurrency'] ?? 'USDT'));

        return [
            'symbol' => $canonicalSymbol,
            'baseAsset' => $baseCurrency,
            'quoteAsset' => $quoteCurrency,
            'filters' => [
                [
                    'filterType' => 'LOT_SIZE',
                    'minQty' => (string) ($row['baseMinSize'] ?? '0'),
                    'maxQty' => (string) ($row['baseMaxSize'] ?? '0'),
                    'stepSize' => (string) ($row['baseIncrement'] ?? '0'),
                ],
                [
                    'filterType' => 'NOTIONAL',
                    'minNotional' => (string) ($row['minFunds'] ?? '0'),
                ],
            ],
        ];
    }

    protected function isUsdtTradingSymbolRow(array $row): bool
    {
        return strtoupper((string) ($row['quoteCurrency'] ?? '')) === 'USDT'
            && ($row['enableTrading'] ?? false) === true
            && trim((string) ($row['symbol'] ?? '')) !== '';
    }

    protected function kucoinSymbolFromCanonical(string $symbol): string
    {
        $symbol = strtoupper(trim($symbol));

        if (str_contains($symbol, '-')) {
            return $symbol;
        }

        $assets = $this->symbolAssets($symbol);

        return $assets['base'] . '-' . $assets['quote'];
    }

    protected function canonicalSymbolFromKucoin(string $symbol): string
    {
        $symbol = strtoupper(trim($symbol));

        if (!str_contains($symbol, '-')) {
            return $symbol;
        }

        return str_replace('-', '', $symbol);
    }

    protected function symbolAssets(string $symbol): array
    {
        $symbol = strtoupper($symbol);

        foreach (['USDT', 'BUSD', 'USDC'] as $quoteAsset) {
            if (str_ends_with($symbol, $quoteAsset)) {
                return [
                    'base' => substr($symbol, 0, -strlen($quoteAsset)) ?: $symbol,
                    'quote' => $quoteAsset,
                ];
            }
        }

        return [
            'base' => substr($symbol, 0, -4) ?: $symbol,
            'quote' => 'USDT',
        ];
    }

    protected function extractBaseAsset(string $symbol): string
    {
        return $this->symbolAssets($symbol)['base'];
    }

    protected function extractQuoteAsset(string $symbol): string
    {
        return $this->symbolAssets($symbol)['quote'];
    }

    protected function findTradeAccountBalance(mixed $accounts, string $currency): array
    {
        if (!is_array($accounts)) {
            return [];
        }

        foreach ($accounts as $account) {
            if (!is_array($account)) {
                continue;
            }

            if (
                strtoupper((string) ($account['currency'] ?? '')) === strtoupper($currency)
                && strtolower((string) ($account['type'] ?? '')) === 'trade'
            ) {
                return $account;
            }
        }

        return [];
    }

    protected function normalizeOrderSummary(array $orderData, string $kucoinSymbol): array
    {
        $canonicalSymbol = $this->canonicalSymbolFromKucoin($kucoinSymbol);
        $assets = $this->symbolAssets($canonicalSymbol);
        $status = strtoupper((string) ($orderData['status'] ?? $orderData['orderStatus'] ?? ''));
        $status = match (strtolower($status)) {
            'done', 'filled' => 'FILLED',
            'open', 'new', 'match', 'active' => 'NEW',
            'canceled', 'cancelled' => 'CANCELED',
            default => $status !== '' ? $status : 'NEW',
        };

        $dealSize = (float) ($orderData['dealSize'] ?? $orderData['filledSize'] ?? 0);
        $dealFunds = (float) ($orderData['dealFunds'] ?? $orderData['filledValue'] ?? 0);
        $avgPrice = (float) ($orderData['dealAveragePrice'] ?? $orderData['avgDealPrice'] ?? 0);

        $orderId = (string) ($orderData['id'] ?? $orderData['orderId'] ?? '');
        $clientOrderId = (string) ($orderData['clientOid'] ?? $orderData['clientOrderId'] ?? '');

        return array_merge($orderData, [
            'status' => $status,
            'orderId' => $orderId,
            'clientOrderId' => $clientOrderId,
            'avgPrice' => $avgPrice > 0 ? (string) $avgPrice : '0',
            'executedQty' => (string) $dealSize,
            'cummulativeQuoteQty' => (string) $dealFunds,
            'baseAsset' => $assets['base'] ?? '',
            'quoteAsset' => $assets['quote'] ?? 'USDT',
            'normalized_order' => NormalizedExchangeData::order($status, $dealSize, $avgPrice, $orderId, $clientOrderId),
        ]);
    }

    protected function normalizeFills(array $fills): array
    {
        return array_map(function (array $fill): array {
            $price = (string) ($fill['price'] ?? $fill['dealPrice'] ?? '0');
            $qty = (string) ($fill['size'] ?? $fill['dealSize'] ?? '0');
            $quoteQty = (string) ($fill['funds'] ?? $fill['value'] ?? '0');
            $commission = (string) ($fill['fee'] ?? $fill['feePay'] ?? $fill['feeTotal'] ?? '0');
            $asset = strtoupper((string) ($fill['feeCurrency'] ?? $fill['feeAsset'] ?? ''));

            return array_merge($fill, [
                'price' => $price,
                'qty' => $qty,
                'quoteQty' => $quoteQty,
                'commission' => $commission,
                'commissionAsset' => $asset,
            ]);
        }, array_filter($fills, 'is_array'));
    }

    protected function sum(array $rows, string $key): float
    {
        return array_sum(array_map(fn (array $row): float => (float) ($row[$key] ?? 0), $rows));
    }

    protected function sumNotional(array $trades): float
    {
        return array_sum(array_map(function (array $trade): float {
            $quoteQty = (float) ($trade['quoteQty'] ?? 0);

            return $quoteQty > 0
                ? $quoteQty
                : (float) ($trade['price'] ?? 0) * (float) ($trade['qty'] ?? 0);
        }, $trades));
    }

    protected function singleValue(array $rows, string $key): ?string
    {
        $values = array_values(array_unique(array_filter(array_map(
            fn (array $row): string => strtoupper((string) ($row[$key] ?? '')),
            $rows
        ))));

        return count($values) === 1 ? $values[0] : null;
    }

    protected function cacheRemember(string $key, $ttl, callable $callback)
    {
        if ($this->canUseCache()) {
            return Cache::remember($key, $ttl, $callback);
        }

        return $callback();
    }

    protected function cacheGet(string $key)
    {
        return $this->canUseCache() ? Cache::get($key) : null;
    }

    protected function cachePut(string $key, mixed $value, $ttl): void
    {
        if (!$this->canUseCache()) {
            return;
        }

        Cache::put($key, $value, $ttl);
    }

    protected function canUseCache(): bool
    {
        try {
            return Container::getInstance()->bound('cache');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function placeStopLossOrder(ExchangeApiKey $account, array $params): array
    {
        return ['status' => 'not_supported'];
    }

    public function placeTakeProfitOrder(ExchangeApiKey $account, array $params): array
    {
        return ['status' => 'not_supported'];
    }

    public function cancelOpenOrders(ExchangeApiKey $account, string $symbol): array
    {
        return ['status' => 'not_supported'];
    }
}

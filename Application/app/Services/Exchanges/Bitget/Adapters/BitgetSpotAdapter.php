<?php

namespace App\Services\Exchanges\Bitget\Adapters;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Bitget\Adapters\Concerns\ResolvesBitgetHosts;
use App\Services\Exchanges\Bitget\Adapters\Concerns\SignsBitgetRequests;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Cache;

class BitgetSpotAdapter implements ExchangeAdapter
{
    use ResolvesBitgetHosts;
    use SignsBitgetRequests;

    private const EXCHANGE_NAME = 'Bitget Spot';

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
        return $this->signedRequest($account, 'GET', '/api/v2/spot/account/info');
    }

    public function symbols(string $mode = 'testnet'): array
    {
        $cacheKey = 'bitget-spot-symbols-' . $mode;

        return $this->cacheRemember($cacheKey, now()->addHour(), function () use ($mode) {
            $response = $this->publicRequest($mode, 'GET', '/api/v2/spot/public/symbols');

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

                $symbols[] = strtoupper((string) ($row['symbol'] ?? ''));
            }

            return array_values(array_unique(array_filter($symbols)));
        });
    }

    public function symbolInfo(string $symbol, string $mode = 'testnet'): array
    {
        $symbol = strtoupper(trim($symbol));
        $cacheKey = 'bitget-spot-symbol-info-' . $mode . '-' . $symbol;

        $cached = $this->cacheGet($cacheKey);

        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $response = $this->publicRequest($mode, 'GET', '/api/v2/spot/public/symbols', [
            'symbol' => $symbol,
        ]);

        if (($response['ok'] ?? false) !== true) {
            return [];
        }

        foreach (data_get($response, 'data.data', []) as $row) {
            if (!is_array($row)) {
                continue;
            }

            if (strtoupper((string) ($row['symbol'] ?? '')) !== $symbol) {
                continue;
            }

            $normalized = $this->normalizeSymbolInfo($row, $symbol);
            $this->cachePut($cacheKey, $normalized, now()->addHour());

            return $normalized;
        }

        return [];
    }

    public function latestPrice(string $symbol, string $mode = 'testnet'): string
    {
        $symbol = strtoupper(trim($symbol));
        $response = $this->publicRequest($mode, 'GET', '/api/v2/spot/market/tickers', [
            'symbol' => $symbol,
        ]);

        return (string) data_get($response, 'data.data.0.lastPr', '0');
    }

    public function changeLeverage(ExchangeApiKey $account, string $symbol, int $leverage, ?string $marginMode = null): array
    {
        return [
            'ok' => true,
            'status' => 'fulfilled',
            'message' => 'Spot trading does not support futures leverage.',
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

        $baseResponse = $this->signedRequest($account, 'GET', '/api/v2/spot/account/assets', [
            'coin' => $baseAsset,
        ]);

        if (($baseResponse['ok'] ?? false) !== true) {
            return [
                'ok' => false,
                'data' => [],
                'raw' => $baseResponse,
                'message' => $baseResponse['message'] ?? null,
            ];
        }

        $quoteResponse = $this->signedRequest($account, 'GET', '/api/v2/spot/account/assets', [
            'coin' => $quoteAsset,
        ]);

        if (($quoteResponse['ok'] ?? false) !== true) {
            return [
                'ok' => false,
                'data' => [],
                'raw' => $quoteResponse,
                'message' => $quoteResponse['message'] ?? null,
            ];
        }

        $baseBalance = $this->firstBalanceRow(data_get($baseResponse, 'data.data', []));
        $quoteBalance = $this->firstBalanceRow(data_get($quoteResponse, 'data.data', []));
        $baseAvailable = (float) ($baseBalance['available'] ?? 0);
        $baseLocked = (float) ($baseBalance['locked'] ?? 0);

        return [
            'ok' => true,
            'data' => [
                'symbol' => $symbol,
                'positionAmt' => $baseAvailable,
                'baseAsset' => $baseAsset,
                'quoteAsset' => $quoteAsset,
                'baseAmount' => $baseAvailable,
                'quoteAmount' => (float) ($quoteBalance['available'] ?? 0),
                'baseLocked' => $baseLocked,
                'normalized_position' => NormalizedExchangeData::position($baseAvailable + $baseLocked),
            ],
        ];
    }

    public function placeMarketOrder(ExchangeApiKey $account, array $order): array
    {
        $symbol = strtoupper((string) ($order['symbol'] ?? ''));
        $side = strtolower((string) ($order['side'] ?? ''));
        $requestedBaseQty = (float) ($order['quantity'] ?? 0);

        if ($requestedBaseQty <= 0) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Calculated order quantity is below minimum size.',
                'data' => null,
            ];
        }

        $size = $requestedBaseQty;

        if ($side === 'buy') {
            $price = (float) $this->latestPrice($symbol, $account->is_live ? 'live' : 'testnet');
            $size = $price > 0 ? ($requestedBaseQty * $price) : 0.0;
        }

        if ($size <= 0) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Unable to determine market-buy quote size for Bitget Spot.',
                'data' => null,
            ];
        }

        $payload = [
            'symbol' => $symbol,
            'side' => $side,
            'orderType' => 'market',
            'size' => $this->displayQuantity($size),
            'clientOid' => (string) ($order['client_order_id'] ?? ''),
        ];

        $response = $this->signedRequest($account, 'POST', '/api/v2/spot/trade/place-order', $payload);
        $response = NormalizedExchangeData::markRejectedSubmission($response, 'data.code', ['40754']);

        if (($response['ok'] ?? false) !== true) {
            return $response;
        }

        $data = data_get($response, 'data.data', []);

        if (!is_array($data)) {
            $response['data'] = [];
            return $response;
        }

        $orderId = (string) ($data['orderId'] ?? '');
        $clientOrderId = (string) ($data['clientOid'] ?? ($payload['clientOid'] ?? ''));
        $response['data'] = array_merge($data, [
            'status' => 'NEW',
            'clientOrderId' => $clientOrderId,
            'orderId' => $orderId,
            'avgPrice' => '0',
            'executedQty' => '0',
            'cummulativeQuoteQty' => '0',
            'normalized_order' => NormalizedExchangeData::order('NEW', 0.0, null, $orderId, $clientOrderId),
        ]);

        return $response;
    }

    public function queryOrder(ExchangeApiKey $account, string $symbol, string $clientOrderId): array
    {
        $symbol = strtoupper(trim($symbol));
        $response = $this->signedRequest($account, 'GET', '/api/v2/spot/trade/orderInfo', [
            'symbol' => $symbol,
            'clientOid' => $clientOrderId,
        ]);

        if (($response['ok'] ?? false) !== true) {
            return $response;
        }

        $data = data_get($response, 'data.data.0', []);

        if (!is_array($data)) {
            $response['data'] = [];
            return $response;
        }

        $response['data'] = $this->normalizeOrder($data);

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

        $orderResponse = $this->queryOrderByReference(
            $account,
            strtoupper(trim($symbol)),
            $clientOrderId,
            $exchangeOrderId
        );

        if (($orderResponse['ok'] ?? false) !== true || !is_array(data_get($orderResponse, 'data'))) {
            return $orderResponse;
        }

        $order = (array) $orderResponse['data'];
        $orderStatus = strtoupper((string) ($order['status'] ?? ''));

        $executedQuantity = (float) ($order['executedQty'] ?? 0);
        $hasTerminalPartialFill = in_array($orderStatus, ['CANCELED', 'CANCELLED'], true)
            && $executedQuantity > 0;

        if (!in_array($orderStatus, ['FILLED', 'PARTIALLY_FILLED'], true) && !$hasTerminalPartialFill) {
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
        $fillsResponse = $this->signedRequest($account, 'GET', '/api/v2/spot/trade/fills', array_filter([
            'symbol' => strtoupper(trim($symbol)),
            'orderId' => $orderId !== '' ? $orderId : null,
            'limit' => 100,
        ], fn ($value) => $value !== null && $value !== ''));

        if (($fillsResponse['ok'] ?? false) !== true || !is_array(data_get($fillsResponse, 'data.data'))) {
            return $fillsResponse;
        }

        $fills = $this->normalizeFills(data_get($fillsResponse, 'data.data', []));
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
                'client_order_id' => (string) ($order['clientOrderId'] ?? $clientOrderId),
                'order_status' => $orderStatus !== '' ? $orderStatus : 'FILLED',
                'price_exit' => $avgPrice > 0 ? $avgPrice : null,
                'executed_qty' => $executedQty,
                'quote_qty' => $quoteQty,
                'fee_total' => $feeTotal > 0 ? $feeTotal : null,
                'fee_asset' => $feeAsset,
            ],
        ];
    }

    protected function queryOrderByReference(
        ExchangeApiKey $account,
        string $symbol,
        ?string $clientOrderId,
        ?string $exchangeOrderId = null
    ): array {
        $params = ['symbol' => strtoupper(trim($symbol))];

        if ($exchangeOrderId) {
            $params['orderId'] = $exchangeOrderId;
        } elseif ($clientOrderId) {
            $params['clientOid'] = $clientOrderId;
        } else {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Missing close order reference.',
                'data' => null,
            ];
        }

        $response = $this->signedRequest($account, 'GET', '/api/v2/spot/trade/orderInfo', $params);

        if (($response['ok'] ?? false) !== true) {
            return $response;
        }

        $data = data_get($response, 'data.data.0', []);

        if (!is_array($data)) {
            $response['data'] = [];
            return $response;
        }

        $response['data'] = $this->normalizeOrder($data);

        return $response;
    }

    protected function publicRequest(string $mode, string $method, string $endpoint, array $params = []): array
    {
        $baseUrl = $this->baseUrlForMode($mode);
        $url = rtrim($baseUrl, '/') . '/' . ltrim($endpoint, '/');

        $options = [
            'headers' => [
                'Accept' => 'application/json',
                'locale' => 'en-US',
            ],
            'verify' => true,
            'allow_redirects' => false,
        ];

        if (strtoupper($method) === 'GET') {
            $options['query'] = $params;
        } else {
            $options['json'] = $params;
        }

        $options = $this->withPublicDnsResolution($url, $options);

        try {
            $response = $this->client->request($method, $url, $options);

            return $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $params);
        } catch (RequestException $e) {
            if ($this->shouldRetryWithoutPublicDnsResolution($e, $options)) {
                return $this->retryWithoutPublicDnsResolution($method, $url, $options, $params);
            }

            return $this->exceptionResponse($e, $params);
        } catch (\Throwable $e) {
            if ($this->shouldRetryWithoutPublicDnsResolution($e, $options)) {
                return $this->retryWithoutPublicDnsResolution($method, $url, $options, $params);
            }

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
        $query = $method === 'GET' ? $this->sortedParams($payload) : [];
        $bodyPayload = $method === 'GET' ? [] : $payload;
        $body = $method === 'GET' ? '' : $this->canonicalJson($bodyPayload);
        $queryString = $this->queryString($query);
        $requestPath = $endpoint . ($queryString !== '' ? '?' . $queryString : '');

        $url = rtrim($baseUrl, '/') . '/' . ltrim($endpoint, '/');
        $headers = $this->bitgetSignedHeaders($account, $method, $requestPath, $body);

        if (!$account->is_live) {
            $headers['paptrading'] = '1';
        }

        $options = [
            'headers' => $headers,
            'verify' => true,
            'allow_redirects' => false,
        ];

        if ($method === 'GET') {
            $options['query'] = $query;
        } else {
            $options['body'] = $body;
        }

        $options = $this->withPublicDnsResolution($url, $options);

        try {
            $response = $this->client->request($method, $url, $options);

            return $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $payload);
        } catch (RequestException $e) {
            if ($this->shouldRetryWithoutPublicDnsResolution($e, $options)) {
                return $this->retryWithoutPublicDnsResolution($method, $url, $options, $payload);
            }

            return $this->exceptionResponse($e, $payload);
        } catch (\Throwable $e) {
            if ($this->shouldRetryWithoutPublicDnsResolution($e, $options)) {
                return $this->retryWithoutPublicDnsResolution($method, $url, $options, $payload);
            }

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
        $ok = $statusCode >= 200 && $statusCode < 300 && $jsonResponse && $code === '00000';
        $message = $this->responseMessage($statusCode, $body, $jsonResponse ? $decoded : null);

        return [
            'ok' => $ok,
            'status' => $ok ? 'fulfilled' : 'failed',
            'http_status' => $statusCode,
            'message' => $message,
            'data' => $decoded,
            'request' => $this->redact($request),
        ];
    }

    protected function responseMessage(int $statusCode, string $body, ?array $data): ?string
    {
        if ($data && array_key_exists('msg', $data)) {
            $code = (string) ($data['code'] ?? '');
            $prefix = $code !== '' ? 'Bitget ' . $code . ': ' : 'Bitget: ';

            return $prefix . (string) $data['msg'] . ' (HTTP ' . $statusCode . ')';
        }

        if ($statusCode >= 200 && $statusCode < 300 && $data) {
            return null;
        }

        $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
        $excerpt = $excerpt !== '' ? substr($excerpt, 0, 300) : 'Bitget request failed.';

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
                'request' => $this->redact($request),
            ];
        }

        return $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $request);
    }

    protected function shouldRetryWithoutPublicDnsResolution(\Throwable $e, array $options): bool
    {
        return isset($options['curl'][CURLOPT_RESOLVE])
            && str_contains($e->getMessage(), 'cURL error 28');
    }

    protected function retryWithoutPublicDnsResolution(string $method, string $url, array $options, array $request = []): array
    {
        $nextPublicDnsOptions = $this->optionsWithNextPublicDnsResolution($url, $options);

        if ($nextPublicDnsOptions !== null) {
            try {
                $response = $this->client->request($method, $url, $nextPublicDnsOptions);
                $formatted = $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $request);
                $formatted['dns_resolve_fallback'] = true;

                return $formatted;
            } catch (\Throwable $e) {
                $options = $nextPublicDnsOptions;
            }
        }

        unset($options['curl'][CURLOPT_RESOLVE]);

        if (($options['curl'] ?? []) === []) {
            unset($options['curl']);
        }

        try {
            $response = $this->client->request($method, $url, $options);
            $formatted = $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $request);
            $formatted['dns_resolve_fallback'] = true;

            return $formatted;
        } catch (RequestException $e) {
            return $this->exceptionResponse($e, $request);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $e->getMessage(),
                'data' => null,
                'request' => $request,
                'dns_resolve_fallback' => true,
            ];
        }
    }

    protected function optionsWithNextPublicDnsResolution(string $url, array $options): ?array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: ($scheme === 'https' ? 443 : 80));
        $currentResolve = $options['curl'][CURLOPT_RESOLVE][0] ?? null;

        if ($host === '' || !$currentResolve) {
            return null;
        }

        $currentIp = null;
        $parts = explode(':', (string) $currentResolve, 3);

        if (count($parts) === 3 && $parts[0] === $host) {
            $currentIp = $parts[2];
        }

        foreach ($this->resolveHostIpsViaPublicDns($host) as $ip) {
            if ($ip === $currentIp) {
                continue;
            }

            $nextOptions = $options;
            $nextOptions['curl'][CURLOPT_RESOLVE] = ["{$host}:{$port}:{$ip}"];

            return $nextOptions;
        }

        return null;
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
        $quantityPrecision = (int) ($row['quantityPrecision'] ?? 0);
        $minTradeAmount = (string) ($row['minTradeAmount'] ?? '0');
        $maxTradeAmount = (string) ($row['maxTradeAmount'] ?? '0');

        return [
            'symbol' => $canonicalSymbol,
            'baseAsset' => strtoupper((string) ($row['baseCoin'] ?? '')),
            'quoteAsset' => strtoupper((string) ($row['quoteCoin'] ?? 'USDT')),
            'filters' => [
                [
                    'filterType' => 'LOT_SIZE',
                    'minQty' => $minTradeAmount,
                    'maxQty' => $maxTradeAmount,
                    'stepSize' => $this->stepSizeForPrecision($quantityPrecision),
                ],
                [
                    'filterType' => 'NOTIONAL',
                    'minNotional' => (string) ($row['minTradeUSDT'] ?? '0'),
                ],
            ],
        ];
    }

    protected function normalizeOrder(array $order): array
    {
        $status = strtolower((string) ($order['status'] ?? ''));

        $normalizedStatus = match ($status) {
            'filled' => 'FILLED',
            'partially_filled' => 'PARTIALLY_FILLED',
            'canceled', 'cancelled' => 'CANCELED',
            'live' => 'NEW',
            default => strtoupper($status !== '' ? $status : 'NEW'),
        };

        $orderId = (string) ($order['orderId'] ?? '');
        $clientOrderId = (string) ($order['clientOid'] ?? $order['clientOrderId'] ?? '');
        $averagePrice = (float) ($order['priceAvg'] ?? 0);
        $executedQuantity = (float) ($order['baseVolume'] ?? 0);

        return array_merge($order, [
            'status' => $normalizedStatus,
            'orderId' => $orderId,
            'clientOrderId' => $clientOrderId,
            'avgPrice' => (string) $averagePrice,
            'executedQty' => (string) $executedQuantity,
            'cummulativeQuoteQty' => (string) ($order['quoteVolume'] ?? '0'),
            'normalized_order' => NormalizedExchangeData::order($normalizedStatus, $executedQuantity, $averagePrice, $orderId, $clientOrderId),
        ]);
    }

    protected function normalizeFills(array $fills): array
    {
        return array_map(function (array $fill): array {
            $fee = (float) data_get($fill, 'feeDetail.totalFee', 0);
            $fee = abs($fee);

            return array_merge($fill, [
                'price' => (string) ($fill['priceAvg'] ?? $fill['price'] ?? '0'),
                'qty' => (string) ($fill['size'] ?? $fill['baseVolume'] ?? '0'),
                'quoteQty' => (string) ($fill['amount'] ?? $fill['quoteVolume'] ?? '0'),
                'commission' => (string) $fee,
                'commissionAsset' => strtoupper((string) data_get($fill, 'feeDetail.feeCoin', '')),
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

    protected function extractBaseAsset(string $symbol): string
    {
        $symbol = strtoupper(trim($symbol));

        return str_ends_with($symbol, 'USDT')
            ? substr($symbol, 0, -strlen('USDT'))
            : $symbol;
    }

    protected function extractQuoteAsset(string $symbol): string
    {
        $symbol = strtoupper(trim($symbol));

        return str_ends_with($symbol, 'USDT') ? 'USDT' : 'USDT';
    }

    protected function isUsdtTradingSymbolRow(array $row): bool
    {
        return strtoupper((string) ($row['quoteCoin'] ?? '')) === 'USDT'
            && strtolower((string) ($row['status'] ?? '')) === 'online'
            && trim((string) ($row['symbol'] ?? '')) !== '';
    }

    protected function firstBalanceRow(mixed $data): array
    {
        if (!is_array($data)) {
            return [];
        }

        $first = $data[0] ?? null;

        return is_array($first) ? $first : [];
    }

    protected function displayQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 8, '.', ''), '0'), '.') ?: '0';
    }

    protected function redact(array $payload): array
    {
        return array_merge($payload, [
            'api_key' => isset($payload['api_key']) ? '***' : null,
            'api_secret' => isset($payload['api_secret']) ? '***' : null,
            'key' => isset($payload['key']) ? '***' : null,
            'secret' => isset($payload['secret']) ? '***' : null,
            'passphrase' => isset($payload['passphrase']) ? '***' : null,
        ]);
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

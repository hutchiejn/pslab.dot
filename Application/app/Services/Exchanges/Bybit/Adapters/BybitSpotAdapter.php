<?php

namespace App\Services\Exchanges\Bybit\Adapters;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Bybit\Adapters\Concerns\ResolvesBybitHosts;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

class BybitSpotAdapter implements ExchangeAdapter
{
    use ResolvesBybitHosts;

    private const CATEGORY = 'spot';
    private const EXCHANGE_NAME = 'Bybit Spot';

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
        return $this->signedRequest($account, 'GET', '/v5/account/wallet-balance', [
            'accountType' => 'UNIFIED',
        ]);
    }

    public function symbols(string $mode = 'testnet'): array
    {
        $symbols = [];
        $cursor = null;

        do {
            $params = array_filter([
                'category' => self::CATEGORY,
                'limit' => 1000,
                'cursor' => $cursor,
            ], fn ($value) => $value !== null && $value !== '');

            $response = $this->publicRequest($mode, 'GET', '/v5/market/instruments-info', $params);

            if (($response['ok'] ?? false) !== true) {
                break;
            }

            foreach (data_get($response, 'data.result.list', []) as $instrument) {
                if (!$this->isUsdtSpotTradingInstrument($instrument)) {
                    continue;
                }

                $symbols[] = strtoupper((string) ($instrument['symbol'] ?? ''));
            }

            $cursor = (string) data_get($response, 'data.result.nextPageCursor', '');
        } while ($cursor !== '');

        return array_values(array_unique(array_filter($symbols)));
    }

    public function symbolInfo(string $symbol, string $mode = 'testnet'): array
    {
        $symbol = strtoupper($symbol);
        $response = $this->publicRequest($mode, 'GET', '/v5/market/instruments-info', [
            'category' => self::CATEGORY,
            'symbol' => $symbol,
        ]);

        if (($response['ok'] ?? false) !== true) {
            return [];
        }

        foreach (data_get($response, 'data.result.list', []) as $instrument) {
            if (strtoupper((string) ($instrument['symbol'] ?? '')) === $symbol) {
                return $this->normalizeInstrument($instrument);
            }
        }

        return [];
    }

    public function latestPrice(string $symbol, string $mode = 'testnet'): string
    {
        $response = $this->publicRequest($mode, 'GET', '/v5/market/tickers', [
            'category' => self::CATEGORY,
            'symbol' => strtoupper($symbol),
        ]);

        return (string) data_get($response, 'data.result.list.0.lastPrice', '0');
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
        $quoteAsset = 'USDT';
        $response = $this->signedRequest($account, 'GET', '/v5/account/wallet-balance', [
            'accountType' => 'UNIFIED',
            'coin' => $baseAsset . ',' . $quoteAsset,
        ]);

        if (($response['ok'] ?? false) !== true) {
            return [
                'ok' => false,
                'data' => [],
                'raw' => $response,
                'message' => $response['message'] ?? null,
                'dns_resolve_fallback' => $response['dns_resolve_fallback'] ?? null,
            ];
        }

        $coins = data_get($response, 'data.result.list.0.coin', []);
        $baseBalance = $this->findCoinBalance($coins, $baseAsset);
        $quoteBalance = $this->findCoinBalance($coins, $quoteAsset);
        $baseAvailable = $this->availableBalance($baseBalance);
        $quoteAvailable = $this->availableBalance($quoteBalance);
        $baseWalletBalance = (float) ($baseBalance['walletBalance'] ?? 0);
        $baseLocked = (float) ($baseBalance['locked'] ?? 0);
        $baseTotal = $baseWalletBalance > 0 ? $baseWalletBalance : ($baseAvailable + $baseLocked);

        return [
            'ok' => true,
            'data' => [
                'symbol' => $symbol,
                'positionAmt' => $baseAvailable,
                'baseAsset' => $baseAsset,
                'quoteAsset' => $quoteAsset,
                'baseAmount' => $baseAvailable,
                'quoteAmount' => $quoteAvailable,
                'baseLocked' => $baseLocked,
                'quoteLocked' => (float) ($quoteBalance['locked'] ?? 0),
                'baseWalletBalance' => $baseWalletBalance,
                'quoteWalletBalance' => (float) ($quoteBalance['walletBalance'] ?? 0),
                'normalized_position' => NormalizedExchangeData::position($baseTotal),
            ],
            'raw' => $response,
            'message' => $response['message'] ?? null,
            'dns_resolve_fallback' => $response['dns_resolve_fallback'] ?? null,
        ];
    }

    public function placeMarketOrder(ExchangeApiKey $account, array $order): array
    {
        $response = $this->signedRequest($account, 'POST', '/v5/order/create', [
            'category' => self::CATEGORY,
            'symbol' => strtoupper((string) $order['symbol']),
            'side' => $this->normalizeSide((string) $order['side']),
            'orderType' => 'Market',
            'qty' => (string) $order['quantity'],
            'marketUnit' => 'baseCoin',
            'orderLinkId' => (string) $order['client_order_id'],
        ]);

        $response = NormalizedExchangeData::markRejectedSubmission($response, 'data.retCode', ['110007', '170131', '170136', '170140']);

        if (($response['ok'] ?? false) !== true) {
            return $response;
        }

        $result = data_get($response, 'data.result', []);
        $response['data'] = is_array($result) ? $this->normalizeOrderCreateResult($result) : [];

        return $response;
    }

    public function queryOrder(ExchangeApiKey $account, string $symbol, string $clientOrderId): array
    {
        return $this->queryOrderByReference($account, strtoupper($symbol), $clientOrderId, null);
    }

    public function closeOrderDetails(
        ExchangeApiKey $account,
        string $symbol,
        ?string $clientOrderId,
        ?string $exchangeOrderId = null
    ): array {
        $symbol = strtoupper($symbol);

        if (!$clientOrderId && !$exchangeOrderId) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Missing close order reference.',
                'data' => null,
            ];
        }

        $orderResponse = $this->queryOrderByReference($account, $symbol, $clientOrderId, $exchangeOrderId);

        if (($orderResponse['ok'] ?? false) !== true || !is_array($orderResponse['data'] ?? null)) {
            return $orderResponse;
        }

        $order = $orderResponse['data'];
        $status = (string) ($order['status'] ?? '');

        if (!in_array($status, ['FILLED', 'PARTIALLY_FILLED'], true)) {
            return [
                'ok' => true,
                'status' => 'pending',
                'message' => 'Close order is not finalized on the exchange yet.',
                'data' => [
                    'order' => $order,
                    'trades' => [],
                    'exchange_order_id' => (string) ($order['orderId'] ?? $exchangeOrderId),
                    'client_order_id' => (string) ($order['orderLinkId'] ?? $clientOrderId),
                    'order_status' => $status,
                ],
            ];
        }

        $orderId = (string) ($order['orderId'] ?? $exchangeOrderId ?? '');
        $orderLinkId = (string) ($order['orderLinkId'] ?? $clientOrderId ?? '');
        $tradesResponse = $this->executionDetails($account, $symbol, $orderId, $orderLinkId);

        if (($tradesResponse['ok'] ?? false) !== true || !is_array(data_get($tradesResponse, 'data.result.list'))) {
            return $tradesResponse;
        }

        $trades = $this->normalizeTrades(data_get($tradesResponse, 'data.result.list', []));
        $executedQty = $this->sum($trades, 'qty');
        $quoteQty = $this->sumNotional($trades);
        $avgPrice = $this->averagePrice($trades, (float) ($order['avgPrice'] ?? 0));
        $feeTotal = round($this->sum($trades, 'commission'), 8);
        $feeAsset = $this->singleValue($trades, 'commissionAsset');

        return [
            'ok' => true,
            'status' => 'success',
            'message' => null,
            'data' => [
                'order' => $order,
                'trades' => $trades,
                'exchange_order_id' => $orderId,
                'client_order_id' => $orderLinkId,
                'order_status' => $status,
                'price_exit' => $avgPrice > 0 ? $avgPrice : null,
                'executed_qty' => $executedQty > 0 ? $executedQty : (float) ($order['executedQty'] ?? 0),
                'quote_qty' => $quoteQty > 0 ? $quoteQty : (float) ($order['cummulativeQuoteQty'] ?? 0),
                'net_pnl' => null,
                'fee_total' => $feeTotal > 0 ? $feeTotal : null,
                'fee_asset' => $feeAsset,
            ],
        ];
    }

    protected function queryOrderByReference(
        ExchangeApiKey $account,
        string $symbol,
        ?string $clientOrderId,
        ?string $exchangeOrderId
    ): array {
        $params = [
            'category' => self::CATEGORY,
            'symbol' => $symbol,
        ];

        if ($exchangeOrderId) {
            $params['orderId'] = $exchangeOrderId;
        } elseif ($clientOrderId) {
            $params['orderLinkId'] = $clientOrderId;
        }

        $realtimeResponse = $this->signedRequest($account, 'GET', '/v5/order/realtime', $params);

        if (($realtimeResponse['ok'] ?? false) !== true) {
            return $realtimeResponse;
        }

        $order = data_get($realtimeResponse, 'data.result.list.0');
        if (is_array($order)) {
            $realtimeResponse['data'] = $this->normalizeOrder($order);

            return $realtimeResponse;
        }

        // Bybit clears recent closed-order realtime records during service restarts/releases.
        // Order history is the authoritative read-only fallback for the same orderId/orderLinkId.
        $historyResponse = $this->signedRequest($account, 'GET', '/v5/order/history', $params);
        if (($historyResponse['ok'] ?? false) !== true) {
            return $historyResponse;
        }

        $order = data_get($historyResponse, 'data.result.list.0');
        if (!is_array($order)) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Bybit Spot order was not found.',
                'data' => null,
                'raw' => [
                    'realtime' => $realtimeResponse,
                    'history' => $historyResponse,
                ],
            ];
        }

        $historyResponse['data'] = $this->normalizeOrder($order);

        return $historyResponse;
    }

    protected function executionDetails(ExchangeApiKey $account, string $symbol, string $orderId, string $orderLinkId): array
    {
        $params = [
            'category' => self::CATEGORY,
            'symbol' => $symbol,
            'limit' => 100,
        ];

        if ($orderId !== '') {
            $params['orderId'] = $orderId;
        } elseif ($orderLinkId !== '') {
            $params['orderLinkId'] = $orderLinkId;
        }

        return $this->signedRequest($account, 'GET', '/v5/execution/list', $params);
    }

    public function signedHeaders(
        string $apiKey,
        string $secret,
        string $payload,
        ?int $timestamp = null,
        int $recvWindow = 30000
    ): array {
        $timestamp = $timestamp ?? (int) floor(microtime(true) * 1000);
        $signaturePayload = (string) $timestamp . $apiKey . (string) $recvWindow . $payload;

        return [
            'X-BAPI-API-KEY' => $apiKey,
            'X-BAPI-TIMESTAMP' => (string) $timestamp,
            'X-BAPI-RECV-WINDOW' => (string) $recvWindow,
            'X-BAPI-SIGN-TYPE' => '2',
            'X-BAPI-SIGN' => hash_hmac('sha256', $signaturePayload, $secret),
            'Accept' => 'application/json',
        ];
    }

    protected function publicRequest(string $mode, string $method, string $path, array $params = []): array
    {
        $url = $this->baseUrlForMode($mode) . $path;
        $options = [
            'query' => $this->sortedParams($params),
            'verify' => true,
            'allow_redirects' => false,
        ];
        $options = $this->withPublicDnsResolution($url, $options);

        try {
            $response = $this->client->request($method, $url, $options);

            return $this->formatResponse($response->getStatusCode(), (string) $response->getBody());
        } catch (RequestException $e) {
            if ($this->shouldRetryWithoutPublicDnsResolution($e, $options)) {
                return $this->retryWithoutPublicDnsResolution($method, $url, $options);
            }

            return $this->exceptionResponse($e);
        } catch (\Throwable $e) {
            if ($this->shouldRetryWithoutPublicDnsResolution($e, $options)) {
                return $this->retryWithoutPublicDnsResolution($method, $url, $options);
            }

            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $e->getMessage(),
                'data' => null,
            ];
        }
    }

    protected function signedRequest(ExchangeApiKey $account, string $method, string $path, array $params = []): array
    {
        $method = strtoupper($method);
        $params = $this->sortedParams($params);
        $payload = $method === 'GET'
            ? http_build_query($params, '', '&', PHP_QUERY_RFC3986)
            : json_encode($params, JSON_UNESCAPED_SLASHES);
        $payload = $payload === false ? '' : $payload;

        $lastResponse = null;

        foreach ($this->bybitSignedBaseUrls($account, self::EXCHANGE_NAME) as $baseUrl) {
            $response = $this->signedRequestToBaseUrl($account, $method, $baseUrl . $path, $params, $payload);

            if (($response['ok'] ?? false) === true) {
                $this->rememberBybitSignedBaseUrl($account, self::EXCHANGE_NAME, $baseUrl);

                return $response;
            }

            $lastResponse = $response;

            if ($account->is_live || !$this->isBybitEndpointMismatchResponse($response)) {
                return $response;
            }
        }

        if (is_array($lastResponse) && !$account->is_live) {
            $lastResponse['message'] = $this->bybitSandboxAuthenticationMessage();
        }

        return $lastResponse ?? [
            'ok' => false,
            'status' => 'failed',
            'message' => 'No Bybit API endpoint is configured for this account.',
            'data' => null,
            'request' => $this->redact($params),
        ];
    }

    protected function signedRequestToBaseUrl(
        ExchangeApiKey $account,
        string $method,
        string $url,
        array $params,
        string $payload
    ): array {

        $options = [
            'headers' => $this->signedHeaders(
                (string) $account->key,
                (string) $account->secret,
                $payload
            ),
            'verify' => true,
            'allow_redirects' => false,
        ];

        if ($method === 'GET') {
            $options['query'] = $params;
        } else {
            $options['headers']['Content-Type'] = 'application/json';
            $options['body'] = $payload;
        }

        $options = $this->withPublicDnsResolution($url, $options);

        try {
            $response = $this->client->request($method, $url, $options);

            return $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $this->redact($params));
        } catch (RequestException $e) {
            if ($this->shouldRetryWithoutPublicDnsResolution($e, $options)) {
                return $this->retryWithoutPublicDnsResolution($method, $url, $options, $this->redact($params));
            }

            return $this->exceptionResponse($e, $this->redact($params));
        } catch (\Throwable $e) {
            if ($this->shouldRetryWithoutPublicDnsResolution($e, $options)) {
                return $this->retryWithoutPublicDnsResolution($method, $url, $options, $this->redact($params));
            }

            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $e->getMessage(),
                'data' => null,
                'request' => $this->redact($params),
            ];
        }
    }

    protected function formatResponse(int $statusCode, string $body, array $request = []): array
    {
        $data = json_decode($body, true);
        $jsonResponse = json_last_error() === JSON_ERROR_NONE && is_array($data);
        $retCode = $jsonResponse ? (int) ($data['retCode'] ?? -1) : -1;
        $ok = $statusCode >= 200 && $statusCode < 300 && $jsonResponse && $retCode === 0;

        return [
            'ok' => $ok,
            'status' => $ok ? 'fulfilled' : 'failed',
            'http_status' => $statusCode,
            'message' => $this->responseMessage($statusCode, $body, $jsonResponse ? $data : null),
            'data' => $data,
            'request' => $request,
        ];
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

    protected function responseMessage(int $statusCode, string $body, ?array $data): ?string
    {
        if ($data && (int) ($data['retCode'] ?? -1) !== 0) {
            $retCode = (int) ($data['retCode'] ?? -1);

            return 'Bybit ' . ($data['retCode'] ?? 'error') . ': ' . $this->retCodeMessage($retCode, $data['retMsg'] ?? null) . ' (HTTP ' . $statusCode . ')';
        }

        if ($statusCode >= 200 && $statusCode < 300 && $data) {
            return null;
        }

        if ($statusCode === 401) {
            return 'HTTP 401: Bybit authentication failed. Check that this is a system-generated HMAC API key for the selected live or demo endpoint, with account and spot trade permissions enabled.';
        }

        $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
        $excerpt = $excerpt !== '' ? substr($excerpt, 0, 300) : 'Bybit request failed.';

        return 'HTTP ' . $statusCode . ': ' . $excerpt;
    }

    protected function retCodeMessage(int $retCode, mixed $retMsg): string
    {
        return match ($retCode) {
            110007 => 'Available balance is not enough for this new order. Add funds or reduce the bot spot order size.',
            default => (string) ($retMsg ?? 'Request failed'),
        };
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

    protected function normalizeInstrument(array $instrument): array
    {
        $lotSize = $instrument['lotSizeFilter'] ?? [];
        $stepSize = (string) ($lotSize['basePrecision'] ?? $lotSize['qtyStep'] ?? '0');
        $minNotional = (string) ($lotSize['minOrderAmt'] ?? $lotSize['minNotionalValue'] ?? '0');
        $normalized = $instrument;
        $normalized['symbol'] = strtoupper((string) ($instrument['symbol'] ?? ''));
        $normalized['filters'] = [
            [
                'filterType' => 'MARKET_LOT_SIZE',
                'minQty' => (string) ($lotSize['minOrderQty'] ?? '0'),
                'maxQty' => (string) ($lotSize['maxMktOrderQty'] ?? $lotSize['maxOrderQty'] ?? '0'),
                'stepSize' => $stepSize,
            ],
            [
                'filterType' => 'NOTIONAL',
                'minNotional' => $minNotional,
            ],
        ];

        return $normalized;
    }

    protected function findCoinBalance(mixed $coins, string $asset): array
    {
        if (!is_array($coins)) {
            return [];
        }

        foreach ($coins as $coin) {
            if (is_array($coin) && strtoupper((string) ($coin['coin'] ?? '')) === strtoupper($asset)) {
                return $coin;
            }
        }

        return [];
    }

    protected function availableBalance(array $balance): float
    {
        if (array_key_exists('free', $balance) && $balance['free'] !== '') {
            return (float) $balance['free'];
        }

        $wallet = (float) ($balance['walletBalance'] ?? 0);
        $locked = (float) ($balance['locked'] ?? 0);

        return max(0.0, $wallet - $locked);
    }

    protected function normalizeOrder(array $order): array
    {
        $normalized = $order;
        $normalized['status'] = $this->normalizeOrderStatus((string) ($order['orderStatus'] ?? ''));
        $normalized['clientOrderId'] = (string) ($order['orderLinkId'] ?? '');
        $normalized['avgPrice'] = (string) ($order['avgPrice'] ?? '0');
        $normalized['executedQty'] = (string) ($order['cumExecQty'] ?? '0');
        $normalized['cummulativeQuoteQty'] = (string) ($order['cumExecValue'] ?? '0');
        $normalized['normalized_order'] = NormalizedExchangeData::order(
            $normalized['status'],
            (float) $normalized['executedQty'],
            (float) $normalized['avgPrice'],
            isset($order['orderId']) ? (string) $order['orderId'] : null,
            $normalized['clientOrderId']
        );

        return $normalized;
    }

    protected function normalizeOrderCreateResult(array $order): array
    {
        $clientOrderId = (string) ($order['orderLinkId'] ?? '');

        return array_merge($order, [
            'clientOrderId' => $clientOrderId,
            'normalized_order' => NormalizedExchangeData::order(
                'NEW',
                0.0,
                null,
                isset($order['orderId']) ? (string) $order['orderId'] : null,
                $clientOrderId
            ),
        ]);
    }

    protected function normalizeTrades(array $trades): array
    {
        return array_map(function (array $trade): array {
            return array_merge($trade, [
                'price' => (string) ($trade['execPrice'] ?? '0'),
                'qty' => (string) ($trade['execQty'] ?? '0'),
                'quoteQty' => (string) ($trade['execValue'] ?? '0'),
                'commission' => (string) ($trade['execFee'] ?? '0'),
                'commissionAsset' => strtoupper((string) ($trade['feeCurrency'] ?? '')),
            ]);
        }, array_filter($trades, 'is_array'));
    }

    protected function normalizeSide(string $side): string
    {
        return strtoupper($side) === 'SELL' ? 'Sell' : 'Buy';
    }

    protected function normalizeOrderStatus(string $status): string
    {
        return match (strtolower($status)) {
            'filled' => 'FILLED',
            'partiallyfilled' => 'PARTIALLY_FILLED',
            'new' => 'NEW',
            'cancelled' => 'CANCELED',
            'rejected' => 'REJECTED',
            default => strtoupper($status),
        };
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

    protected function averagePrice(array $trades, float $fallback = 0): float
    {
        $quantity = $this->sum($trades, 'qty');
        $notional = $this->sumNotional($trades);

        return $quantity > 0 && $notional > 0 ? $notional / $quantity : $fallback;
    }

    protected function singleValue(array $rows, string $key): ?string
    {
        $values = array_values(array_unique(array_filter(array_map(
            fn (array $row): string => strtoupper((string) ($row[$key] ?? '')),
            $rows
        ))));

        return count($values) === 1 ? $values[0] : null;
    }

    protected function isUsdtSpotTradingInstrument(mixed $instrument): bool
    {
        return is_array($instrument)
            && strtoupper((string) ($instrument['status'] ?? '')) === 'TRADING'
            && strtoupper((string) ($instrument['quoteCoin'] ?? '')) === 'USDT'
            && trim((string) ($instrument['symbol'] ?? '')) !== '';
    }

    protected function extractBaseAsset(string $symbol): string
    {
        foreach (['USDT', 'USDC', 'BUSD'] as $quoteAsset) {
            if (str_ends_with($symbol, $quoteAsset)) {
                return substr($symbol, 0, -strlen($quoteAsset));
            }
        }

        return substr($symbol, 0, -4) ?: $symbol;
    }

    protected function sortedParams(array $params): array
    {
        ksort($params);

        return $params;
    }

    protected function baseUrlForAccount(ExchangeApiKey $account): string
    {
        return $this->baseUrlForMode($account->is_live ? 'live' : 'testnet');
    }

    protected function baseUrlForMode(string $mode): string
    {
        return $this->settings->baseUrlForExchangeName(self::EXCHANGE_NAME, $mode);
    }

    protected function redact(array $payload): array
    {
        unset($payload['signature']);

        return $payload;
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

<?php

namespace App\Services\Exchanges\Bitget\Adapters;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Bitget\Adapters\Concerns\ResolvesBitgetHosts;
use App\Services\Exchanges\Bitget\Adapters\Concerns\SignsBitgetRequests;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use DomainException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Cache;

class BitgetFuturesAdapter implements ExchangeAdapter, VerifiesTestnetEndpoint
{
    use ResolvesBitgetHosts;
    use SignsBitgetRequests;

    private const EXCHANGE_NAME = 'Bitget Futures';
    private const PRODUCT_TYPE = 'USDT-FUTURES';
    private const MARGIN_COIN = 'USDT';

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

    public function assertTestnetEndpoint(ExchangeApiKey $account): void
    {
        $parts = parse_url($this->baseUrlForAccount($account));

        if (
            $account->is_live
            || !is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== 'api.bitget.com'
            || isset($parts['port'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)
        ) {
            throw new DomainException('The Bitget Futures TESTNET endpoint is not approved for isolated SL/TP execution.');
        }
    }

    public function testConnection(ExchangeApiKey $account): array
    {
        return $this->signedRequest($account, 'GET', '/api/v2/mix/account/accounts', [
            'productType' => self::PRODUCT_TYPE,
        ]);
    }

    public function symbols(string $mode = 'testnet'): array
    {
        $cacheKey = 'bitget-futures-symbols-' . $mode;

        return $this->cacheRemember($cacheKey, now()->addHour(), function () use ($mode) {
            $response = $this->publicRequest($mode, 'GET', '/api/v2/mix/market/contracts', [
                'productType' => self::PRODUCT_TYPE,
            ]);

            if (($response['ok'] ?? false) !== true) {
                return [];
            }

            $symbols = [];

            foreach (data_get($response, 'data.data', []) as $contract) {
                if (!is_array($contract)) {
                    continue;
                }

                if (!$this->isUsdtPerpContract($contract)) {
                    continue;
                }

                $symbols[] = strtoupper((string) ($contract['symbol'] ?? ''));
            }

            return array_values(array_unique(array_filter($symbols)));
        });
    }

    public function symbolInfo(string $symbol, string $mode = 'testnet'): array
    {
        $symbol = strtoupper(trim($symbol));
        $cacheKey = 'bitget-futures-symbol-info-' . $mode . '-' . $symbol;

        $cached = $this->cacheGet($cacheKey);

        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $response = $this->publicRequest($mode, 'GET', '/api/v2/mix/market/contracts', [
            'productType' => self::PRODUCT_TYPE,
            'symbol' => $symbol,
        ]);

        if (($response['ok'] ?? false) !== true) {
            return [];
        }

        foreach (data_get($response, 'data.data', []) as $contract) {
            if (!is_array($contract)) {
                continue;
            }

            if (strtoupper((string) ($contract['symbol'] ?? '')) !== $symbol) {
                continue;
            }

            $normalized = $this->normalizeSymbolInfo($contract, $symbol);
            $this->cachePut($cacheKey, $normalized, now()->addHour());

            return $normalized;
        }

        return [];
    }

    public function latestPrice(string $symbol, string $mode = 'testnet'): string
    {
        $symbol = strtoupper(trim($symbol));
        $response = $this->publicRequest($mode, 'GET', '/api/v2/mix/market/symbol-price', [
            'productType' => self::PRODUCT_TYPE,
            'symbol' => $symbol,
        ]);

        return (string) data_get($response, 'data.data.0.price', data_get($response, 'data.data.0.markPrice', '0'));
    }

    public function changeLeverage(ExchangeApiKey $account, string $symbol, int $leverage, ?string $marginMode = null): array
    {
        $symbol = strtoupper(trim($symbol));
        $switchResponse = $this->switchMarginMode($account, $symbol, $marginMode);

        if (($switchResponse['ok'] ?? false) !== true) {
            return $switchResponse;
        }

        $positionMode = $this->positionMode($account, $symbol);
        $payload = $this->leveragePayload($symbol, $leverage, $positionMode);

        $response = $this->signedRequest($account, 'POST', '/api/v2/mix/account/set-leverage', $payload);

        if (($response['ok'] ?? false) !== true && $this->shouldRetryAsHedgeLeveragePayload($response, $payload)) {
            $payload = $this->leveragePayload($symbol, $leverage, 'hedge_mode');
            $this->cachePut($this->positionModeCacheKey($account, $symbol), 'hedge_mode', now()->addMinutes(5));

            return $this->signedRequest($account, 'POST', '/api/v2/mix/account/set-leverage', $payload);
        }

        return $response;
    }

    public function addPositionMargin(ExchangeApiKey $account, string $symbol, string $amount, ?string $positionSide = null): array
    {
        return $this->signedRequest($account, 'POST', '/api/v2/mix/account/set-margin', [
            'symbol' => strtoupper(trim($symbol)),
            'productType' => self::PRODUCT_TYPE,
            'marginCoin' => self::MARGIN_COIN,
            'amount' => $amount,
            'holdSide' => strtolower((string) $positionSide) === 'short' ? 'short' : 'long',
        ]);
    }

    public function position(ExchangeApiKey $account, string $symbol): array
    {
        $symbol = strtoupper(trim($symbol));
        $response = $this->signedRequest($account, 'GET', '/api/v2/mix/position/all-position', [
            'productType' => self::PRODUCT_TYPE,
            'marginCoin' => self::MARGIN_COIN,
        ]);

        if (($response['ok'] ?? false) !== true || !is_array(data_get($response, 'data.data'))
            || !array_is_list(data_get($response, 'data.data'))) {
            return [
                'ok' => false,
                'data' => [],
                'raw' => $response,
                'message' => $response['message'] ?? null,
            ];
        }

        try {
            $matching = NormalizedExchangeData::singlePositionRow(data_get($response, 'data.data'), $symbol, 'symbol', 'total');
        } catch (DomainException $exception) {
            return ['ok' => false, 'data' => [], 'raw' => $response, 'message' => $exception->getMessage()];
        }

        if (!is_array($matching)) {
            return [
                'ok' => true,
                'data' => [
                    'symbol' => $symbol,
                    'positionAmt' => '0',
                    'entryPrice' => '0',
                    'markPrice' => '0',
                    'unRealizedProfit' => '0',
                    'normalized_position' => NormalizedExchangeData::position(0.0),
                ],
                'raw' => $response,
            ];
        }

        $total = (string) ($matching['total'] ?? '0');
        $holdSide = strtolower((string) ($matching['holdSide'] ?? ''));
        $positionAmt = match ($holdSide) {
            'short' => '-' . ltrim($total, '+'),
            'long' => ltrim($total, '+'),
            default => ltrim($total, '+'),
        };

        return [
            'ok' => true,
            'data' => array_merge($matching, [
                'symbol' => $symbol,
                'positionAmt' => $positionAmt,
                'entryPrice' => (string) ($matching['openPriceAvg'] ?? '0'),
                'markPrice' => (string) ($matching['markPrice'] ?? '0'),
                'unRealizedProfit' => (string) ($matching['unrealizedPL'] ?? '0'),
                'normalized_position' => NormalizedExchangeData::position(
                    (float) $positionAmt,
                    (float) ($matching['openPriceAvg'] ?? 0),
                    (float) ($matching['markPrice'] ?? 0),
                    isset($matching['unrealizedPL']) ? (float) $matching['unrealizedPL'] : null,
                    null // Bitget marginSize is occupied position margin and can include manually added isolated collateral.
                ),
            ]),
            'raw' => $response,
        ];
    }

    public function placeMarketOrder(ExchangeApiKey $account, array $order): array
    {
        $symbol = strtoupper((string) ($order['symbol'] ?? ''));
        $requestedQty = (float) ($order['quantity'] ?? 0);

        if ($requestedQty <= 0) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Calculated order quantity is below minimum size.',
                'data' => null,
            ];
        }

        $requestedSide = strtolower((string) ($order['side'] ?? ''));
        $reduceOnly = (bool) ($order['reduce_only'] ?? false);
        $marginMode = $this->normalizeMarginMode((string) ($order['margin_mode'] ?? ''));

        if (!$reduceOnly && $marginMode === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Bitget Futures order is missing a saved margin mode. Edit the bot, choose isolated or cross, then save before opening new trades.',
                'data' => null,
            ];
        }

        $positionMode = $this->positionMode($account, $symbol);
        $payload = $this->marketOrderPayload(
            $account,
            $symbol,
            $requestedQty,
            $requestedSide,
            $reduceOnly,
            $positionMode,
            (string) ($order['client_order_id'] ?? ''),
            $marginMode
        );

        $response = $this->signedRequest($account, 'POST', '/api/v2/mix/order/place-order', $payload);

        if (($response['ok'] ?? false) !== true) {
            if ($this->shouldRetryAsOneWayPayload($response, $payload)) {
                $payload = $this->marketOrderPayload(
                    $account,
                    $symbol,
                    $requestedQty,
                    $requestedSide,
                    $reduceOnly,
                    'one_way_mode',
                    (string) ($order['client_order_id'] ?? ''),
                    $marginMode
                );
                $this->cachePut($this->positionModeCacheKey($account, $symbol), 'one_way_mode', now()->addMinutes(5));
                $response = $this->signedRequest($account, 'POST', '/api/v2/mix/order/place-order', $payload);
            }

            $response = NormalizedExchangeData::markRejectedSubmission(
                $response, 'data.code', ['40754', '40762', '45110', '45111', '45112', '45114']
            );
            if (($response['ok'] ?? false) !== true) {
                return $response;
            }
        }

        $data = data_get($response, 'data.data', []);

        if (!is_array($data)) {
            $response['data'] = [];
            return $response;
        }

        $orderId = (string) ($data['orderId'] ?? '');
        $clientOrderId = (string) ($data['clientOid'] ?? ($payload['clientOid'] ?? ''));
        $response['data'] = array_merge($data, [
            'orderId' => $orderId,
            'clientOrderId' => $clientOrderId,
            'status' => 'NEW',
            'avgPrice' => '0',
            'executedQty' => '0',
            'cummulativeQuoteQty' => '0',
            'normalized_order' => NormalizedExchangeData::order('NEW', 0.0, null, $orderId, $clientOrderId),
        ]);

        return $response;
    }

    public function queryOrder(ExchangeApiKey $account, string $symbol, string $clientOrderId): array
    {
        return $this->queryOrderByReference($account, strtoupper(trim($symbol)), $clientOrderId, null);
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

        $symbol = strtoupper(trim($symbol));
        $orderResponse = $this->queryOrderByReference($account, $symbol, $clientOrderId, $exchangeOrderId);

        if (($orderResponse['ok'] ?? false) !== true || !is_array(data_get($orderResponse, 'data'))) {
            return $orderResponse;
        }

        $order = (array) $orderResponse['data'];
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
                    'order_status' => $status !== '' ? $status : 'NEW',
                ],
            ];
        }

        $orderId = (string) ($order['orderId'] ?? $exchangeOrderId ?? '');
        $fillsResponse = $this->signedRequest($account, 'GET', '/api/v2/mix/order/fills', array_filter([
            'productType' => self::PRODUCT_TYPE,
            'symbol' => $symbol,
            'orderId' => $orderId !== '' ? $orderId : null,
            'limit' => 100,
        ], fn ($value) => $value !== null && $value !== ''));

        if (($fillsResponse['ok'] ?? false) !== true || !is_array(data_get($fillsResponse, 'data.data.fillList'))) {
            return $fillsResponse;
        }

        $fills = $this->normalizeFills(data_get($fillsResponse, 'data.data.fillList', []));
        $executedQty = $this->sum($fills, 'qty');
        $quoteQty = $this->sumNotional($fills);
        $avgPrice = $executedQty > 0 && $quoteQty > 0 ? ($quoteQty / $executedQty) : (float) ($order['avgPrice'] ?? 0);
        $feeTotal = round($this->sum($fills, 'commission'), 8);
        $feeAsset = $this->singleValue($fills, 'commissionAsset');
        $closingPnl = $this->nullableFloat($this->sum($fills, 'realizedPnl'));
        $window = $this->closeWindowFromOrderAndFills($order, $fills);
        $fundingBreakdown = $this->fundingBreakdownForClosedOrder($account, $symbol, $window);
        $openingFeeBreakdown = $this->openingFeeBreakdownForClosedOrder($account, $symbol, $order, $window);
        $fundingFeeTotal = $fundingBreakdown['funding_fee_total'];
        $openingFeeTotal = $openingFeeBreakdown['opening_fee_total'];
        $netPnl = $closingPnl !== null
            ? round($closingPnl - $feeTotal - ($openingFeeTotal ?? 0.0) + ($fundingFeeTotal ?? 0.0), 8)
            : null;

        return [
            'ok' => true,
            'status' => 'success',
            'message' => null,
            'data' => [
                'order' => $order,
                'trades' => $fills,
                'exchange_order_id' => $orderId,
                'client_order_id' => (string) ($order['clientOrderId'] ?? $clientOrderId),
                'order_status' => $status !== '' ? $status : 'FILLED',
                'price_exit' => $avgPrice > 0 ? $avgPrice : null,
                'executed_qty' => $executedQty,
                'quote_qty' => $quoteQty,
                'net_pnl' => $netPnl,
                'closing_pnl' => $closingPnl,
                'fee_total' => $feeTotal > 0 ? $feeTotal : null,
                'fee_asset' => $feeAsset,
                'funding_fee_total' => $fundingFeeTotal,
                'funding_fee_rows' => $fundingBreakdown['funding_fee_rows'],
                'opening_fee_total' => $openingFeeTotal,
                'opening_fee_rows' => $openingFeeBreakdown['opening_fee_rows'],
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

    protected function marketOrderPayload(
        ExchangeApiKey $account,
        string $symbol,
        float $requestedQty,
        string $requestedSide,
        bool $reduceOnly,
        string $positionMode,
        string $clientOrderId,
        ?string $marginMode
    ): array {
        $payload = [
            'symbol' => $symbol,
            'productType' => self::PRODUCT_TYPE,
            'marginCoin' => self::MARGIN_COIN,
            'size' => $this->displayQuantity($requestedQty),
            'orderType' => 'market',
            'clientOid' => $clientOrderId,
        ];

        if ($marginMode !== null) {
            $payload['marginMode'] = $marginMode;
        }

        if ($positionMode === 'hedge_mode') {
            $payload['side'] = $reduceOnly
                ? $this->hedgeCloseSide($account, $symbol, $requestedSide)
                : $this->normalizeBitgetSide($requestedSide);
            $payload['tradeSide'] = $reduceOnly ? 'close' : 'open';

            return $payload;
        }

        $payload['side'] = $this->normalizeBitgetSide($requestedSide);

        if ($reduceOnly) {
            $payload['reduceOnly'] = 'YES';
        }

        return $payload;
    }

    protected function queryOrderByReference(
        ExchangeApiKey $account,
        string $symbol,
        ?string $clientOrderId,
        ?string $exchangeOrderId
    ): array {
        $symbol = strtoupper(trim($symbol));
        $payload = [
            'symbol' => $symbol,
            'productType' => self::PRODUCT_TYPE,
        ];

        if ($exchangeOrderId) {
            $payload['orderId'] = $exchangeOrderId;
        } else {
            $payload['clientOid'] = (string) $clientOrderId;
        }

        $response = $this->signedRequest($account, 'GET', '/api/v2/mix/order/detail', $payload);

        if (($response['ok'] ?? false) !== true) {
            return $response;
        }

        $data = data_get($response, 'data.data', []);

        if (!is_array($data)) {
            $response['data'] = [];
            return $response;
        }

        $response['data'] = $this->normalizeOrder($data, $symbol);

        return $response;
    }

    protected function leveragePayload(string $symbol, int $leverage, string $positionMode): array
    {
        $payload = [
            'symbol' => strtoupper(trim($symbol)),
            'productType' => self::PRODUCT_TYPE,
            'marginCoin' => self::MARGIN_COIN,
        ];
        $leverageValue = (string) max(1, (int) $leverage);

        if ($positionMode === 'hedge_mode') {
            $payload['longLeverage'] = $leverageValue;
            $payload['shortLeverage'] = $leverageValue;

            return $payload;
        }

        $payload['leverage'] = $leverageValue;

        return $payload;
    }

    protected function switchMarginMode(ExchangeApiKey $account, string $symbol, ?string $marginMode): array
    {
        $resolvedMode = $this->normalizeMarginMode((string) $marginMode);

        if ($resolvedMode === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Bitget Futures order is missing a saved margin mode. Edit the bot, choose isolated or cross, then save before opening new trades.',
                'data' => null,
            ];
        }

        return $this->signedRequest($account, 'POST', '/api/v2/mix/account/set-margin-mode', [
            'symbol' => $symbol,
            'productType' => self::PRODUCT_TYPE,
            'marginCoin' => self::MARGIN_COIN,
            'marginMode' => $resolvedMode,
        ]);
    }

    protected function normalizeMarginMode(string $marginMode): ?string
    {
        return match (strtolower(trim($marginMode))) {
            'isolated' => 'isolated',
            'cross' => 'crossed',
            default => null,
        };
    }

    protected function positionMode(ExchangeApiKey $account, string $symbol): string
    {
        $symbol = strtoupper(trim($symbol));

        if ($symbol === '') {
            return 'one_way_mode';
        }

        $resolved = $this->cacheRemember($this->positionModeCacheKey($account, $symbol), now()->addMinutes(5), function () use ($account, $symbol): string {
            $response = $this->signedRequest($account, 'GET', '/api/v2/mix/account/account', [
                'symbol' => $symbol,
                'productType' => self::PRODUCT_TYPE,
                'marginCoin' => self::MARGIN_COIN,
            ]);

            $mode = strtolower((string) data_get($response, 'data.data.posMode', ''));

            return in_array($mode, ['one_way_mode', 'hedge_mode'], true)
                ? $mode
                : 'one_way_mode';
        });

        return in_array($resolved, ['one_way_mode', 'hedge_mode'], true)
            ? $resolved
            : 'one_way_mode';
    }

    protected function positionModeCacheKey(ExchangeApiKey $account, string $symbol): string
    {
        return sprintf(
            'bitget-futures-position-mode-%s-%s-%s',
            $account->is_live ? 'live' : 'testnet',
            strtoupper(trim($symbol)),
            sha1((string) ($account->key ?? ''))
        );
    }

    protected function hedgeCloseSide(ExchangeApiKey $account, string $symbol, string $requestedSide): string
    {
        $position = $this->position($account, $symbol);
        $holdSide = strtolower((string) data_get($position, 'data.holdSide', ''));

        if ($holdSide === 'long') {
            return 'buy';
        }

        if ($holdSide === 'short') {
            return 'sell';
        }

        $positionAmt = (float) data_get($position, 'data.positionAmt', 0);

        if ($positionAmt > 0) {
            return 'buy';
        }

        if ($positionAmt < 0) {
            return 'sell';
        }

        return $this->oppositeBitgetSide($requestedSide);
    }

    protected function baseUrlForMode(string $mode): string
    {
        return $this->settings->baseUrlForExchangeName(self::EXCHANGE_NAME, $mode);
    }

    protected function normalizeSymbolInfo(array $contract, string $canonicalSymbol): array
    {
        return [
            'symbol' => $canonicalSymbol,
            'baseAsset' => strtoupper((string) ($contract['baseCoin'] ?? '')),
            'quoteAsset' => strtoupper((string) ($contract['quoteCoin'] ?? 'USDT')),
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => (string) ($contract['minTradeNum'] ?? '0'),
                    'maxQty' => (string) ($contract['maxMarketOrderQty'] ?? $contract['maxOrderQty'] ?? '0'),
                    'stepSize' => (string) ($contract['sizeMultiplier'] ?? '0'),
                ],
                [
                    'filterType' => 'NOTIONAL',
                    'minNotional' => (string) ($contract['minTradeUSDT'] ?? '0'),
                ],
            ],
        ];
    }

    protected function normalizeOrder(array $order, string $symbol): array
    {
        $state = strtolower((string) ($order['state'] ?? $order['status'] ?? ''));

        $normalizedStatus = match ($state) {
            'filled' => 'FILLED',
            'partially_filled' => 'PARTIALLY_FILLED',
            'cancelled' => 'CANCELED',
            'live' => 'NEW',
            default => strtoupper($state !== '' ? $state : 'NEW'),
        };

        $orderId = (string) ($order['orderId'] ?? '');
        $clientOrderId = (string) ($order['clientOid'] ?? $order['clientOrderId'] ?? '');
        $averagePrice = (float) ($order['priceAvg'] ?? 0);
        $executedQuantity = (float) ($order['baseVolume'] ?? 0);

        return array_merge($order, [
            'symbol' => strtoupper($symbol),
            'status' => $normalizedStatus,
            'orderId' => $orderId,
            'clientOrderId' => $clientOrderId,
            'avgPrice' => (string) $averagePrice,
            'executedQty' => (string) $executedQuantity,
            'cummulativeQuoteQty' => (string) ($order['quoteVolume'] ?? '0'),
            'normalized_order' => NormalizedExchangeData::order(
                $normalizedStatus,
                $executedQuantity,
                $averagePrice,
                $orderId,
                $clientOrderId
            ),
        ]);
    }

    protected function normalizeFills(array $fills): array
    {
        return array_map(function (array $fill): array {
            $feeCoins = data_get($fill, 'feeDetail', []);
            $fee = 0.0;
            $feeCoin = '';

            if (is_array($feeCoins) && isset($feeCoins[0]) && is_array($feeCoins[0])) {
                $fee = abs((float) ($feeCoins[0]['totalFee'] ?? 0));
                $feeCoin = (string) ($feeCoins[0]['feeCoin'] ?? '');
            }

            return array_merge($fill, [
                'price' => (string) ($fill['price'] ?? '0'),
                'qty' => (string) ($fill['baseVolume'] ?? '0'),
                'quoteQty' => (string) ($fill['quoteVolume'] ?? '0'),
                'commission' => (string) $fee,
                'commissionAsset' => strtoupper($feeCoin),
                'realizedPnl' => (string) ($fill['profit'] ?? '0'),
            ]);
        }, array_filter($fills, 'is_array'));
    }

    protected function fundingBreakdownForClosedOrder(ExchangeApiKey $account, string $symbol, ?array $window): array
    {
        if (!$window) {
            return [
                'funding_fee_total' => null,
                'funding_fee_rows' => [],
            ];
        }

        $fundingRows = $this->billRowsForBusinessTypes(
            $account,
            $symbol,
            $window,
            ['contract_settle_fee']
        );
        $normalizedRows = [];
        $fundingTotal = 0.0;

        foreach ($fundingRows as $row) {
            $amount = (float) ($row['amount'] ?? 0);

            if ($amount == 0.0) {
                continue;
            }

            $fundingTotal += $amount;
            $normalizedRows[] = [
                'time' => (int) ($row['cTime'] ?? 0),
                'income' => $amount,
                'asset' => strtoupper((string) ($row['coin'] ?? 'USDT')),
                'symbol' => strtoupper((string) ($row['symbol'] ?? $symbol)),
            ];
        }

        return [
            'funding_fee_total' => $fundingTotal !== 0.0 ? round($fundingTotal, 8) : null,
            'funding_fee_rows' => $normalizedRows,
        ];
    }

    protected function openingFeeBreakdownForClosedOrder(
        ExchangeApiKey $account,
        string $symbol,
        array $order,
        ?array $window
    ): array {
        if (!$window) {
            return [
                'opening_fee_total' => null,
                'opening_fee_rows' => [],
            ];
        }

        $posSide = strtolower((string) ($order['posSide'] ?? ''));
        $businessTypes = match ($posSide) {
            'short' => ['open_short'],
            'long' => ['open_long'],
            default => ['open_long', 'open_short'],
        };
        $rows = $this->billRowsForBusinessTypes($account, $symbol, $window, $businessTypes);
        $openingFeeTotal = 0.0;
        $openingFeeRows = [];

        foreach ($rows as $row) {
            $fee = abs((float) ($row['fee'] ?? 0));

            if ($fee == 0.0) {
                continue;
            }

            $openingFeeTotal += $fee;
            $openingFeeRows[] = [
                'time' => (int) ($row['cTime'] ?? 0),
                'fee' => $fee,
                'asset' => strtoupper((string) ($row['coin'] ?? 'USDT')),
                'symbol' => strtoupper((string) ($row['symbol'] ?? $symbol)),
                'business_type' => strtolower((string) ($row['businessType'] ?? '')),
            ];
        }

        return [
            'opening_fee_total' => $openingFeeTotal !== 0.0 ? round($openingFeeTotal, 8) : null,
            'opening_fee_rows' => $openingFeeRows,
        ];
    }

    protected function billRowsForBusinessTypes(
        ExchangeApiKey $account,
        string $symbol,
        array $window,
        array $businessTypes
    ): array {
        $fundingRows = [];
        $maxRangeMs = 30 * 24 * 60 * 60 * 1000;
        $symbolUpper = strtoupper($symbol);

        foreach ($businessTypes as $businessType) {
            $cursor = $window['start'];

            while ($cursor <= $window['end']) {
                $chunkEnd = min($window['end'], $cursor + $maxRangeMs - 1);
                $response = $this->signedRequest($account, 'GET', '/api/v2/mix/account/bill', [
                    'productType' => self::PRODUCT_TYPE,
                    'symbol' => $symbolUpper,
                    'businessType' => (string) $businessType,
                    'startTime' => (string) $cursor,
                    'endTime' => (string) $chunkEnd,
                    'limit' => '100',
                ]);

                if (($response['ok'] ?? false) !== true || !is_array(data_get($response, 'data.data.bills'))) {
                    $cursor = $chunkEnd + 1;
                    continue;
                }

                foreach ((array) data_get($response, 'data.data.bills', []) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }

                    if (strtoupper((string) ($row['symbol'] ?? '')) !== $symbolUpper) {
                        continue;
                    }

                    $rowTime = (int) ($row['cTime'] ?? 0);

                    if ($rowTime <= 0 || $rowTime < $window['start'] || $rowTime > $window['end']) {
                        continue;
                    }

                    $fundingRows[] = $row;
                }

                $cursor = $chunkEnd + 1;
            }
        }

        return $fundingRows;
    }

    protected function closeWindowFromOrderAndFills(array $order, array $fills): ?array
    {
        $closeTime = $this->maxTimestamp(array_filter([
            $this->toTimestampMs($order['uTime'] ?? null),
            $this->toTimestampMs($order['cTime'] ?? null),
            $this->maxTradeTimestamp($fills),
        ]));

        if ($closeTime === null) {
            return null;
        }

        $ninetyDaysMs = 90 * 24 * 60 * 60 * 1000;
        $start = max(0, $closeTime - $ninetyDaysMs);

        return [
            'start' => $start,
            'end' => $closeTime,
        ];
    }

    protected function maxTradeTimestamp(array $fills): ?int
    {
        $timestamps = array_filter(array_map(function (array $fill): ?int {
            return $this->toTimestampMs($fill['cTime'] ?? null);
        }, $fills), fn (?int $value): bool => $value !== null && $value > 0);

        return $this->maxTimestamp($timestamps);
    }

    protected function maxTimestamp(array $timestamps): ?int
    {
        return $timestamps !== [] ? max($timestamps) : null;
    }

    protected function toTimestampMs(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $timestamp = (int) $value;

        return $timestamp > 0 ? $timestamp : null;
    }

    protected function nullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }

    protected function sum(array $rows, string $key): float
    {
        return array_sum(array_map(function (array $row) use ($key): float {
            return (float) ($row[$key] ?? 0);
        }, $rows));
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

    protected function displayQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 8, '.', ''), '0'), '.') ?: '0';
    }

    protected function normalizeBitgetSide(string $side): string
    {
        return strtoupper(trim($side)) === 'SELL' ? 'sell' : 'buy';
    }

    protected function oppositeBitgetSide(string $side): string
    {
        return $this->normalizeBitgetSide($side) === 'sell' ? 'buy' : 'sell';
    }

    protected function shouldRetryAsOneWayPayload(array $response, array $payload): bool
    {
        return isset($payload['tradeSide'])
            && (string) data_get($response, 'data.code', '') === '40774';
    }

    protected function shouldRetryAsHedgeLeveragePayload(array $response, array $payload): bool
    {
        return isset($payload['leverage'])
            && (string) data_get($response, 'data.code', '') === '40774';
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

    protected function isUsdtPerpContract(array $contract): bool
    {
        $symbol = strtoupper(trim((string) ($contract['symbol'] ?? '')));
        $quoteCoin = strtoupper(trim((string) ($contract['quoteCoin'] ?? '')));
        $symbolStatus = strtolower(trim((string) ($contract['symbolStatus'] ?? '')));

        if ($symbol === '' || $quoteCoin !== 'USDT') {
            return false;
        }

        return $symbolStatus === '' || $symbolStatus === 'normal' || $symbolStatus === 'listed';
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

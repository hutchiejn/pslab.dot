<?php

namespace App\Services\Exchanges\Okx\Adapters;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use App\Services\Exchanges\Okx\Adapters\Concerns\ResolvesOkxHosts;
use App\Services\Exchanges\Okx\Adapters\Concerns\SignsOkxRequests;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Cache;

class OkxSpotAdapter implements ExchangeAdapter
{
    use ResolvesOkxHosts;
    use SignsOkxRequests;

    private const EXCHANGE_NAME = 'OKX Spot';
    private const INST_TYPE = 'SPOT';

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
        return $this->signedRequest($account, 'GET', '/api/v5/account/balance');
    }

    public function symbols(string $mode = 'testnet'): array
    {
        $cacheKey = 'okx-spot-symbols-' . $mode;

        return $this->cacheRemember($cacheKey, now()->addHour(), function () use ($mode) {
            $response = $this->publicRequest($mode, 'GET', '/api/v5/public/instruments', [
                'instType' => self::INST_TYPE,
            ]);

            if (($response['ok'] ?? false) !== true) {
                return [];
            }

            $symbols = [];

            foreach ((array) data_get($response, 'data.data', []) as $row) {
                if (!is_array($row) || !$this->isUsdtSpotInstrument($row)) {
                    continue;
                }

                $canonical = $this->canonicalSpotSymbolFromInstId((string) ($row['instId'] ?? ''));

                if ($canonical !== null) {
                    $symbols[] = $canonical;
                }
            }

            return array_values(array_unique(array_filter($symbols)));
        });
    }

    public function symbolInfo(string $symbol, string $mode = 'testnet'): array
    {
        $symbol = strtoupper(trim($symbol));
        $cacheKey = 'okx-spot-symbol-info-' . $mode . '-' . $symbol;
        $cached = $this->cacheGet($cacheKey);

        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $instId = $this->spotInstIdFromCanonical($symbol);

        if ($instId === null) {
            return [];
        }

        $response = $this->publicRequest($mode, 'GET', '/api/v5/public/instruments', [
            'instType' => self::INST_TYPE,
            'instId' => $instId,
        ]);

        if (($response['ok'] ?? false) !== true) {
            return [];
        }

        foreach ((array) data_get($response, 'data.data', []) as $row) {
            if (!is_array($row) || strtoupper((string) ($row['instId'] ?? '')) !== strtoupper($instId)) {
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
        $instId = $this->spotInstIdFromCanonical($symbol);

        if ($instId === null) {
            return '0';
        }

        $response = $this->publicRequest($mode, 'GET', '/api/v5/market/ticker', [
            'instId' => $instId,
        ]);

        return (string) data_get($response, 'data.data.0.last', '0');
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
        $symbol = strtoupper(trim($symbol));
        [$baseAsset, $quoteAsset] = $this->assetsFromCanonicalSymbol($symbol);

        if ($baseAsset === '' || $quoteAsset === '') {
            return [
                'ok' => false,
                'data' => [],
                'message' => 'Unable to resolve spot base/quote assets.',
            ];
        }

        $baseResponse = $this->signedRequest($account, 'GET', '/api/v5/account/balance', ['ccy' => $baseAsset]);
        if (($baseResponse['ok'] ?? false) !== true) {
            return [
                'ok' => false,
                'data' => [],
                'raw' => $baseResponse,
                'message' => $baseResponse['message'] ?? null,
            ];
        }

        $quoteResponse = $this->signedRequest($account, 'GET', '/api/v5/account/balance', ['ccy' => $quoteAsset]);
        if (($quoteResponse['ok'] ?? false) !== true) {
            return [
                'ok' => false,
                'data' => [],
                'raw' => $quoteResponse,
                'message' => $quoteResponse['message'] ?? null,
            ];
        }

        $baseBalance = $this->balanceForCurrency($baseResponse, $baseAsset);
        $quoteBalance = $this->balanceForCurrency($quoteResponse, $quoteAsset);
        $baseAvailable = (float) ($baseBalance['availBal'] ?? $baseBalance['eq'] ?? 0);
        $baseTotal = (float) ($baseBalance['eq'] ?? $baseAvailable);

        return [
            'ok' => true,
            'data' => [
                'symbol' => $symbol,
                'positionAmt' => $baseAvailable,
                'baseAsset' => $baseAsset,
                'quoteAsset' => $quoteAsset,
                'baseAmount' => $baseAvailable,
                'quoteAmount' => (float) ($quoteBalance['availBal'] ?? $quoteBalance['eq'] ?? 0),
                'baseLocked' => max(0.0, $baseTotal - $baseAvailable),
                'normalized_position' => NormalizedExchangeData::position($baseTotal),
            ],
        ];
    }

    public function placeMarketOrder(ExchangeApiKey $account, array $order): array
    {
        $symbol = strtoupper((string) ($order['symbol'] ?? ''));
        $side = strtolower((string) ($order['side'] ?? ''));
        $requestedBaseQty = (float) ($order['quantity'] ?? 0);
        $instId = $this->spotInstIdFromCanonical($symbol);

        if ($instId === null || !in_array($side, ['buy', 'sell'], true)) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Invalid spot order request.',
                'data' => null,
            ];
        }

        if ($requestedBaseQty <= 0) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Calculated order quantity is below minimum size.',
                'data' => null,
            ];
        }

        $size = $requestedBaseQty;
        $tgtCcy = 'base_ccy';

        if ($side === 'buy') {
            $price = (float) $this->latestPrice($symbol, $account->is_live ? 'live' : 'testnet');
            $size = $price > 0 ? ($requestedBaseQty * $price) : 0.0;
            $tgtCcy = 'quote_ccy';
        }

        if ($size <= 0) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Unable to determine market-buy quote size for OKX Spot.',
                'data' => null,
            ];
        }

        $payload = [
            'instId' => $instId,
            'tdMode' => 'cash',
            'side' => $side,
            'ordType' => 'market',
            'sz' => $this->displayQuantity($size),
            'tgtCcy' => $tgtCcy,
            'clOrdId' => (string) ($order['client_order_id'] ?? ''),
        ];

        $response = $this->signedRequest($account, 'POST', '/api/v5/trade/order', $payload);
        $response = NormalizedExchangeData::markRejectedSubmission($response, 'data.data.0.sCode', ['51008']);

        if (($response['ok'] ?? false) !== true) {
            return $response;
        }

        $data = data_get($response, 'data.data.0', []);
        if ((string) data_get($data, 'sCode', '0') !== '0') {
            return array_replace($response, ['ok' => false, 'status' => 'unknown']);
        }
        if (!is_array($data)) {
            $response['data'] = [];

            return $response;
        }

        $orderId = (string) ($data['ordId'] ?? '');
        $clientOrderId = (string) ($data['clOrdId'] ?? ($payload['clOrdId'] ?? ''));
        $response['data'] = [
            'orderId' => $orderId,
            'clientOrderId' => $clientOrderId,
            'status' => 'NEW',
            'avgPrice' => '0',
            'executedQty' => '0',
            'cummulativeQuoteQty' => '0',
            'instId' => $instId,
            'normalized_order' => NormalizedExchangeData::order('NEW', 0.0, null, $orderId, $clientOrderId),
        ];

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
        $instId = $this->spotInstIdFromCanonical($symbol);

        if ($instId === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Invalid spot symbol.',
                'data' => null,
            ];
        }

        $orderResponse = $this->queryOrderByReference($account, $symbol, $clientOrderId, $exchangeOrderId);

        if (($orderResponse['ok'] ?? false) !== true || !is_array(data_get($orderResponse, 'data'))) {
            return $orderResponse;
        }

        $order = (array) $orderResponse['data'];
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
        $fillsResponse = $this->signedRequest($account, 'GET', '/api/v5/trade/fills', array_filter([
            'instType' => self::INST_TYPE,
            'instId' => $instId,
            'ordId' => $orderId !== '' ? $orderId : null,
            'limit' => 100,
        ], fn ($value) => $value !== null && $value !== ''));

        if (($fillsResponse['ok'] ?? false) !== true || !is_array(data_get($fillsResponse, 'data.data'))) {
            return $fillsResponse;
        }

        $fills = $this->normalizeFills((array) data_get($fillsResponse, 'data.data', []));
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
        $instId = $this->spotInstIdFromCanonical($symbol);

        if ($instId === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Invalid spot symbol.',
                'data' => null,
            ];
        }

        $params = ['instId' => $instId];

        if ($exchangeOrderId) {
            $params['ordId'] = $exchangeOrderId;
        } elseif ($clientOrderId) {
            $params['clOrdId'] = $clientOrderId;
        } else {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Missing close order reference.',
                'data' => null,
            ];
        }

        $response = $this->signedRequest($account, 'GET', '/api/v5/trade/order', $params);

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
        $method = strtoupper(trim($method));
        $options = [
            'headers' => [
                'Accept' => 'application/json',
            ],
            'verify' => true,
            'allow_redirects' => false,
        ];

        if ($method === 'GET') {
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
        $options = [
            'headers' => $this->okxSignedHeaders($account, $method, $requestPath, $body),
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
        $ok = $statusCode >= 200 && $statusCode < 300 && $jsonResponse && $code === '0';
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
            $prefix = $code !== '' ? 'OKX ' . $code . ': ' : 'OKX: ';
            $message = (string) ($data['msg'] ?? '');
            $operationError = $this->firstOkxOperationErrorMessage($data);
            $operationSummary = $this->okxOperationSummary($data);

            if ($code === '50113') {
                $message = 'Invalid signature. Re-copy API key, API secret, and passphrase exactly (no extra spaces), and verify you selected the correct mode (demo vs live). If this account is region-specific, set the matching OKX REST domain in exchange settings (for example us.okx.com or eea.okx.com).';
            } elseif ($code === '50101') {
                $message = 'API key does not match the selected environment. Use demo keys with testnet mode and live keys with live mode.';
            } elseif ($operationError !== null) {
                $message = $operationError;
            } elseif ($code === '1' && $operationSummary !== null) {
                $message = trim($message) !== ''
                    ? trim($message) . ' Details: ' . $operationSummary
                    : $operationSummary;
            }

            return $prefix . $message . ' (HTTP ' . $statusCode . ')';
        }

        if ($statusCode >= 200 && $statusCode < 300 && $data) {
            return null;
        }

        $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
        $excerpt = $excerpt !== '' ? substr($excerpt, 0, 300) : 'OKX request failed.';

        return 'HTTP ' . $statusCode . ': ' . $excerpt;
    }

    protected function firstOkxOperationErrorMessage(array $data): ?string
    {
        $rows = $data['data'] ?? null;

        if (!is_array($rows)) {
            return null;
        }

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $sCode = trim((string) ($row['sCode'] ?? ''));
            $sMsg = trim((string) ($row['sMsg'] ?? ''));

            if ($sCode === '' || $sCode === '0') {
                continue;
            }

            if ($sMsg !== '') {
                return "OKX operation {$sCode}: {$sMsg}";
            }

            continue;
        }

        return null;
    }

    protected function okxOperationSummary(array $data): ?string
    {
        $rows = $data['data'] ?? null;

        if (!is_array($rows) || $rows === []) {
            return null;
        }

        $parts = [];

        foreach (array_slice($rows, 0, 2) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $codes = array_values(array_filter([
                trim((string) ($row['sCode'] ?? '')),
                trim((string) ($row['subCode'] ?? '')),
            ]));
            $id = trim((string) ($row['clOrdId'] ?? ($row['ordId'] ?? '')));
            $segment = [];

            if ($codes !== []) {
                $segment[] = 'code=' . implode('/', $codes);
            }

            if ($id !== '') {
                $segment[] = 'id=' . $id;
            }

            if ($segment !== []) {
                $parts[] = implode(', ', $segment);
            }
        }

        if ($parts === []) {
            return null;
        }

        return implode(' | ', $parts);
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

    protected function normalizeSymbolInfo(array $row, string $canonicalSymbol): array
    {
        $minQty = (string) ($row['minSz'] ?? '0');
        $stepSize = (string) ($row['lotSz'] ?? '0');
        $maxQty = (string) ($row['maxMktSz'] ?? ($row['maxLmtSz'] ?? '0'));

        return [
            'symbol' => $canonicalSymbol,
            'baseAsset' => strtoupper((string) ($row['baseCcy'] ?? '')),
            'quoteAsset' => strtoupper((string) ($row['quoteCcy'] ?? 'USDT')),
            'filters' => [
                [
                    'filterType' => 'LOT_SIZE',
                    'minQty' => $minQty,
                    'maxQty' => $maxQty,
                    'stepSize' => $stepSize,
                ],
                [
                    'filterType' => 'NOTIONAL',
                    'minNotional' => '0',
                ],
            ],
        ];
    }

    protected function normalizeOrder(array $order): array
    {
        $state = strtolower((string) ($order['state'] ?? ''));
        $status = match ($state) {
            'filled' => 'FILLED',
            'partially_filled' => 'PARTIALLY_FILLED',
            'canceled' => 'CANCELED',
            'live' => 'NEW',
            default => strtoupper($state !== '' ? $state : 'NEW'),
        };

        $orderId = (string) ($order['ordId'] ?? '');
        $clientOrderId = (string) ($order['clOrdId'] ?? '');
        $averagePrice = (float) ($order['avgPx'] ?? 0);
        $executedQuantity = (float) ($order['accFillSz'] ?? 0);

        return array_merge($order, [
            'status' => $status,
            'orderId' => $orderId,
            'clientOrderId' => $clientOrderId,
            'avgPrice' => (string) $averagePrice,
            'executedQty' => (string) $executedQuantity,
            'cummulativeQuoteQty' => (string) ($order['fillNotionalUsd'] ?? '0'),
            'normalized_order' => NormalizedExchangeData::order($status, $executedQuantity, $averagePrice, $orderId, $clientOrderId),
        ]);
    }

    protected function normalizeFills(array $fills): array
    {
        return array_map(function (array $fill): array {
            $fee = abs((float) ($fill['fee'] ?? 0));

            return array_merge($fill, [
                'price' => (string) ($fill['fillPx'] ?? '0'),
                'qty' => (string) ($fill['fillSz'] ?? '0'),
                'quoteQty' => (string) ($fill['fillNotionalUsd'] ?? '0'),
                'commission' => (string) $fee,
                'commissionAsset' => strtoupper((string) ($fill['feeCcy'] ?? '')),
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

    protected function baseUrlForAccount(ExchangeApiKey $account): string
    {
        return $this->baseUrlForMode($account->is_live ? 'live' : 'testnet');
    }

    protected function baseUrlForMode(string $mode): string
    {
        return $this->settings->baseUrlForExchangeName(self::EXCHANGE_NAME, $mode);
    }

    protected function isUsdtSpotInstrument(array $row): bool
    {
        return strtoupper((string) ($row['instType'] ?? '')) === self::INST_TYPE
            && strtoupper((string) ($row['quoteCcy'] ?? '')) === 'USDT'
            && strtolower((string) ($row['state'] ?? '')) === 'live';
    }

    protected function spotInstIdFromCanonical(string $symbol): ?string
    {
        $symbol = strtoupper(trim($symbol));

        if ($symbol === '') {
            return null;
        }

        if (str_contains($symbol, '-')) {
            return $symbol;
        }

        if (!str_ends_with($symbol, 'USDT') || strlen($symbol) <= 4) {
            return null;
        }

        $base = substr($symbol, 0, -4);

        return $base . '-USDT';
    }

    protected function canonicalSpotSymbolFromInstId(string $instId): ?string
    {
        $instId = strtoupper(trim($instId));

        if ($instId === '') {
            return null;
        }

        [$base, $quote] = array_pad(explode('-', $instId), 2, '');

        if ($base === '' || $quote === '' || $quote !== 'USDT') {
            return null;
        }

        return $base . $quote;
    }

    protected function assetsFromCanonicalSymbol(string $symbol): array
    {
        $symbol = strtoupper(trim($symbol));

        if (str_contains($symbol, '-')) {
            $parts = explode('-', $symbol);

            if (count($parts) >= 2) {
                return [strtoupper((string) ($parts[0] ?? '')), strtoupper((string) ($parts[1] ?? ''))];
            }
        }

        if (str_ends_with($symbol, 'USDT') && strlen($symbol) > 4) {
            return [substr($symbol, 0, -4), 'USDT'];
        }

        return ['', ''];
    }

    protected function balanceForCurrency(array $response, string $ccy): array
    {
        $target = strtoupper(trim($ccy));
        $details = (array) data_get($response, 'data.data.0.details', []);

        foreach ($details as $row) {
            if (!is_array($row)) {
                continue;
            }

            if (strtoupper((string) ($row['ccy'] ?? '')) === $target) {
                return $row;
            }
        }

        return [];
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

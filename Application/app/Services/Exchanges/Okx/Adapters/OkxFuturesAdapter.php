<?php

namespace App\Services\Exchanges\Okx\Adapters;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use DomainException;
use App\Services\Exchanges\Okx\Adapters\Concerns\ResolvesOkxHosts;
use App\Services\Exchanges\Okx\Adapters\Concerns\SignsOkxRequests;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Cache;

class OkxFuturesAdapter implements ExchangeAdapter
{
    use ResolvesOkxHosts;
    use SignsOkxRequests;

    private const EXCHANGE_NAME = 'OKX Futures';
    private const INST_TYPE = 'SWAP';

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
        $cacheKey = 'okx-futures-symbols-' . $mode;

        return $this->cacheRemember($cacheKey, now()->addHour(), function () use ($mode) {
            $response = $this->publicRequest($mode, 'GET', '/api/v5/public/instruments', [
                'instType' => self::INST_TYPE,
            ]);

            if (($response['ok'] ?? false) !== true) {
                return [];
            }

            $symbols = [];

            foreach ((array) data_get($response, 'data.data', []) as $row) {
                if (!is_array($row) || !$this->isUsdtLinearSwap($row)) {
                    continue;
                }

                $canonical = $this->canonicalFuturesSymbolFromInstId((string) ($row['instId'] ?? ''));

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
        $cacheKey = 'okx-futures-symbol-info-' . $mode . '-' . $symbol;
        $cached = $this->cacheGet($cacheKey);

        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $instId = $this->futuresInstIdFromCanonical($symbol);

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
        $instId = $this->futuresInstIdFromCanonical($symbol);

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
        $instId = $this->futuresInstIdFromCanonical($symbol);
        $resolvedMarginMode = $this->normalizeMarginMode($marginMode);

        if ($instId === null || $resolvedMarginMode === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $instId === null
                    ? 'Invalid futures symbol.'
                    : 'OKX Futures order is missing a saved margin mode. Edit the bot, choose isolated or cross, then save before opening new trades.',
                'data' => null,
            ];
        }

        return $this->signedRequest($account, 'POST', '/api/v5/account/set-leverage', [
            'instId' => $instId,
            'lever' => (string) max(1, $leverage),
            'mgnMode' => $resolvedMarginMode,
        ]);
    }

    public function addPositionMargin(ExchangeApiKey $account, string $symbol, string $amount, ?string $positionSide = null): array
    {
        $instId = $this->futuresInstIdFromCanonical($symbol);

        if ($instId === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Invalid futures symbol.',
                'data' => null,
            ];
        }

        return $this->signedRequest($account, 'POST', '/api/v5/account/position/margin-balance', [
            'instId' => $instId,
            'posSide' => $this->positionMode($account) === 'long_short_mode'
                ? (strtolower((string) $positionSide) === 'short' ? 'short' : 'long')
                : 'net',
            'type' => 'add',
            'amt' => $amount,
        ]);
    }

    public function position(ExchangeApiKey $account, string $symbol): array
    {
        $symbol = strtoupper(trim($symbol));
        $instId = $this->futuresInstIdFromCanonical($symbol);

        if ($instId === null) {
            return [
                'ok' => false,
                'data' => [],
                'message' => 'Invalid futures symbol.',
            ];
        }

        $response = $this->signedRequest($account, 'GET', '/api/v5/account/positions', [
            'instType' => self::INST_TYPE,
            'instId' => $instId,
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
            $row = NormalizedExchangeData::singlePositionRow(data_get($response, 'data.data'), strtoupper($instId), 'instId', 'pos');
        } catch (DomainException $exception) {
            return ['ok' => false, 'data' => [], 'raw' => $response, 'message' => $exception->getMessage()];
        }

        if (!is_array($row)) {
            if (data_get($response, 'data.data') !== []) {
                return ['ok' => false, 'data' => [], 'raw' => $response, 'message' => 'OKX returned a different position instrument.'];
            }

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

        $pos = (float) ($row['pos'] ?? 0);
        $posSide = strtolower((string) ($row['posSide'] ?? ''));
        $contractValue = $this->okxContractValue($this->symbolInfo($symbol, $account->is_live ? 'live' : 'testnet'));

        $contractPositionAmt = match ($posSide) {
            'short' => -abs($pos),
            'long' => abs($pos),
            default => $pos,
        };
        $positionAmt = $contractValue > 0
            ? $contractPositionAmt * $contractValue
            : $contractPositionAmt;

        return [
            'ok' => true,
            'data' => array_merge($row, [
                'symbol' => $symbol,
                'positionAmt' => $this->displayQuantity($positionAmt),
                'okx_contracts' => $this->displayQuantity($contractPositionAmt),
                'entryPrice' => (string) ($row['avgPx'] ?? '0'),
                'markPrice' => (string) ($row['markPx'] ?? '0'),
                'unRealizedProfit' => (string) ($row['upl'] ?? '0'),
                'normalized_position' => NormalizedExchangeData::position(
                    $positionAmt,
                    (float) ($row['avgPx'] ?? 0),
                    (float) ($row['markPx'] ?? 0),
                    isset($row['upl']) ? (float) $row['upl'] : null,
                    isset($row['imr']) ? (float) $row['imr'] : null
                ),
            ]),
            'raw' => $response,
        ];
    }

    public function placeMarketOrder(ExchangeApiKey $account, array $order): array
    {
        $symbol = strtoupper((string) ($order['symbol'] ?? ''));
        $instId = $this->futuresInstIdFromCanonical($symbol);
        $side = strtolower((string) ($order['side'] ?? ''));
        $requestedQty = (float) ($order['quantity'] ?? 0);

        if ($instId === null || !in_array($side, ['buy', 'sell'], true)) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Invalid futures order request.',
                'data' => null,
            ];
        }

        if ($requestedQty <= 0) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Calculated order quantity is below minimum size.',
                'data' => null,
            ];
        }

        $positionMode = $this->positionMode($account);
        $symbolInfo = $this->symbolInfo($symbol, $account->is_live ? 'live' : 'testnet');
        $contractValue = $this->okxContractValue($symbolInfo);

        if ($contractValue <= 0) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Unable to load OKX Futures contract size for ' . $symbol . '.',
                'data' => null,
            ];
        }

        $contractQty = $requestedQty / $contractValue;
        $contractSize = $this->displayOkxContractQuantity($contractQty, $symbolInfo);

        if ((float) $contractSize <= 0) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Calculated OKX Futures contract quantity is below minimum size.',
                'data' => null,
            ];
        }

        $payload = [
            'instId' => $instId,
            'tdMode' => $this->normalizeMarginMode($order['margin_mode'] ?? null),
            'side' => $side,
            'ordType' => 'market',
            'sz' => $contractSize,
            'clOrdId' => (string) ($order['client_order_id'] ?? ''),
        ];
        $reduceOnly = (bool) ($order['reduce_only'] ?? false);

        if (!$reduceOnly && !$payload['tdMode']) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'OKX Futures order is missing a saved margin mode. Edit the bot, choose isolated or cross, then save before opening new trades.',
                'data' => null,
            ];
        }

        if (!$payload['tdMode']) {
            $payload['tdMode'] = 'isolated';
        }

        if ($positionMode === 'long_short_mode') {
            $payload['posSide'] = $this->positionSideForOrder($side, $reduceOnly);
        }

        if ($reduceOnly) {
            $payload['reduceOnly'] = true;
        }

        $response = $this->signedRequest($account, 'POST', '/api/v5/trade/order', $payload);
        $response = NormalizedExchangeData::markRejectedSubmission($response, 'data.data.0.sCode', ['51007', '51008']);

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
        $instId = $this->futuresInstIdFromCanonical($symbol);

        if ($instId === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Invalid futures symbol.',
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
        $symbolInfo = $this->symbolInfo($symbol, $account->is_live ? 'live' : 'testnet');
        $contractValue = $this->okxContractValue($symbolInfo);
        $fillsResponse = $this->signedRequest($account, 'GET', '/api/v5/trade/fills', array_filter([
            'instType' => self::INST_TYPE,
            'instId' => $instId,
            'ordId' => $orderId !== '' ? $orderId : null,
            'limit' => 100,
        ], fn ($value) => $value !== null && $value !== ''));

        if (($fillsResponse['ok'] ?? false) !== true || !is_array(data_get($fillsResponse, 'data.data'))) {
            return $fillsResponse;
        }

        $fills = $this->normalizeFills((array) data_get($fillsResponse, 'data.data', []), $contractValue);
        $executedQty = $this->sum($fills, 'qty');
        $quoteQty = $this->sumNotional($fills);
        $avgPrice = $executedQty > 0 && $quoteQty > 0 ? ($quoteQty / $executedQty) : (float) ($order['avgPrice'] ?? 0);
        $signedFeeTotal = round($this->sum($fills, 'commissionSigned'), 8);
        $feeTotal = round(abs($signedFeeTotal), 8);
        $feeAsset = $this->singleValue($fills, 'commissionAsset');
        $closingPnl = $this->resolvedOkxClosingPnl($fills);
        $window = $this->closeWindowFromOrderAndFills($order, $fills);
        $fundingBreakdown = $this->fundingBreakdownForClosedOrder($account, $instId, $window);
        $fundingFeeTotal = $fundingBreakdown['funding_fee_total'];
        $netPnl = $closingPnl !== null
            ? round($closingPnl + $signedFeeTotal + ($fundingFeeTotal ?? 0.0), 8)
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
                'order_status' => $orderStatus !== '' ? $orderStatus : 'FILLED',
                'price_exit' => $avgPrice > 0 ? $avgPrice : null,
                'executed_qty' => $executedQty,
                'quote_qty' => $quoteQty,
                'net_pnl' => $netPnl,
                'closing_pnl' => $closingPnl,
                'fee_total' => $feeTotal > 0 ? $feeTotal : null,
                'fee_asset' => $feeAsset,
                'funding_fee_total' => $fundingFeeTotal,
                'funding_fee_rows' => $fundingBreakdown['funding_fee_rows'],
            ],
        ];
    }

    protected function queryOrderByReference(
        ExchangeApiKey $account,
        string $symbol,
        ?string $clientOrderId,
        ?string $exchangeOrderId
    ): array {
        $instId = $this->futuresInstIdFromCanonical($symbol);

        if ($instId === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Invalid futures symbol.',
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

        $symbolInfo = $this->symbolInfo($symbol, $account->is_live ? 'live' : 'testnet');
        $response['data'] = $this->normalizeOrder($data, $this->okxContractValue($symbolInfo));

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
        $contractValue = (float) ($row['ctVal'] ?? 0);
        $minContracts = (float) ($row['minSz'] ?? 0);
        $stepContracts = (float) ($row['lotSz'] ?? 0);
        $maxContracts = (float) ($row['maxMktSz'] ?? ($row['maxLmtSz'] ?? 0));
        $minQty = $contractValue > 0
            ? $this->displayQuantity($minContracts * $contractValue)
            : (string) ($row['minSz'] ?? '0');
        $stepSize = $contractValue > 0
            ? $this->displayQuantity($stepContracts * $contractValue)
            : (string) ($row['lotSz'] ?? '0');
        $maxQty = $contractValue > 0
            ? $this->displayQuantity($maxContracts * $contractValue)
            : (string) ($row['maxMktSz'] ?? ($row['maxLmtSz'] ?? '0'));

        return [
            'symbol' => $canonicalSymbol,
            'baseAsset' => strtoupper((string) ($row['baseCcy'] ?? '')),
            'quoteAsset' => strtoupper((string) ($row['quoteCcy'] ?? 'USDT')),
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => $minQty,
                    'maxQty' => $maxQty,
                    'stepSize' => $stepSize,
                ],
                [
                    'filterType' => 'NOTIONAL',
                    'minNotional' => '0',
                ],
            ],
            'okx_ct_val' => (string) ($row['ctVal'] ?? '0'),
            'okx_ct_val_ccy' => strtoupper((string) ($row['ctValCcy'] ?? '')),
            'okx_inst_id' => (string) ($row['instId'] ?? ''),
            'okx_min_sz' => (string) ($row['minSz'] ?? '0'),
            'okx_lot_sz' => (string) ($row['lotSz'] ?? '0'),
            'okx_max_mkt_sz' => (string) ($row['maxMktSz'] ?? ($row['maxLmtSz'] ?? '0')),
        ];
    }

    protected function normalizeOrder(array $order, float $contractValue = 1.0): array
    {
        $state = strtolower((string) ($order['state'] ?? ''));
        $status = match ($state) {
            'filled' => 'FILLED',
            'partially_filled' => 'PARTIALLY_FILLED',
            'canceled', 'mmp_canceled' => 'CANCELED',
            'live' => 'NEW',
            default => strtoupper($state !== '' ? $state : 'NEW'),
        };

        $orderId = (string) ($order['ordId'] ?? '');
        $clientOrderId = (string) ($order['clOrdId'] ?? '');
        $averagePrice = (float) ($order['avgPx'] ?? 0);
        $executedQuantity = (float) $this->baseQuantityFromOkxContracts($order['accFillSz'] ?? 0, $contractValue);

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

    protected function normalizeFills(array $fills, float $contractValue = 1.0): array
    {
        return array_map(function (array $fill) use ($contractValue): array {
            $signedFee = (float) ($fill['fillFee'] ?? $fill['fee'] ?? 0);

            return array_merge($fill, [
                'price' => (string) ($fill['fillPx'] ?? '0'),
                'qty' => $this->baseQuantityFromOkxContracts($fill['fillSz'] ?? 0, $contractValue),
                'quoteQty' => (string) ($fill['fillNotionalUsd'] ?? '0'),
                'commission' => (string) abs($signedFee),
                'commissionSigned' => (string) $signedFee,
                'commissionAsset' => strtoupper((string) ($fill['fillFeeCcy'] ?? $fill['feeCcy'] ?? '')),
                'realizedPnl' => (string) ($fill['fillPnl'] ?? $fill['pnl'] ?? '0'),
            ]);
        }, array_filter($fills, 'is_array'));
    }

    protected function resolvedOkxClosingPnl(array $fills): ?float
    {
        $hasPnlField = false;
        $pnlTotal = 0.0;

        foreach ($fills as $fill) {
            if (!is_array($fill)) {
                continue;
            }

            if (array_key_exists('fillPnl', $fill) || array_key_exists('pnl', $fill) || array_key_exists('realizedPnl', $fill)) {
                $hasPnlField = true;
            }

            $pnlTotal += (float) ($fill['realizedPnl'] ?? 0);
        }

        return $hasPnlField ? round($pnlTotal, 8) : null;
    }

    protected function fundingBreakdownForClosedOrder(ExchangeApiKey $account, string $instId, ?array $window): array
    {
        if (!$window) {
            return [
                'funding_fee_total' => null,
                'funding_fee_rows' => [],
            ];
        }

        $fundingRows = [];
        $fundingTotal = 0.0;
        $after = null;
        $maxPages = 10;

        for ($page = 0; $page < $maxPages; $page++) {
            $params = [
                'instType' => self::INST_TYPE,
                'instId' => $instId,
                'begin' => (string) $window['start'],
                'end' => (string) $window['end'],
                'limit' => '100',
            ];

            if ($after !== null) {
                $params['after'] = $after;
            }

            $response = $this->signedRequest($account, 'GET', '/api/v5/account/bills', $params);

            if (($response['ok'] ?? false) !== true || !is_array(data_get($response, 'data.data'))) {
                break;
            }

            $rows = (array) data_get($response, 'data.data', []);

            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                if (strtoupper((string) ($row['instId'] ?? '')) !== strtoupper($instId)) {
                    continue;
                }

                $subType = (string) ($row['subType'] ?? '');

                if (!in_array($subType, ['173', '174'], true)) {
                    continue;
                }

                $time = (int) ($row['ts'] ?? 0);

                if ($time <= 0 || $time < $window['start'] || $time > $window['end']) {
                    continue;
                }

                $funding = $this->nullableFloat($row['pnl'] ?? null);

                if ($funding === null) {
                    $funding = $this->nullableFloat($row['balChg'] ?? null);
                }

                if ($funding === null || $funding == 0.0) {
                    continue;
                }

                $fundingTotal += $funding;
                $fundingRows[] = [
                    'time' => $time,
                    'income' => $funding,
                    'asset' => strtoupper((string) ($row['ccy'] ?? 'USDT')),
                    'symbol' => strtoupper((string) ($row['instId'] ?? $instId)),
                ];
            }

            if ($rows === []) {
                break;
            }

            $lastBillId = (string) (end($rows)['billId'] ?? '');

            if ($lastBillId === '') {
                break;
            }

            $after = $lastBillId;
        }

        return [
            'funding_fee_total' => $fundingTotal !== 0.0 ? round($fundingTotal, 8) : null,
            'funding_fee_rows' => $fundingRows,
        ];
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
            return $this->toTimestampMs($fill['fillTime'] ?? $fill['ts'] ?? null);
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

    protected function isUsdtLinearSwap(array $row): bool
    {
        $instId = strtoupper((string) ($row['instId'] ?? ''));

        return strtoupper((string) ($row['instType'] ?? '')) === self::INST_TYPE
            && str_ends_with($instId, '-SWAP')
            && strtoupper((string) ($row['quoteCcy'] ?? '')) === 'USDT'
            && strtoupper((string) ($row['settleCcy'] ?? 'USDT')) === 'USDT'
            && strtolower((string) ($row['state'] ?? '')) === 'live';
    }

    protected function futuresInstIdFromCanonical(string $symbol): ?string
    {
        $symbol = strtoupper(trim($symbol));

        if ($symbol === '') {
            return null;
        }

        if (str_contains($symbol, '-SWAP')) {
            return $symbol;
        }

        if (str_contains($symbol, '-')) {
            $parts = explode('-', $symbol);
            if (count($parts) >= 2) {
                return strtoupper($parts[0]) . '-' . strtoupper($parts[1]) . '-SWAP';
            }
        }

        if (!str_ends_with($symbol, 'USDT') || strlen($symbol) <= 4) {
            return null;
        }

        $base = substr($symbol, 0, -4);

        return $base . '-USDT-SWAP';
    }

    protected function canonicalFuturesSymbolFromInstId(string $instId): ?string
    {
        $instId = strtoupper(trim($instId));

        if ($instId === '' || !str_ends_with($instId, '-SWAP')) {
            return null;
        }

        $withoutSwap = substr($instId, 0, -strlen('-SWAP'));
        $parts = explode('-', $withoutSwap);

        if (count($parts) !== 2) {
            return null;
        }

        [$base, $quote] = $parts;

        if ($base === '' || $quote === '') {
            return null;
        }

        return $base . $quote;
    }

    protected function positionMode(ExchangeApiKey $account): string
    {
        $resolver = function () use ($account) {
            $response = $this->signedRequest($account, 'GET', '/api/v5/account/config');
            $mode = strtolower(trim((string) data_get($response, 'data.data.0.posMode', '')));

            return in_array($mode, ['long_short_mode', 'net_mode'], true) ? $mode : 'net_mode';
        };

        $accountId = $account->getKey();

        if (!$accountId) {
            return $resolver();
        }

        return $this->cacheRemember(
            'okx-futures-position-mode-' . $accountId,
            now()->addMinutes(10),
            $resolver
        );
    }

    protected function positionSideForOrder(string $side, bool $reduceOnly): string
    {
        return match ($side) {
            'buy' => $reduceOnly ? 'short' : 'long',
            'sell' => $reduceOnly ? 'long' : 'short',
            default => 'net',
        };
    }

    protected function normalizeMarginMode(?string $marginMode): ?string
    {
        return match (strtolower(trim((string) $marginMode))) {
            'isolated' => 'isolated',
            'cross' => 'cross',
            default => null,
        };
    }

    protected function okxContractValue(array $symbolInfo): float
    {
        return max(0.0, (float) ($symbolInfo['okx_ct_val'] ?? 0));
    }

    protected function baseQuantityFromOkxContracts(mixed $contracts, float $contractValue): string
    {
        $multiplier = $contractValue > 0 ? $contractValue : 1.0;

        return $this->displayQuantity((float) $contracts * $multiplier);
    }

    protected function displayOkxContractQuantity(float $quantity, array $symbolInfo): string
    {
        $stepSize = (float) ($symbolInfo['okx_lot_sz'] ?? 0);
        $minQty = (float) ($symbolInfo['okx_min_sz'] ?? 0);
        $precision = $this->decimalPlaces((string) ($symbolInfo['okx_lot_sz'] ?? '0.00000001'));

        if ($stepSize > 0) {
            $quantity = floor(($quantity + ($stepSize / 1000)) / $stepSize) * $stepSize;
        }

        if ($minQty > 0 && $quantity < $minQty) {
            return '0';
        }

        return rtrim(rtrim(number_format($quantity, $precision, '.', ''), '0'), '.') ?: '0';
    }

    protected function decimalPlaces(string $stepSize): int
    {
        if (!str_contains($stepSize, '.')) {
            return 0;
        }

        return strlen(rtrim(substr($stepSize, strpos($stepSize, '.') + 1), '0'));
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

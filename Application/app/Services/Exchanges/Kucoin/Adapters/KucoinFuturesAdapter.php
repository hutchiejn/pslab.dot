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

class KucoinFuturesAdapter implements ExchangeAdapter
{
    use SignsKucoinRequests;

    private const EXCHANGE_NAME = 'KuCoin Futures';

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
        return $this->signedRequest($account, 'GET', '/api/v1/account-overview', [
            'currency' => 'USDT',
        ]);
    }

    public function symbols(string $mode = 'testnet'): array
    {
        $cacheKey = 'kucoin-futures-symbols-' . $mode;

        return $this->cacheRemember($cacheKey, now()->addHour(), function () use ($mode) {
            $response = $this->publicRequest($mode, 'GET', '/api/v1/contracts/active');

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

                $canonical = $this->canonicalSymbolFromContract($contract);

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
        $cacheKey = 'kucoin-futures-symbol-info-' . $mode . '-' . $symbol;

        $cached = $this->cacheGet($cacheKey);

        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $contract = $this->contractForCanonicalSymbol($symbol, $mode);

        if ($contract === null) {
            return [];
        }

        $normalized = $this->normalizeContractInfo($contract, $symbol);
        $this->cachePut($cacheKey, $normalized, now()->addHour());

        return $normalized;
    }

    public function latestPrice(string $symbol, string $mode = 'testnet'): string
    {
        $contractSymbol = $this->contractSymbolForCanonicalSymbol($symbol, $mode);

        if ($contractSymbol === null) {
            return '0';
        }

        $response = $this->publicRequest($mode, 'GET', '/api/v1/ticker', [
            'symbol' => $contractSymbol,
        ]);

        return (string) data_get($response, 'data.data.price', '0');
    }

    public function changeLeverage(ExchangeApiKey $account, string $symbol, int $leverage, ?string $marginMode = null): array
    {
        $mode = $account->is_live ? 'live' : 'testnet';
        $contractSymbol = $this->contractSymbolForCanonicalSymbol($symbol, $mode);
        $resolvedMode = $this->normalizeMarginMode($marginMode);

        if ($contractSymbol === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Unsupported symbol for KuCoin Futures.',
                'data' => null,
            ];
        }

        if ($resolvedMode === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'KuCoin Futures order is missing a saved margin mode. Edit the bot, choose isolated or cross, then save before opening new trades.',
                'data' => null,
            ];
        }

        $switchResponse = $this->signedRequest($account, 'POST', '/api/v2/position/changeMarginMode', [
            'symbol' => $contractSymbol,
            'marginMode' => $resolvedMode,
        ]);

        if (($switchResponse['ok'] ?? false) !== true) {
            return $switchResponse;
        }

        if ($resolvedMode === 'ISOLATED') {
            return [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'KuCoin Futures isolated leverage will be applied on the order payload.',
                'data' => [
                    'leverage' => max(1, (int) $leverage),
                    'marginMode' => $resolvedMode,
                ],
            ];
        }

        return $this->signedRequest($account, 'POST', '/api/v2/changeCrossUserLeverage', [
            'symbol' => $contractSymbol,
            'leverage' => (string) max(1, (int) $leverage),
        ]);
    }

    public function addPositionMargin(ExchangeApiKey $account, string $symbol, string $amount, ?string $positionSide = null): array
    {
        $contractSymbol = $this->contractSymbolForCanonicalSymbol($symbol, $account->is_live ? 'live' : 'testnet');

        if ($contractSymbol === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Unsupported symbol for KuCoin Futures.',
                'data' => null,
            ];
        }

        return $this->signedRequest($account, 'POST', '/api/v1/position/margin/deposit-margin', [
            'symbol' => $contractSymbol,
            'margin' => $amount,
            'bizNo' => 'bot-margin-' . $account->id . '-' . now()->format('YmdHisv'),
        ]);
    }

    public function position(ExchangeApiKey $account, string $symbol): array
    {
        $contractSymbol = $this->contractSymbolForCanonicalSymbol($symbol, $account->is_live ? 'live' : 'testnet');

        if ($contractSymbol === null) {
            return [
                'ok' => false,
                'data' => [],
                'raw' => null,
                'message' => 'Unsupported symbol for KuCoin Futures.',
            ];
        }

        $response = $this->signedRequest($account, 'GET', '/api/v1/position', [
            'symbol' => $contractSymbol,
        ]);

        if (($response['ok'] ?? false) !== true || !is_array(data_get($response, 'data.data'))) {
            return [
                'ok' => false,
                'data' => [],
                'raw' => $response,
                'message' => $response['message'] ?? null,
            ];
        }

        $position = data_get($response, 'data.data', []);
        if (!is_numeric($position['currentQty'] ?? null) || !is_finite((float) $position['currentQty'])) {
            return ['ok' => false, 'data' => [], 'raw' => $response, 'message' => 'KuCoin position quantity is unavailable.'];
        }

        $multiplier = $this->contractMultiplierForCanonicalSymbol($symbol, $account->is_live ? 'live' : 'testnet') ?? 0.0;
        $currentQtyContracts = (float) $position['currentQty'];
        $positionAmtBase = $multiplier > 0 ? $currentQtyContracts * $multiplier : $currentQtyContracts;

        return [
            'ok' => true,
            'data' => array_merge($position, [
                'symbol' => strtoupper($symbol),
                'positionAmt' => (string) $positionAmtBase,
                'entryPrice' => (string) ($position['avgEntryPrice'] ?? '0'),
                'markPrice' => (string) ($position['markPrice'] ?? $position['markValue'] ?? '0'),
                'unRealizedProfit' => (string) ($position['unrealisedPnl'] ?? $position['unrealizedPnl'] ?? '0'),
                'normalized_position' => NormalizedExchangeData::position(
                    $positionAmtBase,
                    (float) ($position['avgEntryPrice'] ?? 0),
                    (float) ($position['markPrice'] ?? $position['markValue'] ?? 0),
                    isset($position['unrealisedPnl']) ? (float) $position['unrealisedPnl'] : (isset($position['unrealizedPnl']) ? (float) $position['unrealizedPnl'] : null),
                    isset($position['posInit']) ? (float) $position['posInit'] : null
                ),
            ]),
            'raw' => $response,
            'message' => $response['message'] ?? null,
        ];
    }

    public function placeMarketOrder(ExchangeApiKey $account, array $order): array
    {
        $canonicalSymbol = strtoupper((string) ($order['symbol'] ?? ''));
        $mode = $account->is_live ? 'live' : 'testnet';
        $contract = $this->contractForCanonicalSymbol($canonicalSymbol, $mode);

        if ($contract === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Unsupported symbol for KuCoin Futures.',
                'data' => null,
            ];
        }

        $contractSymbol = (string) ($contract['symbol'] ?? '');
        $multiplier = (float) ($contract['multiplier'] ?? 0);
        $lotSize = (int) ($contract['lotSize'] ?? 1);
        $requestedBaseQty = (float) ($order['quantity'] ?? 0);
        $contracts = $multiplier > 0 ? (int) floor(($requestedBaseQty / $multiplier) + 1e-12) : (int) $requestedBaseQty;
        $contracts = $lotSize > 0 ? (int) (floor($contracts / $lotSize) * $lotSize) : $contracts;

        if ($contracts <= 0) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Calculated contract quantity is below minimum size.',
                'data' => null,
            ];
        }

        $payload = [
            'clientOid' => (string) ($order['client_order_id'] ?? ''),
            'symbol' => $contractSymbol,
            'side' => strtolower((string) ($order['side'] ?? '')),
            'type' => 'market',
            'size' => $contracts,
            'positionSide' => 'BOTH',
            'reduceOnly' => (bool) ($order['reduce_only'] ?? false),
        ];
        $marginMode = $this->normalizeMarginMode($order['margin_mode'] ?? null);

        if (!($order['reduce_only'] ?? false) && $marginMode === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'KuCoin Futures order is missing a saved margin mode. Edit the bot, choose isolated or cross, then save before opening new trades.',
                'data' => null,
            ];
        }

        if ($marginMode !== null) {
            $payload['marginMode'] = $marginMode;
        }

        if ($marginMode !== 'CROSS') {
            $payload['leverage'] = max(1, (int) ($order['leverage'] ?? 1));
        }

        $response = $this->signedRequest($account, 'POST', '/api/v1/orders', $payload);

        if (($response['ok'] ?? false) !== true) {
            if ($this->isDefinitiveOrderRejection($response)) {
                $response['status'] = 'rejected';
            }

            return $response;
        }

        $data = data_get($response, 'data.data', []);

        if (!is_array($data)) {
            $response['data'] = [];

            return $response;
        }

        $orderId = (string) ($data['orderId'] ?? $data['id'] ?? '');
        $clientOrderId = (string) ($payload['clientOid'] ?? '');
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

    public function isDefinitiveOrderRejection(array $response): bool
    {
        $httpStatus = (int) ($response['http_status'] ?? 0);

        return ($response['ok'] ?? null) === false
            && !in_array($httpStatus, [408, 409, 425, 429], true)
            && (intdiv($httpStatus, 100) === 2 || intdiv($httpStatus, 100) === 4)
            && ((string) data_get($response, 'data.code') === '300003'
                || ((string) data_get($response, 'data.code') === '400100'
                    && str_contains(strtolower((string) data_get($response, 'data.msg')), 'account.available.amount')));
    }

    public function queryOrder(ExchangeApiKey $account, string $symbol, string $clientOrderId): array
    {
        $mode = $account->is_live ? 'live' : 'testnet';
        $contractSymbol = $this->contractSymbolForCanonicalSymbol($symbol, $mode);

        if ($contractSymbol === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Unsupported symbol for KuCoin Futures.',
                'data' => null,
            ];
        }

        $response = $this->signedRequest($account, 'GET', '/api/v1/orders/byClientOid', [
            'clientOid' => $clientOrderId,
            'symbol' => $contractSymbol,
        ]);

        if (($response['ok'] ?? false) !== true) {
            return $response;
        }

        $data = data_get($response, 'data.data', []);

        if (!is_array($data)) {
            $response['data'] = [];

            return $response;
        }

        $normalized = $this->normalizeOrder($data, $symbol, $mode);
        $response['data'] = $normalized;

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

        $mode = $account->is_live ? 'live' : 'testnet';
        $contractSymbol = $this->contractSymbolForCanonicalSymbol($symbol, $mode);

        if ($contractSymbol === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Unsupported symbol for KuCoin Futures.',
                'data' => null,
            ];
        }

        $orderResponse = null;

        if ($clientOrderId) {
            $orderResponse = $this->signedRequest($account, 'GET', '/api/v1/orders/byClientOid', [
                'clientOid' => (string) $clientOrderId,
                'symbol' => $contractSymbol,
            ]);
        }

        if (
            (($orderResponse['ok'] ?? false) !== true || !is_array(data_get($orderResponse, 'data.data')))
            && $exchangeOrderId
        ) {
            $orderResponse = $this->signedRequest($account, 'GET', '/api/v1/orders/' . rawurlencode($exchangeOrderId));
        }

        if (($orderResponse['ok'] ?? false) !== true || !is_array(data_get($orderResponse, 'data.data'))) {
            return $orderResponse;
        }

        $order = data_get($orderResponse, 'data.data', []);
        $status = strtoupper((string) ($order['status'] ?? ''));

        if (!in_array(strtolower((string) ($order['status'] ?? '')), ['done', 'filled'], true)) {
            return [
                'ok' => true,
                'status' => 'pending',
                'message' => 'Close order is not finalized on the exchange yet.',
                'data' => [
                    'order' => $order,
                    'trades' => [],
                    'exchange_order_id' => (string) ($order['id'] ?? $exchangeOrderId),
                    'client_order_id' => (string) ($order['clientOid'] ?? $clientOrderId),
                    'order_status' => $status !== '' ? $status : 'NEW',
                ],
            ];
        }

        $orderId = (string) ($order['id'] ?? $exchangeOrderId ?? '');
        $fillsResponse = $this->signedRequest($account, 'GET', '/api/v1/fills', array_filter([
            'orderId' => $orderId !== '' ? $orderId : null,
            'symbol' => $contractSymbol,
            'pageSize' => 50,
            'currentPage' => 1,
        ], fn ($value) => $value !== null && $value !== ''));

        if (($fillsResponse['ok'] ?? false) !== true || !is_array(data_get($fillsResponse, 'data.data.items'))) {
            return $fillsResponse;
        }

        $contract = $this->contractForCanonicalSymbol(strtoupper($symbol), $mode);
        $multiplier = (float) ($contract['multiplier'] ?? 0);
        $fills = $this->normalizeFills(data_get($fillsResponse, 'data.data.items', []), $multiplier);
        $executedQty = $this->sum($fills, 'qty');
        $quoteQty = $this->sumNotional($fills);
        $avgPrice = $executedQty > 0 && $quoteQty > 0 ? ($quoteQty / $executedQty) : (float) ($order['avgDealPrice'] ?? 0);
        $feeTotal = round($this->sum($fills, 'commission'), 8);
        $feeAsset = $this->singleValue($fills, 'commissionAsset');
        $closingPnl = $this->resolvedKucoinClosingPnl($order, $fills);
        $window = $this->closeWindowFromOrderAndFills($order, $fills);
        $fundingBreakdown = $this->fundingBreakdownForClosedOrder($account, $contractSymbol, $window);
        $fundingFeeTotal = $fundingBreakdown['funding_fee_total'];
        $netPnl = $closingPnl !== null
            ? round($closingPnl - $feeTotal + ($fundingFeeTotal ?? 0.0), 8)
            : null;

        return [
            'ok' => true,
            'status' => 'success',
            'message' => null,
            'data' => [
                'order' => $order,
                'trades' => $fills,
                'exchange_order_id' => $orderId,
                'client_order_id' => (string) ($order['clientOid'] ?? $clientOrderId),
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
            ],
        ];
    }

    protected function normalizeOrder(array $order, string $canonicalSymbol, string $mode): array
    {
        $contract = $this->contractForCanonicalSymbol(strtoupper($canonicalSymbol), $mode);
        $multiplier = (float) ($contract['multiplier'] ?? 0);
        $dealSizeContracts = (float) ($order['dealSize'] ?? 0);
        $executedQtyBase = $multiplier > 0 ? $dealSizeContracts * $multiplier : $dealSizeContracts;
        $dealValue = (float) ($order['dealValue'] ?? 0);
        $avgDealPrice = (float) ($order['avgDealPrice'] ?? 0);
        $status = match (strtolower((string) ($order['status'] ?? ''))) {
            'done', 'filled' => 'FILLED',
            'open', 'new', 'active' => 'NEW',
            'canceled', 'cancelled' => 'CANCELED',
            default => strtoupper((string) ($order['status'] ?? 'NEW')),
        };

        $orderId = (string) ($order['id'] ?? '');
        $clientOrderId = (string) ($order['clientOid'] ?? '');

        return array_merge($order, [
            'status' => $status,
            'orderId' => $orderId,
            'clientOrderId' => $clientOrderId,
            'avgPrice' => $avgDealPrice > 0 ? (string) $avgDealPrice : '0',
            'executedQty' => (string) $executedQtyBase,
            'cummulativeQuoteQty' => (string) $dealValue,
            'normalized_order' => NormalizedExchangeData::order($status, $executedQtyBase, $avgDealPrice, $orderId, $clientOrderId),
        ]);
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

    protected function contractForCanonicalSymbol(string $symbol, string $mode): ?array
    {
        $symbol = strtoupper(trim($symbol));
        $cacheKey = 'kucoin-futures-contract-map-' . $mode;

        $map = $this->cacheRemember($cacheKey, now()->addHour(), function () use ($mode) {
            $response = $this->publicRequest($mode, 'GET', '/api/v1/contracts/active');

            if (($response['ok'] ?? false) !== true) {
                return [];
            }

            $map = [];

            foreach (data_get($response, 'data.data', []) as $contract) {
                if (!is_array($contract) || !$this->isUsdtPerpContract($contract)) {
                    continue;
                }

                $canonical = $this->canonicalSymbolFromContract($contract);

                if ($canonical === null) {
                    continue;
                }

                $map[$canonical] = $contract;
            }

            return $map;
        });

        if (!is_array($map) || !array_key_exists($symbol, $map) || !is_array($map[$symbol])) {
            return null;
        }

        return $map[$symbol];
    }

    protected function contractSymbolForCanonicalSymbol(string $symbol, string $mode): ?string
    {
        $contract = $this->contractForCanonicalSymbol($symbol, $mode);

        if (!$contract) {
            return null;
        }

        $contractSymbol = trim((string) ($contract['symbol'] ?? ''));

        return $contractSymbol !== '' ? $contractSymbol : null;
    }

    protected function contractMultiplierForCanonicalSymbol(string $symbol, string $mode): ?float
    {
        $contract = $this->contractForCanonicalSymbol($symbol, $mode);

        if (!$contract) {
            return null;
        }

        $multiplier = (float) ($contract['multiplier'] ?? 0);

        return $multiplier > 0 ? $multiplier : null;
    }

    protected function normalizeMarginMode(?string $marginMode): ?string
    {
        return match (strtolower(trim((string) $marginMode))) {
            'isolated' => 'ISOLATED',
            'cross' => 'CROSS',
            default => null,
        };
    }

    protected function normalizeContractInfo(array $contract, string $canonicalSymbol): array
    {
        $multiplier = (float) ($contract['multiplier'] ?? 0);
        $lotSize = (float) ($contract['lotSize'] ?? 1);
        $step = $multiplier > 0 ? (string) ($multiplier * max(1, $lotSize)) : (string) max(1, $lotSize);
        $maxContracts = (float) ($contract['marketMaxOrderQty'] ?? $contract['maxOrderQty'] ?? 0);
        $maxQty = $multiplier > 0 && $maxContracts > 0 ? (string) ($maxContracts * $multiplier) : (string) $maxContracts;

        return [
            'symbol' => strtoupper($canonicalSymbol),
            'filters' => [
                [
                    'filterType' => 'LOT_SIZE',
                    'minQty' => $step,
                    'maxQty' => $maxQty,
                    'stepSize' => $step,
                ],
            ],
        ];
    }

    protected function canonicalSymbolFromContract(array $contract): ?string
    {
        $contractSymbol = strtoupper(trim((string) ($contract['symbol'] ?? '')));

        if (!str_ends_with($contractSymbol, 'USDTM')) {
            return null;
        }

        $base = substr($contractSymbol, 0, -strlen('USDTM'));

        if ($base === '') {
            return null;
        }

        if ($base === 'XBT') {
            $base = 'BTC';
        }

        return $base . 'USDT';
    }

    protected function isUsdtPerpContract(array $contract): bool
    {
        $symbol = strtoupper(trim((string) ($contract['symbol'] ?? '')));
        $quoteCurrency = strtoupper(trim((string) ($contract['quoteCurrency'] ?? '')));

        return $symbol !== ''
            && str_ends_with($symbol, 'USDTM')
            && ($quoteCurrency === '' || $quoteCurrency === 'USDT');
    }

    protected function normalizeFills(array $fills, float $multiplier): array
    {
        return array_map(function (array $fill) use ($multiplier): array {
            $price = (string) ($fill['price'] ?? '0');
            $sizeContracts = (float) ($fill['size'] ?? 0);
            $qtyBase = $multiplier > 0 ? $sizeContracts * $multiplier : $sizeContracts;
            $quoteQty = (string) ($fill['value'] ?? '0');
            $commission = (string) ($fill['fee'] ?? '0');
            $asset = strtoupper((string) ($fill['feeCurrency'] ?? ''));

            return array_merge($fill, [
                'price' => $price,
                'qty' => (string) $qtyBase,
                'quoteQty' => $quoteQty,
                'commission' => $commission,
                'commissionAsset' => $asset,
                'realizedPnl' => (string) ($fill['pnl'] ?? $fill['realisedPnl'] ?? $fill['realizedPnl'] ?? '0'),
            ]);
        }, array_filter($fills, 'is_array'));
    }

    protected function resolvedKucoinClosingPnl(array $order, array $fills): ?float
    {
        $fillPnl = $this->sum($fills, 'realizedPnl');

        if ($fillPnl != 0.0) {
            return round($fillPnl, 8);
        }

        foreach (['pnl', 'realisedPnl', 'realizedPnl'] as $key) {
            $value = $this->nullableFloat($order[$key] ?? null);

            if ($value !== null) {
                return round($value, 8);
            }
        }

        return null;
    }

    protected function fundingBreakdownForClosedOrder(ExchangeApiKey $account, string $contractSymbol, ?array $window): array
    {
        if (!$window) {
            return [
                'funding_fee_total' => null,
                'funding_fee_rows' => [],
            ];
        }

        $fundingRows = [];
        $fundingTotal = 0.0;
        $maxRangeMs = 30 * 24 * 60 * 60 * 1000;
        $cursor = $window['start'];

        while ($cursor <= $window['end']) {
            $chunkEnd = min($window['end'], $cursor + $maxRangeMs - 1);
            $response = $this->signedRequest($account, 'GET', '/api/v1/funding-history', [
                'symbol' => $contractSymbol,
                'startAt' => $cursor,
                'endAt' => $chunkEnd,
            ]);

            if (($response['ok'] ?? false) !== true || !is_array(data_get($response, 'data.data.dataList'))) {
                $cursor = $chunkEnd + 1;
                continue;
            }

            foreach ((array) data_get($response, 'data.data.dataList', []) as $row) {
                if (!is_array($row)) {
                    continue;
                }

                if (strtoupper((string) ($row['symbol'] ?? '')) !== strtoupper($contractSymbol)) {
                    continue;
                }

                $timePoint = (int) ($row['timePoint'] ?? 0);

                if ($timePoint <= 0 || $timePoint < $window['start'] || $timePoint > $window['end']) {
                    continue;
                }

                $funding = (float) ($row['funding'] ?? 0);

                if ($funding == 0.0) {
                    continue;
                }

                $fundingTotal += $funding;
                $fundingRows[] = [
                    'time' => $timePoint,
                    'income' => $funding,
                    'asset' => strtoupper((string) ($row['settleCurrency'] ?? 'USDT')),
                    'symbol' => strtoupper((string) ($row['symbol'] ?? $contractSymbol)),
                ];
            }

            $cursor = $chunkEnd + 1;
        }

        return [
            'funding_fee_total' => $fundingTotal !== 0.0 ? round($fundingTotal, 8) : null,
            'funding_fee_rows' => $fundingRows,
        ];
    }

    protected function closeWindowFromOrderAndFills(array $order, array $fills): ?array
    {
        $closeTime = $this->maxTimestamp(array_filter([
            $this->toTimestampMs($order['updatedAt'] ?? null),
            $this->toTimestampMs($order['createdAt'] ?? null),
            $this->toTimestampMs($order['ts'] ?? null),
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
            return $this->toTimestampMs($fill['tradeTime'] ?? $fill['createdAt'] ?? $fill['ts'] ?? null);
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

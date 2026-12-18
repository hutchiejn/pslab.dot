<?php

namespace App\Services\Exchanges\Binance\Adapters;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\Binance\Adapters\Concerns\ResolvesBinanceHosts;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use DomainException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Cache;

class BinanceFuturesAdapter implements ExchangeAdapter, VerifiesTestnetEndpoint
{
    use ResolvesBinanceHosts;

    public const NATIVE_PROTECTION_RELEASE = 'binance-futures-algo-order-v2';

    private const REGULAR_ORDER_ENDPOINT = '/fapi/v1/order';
    private const ALGO_ORDER_ENDPOINT = '/fapi/v1/algoOrder';
    private const INCOME_LOOKBACK_MS = 72 * 60 * 60 * 1000;
    private const SIGNING_CLOCK_TTL_MS = 60000;
    private const TESTNET_HOSTS = [
        'testnet.binancefuture.com',
        'demo-fapi.binance.com',
    ];

    private array $signingClocks = [];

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
        return true;
    }

    public function assertTestnetEndpoint(ExchangeApiKey $account): void
    {
        if ($account->is_live) {
            throw new DomainException('Isolated SL/TP execution requires a Binance Futures TESTNET account.');
        }

        $baseUrls = array_unique(array_merge(
            [$this->baseUrlForAccount($account)],
            $this->publicBaseUrlCandidates('testnet')
        ));

        foreach ($baseUrls as $baseUrl) {
            $parts = parse_url((string) $baseUrl);

            if (
                !is_array($parts)
                || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
                || !in_array(strtolower((string) ($parts['host'] ?? '')), self::TESTNET_HOSTS, true)
                || isset($parts['port'])
                || isset($parts['user'])
                || isset($parts['pass'])
                || isset($parts['query'])
                || isset($parts['fragment'])
                || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)
            ) {
                throw new DomainException('The Binance Futures TESTNET endpoint is not approved for isolated SL/TP execution.');
            }
        }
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

        if (($response['ok'] ?? false) === true) {
            // connection successful
        }

        return $response;
    }

    public function symbols(string $mode = 'testnet'): array
    {
        $cacheKey = 'binance-futures-symbols-' . $mode;

        return Cache::remember($cacheKey, now()->addHour(), function () use ($mode) {
            $response = $this->publicRequest($mode, 'GET', '/fapi/v1/exchangeInfo');
            $symbols = $response['data']['symbols'] ?? [];

            return collect($symbols)
                ->filter(fn ($symbol) => ($symbol['status'] ?? null) === 'TRADING')
                ->filter(fn ($symbol) => ($symbol['quoteAsset'] ?? null) === 'USDT')
                ->filter(fn ($symbol) => ($symbol['contractType'] ?? null) === 'PERPETUAL')
                ->map(fn ($symbol) => $symbol['symbol'])
                ->values()
                ->all();
        });
    }

    public function symbolInfo(string $symbol, string $mode = 'testnet'): array
    {
        $symbol = strtoupper($symbol);
        $cacheKey = 'binance-futures-symbol-info-' . $mode . '-' . $symbol;

        $cached = Cache::get($cacheKey);

        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        $response = $this->publicRequest($mode, 'GET', '/fapi/v1/exchangeInfo');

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
        $response = $this->publicRequest($mode, 'GET', '/fapi/v2/ticker/price', [
            'symbol' => strtoupper($symbol),
        ]);

        return (string) data_get($response, 'data.price', '0');
    }

    /** Public sizing inputs must come from the same origin as the signed order. */
    public function marketSizingData(ExchangeApiKey $account, string $symbol): array
    {
        $baseUrl = $this->baseUrlForAccount($account);
        $allowed = $account->is_live
            ? ['https://fapi.binance.com']
            : array_map(fn ($host) => 'https://' . $host, self::TESTNET_HOSTS);

        if (!in_array($baseUrl, $allowed, true)) {
            return [];
        }

        $symbol = strtoupper($symbol);
        $cacheKey = 'binance-futures-market-sizing-v1-' . hash('sha256', $baseUrl) . '-' . $symbol;
        $info = Cache::get($cacheKey);
        if (!is_array($info) || ($info['symbol'] ?? null) !== $symbol || empty($info['filters'])) {
            $response = $this->sizingPublicGet($baseUrl, '/fapi/v1/exchangeInfo');
            $info = null;
            foreach ($response['data']['symbols'] ?? [] as $item) {
                if (($item['symbol'] ?? null) === $symbol && !empty($item['filters'])) {
                    $info = $item;
                    break;
                }
            }
            if (($response['ok'] ?? false) !== true || $info === null) {
                return [];
            }
            Cache::put($cacheKey, $info, now()->addMinutes(5));
        }

        if (($info['status'] ?? null) !== 'TRADING') {
            return [];
        }

        $ticker = $this->sizingPublicGet($baseUrl, '/fapi/v2/ticker/price', ['symbol' => $symbol]);
        $mark = $this->sizingPublicGet($baseUrl, '/fapi/v1/premiumIndex', ['symbol' => $symbol]);
        $lastPrice = $ticker['data']['price'] ?? null;
        $markPrice = $mark['data']['markPrice'] ?? null;
        foreach ([[$ticker, $lastPrice], [$mark, $markPrice]] as [$response, $price]) {
            if (($response['ok'] ?? false) !== true || ($response['data']['symbol'] ?? null) !== $symbol
                || !is_numeric($price) || !is_finite((float) $price) || (float) $price <= 0) {
                return [];
            }
        }

        return [
            'symbol_info' => $info,
            'last_price' => (string) $lastPrice,
            'mark_price' => (string) $markPrice,
            'host' => (string) parse_url($baseUrl, PHP_URL_HOST),
        ];
    }

    private function sizingPublicGet(string $baseUrl, string $path, array $query = []): array
    {
        $url = $baseUrl . $path;
        $options = $this->withPublicDnsResolution($url, [
            'query' => $query,
            'verify' => true,
            'allow_redirects' => false,
        ]);

        return $this->sendRequest('GET', $url, $options);
    }

    public function changeLeverage(ExchangeApiKey $account, string $symbol, int $leverage, ?string $marginMode = null): array
    {
        $marginResponse = $this->ensureMarginMode($account, $symbol, $marginMode);

        if (($marginResponse['ok'] ?? false) !== true) {
            return $marginResponse;
        }

        return $this->signedRequest($account, 'POST', '/fapi/v1/leverage', [
            'symbol' => strtoupper($symbol),
            'leverage' => $leverage,
        ]);
    }

    public function addPositionMargin(ExchangeApiKey $account, string $symbol, string $amount, ?string $positionSide = null): array
    {
        return $this->signedRequest($account, 'POST', '/fapi/v1/positionMargin', [
            'symbol' => strtoupper($symbol),
            'amount' => $amount,
            'type' => 1,
            'positionSide' => 'BOTH',
        ]);
    }

    protected function ensureMarginMode(ExchangeApiKey $account, string $symbol, ?string $marginMode): array
    {
        $resolvedMode = match (strtolower(trim((string) $marginMode))) {
            'isolated' => 'ISOLATED',
            'cross' => 'CROSSED',
            default => null,
        };

        if ($resolvedMode === null) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Binance Futures order is missing a saved margin mode. Edit the bot, choose isolated or cross, then save before opening new trades.',
                'data' => null,
            ];
        }

        $response = $this->signedRequest($account, 'POST', '/fapi/v1/marginType', [
            'symbol' => strtoupper($symbol),
            'marginType' => $resolvedMode,
        ]);

        if (($response['ok'] ?? false) === true || (int) data_get($response, 'data.code') === -4046) {
            $response['ok'] = true;
        }

        return $response;
    }

    public function position(ExchangeApiKey $account, string $symbol): array
    {
        $symbol = strtoupper($symbol);
        $response = $this->signedRequest($account, 'GET', '/fapi/v3/positionRisk', ['symbol' => $symbol]);
        $data = [];
        $message = $response['message'] ?? null;

        if (($response['ok'] ?? false) === true) {
            if (($response['json_list'] ?? false) !== true) {
                $message = 'Binance position response was not a list.';
            } else {
                $rows = $response['data'];
                // Position Risk V3 omits symbols with no position or open orders.
                try {
                    $position = $rows === []
                        ? ['symbol' => $symbol, 'positionAmt' => '0']
                        : NormalizedExchangeData::singlePositionRow($rows, $symbol, 'symbol', 'positionAmt');
                } catch (DomainException $exception) {
                    return ['ok' => false, 'data' => [], 'raw' => $response, 'message' => $exception->getMessage()];
                }
                $quantity = $position['positionAmt'] ?? null;

                if (is_numeric($quantity) && is_finite((float) $quantity)) {
                    $data = $position;
                    $data['normalized_position'] = NormalizedExchangeData::position(
                        (float) $quantity,
                        (float) ($position['entryPrice'] ?? 0),
                        (float) ($position['markPrice'] ?? 0),
                        isset($position['unRealizedProfit']) ? (float) $position['unRealizedProfit'] : null,
                        isset($position['positionInitialMargin']) ? (float) $position['positionInitialMargin'] : null
                    );
                } else {
                    $message = 'Binance position quantity is unavailable for ' . $symbol . '.';
                }
            }
        }

        return [
            'ok' => $data !== [],
            'data' => $data,
            'raw' => $response,
            'message' => $message,
        ];
    }

    public function placeMarketOrder(ExchangeApiKey $account, array $order): array
    {
        if (!($order['reduce_only'] ?? false) && ($order['configure_position'] ?? true)) {
            $marginResponse = $this->ensureMarginMode($account, $order['symbol'], $order['margin_mode'] ?? null);

            if (($marginResponse['ok'] ?? false) !== true) {
                return $marginResponse;
            }
        }

        $response = $this->signedRequest($account, 'POST', self::REGULAR_ORDER_ENDPOINT, array_filter([
            'symbol' => strtoupper($order['symbol']),
            'side' => strtoupper($order['side']),
            'positionSide' => 'BOTH',
            'type' => 'MARKET',
            'quantity' => $order['quantity'],
            'reduceOnly' => ($order['reduce_only'] ?? false) ? 'true' : null,
            'newClientOrderId' => $order['client_order_id'],
            'newOrderRespType' => 'RESULT',
        ], fn ($value) => $value !== null && $value !== ''));

        return $this->normalizeOrderResponse($response);
    }

    public function queryOrder(ExchangeApiKey $account, string $symbol, string $clientOrderId): array
    {
        return $this->normalizeOrderResponse($this->signedRequest($account, 'GET', self::REGULAR_ORDER_ENDPOINT, [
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
        $quoteQuantity = (float) ($data['cumQuote'] ?? $data['cumQuoteQty'] ?? $data['cummulativeQuoteQty'] ?? 0);
        $averageFillPrice = (float) ($data['avgPrice'] ?? 0);
        if ($averageFillPrice <= 0 && $executedQuantity > 0 && $quoteQuantity > 0) {
            $averageFillPrice = $quoteQuantity / $executedQuantity;
        }
        $data['normalized_order'] = NormalizedExchangeData::order(
            (string) ($data['status'] ?? ''),
            $executedQuantity,
            $averageFillPrice,
            isset($data['orderId']) ? (string) $data['orderId'] : null,
            isset($data['clientOrderId']) ? (string) $data['clientOrderId'] : null,
            $quoteQuantity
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

        $orderResponse = $this->signedRequest($account, 'GET', self::REGULAR_ORDER_ENDPOINT, array_merge([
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
            ? $this->signedRequest($account, 'GET', '/fapi/v1/userTrades', [
                'symbol' => $symbol,
                'orderId' => $orderId,
            ])
            : ['ok' => true, 'data' => []];

        if (($tradesResponse['ok'] ?? false) !== true || !is_array($tradesResponse['data'] ?? null)) {
            return $tradesResponse;
        }

        $trades = $tradesResponse['data'];

        if ($trades === []) {
            return [
                'ok' => true,
                'status' => 'pending',
                'message' => 'Close order is filled, but Binance trade details are not available yet.',
                'data' => [
                    'order' => $order,
                    'trades' => [],
                    'exchange_order_id' => (string) ($order['orderId'] ?? $exchangeOrderId),
                    'client_order_id' => (string) ($order['clientOrderId'] ?? $clientOrderId),
                    'order_status' => $status,
                ],
            ];
        }

        $executedQty = collect($trades)->sum(fn ($trade) => (float) ($trade['qty'] ?? 0));
        $notional = collect($trades)->sum(fn ($trade) => (float) ($trade['price'] ?? 0) * (float) ($trade['qty'] ?? 0));
        $avgPrice = $executedQty > 0
            ? $notional / $executedQty
            : (float) ($order['avgPrice'] ?? 0);
        $realizedPnl = round(collect($trades)->sum(fn ($trade) => (float) ($trade['realizedPnl'] ?? 0)), 8);
        $feeTotal = round(collect($trades)->sum(fn ($trade) => (float) ($trade['commission'] ?? 0)), 8);
        $feeAsset = collect($trades)
            ->pluck('commissionAsset')
            ->filter()
            ->map(fn ($asset) => strtoupper((string) $asset))
            ->unique()
            ->values()
            ->all();
        $incomeBreakdown = $this->incomeBreakdownForClosedOrder(
            $account,
            $symbol,
            $order,
            $trades,
            $realizedPnl,
            $feeTotal
        );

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
                'quote_qty' => (float) ($order['cumQuote'] ?? 0),
                'net_pnl' => $incomeBreakdown['net_pnl'],
                'fee_total' => $incomeBreakdown['fee_total'],
                'fee_asset' => count($feeAsset) === 1 ? $feeAsset[0] : null,
                'closing_pnl' => $realizedPnl,
                'funding_fee_total' => $incomeBreakdown['funding_fee_total'],
                'funding_fee_rows' => $incomeBreakdown['funding_fee_rows'],
                'commission_income_total' => $incomeBreakdown['commission_income_total'],
                'commission_rows' => $incomeBreakdown['commission_rows'],
                'realized_pnl_income_total' => $incomeBreakdown['realized_pnl_income_total'],
            ],
        ];
    }

    protected function incomeBreakdownForClosedOrder(
        ExchangeApiKey $account,
        string $symbol,
        array $order,
        array $trades,
        float $fallbackRealizedPnl,
        float $fallbackFeeTotal
    ): array {
        $tradeIds = $this->tradeIdLookup($trades);
        $timeWindow = $this->incomeWindowForClose($order, $trades);

        if (!$timeWindow) {
            return $this->fallbackIncomeBreakdown($fallbackRealizedPnl, $fallbackFeeTotal);
        }

        $incomeResponse = $this->signedRequest($account, 'GET', '/fapi/v1/income', [
            'symbol' => strtoupper($symbol),
            'startTime' => $timeWindow['start'],
            'endTime' => $timeWindow['end'],
            'limit' => 1000,
        ]);

        if (($incomeResponse['ok'] ?? false) !== true || !is_array($incomeResponse['data'] ?? null)) {
            return $this->fallbackIncomeBreakdown($fallbackRealizedPnl, $fallbackFeeTotal);
        }

        $fundingFeeTotal = 0.0;
        $commissionIncomeTotal = 0.0;
        $realizedPnlIncomeTotal = 0.0;
        $matchedCommissionRows = 0;
        $matchedRealizedRows = 0;
        $fundingFeeRows = [];
        $commissionRows = [];

        foreach ($incomeResponse['data'] as $incomeRow) {
            if (!is_array($incomeRow)) {
                continue;
            }

            $incomeType = strtoupper((string) ($incomeRow['incomeType'] ?? ''));
            $income = (float) ($incomeRow['income'] ?? 0);
            $tradeId = trim((string) ($incomeRow['tradeId'] ?? ''));
            $matchesTrade = $tradeId !== '' && isset($tradeIds[$tradeId]);

            if ($incomeType === 'FUNDING_FEE') {
                $fundingFeeTotal += $income;
                $fundingFeeRows[] = [
                    'time' => (int) ($incomeRow['time'] ?? 0),
                    'income' => $income,
                    'asset' => strtoupper((string) ($incomeRow['asset'] ?? '')),
                    'symbol' => strtoupper((string) ($incomeRow['symbol'] ?? $symbol)),
                ];
                continue;
            }

            if ($incomeType === 'COMMISSION' && $matchesTrade) {
                $commissionIncomeTotal += $income;
                $matchedCommissionRows++;
            }

            if ($incomeType === 'COMMISSION') {
                $commissionRows[] = [
                    'time' => (int) ($incomeRow['time'] ?? 0),
                    'income' => $income,
                    'asset' => strtoupper((string) ($incomeRow['asset'] ?? '')),
                    'symbol' => strtoupper((string) ($incomeRow['symbol'] ?? $symbol)),
                    'trade_id' => $tradeId,
                    'matches_close_trade' => $matchesTrade,
                ];
                continue;
            }

            if ($incomeType === 'REALIZED_PNL' && $matchesTrade) {
                $realizedPnlIncomeTotal += $income;
                $matchedRealizedRows++;
            }
        }

        $realizedBase = $matchedRealizedRows > 0 ? $realizedPnlIncomeTotal : $fallbackRealizedPnl;
        $commissionComponent = $matchedCommissionRows > 0 ? $commissionIncomeTotal : -$fallbackFeeTotal;
        $netPnl = round($realizedBase + $commissionComponent + $fundingFeeTotal, 8);
        $resolvedFeeTotal = $matchedCommissionRows > 0 ? abs($commissionIncomeTotal) : $fallbackFeeTotal;

        return [
            'net_pnl' => $netPnl,
            'fee_total' => $resolvedFeeTotal > 0 ? round($resolvedFeeTotal, 8) : null,
            'funding_fee_total' => $fundingFeeTotal !== 0.0 ? round($fundingFeeTotal, 8) : null,
            'commission_income_total' => $commissionIncomeTotal !== 0.0 ? round($commissionIncomeTotal, 8) : null,
            'realized_pnl_income_total' => $matchedRealizedRows > 0 ? round($realizedPnlIncomeTotal, 8) : null,
            'funding_fee_rows' => $fundingFeeRows,
            'commission_rows' => $commissionRows,
        ];
    }

    protected function fallbackIncomeBreakdown(float $realizedPnl, float $feeTotal): array
    {
        return [
            'net_pnl' => round($realizedPnl - $feeTotal, 8),
            'fee_total' => $feeTotal > 0 ? round($feeTotal, 8) : null,
            'funding_fee_total' => null,
            'commission_income_total' => null,
            'realized_pnl_income_total' => null,
            'funding_fee_rows' => [],
            'commission_rows' => [],
        ];
    }

    protected function tradeIdLookup(array $trades): array
    {
        $lookup = [];

        foreach ($trades as $trade) {
            $tradeId = trim((string) ($trade['id'] ?? $trade['tradeId'] ?? ''));

            if ($tradeId === '') {
                continue;
            }

            $lookup[$tradeId] = true;
        }

        return $lookup;
    }

    protected function incomeWindowForClose(array $order, array $trades): ?array
    {
        $timestamps = [];

        foreach ($trades as $trade) {
            $timestamps[] = (int) ($trade['time'] ?? $trade['timestamp'] ?? 0);
        }

        $timestamps[] = (int) ($order['time'] ?? 0);
        $timestamps[] = (int) ($order['updateTime'] ?? 0);
        $timestamps[] = (int) ($order['transactTime'] ?? 0);

        $timestamps = array_values(array_filter($timestamps, fn ($time) => $time > 0));

        if ($timestamps === []) {
            return null;
        }

        $closeTime = max($timestamps);
        $startTime = max(0, $closeTime - self::INCOME_LOOKBACK_MS);

        return [
            'start' => $startTime,
            'end' => $closeTime + (5 * 60 * 1000),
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
                $lastResponse = $this->formatResponse($response->getStatusCode(), (string) $response->getBody());
            } catch (RequestException $e) {
                $lastResponse = $this->exceptionResponse($e);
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
            'message' => 'Binance public request failed.',
            'data' => null,
        ];
    }

    protected function signedRequest(ExchangeApiKey $account, string $method, string $path, array $params = [], ?string $baseUrl = null): array
    {
        $method = strtoupper($method);
        $orderType = strtoupper(trim((string) ($params['type'] ?? '')));
        if ($method === 'POST'
            && $path === self::REGULAR_ORDER_ENDPOINT
            && in_array($orderType, ['STOP_MARKET', 'TAKE_PROFIT_MARKET'], true)
        ) {
            // Compatibility boundary for any stale internal caller that still
            // submits a conditional order through the former regular endpoint.
            // The exchange must only ever receive the Algo Service request.
            return $this->signedRequest(
                $account,
                'POST',
                self::ALGO_ORDER_ENDPOINT,
                $this->conditionalAlgoPayload($orderType, $params),
                $baseUrl
            );
        }

        $baseUrl = rtrim($baseUrl ?: $this->baseUrlForAccount($account), '/');
        $url = $baseUrl . $path;
        $options = $this->withPublicDnsResolution($url, [
            'verify' => true,
            'allow_redirects' => false,
        ]);
        $signedOptions = $options + [
            'headers' => [
                'X-MBX-APIKEY' => (string) $account->key,
                'Accept' => 'application/json',
            ],
        ];
        $send = function () use ($account, $method, $url, $baseUrl, $params, $signedOptions): array {
            $params['timestamp'] ??= $this->signingTimestamp($baseUrl);
            $payload = $this->signedPayload($params, (string) $account->secret);
            $payloadKey = $method === 'GET' ? 'query' : 'form_params';

            return $this->sendRequest($method, $url, $signedOptions + [$payloadKey => $payload], $payload);
        };

        $response = $send();

        // Only repeat a read after an explicit exchange rejection of its timestamp.
        if ($method === 'GET' && !isset($params['timestamp'])
            && (int) data_get($response, 'data.code') === -1021
            && $this->syncSigningClock($baseUrl, $options)
        ) {
            $response = $send();
            if (!($response['ok'] ?? false)) {
                unset($this->signingClocks[$baseUrl]);
            }
        }

        return $response;
    }

    private function sendRequest(string $method, string $url, array $options, array $payload = []): array
    {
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
                'request' => $this->redact($payload),
            ];
        }
    }

    private function syncSigningClock(string $baseUrl, array $options): bool
    {
        $response = $this->sendRequest('GET', $baseUrl . '/fapi/v1/time', $options + [
            'timeout' => 3,
            'connect_timeout' => 2,
        ]);
        $serverTime = filter_var(data_get($response, 'data.serverTime'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1000000000000, 'max_range' => 9999999999999],
        ]);
        if (!($response['ok'] ?? false) || $serverTime === false) {
            return false;
        }

        $this->signingClocks[$baseUrl] = ['time' => $serverTime, 'received_at' => hrtime(true)];

        return true;
    }

    private function signingTimestamp(string $baseUrl): ?int
    {
        $clock = $this->signingClocks[$baseUrl] ?? null;
        if ($clock === null) {
            return null;
        }

        $elapsed = intdiv(hrtime(true) - $clock['received_at'], 1000000);

        return $elapsed < self::SIGNING_CLOCK_TTL_MS ? $clock['time'] + $elapsed : null;
    }

    protected function formatResponse(int $statusCode, string $body, array $request = []): array
    {
        $data = json_decode($body, true);
        $jsonResponse = json_last_error() === JSON_ERROR_NONE && is_array($data);
        $unknown = $statusCode === 503 && str_contains(strtolower($body), 'unknown error');
        $ok = $statusCode >= 200 && $statusCode < 300 && $jsonResponse;
        $message = $this->responseMessage($statusCode, $body, $jsonResponse ? $data : null, $unknown);

        return [
            'ok' => $ok,
            'status' => $unknown ? 'unknown' : ($ok ? 'fulfilled' : 'failed'),
            'http_status' => $statusCode,
            'message' => $message,
            'data' => $data,
            'json_list' => $jsonResponse && str_starts_with(ltrim($body), '['),
            'request' => $this->redact($request),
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
                'request' => $this->redact($request),
            ];
        }

        return $this->formatResponse($response->getStatusCode(), (string) $response->getBody(), $request);
    }

    protected function baseUrlForAccount(ExchangeApiKey $account): string
    {
        $metadata = $account->getAttribute('metadata');
        $metadata = is_array($metadata) ? $metadata : [];
        $baseUrl = $metadata['binance_base_url'] ?? null;

        return $baseUrl
            ? rtrim($baseUrl, '/')
            : $this->settings->baseUrlForExchangeName('Binance Futures', $account->is_live ? 'live' : 'testnet');
    }

    protected function connectionTestCandidates(ExchangeApiKey $account): array
    {
        $baseUrls = [$this->baseUrlForAccount($account)];

        if (!$account->is_live) {
            $baseUrls[] = 'https://testnet.binancefuture.com';
            $baseUrls[] = $this->settings->demoBaseUrlForExchangeName('Binance Futures') ?: 'https://demo-fapi.binance.com';
        }

        $baseUrls = array_values(array_unique(array_filter(array_map(fn ($url) => rtrim((string) $url, '/'), $baseUrls))));
        $paths = ['/fapi/v3/balance', '/fapi/v2/balance'];
        $candidates = [];

        foreach ($baseUrls as $baseUrl) {
            foreach ($paths as $path) {
                $candidates[] = [
                    'base_url' => $baseUrl,
                    'path' => $path,
                ];
            }
        }

        return $candidates;
    }

    protected function publicBaseUrlCandidates(string $mode): array
    {
        $baseUrls = [$this->settings->baseUrlForExchangeName('Binance Futures', $mode)];

        if ($mode === 'testnet') {
            $baseUrls[] = 'https://testnet.binancefuture.com';
            $baseUrls[] = $this->settings->demoBaseUrlForExchangeName('Binance Futures') ?: 'https://demo-fapi.binance.com';
        }

        return array_values(array_unique(array_filter(array_map(fn ($url) => rtrim((string) $url, '/'), $baseUrls))));
    }

    protected function connectionFailureMessage(?array $response): string
    {
        if (!$response) {
            return 'Connection test failed before Binance returned a response.';
        }

        $baseUrl = $response['base_url'] ?? $this->settings->baseUrlForExchangeName('Binance Futures', 'testnet');
        $endpoint = $response['endpoint'] ?? '';
        $message = $response['message'] ?? 'Connection test failed.';

        return trim($message . ' URL: ' . $baseUrl . $endpoint);
    }

    protected function responseMessage(int $statusCode, string $body, ?array $data, bool $unknown): ?string
    {
        if ($unknown) {
            return 'Execution status unknown.';
        }

        if ($data && array_key_exists('msg', $data)) {
            if ((int) ($data['code'] ?? 0) === -4096) {
                return 'This Binance position is using cross margin. Manual add margin only works for isolated futures positions. Close this position and let the bot open the next trade in isolated margin.';
            }

            $code = array_key_exists('code', $data) ? 'Binance ' . $data['code'] . ': ' : '';

            return $code . $data['msg'] . ' (HTTP ' . $statusCode . ')';
        }

        if ($statusCode >= 200 && $statusCode < 300 && $data) {
            return null;
        }

        $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
        $excerpt = $excerpt !== '' ? substr($excerpt, 0, 300) : 'Binance request failed.';

        return 'HTTP ' . $statusCode . ': ' . $excerpt;
    }

    public function placeStopLossOrder(ExchangeApiKey $account, array $params): array
    {
        return $this->placeConditionalAlgoOrder($account, 'STOP_MARKET', $params);
    }

    public function placeTakeProfitOrder(ExchangeApiKey $account, array $params): array
    {
        return $this->placeConditionalAlgoOrder($account, 'TAKE_PROFIT_MARKET', $params);
    }

    /**
     * Binance migrated USD-M conditional orders to the Algo Service.
     *
     * This method owns Binance-specific order identity/reconciliation so the
     * generic SL/TP service does not parse vendor fields or cancel unrelated
     * account orders.
     */
    public function syncProtectionOrders(ExchangeApiKey $account, array $params): array
    {
        $symbol = strtoupper(trim((string) ($params['symbol'] ?? '')));
        $ownerKey = trim((string) ($params['owner_key'] ?? ''));
        $existing = is_array($params['existing'] ?? null) ? $params['existing'] : [];
        $stopLoss = is_array($params['stop_loss'] ?? null) ? $params['stop_loss'] : null;
        $takeProfit = is_array($params['take_profit'] ?? null) ? $params['take_profit'] : null;
        $forceReplace = (bool) ($params['force_replace'] ?? false);

        if ($symbol === '' || $ownerKey === '') {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Binance native protection is missing a symbol or protection owner key.',
                'data' => ['protection' => $existing],
            ];
        }

        $desired = [
            'symbol' => $symbol,
            'stop_loss' => $this->normalizeProtectionLeg($stopLoss),
            'take_profit' => $this->normalizeProtectionLeg($takeProfit),
        ];
        $fingerprint = hash('sha256', json_encode($desired, JSON_UNESCAPED_SLASHES));

        if (!$forceReplace
            && ($existing['provider'] ?? null) === 'binance_futures_algo'
            && ($existing['status'] ?? null) === 'ok'
            && hash_equals((string) ($existing['fingerprint'] ?? ''), $fingerprint)
        ) {
            // ponytail: local durable state avoids minute-by-minute duplicate
            // Algo writes; a future WebSocket verifier can detect external
            // cancellation without reintroducing REST polling.
            return [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'Binance Algo SL/TP protection already matches the current position.',
                'data' => ['protection' => $existing],
            ];
        }

        $cancel = $this->cancelProtectionOrders($account, $existing);
        if (($cancel['ok'] ?? false) !== true) {
            $failedState = array_merge($existing, [
                'provider' => 'binance_futures_algo',
                'release' => self::NATIVE_PROTECTION_RELEASE,
                'owner_key' => $ownerKey,
                'fingerprint' => $fingerprint,
                'status' => 'degraded',
                'last_error' => (string) ($cancel['message'] ?? 'Unable to cancel tracked Binance Algo protection orders.'),
                'updated_at' => now()->toIso8601String(),
            ]);

            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $failedState['last_error'],
                'data' => [
                    'protection' => $failedState,
                    'cancel' => $cancel,
                ],
            ];
        }

        $generation = max(1, (int) ($existing['generation'] ?? 0) + 1);
        $state = [
            'provider' => 'binance_futures_algo',
            'release' => self::NATIVE_PROTECTION_RELEASE,
            'owner_key' => $ownerKey,
            'fingerprint' => $fingerprint,
            'generation' => $generation,
            'status' => 'syncing',
            'stop_loss' => null,
            'take_profit' => null,
            'updated_at' => now()->toIso8601String(),
        ];
        $responses = [];

        foreach ([
            'stop_loss' => ['type' => 'STOP_MARKET', 'params' => $stopLoss],
            'take_profit' => ['type' => 'TAKE_PROFIT_MARKET', 'params' => $takeProfit],
        ] as $kind => $definition) {
            if (!is_array($definition['params'])) {
                continue;
            }

            $clientAlgoId = $this->protectionClientAlgoId($ownerKey, $kind, $generation);
            $response = $this->placeConditionalAlgoOrder($account, $definition['type'], array_merge(
                $definition['params'],
                ['symbol' => $symbol, 'clientAlgoId' => $clientAlgoId]
            ));
            $response = $this->reconcileConditionalAlgoPlacement(
                $account,
                $clientAlgoId,
                $response
            );
            $responses[$kind] = $response;

            if (($response['ok'] ?? false) !== true) {
                $state[$kind] = $this->algoProtectionReference(
                    $response,
                    $clientAlgoId,
                    $definition['type'],
                    $definition['params']
                );
                $state['status'] = 'degraded';
                $state['last_error'] = (string) ($response['message'] ?? 'Unable to place Binance Algo protection order.');
                $state['updated_at'] = now()->toIso8601String();

                return [
                    'ok' => false,
                    'status' => (string) ($response['status'] ?? 'failed'),
                    'message' => $state['last_error'],
                    'data' => [
                        'protection' => $state,
                        'responses' => $responses,
                    ],
                ];
            }

            $state[$kind] = $this->algoProtectionReference(
                $response,
                $clientAlgoId,
                $definition['type'],
                $definition['params']
            );
        }

        $state['status'] = 'ok';
        $state['last_error'] = null;
        $state['updated_at'] = now()->toIso8601String();

        return [
            'ok' => true,
            'status' => 'fulfilled',
            'message' => 'Binance Algo SL/TP protection is synchronized with the current position.',
            'data' => [
                'protection' => $state,
                'responses' => $responses,
            ],
        ];
    }

    /**
     * Cancel only the Binance Algo orders previously tracked for this bot
     * position. Never use the account-wide/symbol-wide cancel endpoint here.
     */
    public function cancelProtectionOrders(ExchangeApiKey $account, array $protection): array
    {
        if (($protection['provider'] ?? null) !== 'binance_futures_algo') {
            return [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'No tracked Binance Algo protection orders require cancellation.',
                'data' => ['responses' => []],
            ];
        }

        $responses = [];

        foreach (['stop_loss', 'take_profit'] as $kind) {
            $reference = is_array($protection[$kind] ?? null) ? $protection[$kind] : [];
            $algoId = $reference['algo_id'] ?? null;
            $clientAlgoId = trim((string) ($reference['client_algo_id'] ?? ''));

            if (($algoId === null || $algoId === '') && $clientAlgoId === '') {
                continue;
            }

            // The client Algo ID is derived from the owning bot/position.
            // A stale or swapped numeric algoId must not cancel a foreign order.
            $payload = $clientAlgoId !== ''
                ? ['clientAlgoId' => $clientAlgoId]
                : ['algoId' => $algoId];

            $response = $this->signedRequest(
                $account,
                'DELETE',
                self::ALGO_ORDER_ENDPOINT,
                $payload
            );
            $responses[$kind] = $response;

            if (($response['ok'] ?? false) === true || $this->algoOrderAlreadyAbsent($response)) {
                continue;
            }

            return [
                'ok' => false,
                'status' => (string) ($response['status'] ?? 'failed'),
                'message' => (string) ($response['message'] ?? 'Unable to cancel tracked Binance Algo protection order.'),
                'data' => ['responses' => $responses],
            ];
        }

        return [
            'ok' => true,
            'status' => 'fulfilled',
            'message' => 'Tracked Binance Algo protection orders were cancelled.',
            'data' => ['responses' => $responses],
        ];
    }

    protected function placeConditionalAlgoOrder(ExchangeApiKey $account, string $type, array $params): array
    {
        return $this->signedRequest(
            $account,
            'POST',
            self::ALGO_ORDER_ENDPOINT,
            $this->conditionalAlgoPayload($type, $params)
        );
    }

    protected function conditionalAlgoPayload(string $type, array $params): array
    {
        $triggerPrice = $params['triggerPrice'] ?? $params['stopPrice'] ?? null;
        $reduceOnly = array_key_exists('reduceOnly', $params)
            ? (filter_var($params['reduceOnly'], FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false')
            : 'true';

        return array_filter([
            'algoType' => 'CONDITIONAL',
            'symbol' => strtoupper((string) ($params['symbol'] ?? '')),
            'side' => strtoupper((string) ($params['side'] ?? '')),
            'positionSide' => strtoupper((string) ($params['positionSide'] ?? 'BOTH')),
            'type' => strtoupper($type),
            'quantity' => $params['quantity'] ?? null,
            'triggerPrice' => $triggerPrice,
            'reduceOnly' => $reduceOnly,
            'newOrderRespType' => strtoupper((string) ($params['newOrderRespType'] ?? 'ACK')),
            'workingType' => strtoupper((string) ($params['workingType'] ?? 'CONTRACT_PRICE')),
            'clientAlgoId' => $params['clientAlgoId'] ?? $params['newClientOrderId'] ?? null,
            'recvWindow' => $params['recvWindow'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    protected function reconcileConditionalAlgoPlacement(
        ExchangeApiKey $account,
        string $clientAlgoId,
        array $response
    ): array {
        $code = (int) data_get($response, 'data.code', 0);
        $isDuplicate = $code === -4116
            || str_contains(strtolower((string) ($response['message'] ?? '')), 'duplicat');

        if (($response['status'] ?? null) !== 'unknown' && !$isDuplicate) {
            return $response;
        }

        $query = $this->signedRequest($account, 'GET', self::ALGO_ORDER_ENDPOINT, [
            'clientAlgoId' => $clientAlgoId,
        ]);

        if (($query['ok'] ?? false) === true) {
            $algoStatus = strtoupper((string) (
                data_get($query, 'data.algoStatus')
                ?: data_get($query, 'data.status')
                ?: ''
            ));

            if (!in_array($algoStatus, ['CANCELED', 'CANCELLED', 'EXPIRED', 'REJECTED'], true)) {
                $query['message'] = 'Binance Algo order was reconciled by clientAlgoId after an ambiguous or duplicate submission response.';

                return $query;
            }
        }

        return $response;
    }

    protected function algoProtectionReference(
        array $response,
        string $clientAlgoId,
        string $type,
        array $params
    ): array {
        return [
            'algo_id' => data_get($response, 'data.algoId'),
            'client_algo_id' => (string) (data_get($response, 'data.clientAlgoId') ?: $clientAlgoId),
            'type' => $type,
            'side' => strtoupper((string) ($params['side'] ?? '')),
            'quantity' => (string) ($params['quantity'] ?? ''),
            'trigger_price' => (string) ($params['triggerPrice'] ?? $params['stopPrice'] ?? ''),
        ];
    }

    protected function protectionClientAlgoId(string $ownerKey, string $kind, int $generation): string
    {
        $suffix = $kind === 'stop_loss' ? 'sl' : 'tp';

        return substr(
            $ownerKey . '-' . $suffix . '-' . base_convert((string) max(1, $generation), 10, 36),
            0,
            36
        );
    }

    protected function normalizeProtectionLeg(?array $leg): ?array
    {
        if (!$leg) {
            return null;
        }

        return [
            'side' => strtoupper((string) ($leg['side'] ?? '')),
            'quantity' => (string) ($leg['quantity'] ?? ''),
            'trigger_price' => (string) ($leg['triggerPrice'] ?? $leg['stopPrice'] ?? ''),
        ];
    }

    protected function algoOrderAlreadyAbsent(array $response): bool
    {
        $code = (int) data_get($response, 'data.code', 0);
        $message = strtolower((string) ($response['message'] ?? ''));

        return in_array($code, [-2011, -2013], true)
            || str_contains($message, 'unknown order')
            || str_contains($message, 'does not exist');
    }

    public function cancelOpenOrders(ExchangeApiKey $account, string $symbol): array
    {
        return $this->signedRequest($account, 'DELETE', '/fapi/v1/allOpenOrders', [
            'symbol' => strtoupper($symbol),
        ]);
    }

    protected function redact(array $payload): array
    {
        unset($payload['signature']);

        return $payload;
    }
}

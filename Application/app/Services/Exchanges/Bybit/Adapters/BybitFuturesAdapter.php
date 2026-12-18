<?php

namespace App\Services\Exchanges\Bybit\Adapters;

use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Bybit\Adapters\Concerns\ResolvesBybitHosts;
use App\Services\Exchanges\Bybit\BybitPositionInventory;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\Exchanges\Support\NormalizedExchangeData;
use DomainException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

class BybitFuturesAdapter implements ExchangeAdapter
{
    use ResolvesBybitHosts;

    private const CATEGORY = 'linear';
    private const EXCHANGE_NAME = 'Bybit Futures';
    private const SIGNING_CLOCK_TTL_MS = 60000;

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
                if (!$this->isUsdtLinearTradingInstrument($instrument)) {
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
        $marginResponse = $this->ensureMarginMode($account, $symbol, $leverage, $marginMode);

        if (($marginResponse['ok'] ?? false) !== true) {
            return $marginResponse;
        }

        $leverage = (string) max(1, $leverage);

        $response = $this->signedRequest($account, 'POST', '/v5/position/set-leverage', [
            'category' => self::CATEGORY,
            'symbol' => strtoupper($symbol),
            'buyLeverage' => $leverage,
            'sellLeverage' => $leverage,
        ]);

        if ((int) data_get($response, 'data.retCode', -1) === 110043) {
            $response['ok'] = true;
            $response['status'] = 'fulfilled';
            $response['message'] = 'Bybit leverage is already set to the requested value.';
        }

        if ($this->isDemoLeverageRestriction($response)) {
            return $this->verifyExistingLeverage($account, $symbol, $leverage, $response);
        }

        return $response;
    }

    protected function isDemoLeverageRestriction(array $response): bool
    {
        return (int) data_get($response, 'data.retCode', -1) === 10032
            && str_contains(strtolower((string) data_get($response, 'data.retMsg', '')), 'demo');
    }

    protected function verifyExistingLeverage(
        ExchangeApiKey $account,
        string $symbol,
        string $requestedLeverage,
        array $response
    ): array {
        $positionResponse = $this->position($account, $symbol);
        $currentLeverage = trim((string) data_get($positionResponse, 'data.leverage', ''));
        $leverageMatches = ($positionResponse['ok'] ?? false) === true
            && is_numeric($currentLeverage)
            && (float) $currentLeverage === (float) $requestedLeverage;

        $response['leverage_verification'] = [
            'requested' => $requestedLeverage,
            'current' => $currentLeverage !== '' ? $currentLeverage : null,
            'verified' => $leverageMatches,
        ];

        if ($leverageMatches) {
            $response['ok'] = true;
            $response['status'] = 'fulfilled';
            $response['message'] = "Bybit Demo declined the redundant leverage update, but {$symbol} is already set to {$requestedLeverage}x.";

            return $response;
        }

        $currentDescription = is_numeric($currentLeverage)
            ? "{$currentLeverage}x"
            : 'unavailable';
        $response['message'] = "Bybit Demo rejected the leverage update. {$symbol} currently reports {$currentDescription}, while this bot requires {$requestedLeverage}x. Change the leverage in Bybit Demo or update the bot to match, then retry.";

        return $response;
    }

    public function addPositionMargin(ExchangeApiKey $account, string $symbol, string $amount, ?string $positionSide = null): array
    {
        return $this->signedRequest($account, 'POST', '/v5/position/add-margin', [
            'category' => self::CATEGORY,
            'symbol' => strtoupper($symbol),
            'margin' => $amount,
            'positionIdx' => 0,
        ]);
    }

    protected function ensureMarginMode(ExchangeApiKey $account, string $symbol, int $leverage, ?string $marginMode): array
    {
        $resolvedMode = strtolower(trim((string) $marginMode));

        if (!in_array($resolvedMode, ['isolated', 'cross'], true)) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Bybit Futures order is missing a saved margin mode. Edit the bot, choose isolated or cross, then save before opening new trades.',
                'data' => null,
            ];
        }

        $accountInfo = $this->signedRequest($account, 'GET', '/v5/account/info');

        if (($accountInfo['ok'] ?? false) !== true) {
            return $accountInfo;
        }

        if (!$this->supportsPositionLevelMarginSwitch($accountInfo)) {
            $currentMode = strtoupper(trim((string) data_get($accountInfo, 'data.result.marginMode', '')));
            $requiredMode = $resolvedMode === 'isolated' ? 'ISOLATED_MARGIN' : 'REGULAR_MARGIN';

            if ($currentMode !== $requiredMode) {
                return $this->changeAccountMarginMode($account, $requiredMode);
            }

            return [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => null,
                'data' => data_get($accountInfo, 'data.result', []),
            ];
        }

        $leverage = (string) max(1, $leverage);
        $response = $this->signedRequest($account, 'POST', '/v5/position/switch-isolated', [
            'category' => self::CATEGORY,
            'symbol' => strtoupper($symbol),
            'tradeMode' => $resolvedMode === 'isolated' ? 1 : 0,
            'buyLeverage' => $leverage,
            'sellLeverage' => $leverage,
        ]);

        if (($response['ok'] ?? false) === true || in_array((int) data_get($response, 'data.retCode'), [110025, 110026], true)) {
            $response['ok'] = true;
        }

        return $response;
    }

    protected function changeAccountMarginMode(ExchangeApiKey $account, string $requiredMode): array
    {
        $response = $this->signedRequest($account, 'POST', '/v5/account/set-margin-mode', [
            'setMarginMode' => $requiredMode,
        ]);
        $reasons = collect(data_get($response, 'data.result.reasons', []))
            ->filter(fn ($reason): bool => is_array($reason))
            ->map(fn (array $reason): string => trim((string) ($reason['reasonMsg'] ?? '')))
            ->filter()
            ->values()
            ->all();

        if (($response['ok'] ?? false) !== true || $reasons !== []) {
            $response['ok'] = false;
            $response['status'] = 'failed';

            if ($reasons !== []) {
                $response['message'] = trim((string) ($response['message'] ?? 'Bybit could not change the account margin mode.'))
                    . ' ' . implode(' ', $reasons);
            }

            return $response;
        }

        $verification = $this->signedRequest($account, 'GET', '/v5/account/info');
        $verifiedMode = strtoupper(trim((string) data_get($verification, 'data.result.marginMode', '')));

        if (($verification['ok'] ?? false) !== true || $verifiedMode !== $requiredMode) {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Bybit accepted the margin-mode change, but the account did not report '
                    . $requiredMode
                    . ' during verification. No order was submitted.',
                'data' => data_get($verification, 'data'),
            ];
        }

        return [
            'ok' => true,
            'status' => 'fulfilled',
            'message' => 'Bybit account margin mode changed to ' . $requiredMode . '.',
            'data' => data_get($verification, 'data.result', []),
        ];
    }

    public function position(ExchangeApiKey $account, string $symbol): array
    {
        $symbol = strtoupper($symbol);
        $params = [
            'category' => self::CATEGORY,
            'symbol' => $symbol,
        ];
        $response = $this->signedRequest($account, 'GET', '/v5/position/list', $params);
        $result = data_get($response, 'data.result');
        $cursor = $result['nextPageCursor'] ?? null;
        if (($response['ok'] ?? false) && is_string($cursor) && $cursor !== '') {
            try {
                $response['data']['result'] = BybitPositionInventory::collect($symbol, $result, function (string $cursor) use ($account, $params) {
                    $next = $this->signedRequest($account, 'GET', '/v5/position/list', $params + ['cursor' => $cursor]);

                    return ($next['ok'] ?? false) ? data_get($next, 'data.result') : null;
                });
            } catch (DomainException $exception) {
                return ['ok' => false, 'data' => [], 'raw' => $response, 'message' => $exception->getMessage()];
            }
        }

        $rows = data_get($response, 'data.result.list');
        if (($response['ok'] ?? false) === true && (!is_array($rows) || !array_is_list($rows))) {
            return ['ok' => false, 'data' => [], 'raw' => $response, 'message' => 'Bybit position list is unavailable.'];
        }

        try {
            $position = ($response['ok'] ?? false)
                ? NormalizedExchangeData::singlePositionRow($rows, $symbol, 'symbol', 'size')
                : null;
        } catch (DomainException $exception) {
            return ['ok' => false, 'data' => [], 'raw' => $response, 'message' => $exception->getMessage()];
        }

        $missingSymbol = ($response['ok'] ?? false) && $position === null && $rows !== [];
        $missingSide = $position !== null && (float) $position['size'] !== 0.0
            && !in_array(strtolower((string) ($position['side'] ?? '')), ['buy', 'sell'], true);
        if ($missingSymbol || $missingSide) {
            return ['ok' => false, 'data' => [], 'raw' => $response, 'message' => 'Bybit position side or symbol is unavailable.'];
        }

        return [
            'ok' => $response['ok'] ?? false,
            'data' => $position ? $this->normalizePosition($position) : ($rows === [] ? [
                'symbol' => $symbol,
                'positionAmt' => '0',
                'normalized_position' => NormalizedExchangeData::position(0.0),
            ] : []),
            'raw' => $response,
            'message' => $response['message'] ?? null,
            'dns_resolve_fallback' => $response['dns_resolve_fallback'] ?? null,
        ];
    }

    public function placeMarketOrder(ExchangeApiKey $account, array $order): array
    {
        if (!($order['reduce_only'] ?? false) && ($order['configure_position'] ?? true)) {
            $marginResponse = $this->ensureMarginMode(
                $account,
                (string) $order['symbol'],
                (int) ($order['leverage'] ?? 1),
                $order['margin_mode'] ?? null
            );

            if (($marginResponse['ok'] ?? false) !== true) {
                return $marginResponse;
            }
        }

        $response = $this->signedRequest($account, 'POST', '/v5/order/create', [
            'category' => self::CATEGORY,
            'symbol' => strtoupper((string) $order['symbol']),
            'side' => $this->normalizeSide((string) $order['side']),
            'orderType' => 'Market',
            'qty' => (string) $order['quantity'],
            'timeInForce' => 'IOC',
            'positionIdx' => 0,
            'reduceOnly' => (bool) ($order['reduce_only'] ?? false),
            'orderLinkId' => (string) $order['client_order_id'],
        ]);

        $response = NormalizedExchangeData::markRejectedSubmission(
            $response, 'data.retCode', ['110004', '110006', '110007', '110012', '110094']
        );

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

        $closedPnlResponse = $this->closedPnlDetails($account, $symbol);

        if (($closedPnlResponse['ok'] ?? false) !== true || !is_array(data_get($closedPnlResponse, 'data.result.list'))) {
            return $closedPnlResponse;
        }

        $trades = $this->normalizeTrades(data_get($tradesResponse, 'data.result.list', []));
        $executedQty = $this->sum($trades, 'qty');
        $closedPnl = $this->matchingClosedPnl(
            data_get($closedPnlResponse, 'data.result.list', []),
            $orderId,
            $orderLinkId
        );

        if ($closedPnl === []) {
            return [
                'ok' => true,
                'status' => 'pending',
                'message' => 'Close order is filled, but Bybit realized PNL is not available yet.',
                'data' => [
                    'order' => $order,
                    'trades' => $trades,
                    'exchange_order_id' => $orderId,
                    'client_order_id' => $orderLinkId,
                    'order_status' => $status,
                ],
            ];
        }

        $quoteQty = $this->sumNotional($trades);
        $avgPrice = $this->averagePrice($trades, (float) ($closedPnl['avgExitPrice'] ?? $order['avgPrice'] ?? 0));
        $tradeFeeTotal = round($this->sum($trades, 'commission'), 8);
        $feeAsset = $this->singleValue($trades, 'commissionAsset');
        $closedPnlValue = $this->nullableFloat($closedPnl['closedPnl'] ?? null);
        $openFee = $this->nullableFloat($closedPnl['openFee'] ?? null);
        $closeFee = $this->nullableFloat($closedPnl['closeFee'] ?? null);
        $officialFeeTotal = $this->sumNullable([$openFee, $closeFee]);
        $resolvedFeeTotal = $officialFeeTotal ?? ($tradeFeeTotal > 0 ? $tradeFeeTotal : null);
        $window = $this->closedPnlTimeWindow($closedPnl, $order, $trades);
        $fundingBreakdown = $this->fundingBreakdownForClosedOrder($account, $symbol, $window);
        $fundingFeeTotal = $fundingBreakdown['funding_fee_total'];
        // Bybit's closedPnl already includes trading fees and funding for the
        // closed position. Keep independent fee/funding rows as audit metadata,
        // not extra charges added to or subtracted from authoritative net P&L.
        $netPnl = $closedPnlValue !== null ? round($closedPnlValue, 8) : null;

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
                'executed_qty' => $executedQty > 0 ? $executedQty : (float) ($closedPnl['closedSize'] ?? $order['executedQty'] ?? 0),
                'quote_qty' => $quoteQty > 0 ? $quoteQty : (float) ($order['cummulativeQuoteQty'] ?? 0),
                'net_pnl' => $netPnl,
                'net_pnl_source' => 'exchange_closed_pnl',
                'closing_pnl' => $closedPnlValue,
                'fee_total' => $resolvedFeeTotal !== null ? round(abs($resolvedFeeTotal), 8) : null,
                'fee_asset' => $feeAsset,
                'funding_fee_total' => $fundingFeeTotal,
                'funding_fee_rows' => $fundingBreakdown['funding_fee_rows'],
                'closed_pnl' => $closedPnl,
            ],
        ];
    }

    protected function phasePendingResponse(): array
    {
        return [
            'ok' => false,
            'status' => 'failed',
            'message' => 'Bybit Futures order execution is not enabled until the order adapter phase is implemented.',
            'data' => null,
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
                'message' => 'Bybit order was not found.',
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

    protected function closedPnlDetails(ExchangeApiKey $account, string $symbol): array
    {
        return $this->signedRequest($account, 'GET', '/v5/position/closed-pnl', [
            'category' => self::CATEGORY,
            'symbol' => $symbol,
            'limit' => 100,
        ]);
    }

    protected function fundingBreakdownForClosedOrder(ExchangeApiKey $account, string $symbol, ?array $window): array
    {
        if (!$window) {
            return [
                'funding_fee_total' => null,
                'funding_fee_rows' => [],
            ];
        }

        $baseCoin = $this->baseCoinFromSymbol($symbol);

        if ($baseCoin === null) {
            return [
                'funding_fee_total' => null,
                'funding_fee_rows' => [],
            ];
        }

        $params = [
            'accountType' => 'UNIFIED',
            'category' => self::CATEGORY,
            'baseCoin' => $baseCoin,
            'startTime' => $window['start'],
            'endTime' => $window['end'],
            'limit' => 50,
        ];
        $cursor = '';
        $fundingRows = [];
        $fundingTotal = 0.0;
        $maxPages = 10;

        for ($page = 0; $page < $maxPages; $page++) {
            $requestParams = $params;

            if ($cursor !== '') {
                $requestParams['cursor'] = $cursor;
            }

            $response = $this->signedRequest($account, 'GET', '/v5/account/transaction-log', $requestParams);

            if (($response['ok'] ?? false) !== true || !is_array(data_get($response, 'data.result.list'))) {
                break;
            }

            foreach ((array) data_get($response, 'data.result.list', []) as $row) {
                if (!is_array($row)) {
                    continue;
                }

                if (strtoupper((string) ($row['symbol'] ?? '')) !== strtoupper($symbol)) {
                    continue;
                }

                $transactionTime = (int) ($row['transactionTime'] ?? 0);

                if ($transactionTime <= 0 || $transactionTime < $window['start'] || $transactionTime > $window['end']) {
                    continue;
                }

                $funding = $this->nullableFloat($row['funding'] ?? null);

                if ($funding === null || $funding == 0.0) {
                    continue;
                }

                $fundingTotal += $funding;
                $fundingRows[] = [
                    'time' => $transactionTime,
                    'income' => $funding,
                    'asset' => strtoupper((string) ($row['currency'] ?? 'USDT')),
                    'symbol' => strtoupper((string) ($row['symbol'] ?? $symbol)),
                ];
            }

            $cursor = (string) data_get($response, 'data.result.nextPageCursor', '');

            if ($cursor === '') {
                break;
            }
        }

        return [
            'funding_fee_total' => $fundingTotal !== 0.0 ? round($fundingTotal, 8) : null,
            'funding_fee_rows' => $fundingRows,
        ];
    }

    protected function closedPnlTimeWindow(array $closedPnl, array $order, array $trades): ?array
    {
        $candidates = [
            $this->toTimestampMs($closedPnl['createdTime'] ?? null),
            $this->toTimestampMs($order['createdTime'] ?? null),
        ];
        $candidates = array_filter($candidates, fn (?int $value): bool => $value !== null && $value > 0);
        $start = $candidates !== [] ? min($candidates) : null;
        $endCandidates = [
            $this->toTimestampMs($closedPnl['updatedTime'] ?? null),
            $this->toTimestampMs($order['updatedTime'] ?? null),
            $this->maxTradeTimestamp($trades),
        ];
        $endCandidates = array_filter($endCandidates, fn (?int $value): bool => $value !== null && $value > 0);
        $end = $endCandidates !== [] ? max($endCandidates) : null;

        if ($start === null || $end === null || $end < $start) {
            return null;
        }

        return [
            'start' => $start,
            'end' => $end,
        ];
    }

    protected function maxTradeTimestamp(array $trades): ?int
    {
        $timestamps = array_filter(array_map(function (array $trade): ?int {
            return $this->toTimestampMs($trade['execTime'] ?? $trade['time'] ?? null);
        }, $trades), fn (?int $value): bool => $value !== null && $value > 0);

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

    protected function baseCoinFromSymbol(string $symbol): ?string
    {
        $symbol = strtoupper(trim($symbol));

        if (str_ends_with($symbol, 'USDT') && strlen($symbol) > 4) {
            return substr($symbol, 0, -4);
        }

        return null;
    }

    protected function sumNullable(array $values): ?float
    {
        $sum = 0.0;
        $hasValue = false;

        foreach ($values as $value) {
            if ($value === null) {
                continue;
            }

            $sum += abs((float) $value);
            $hasValue = true;
        }

        return $hasValue ? $sum : null;
    }

    public function signedHeaders(
        string $apiKey,
        string $secret,
        string $payload,
        ?int $timestamp = null,
        int $recvWindow = 5000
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
            $url = $baseUrl . $path;
            $response = $this->signedRequestToBaseUrl($account, $method, $url, $params, $payload);

            // Only repeat read-only requests after Bybit explicitly rejects the timestamp.
            if ($method === 'GET' && (int) data_get($response, 'data.retCode') === 10002) {
                $host = parse_url($url, PHP_URL_HOST);
                $serverTime = filter_var(data_get($response, 'data.time'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1000000000000, 'max_range' => 9999999999999],
                ]);
                if (is_string($host) && $serverTime !== false) {
                    $this->signingClocks[$host] = ['time' => $serverTime, 'received_at' => hrtime(true)];
                    $response = $this->signedRequestToBaseUrl($account, $method, $url, $params, $payload);

                    if (!($response['ok'] ?? false)) {
                        unset($this->signingClocks[$host]);
                    }
                }
            }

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
        $options = $this->withPublicDnsResolution($url, [
            'verify' => true,
            'allow_redirects' => false,
        ]);
        $options['headers'] = $this->signedHeaders(
            (string) $account->key,
            (string) $account->secret,
            $payload,
            $this->signingTimestamp($url)
        );

        if ($method === 'GET') {
            $options['query'] = $params;
        } else {
            $options['headers']['Content-Type'] = 'application/json';
            $options['body'] = $payload;
        }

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

    private function signingTimestamp(string $url): ?int
    {
        $clock = $this->signingClocks[(string) parse_url($url, PHP_URL_HOST)] ?? null;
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
            return 'HTTP 401: Bybit authentication failed. Check that this is a system-generated HMAC API key for the selected testnet/live/demo endpoint, with account and position permissions enabled.';
        }

        $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
        $excerpt = $excerpt !== '' ? substr($excerpt, 0, 300) : 'Bybit request failed.';

        return 'HTTP ' . $statusCode . ': ' . $excerpt;
    }

    protected function retCodeMessage(int $retCode, mixed $retMsg): string
    {
        return match ($retCode) {
            110007 => 'Available balance is not enough for this new order. Add funds or reduce the bot order size/leverage exposure.',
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
        $normalized = $instrument;
        $normalized['symbol'] = strtoupper((string) ($instrument['symbol'] ?? ''));
        $normalized['filters'] = [
            [
                'filterType' => 'MARKET_LOT_SIZE',
                'minQty' => (string) ($lotSize['minOrderQty'] ?? '0'),
                'maxQty' => (string) ($lotSize['maxMktOrderQty'] ?? $lotSize['maxOrderQty'] ?? '0'),
                'stepSize' => (string) ($lotSize['qtyStep'] ?? '0'),
            ],
            [
                'filterType' => 'NOTIONAL',
                'minNotional' => (string) ($lotSize['minNotionalValue'] ?? '0'),
            ],
        ];

        return $normalized;
    }

    protected function normalizePosition(array $position): array
    {
        $size = (string) ($position['size'] ?? '0');
        $side = strtolower((string) ($position['side'] ?? ''));
        $positionAmt = match ($side) {
            'sell' => '-' . ltrim($size, '+'),
            'buy' => ltrim($size, '+'),
            default => '0',
        };

        return array_merge($position, [
            'positionAmt' => $positionAmt,
            'entryPrice' => (string) ($position['avgPrice'] ?? '0'),
            'markPrice' => (string) ($position['markPrice'] ?? '0'),
            'unRealizedProfit' => (string) ($position['unrealisedPnl'] ?? '0'),
            'normalized_position' => NormalizedExchangeData::position(
                (float) $positionAmt,
                (float) ($position['avgPrice'] ?? 0),
                (float) ($position['markPrice'] ?? 0),
                isset($position['unrealisedPnl']) ? (float) $position['unrealisedPnl'] : null,
                isset($position['positionIM']) ? (float) $position['positionIM'] : (isset($position['positionIMByMp']) ? (float) $position['positionIMByMp'] : null)
            ),
        ]);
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

    protected function matchingClosedPnl(
        array $rows,
        string $orderId,
        string $orderLinkId = ''
    ): array
    {
        $normalizedRows = array_values(array_filter($rows, 'is_array'));

        if ($orderId !== '') {
            foreach ($normalizedRows as $row) {
                if ((string) ($row['orderId'] ?? '') === $orderId) {
                    return $row;
                }
            }
        }

        if ($orderLinkId !== '') {
            foreach ($normalizedRows as $row) {
                if ((string) ($row['orderLinkId'] ?? '') === $orderLinkId) {
                    return $row;
                }
            }
        }

        return [];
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
            'partiallyfilledcanceled', 'partiallyfilledcancelled' => 'PARTIALLY_FILLED_CANCELED',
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

    protected function nullableFloat(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
    }

    protected function isUsdtLinearTradingInstrument(mixed $instrument): bool
    {
        return is_array($instrument)
            && strtoupper((string) ($instrument['status'] ?? '')) === 'TRADING'
            && strtoupper((string) ($instrument['quoteCoin'] ?? '')) === 'USDT'
            && strtoupper((string) ($instrument['contractType'] ?? '')) === 'LINEARPERPETUAL'
            && trim((string) ($instrument['symbol'] ?? '')) !== '';
    }

    protected function sortedParams(array $params): array
    {
        ksort($params);

        return $params;
    }

    protected function supportsPositionLevelMarginSwitch(array $accountInfo): bool
    {
        // For linear contracts, Bybit only supports the per-symbol
        // switch-isolated endpoint on classic accounts. UTA 1.0 and 2.0 use
        // account-level margin mode; demo accounts are unified accounts too.
        return (int) data_get($accountInfo, 'data.result.unifiedMarginStatus', 0) === 1;
    }

    protected function baseUrlForAccount(ExchangeApiKey $account): string
    {
        return $this->baseUrlForMode($account->is_live ? 'live' : 'testnet');
    }

    protected function baseUrlForMode(string $mode): string
    {
        return $this->settings->baseUrlForExchangeName(self::EXCHANGE_NAME, $mode);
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

    protected function redact(array $payload): array
    {
        unset($payload['signature']);

        return $payload;
    }
}

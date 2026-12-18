<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotManualCoinDemoExecution;
use App\Models\BotManualCoinDispatchFence;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use App\Services\TradingBots\BotManualCoinCompatibilityService;
use App\Services\TradingBots\BotManualCoinDemoExecutionService;
use App\Services\TradingBots\BotManualCoinTargetService;
use App\Services\TradingBots\BotManualCoinTradeIntentService;
use DomainException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

final class ManualMultiCoinAuthenticatedDemoLifecycleTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    private array $orders = [];
    private array $next = [];
    private array $funding = [];
    private string $exposure = '0';
    private int $posts = 0;
    private bool $permissions = true;
    private bool $mismatch = false;
    private bool $timeout = false;
    private bool $bitgetAccountUnavailable = false;
    private bool $bitgetOtherCoinMismatch = false;
    private string $okxMultiplier = '2';
    private array $bybitFillSets = [];
    private int $cancellations = 0;
    private bool $cancelTimeout = false;
    private array $algos = [];
    private bool $isolateVenues = false;
    private array $venueExposures = [];
    private string $bybitBonus = '0';
    private bool $paginateBybitPositions = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        // This harness creates a fresh in-memory SQLite connection. Never drop
        // tables on the configured MySQL connection before switching to it.
        $this->bootMinimalTradingBotSchema();
        foreach ([
            '2026_10_26_170000_create_bot_manual_coin_targets_table.php',
            '2026_10_27_180000_add_manual_coin_identity_to_bot_positions.php',
            '2026_10_28_140000_create_bot_manual_coin_trade_intents_table.php',
            '2026_10_28_170000_create_bot_manual_coin_reversal_legs_table.php',
            '2026_10_29_170000_create_bot_manual_coin_execution_attempts_table.php',
            '2026_10_30_180000_add_exchange_driver_to_bot_manual_coin_execution_attempts.php',
            '2026_10_30_190000_create_bot_manual_coin_dispatch_fences_table.php',
            '2026_10_30_200000_create_bot_manual_coin_order_observations_table.php',
            '2026_11_02_180000_create_manual_coin_demo_accounting.php',
            '2026_11_02_190000_create_manual_coin_copy_lifecycle.php',
        ] as $migration) { (require database_path('migrations/' . $migration))->up(); }
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->exchange($request));
    }

    protected function tearDown(): void
    {
        $this->dropAccounting();
        parent::tearDown();
    }

    private function dropAccounting(): void
    {
        foreach (['exits', 'deliveries', 'cycles', 'grants'] as $suffix) { Schema::dropIfExists('bot_manual_coin_copy_' . $suffix); }
        foreach (['protection_orders', 'protection_configs', 'funding_bookings', 'fill_bookings', 'position_accounts', 'demo_executions'] as $suffix) {
            Schema::dropIfExists('bot_manual_coin_' . $suffix);
        }
    }

    private function prepared(string $action = 'open_long', ?BotPosition $position = null, ?array $fixture = null, string $venue = 'binance'): array
    {
        $fixture ??= $this->fixture($venue);
        [, $bot, , $allocation] = $fixture;
        $intent = app(BotManualCoinTradeIntentService::class)->stage($bot, $allocation, $action, (string) Str::uuid(), $position?->id);
        return [$intent, $fixture];
    }

    private function fixture(string $venue): array
    {
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => ucfirst($venue) . ' Futures', 'vendor' => $venue, 'driver' => $venue . '_futures', 'market_type' => 'futures']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT',
            'passphrase' => in_array($venue, ['bitget', 'okx'], true) ? 'mock-demo-passphrase' : null]);
        $bot = $this->createBot($owner, $account, ['margin_mode' => Bot::MARGIN_MODE_ISOLATED])->fresh();
        BotExecutionTarget::query()->create(['bot_id' => $bot->id, 'exchange_api_key_id' => $account->id,
            'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true]);
        $allocation = app(BotManualCoinTargetService::class)->create($bot, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'BTCUSDT', 'margin_amount' => 25, 'leverage' => 5,
        ]);
        config(['manual_coin_execution.demo_enabled' => true, 'manual_coin_execution.operator_ids' => [(int) $owner->id],
            'manual_coin_execution.account_ids' => [(int) $account->id]]);

        return [$owner, $bot, $account, $allocation];
    }

    private function execute($intent, array $fixture): array
    {
        return app(BotManualCoinDemoExecutionService::class)->execute($intent, (int) $fixture[0]->id, true);
    }

    private function reconcile($intent, array $fixture): array
    {
        return app(BotManualCoinDemoExecutionService::class)->reconcile($intent, (int) $fixture[0]->id);
    }

    private function exchange(Request $request)
    {
        if (!$this->isolateVenues) { return $this->exchangeRequest($request); }
        $host = parse_url($request->url(), PHP_URL_HOST);
        $this->exposure = $this->venueExposures[$host] ?? '0';
        try { return $this->exchangeRequest($request); }
        finally { $this->venueExposures[$host] = $this->exposure; }
    }

    private function exchangeRequest(Request $request)
    {
        if (parse_url($request->url(), PHP_URL_HOST) === 'api-demo.bybit.com') { return $this->bybit($request); }
        if (parse_url($request->url(), PHP_URL_HOST) === 'api.bitget.com') { return $this->bitget($request); }
        if (parse_url($request->url(), PHP_URL_HOST) === 'openapi.okx.com') { return $this->okx($request); }
        $this->assertSame('demo-fapi.binance.com', parse_url($request->url(), PHP_URL_HOST));
        $path = parse_url($request->url(), PHP_URL_PATH);
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        if ($path === '/fapi/v1/order' && $request->method() === 'DELETE') {
            parse_str($request->body(), $body);
            $this->cancellations++;
            $this->assertSame(0, DB::transactionLevel());
            foreach ($this->orders as &$entry) {
                if ((string) ($entry['order']['orderId'] ?? '') === $body['orderId']) { $entry['order']['status'] = 'CANCELED'; }
            }
            unset($entry);
            return Http::response(['orderId' => $body['orderId']], 200);
        }
        if ($path === '/fapi/v1/algoOrder' && $request->method() !== 'GET') {
            parse_str($request->body(), $body);
            $this->assertSame(0, DB::transactionLevel());
            if ($request->method() === 'DELETE') {
                $this->cancellations++;
                $this->assertNotNull(\App\Models\BotManualCoinProtectionOrder::query()->where('native_order_id', $body['algoId'])->value('cancel_claimed_at'));
                if ($this->cancelTimeout) { throw new \Illuminate\Http\Client\ConnectionException('mock uncertain cancellation'); }
                $this->algos[$body['clientAlgoId']]['algoStatus'] = 'CANCELED';
                return Http::response(['code' => '200'], 200);
            }
            $this->posts++;
            $this->assertSame('send_uncertain', BotManualCoinDispatchFence::query()->latest('id')->value('status'));
            $this->algos[$body['clientAlgoId']] = [
                'algoId' => (string) (3000 + $this->posts), 'clientAlgoId' => $body['clientAlgoId'], 'algoType' => 'CONDITIONAL',
                'symbol' => $body['symbol'], 'side' => $body['side'], 'positionSide' => 'BOTH',
                'orderType' => $body['type'], 'quantity' => $body['quantity'], 'reduceOnly' => $body['reduceOnly'] === 'true',
                'workingType' => $body['workingType'], 'triggerPrice' => $body['triggerPrice'], 'closePosition' => false,
                'algoStatus' => 'NEW', 'actualOrderId' => '',
            ];
            return Http::response($this->algos[$body['clientAlgoId']], 200);
        }
        if (!in_array($path, ['/fapi/v1/exchangeInfo', '/fapi/v1/ticker/price', '/fapi/v1/premiumIndex'], true)) {
            if ($request->method() === 'GET') {
                $this->assertNotEmpty($query['signature'] ?? '');
                $this->assertTrue($request->hasHeader('X-MBX-APIKEY'));
            }
        }
        if ($request->method() === 'POST') {
            $this->posts++;
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame('send_uncertain', BotManualCoinDispatchFence::query()->latest('id')->value('status'));
            $this->assertSame('send_uncertain', BotManualCoinDemoExecution::query()->latest('id')->value('status'));
            parse_str($request->body(), $body);
            $time = now()->getTimestampMs();
            $quantity = $this->next['quantity'] ?? $body['quantity'];
            $price = $this->next['price'] ?? '50000';
            $orderId = 1000 + $this->posts;
            $order = [
                'symbol' => $body['symbol'], 'clientOrderId' => $body['newClientOrderId'], 'side' => $body['side'],
                'orderId' => $orderId, 'type' => 'MARKET', 'positionSide' => 'BOTH',
                'reduceOnly' => ($body['reduceOnly'] ?? '') === 'true', 'origQty' => $body['quantity'],
                'executedQty' => $quantity, 'status' => $this->next['status'] ?? 'FILLED',
                'time' => $time, 'updateTime' => $time,
            ];
            $fills = bccomp($quantity, '0', 8) === 0 ? [] : [[
                'symbol' => $body['symbol'], 'orderId' => $orderId, 'id' => 9000 + $this->posts,
                'side' => $body['side'], 'positionSide' => 'BOTH', 'qty' => $quantity, 'price' => $price,
                'commission' => $this->next['fee'] ?? '0.01', 'commissionAsset' => $this->next['currency'] ?? 'USDT',
                'realizedPnl' => $this->next['pnl'] ?? '0', 'time' => $time,
            ]];
            $this->orders[$body['newClientOrderId']] = ['order' => $order, 'fills' => $fills];
            $this->exposure = $body['side'] === 'BUY' ? bcadd($this->exposure, $quantity, 8) : bcsub($this->exposure, $quantity, 8);
            if ($this->timeout) { throw new \Illuminate\Http\Client\ConnectionException('secret must not escape'); }
            return Http::response(['orderId' => $orderId, 'clientOrderId' => $body['newClientOrderId']], 200);
        }
        $data = match ($path) {
            '/fapi/v2/account' => ['canTrade' => $this->permissions, 'availableBalance' => '1000'],
            '/fapi/v1/positionSide/dual' => ['dualSidePosition' => false],
            '/fapi/v1/multiAssetsMargin' => ['multiAssetsMargin' => false],
            '/fapi/v1/symbolConfig' => [['symbol' => 'BTCUSDT', 'marginType' => 'ISOLATED', 'leverage' => 5, 'maxNotionalValue' => '1000000']],
            '/fapi/v1/exchangeInfo' => ['symbols' => [[
                'symbol' => 'BTCUSDT', 'status' => 'TRADING', 'quoteAsset' => 'USDT', 'baseAsset' => 'BTC', 'marginAsset' => 'USDT', 'contractType' => 'PERPETUAL',
                'filters' => [['filterType' => 'MARKET_LOT_SIZE', 'stepSize' => '0.001', 'minQty' => '0.001', 'maxQty' => '100'],
                    ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'], ['filterType' => 'PRICE_FILTER', 'tickSize' => '0.1']],
            ]]],
            '/fapi/v1/ticker/price' => ['symbol' => 'BTCUSDT', 'price' => '50000'],
            '/fapi/v1/premiumIndex' => ['symbol' => 'BTCUSDT', 'markPrice' => '50000'],
            '/fapi/v2/positionRisk' => [['symbol' => 'BTCUSDT', 'positionSide' => 'BOTH', 'marginType' => 'isolated', 'positionAmt' => $this->mismatch ? '0.123' : $this->exposure]],
            '/fapi/v1/openOrders' => [],
            '/fapi/v1/openAlgoOrders' => array_values(array_filter($this->algos, fn ($row) => $row['algoStatus'] === 'NEW')),
            '/fapi/v1/algoOrder' => $this->algos[$query['clientAlgoId']],
            '/fapi/v1/order' => isset($query['orderId']) ? array_values(array_filter($this->orders, fn ($row) => (string) ($row['order']['orderId'] ?? '') === $query['orderId']))[0]['order'] : $this->orders[$query['origClientOrderId']]['order'],
            '/fapi/v1/userTrades' => array_values(array_merge(...array_values(array_map(fn ($row) => (string) ($row['order']['orderId'] ?? '') === (string) $query['orderId'] ? $row['fills'] : [], $this->orders)))),
            '/fapi/v1/income' => $this->funding,
            default => throw new \LogicException('Unexpected DEMO endpoint ' . $path),
        };
        return Http::response($data, 200);
    }

    private function bybit(Request $request)
    {
        $path = parse_url($request->url(), PHP_URL_PATH);
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        if ($request->method() === 'POST' && $path === '/v5/order/cancel') {
            $body = json_decode($request->body(), true, 64, JSON_THROW_ON_ERROR);
            $this->cancellations++;
            $this->assertNotNull(\App\Models\BotManualCoinProtectionOrder::query()->where('native_order_id', $body['orderId'])->value('cancel_claimed_at'));
            if ($this->cancelTimeout) { throw new \Illuminate\Http\Client\ConnectionException('mock cancellation outcome unknown'); }
            $this->orders[$body['orderLinkId']]['orderStatus'] = 'Cancelled';
            return Http::response(['retCode' => 0, 'result' => ['orderId' => $body['orderId'], 'orderLinkId' => $body['orderLinkId']]], 200);
        }
        if ($request->method() === 'POST') {
            $this->posts++;
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame('send_uncertain', BotManualCoinDispatchFence::query()->latest('id')->value('status'));
            $body = json_decode($request->body(), true, 64, JSON_THROW_ON_ERROR);
            $id = 'bybit-' . $this->posts;
            $qty = $this->next['quantity'] ?? $body['qty'];
            $price = $this->next['price'] ?? '50000';
            $time = (string) now()->getTimestampMs();
            $this->orders[$body['orderLinkId']] = [
                'symbol' => $body['symbol'], 'orderLinkId' => $body['orderLinkId'], 'side' => $body['side'],
                'orderId' => $id, 'orderType' => 'Market', 'positionIdx' => 0, 'reduceOnly' => $body['reduceOnly'],
                'qty' => $body['qty'], 'cumExecQty' => '0', 'orderStatus' => isset($body['triggerPrice']) ? 'Untriggered' : 'New',
                'createdTime' => $time, 'updatedTime' => $time,
            ] + array_intersect_key($body, array_flip(['triggerPrice', 'triggerDirection', 'triggerBy', 'closeOnTrigger']));
            if (!isset($body['triggerPrice']) && bccomp($qty, '0', 8) > 0) {
                $this->fillBybit($body['orderLinkId'], $qty, $price);
            }
            return Http::response(['retCode' => 0, 'result' => ['orderId' => $id, 'orderLinkId' => $body['orderLinkId']]], 200);
        }
        if (!str_starts_with($path, '/v5/market/')) { $this->assertTrue($request->hasHeader('X-BAPI-SIGN')); }
        $key = \App\Models\ExchangeApiKey::query()->latest('id')->first();
        $result = match ($path) {
            '/v5/user/query-api' => ['readOnly' => 0, 'apiKey' => $key->key, 'permissions' => ['ContractTrade' => ['Order', 'Position']]],
            '/v5/account/info' => ['marginMode' => 'ISOLATED_MARGIN'],
            '/v5/position/list' => ['category' => 'linear', 'list' => [['symbol' => 'BTCUSDT', 'positionIdx' => 0, 'positionStatus' => 'Normal',
                'leverage' => '5', 'riskLimitValue' => '1000000', 'size' => ltrim($this->exposure, '-'),
                'side' => bccomp($this->exposure, '0', 8) >= 0 ? 'Buy' : 'Sell']],
                'nextPageCursor' => $this->paginateBybitPositions && !isset($query['cursor']) ? 'native-next-position' : ''],
            '/v5/market/instruments-info' => ['list' => [['symbol' => 'BTCUSDT', 'settleCoin' => 'USDT', 'quoteCoin' => 'USDT',
                'status' => 'Trading', 'contractType' => 'LinearPerpetual', 'lotSizeFilter' => ['qtyStep' => '0.001',
                    'minOrderQty' => '0.001', 'maxMktOrderQty' => '100', 'minNotionalValue' => '5'], 'priceFilter' => ['tickSize' => '0.1']]], 'nextPageCursor' => ''],
            '/v5/market/tickers' => ['list' => [['symbol' => 'BTCUSDT', 'lastPrice' => '50000', 'markPrice' => '50000']], 'nextPageCursor' => ''],
            '/v5/account/wallet-balance' => ['list' => [['accountType' => 'UNIFIED', 'coin' => [['coin' => 'USDT',
                'walletBalance' => '1000', 'equity' => '1000', 'totalPositionIM' => '0', 'totalOrderIM' => '0', 'locked' => '0', 'borrowAmount' => '0', 'bonus' => $this->bybitBonus]]]]],
            '/v5/order/realtime', '/v5/order/history' => ['list' => isset($query['orderLinkId']) ? [$this->orders[$query['orderLinkId']]]
                : array_values(array_filter($this->orders, fn ($order) => in_array($order['orderStatus'] ?? null, ['New', 'Untriggered', 'PartiallyFilled'], true))), 'nextPageCursor' => ''],
            '/v5/execution/list' => ['list' => array_values(array_merge(...array_values(array_map(
                fn ($order) => $this->bybitFillSets[$order['orderLinkId']] ?? [],
                array_filter($this->orders, fn ($order) => ($order['orderId'] ?? null) === $query['orderId']))))), 'nextPageCursor' => ''],
            '/v5/account/transaction-log' => ['list' => [], 'nextPageCursor' => ''],
            default => throw new \LogicException('Unexpected Bybit endpoint ' . $path),
        };
        return Http::response(['retCode' => 0, 'result' => $result], 200);
    }

    private function fillBybit(string $clientId, string $qty, string $price): void
    {
        $order = &$this->orders[$clientId];
        $time = (string) now()->getTimestampMs();
        $index = count($this->bybitFillSets[$clientId] ?? []);
        $this->bybitFillSets[$clientId][] = [
            'symbol' => $order['symbol'], 'orderId' => $order['orderId'], 'orderLinkId' => $clientId,
            'side' => $order['side'], 'orderType' => 'Market', 'execType' => 'Trade', 'feeCurrency' => 'USDT', 'extraFees' => '',
            'execId' => 'execution-' . $order['orderId'] . '-' . $index, 'execQty' => $qty,
            'closedSize' => $order['reduceOnly'] ? $qty : '0', 'execPrice' => $price, 'execFee' => '0.01', 'execTime' => $time,
        ];
        $order['cumExecQty'] = bcadd($order['cumExecQty'], $qty, 8);
        $order['orderStatus'] = bccomp($order['cumExecQty'], $order['qty'], 8) === 0 ? 'Filled' : 'PartiallyFilled';
        $order['updatedTime'] = $time;
        $this->exposure = $order['side'] === 'Buy' ? bcadd($this->exposure, $qty, 8) : bcsub($this->exposure, $qty, 8);
    }

    private function bitget(Request $request)
    {
        $this->assertTrue($request->hasHeader('paptrading', '1'));
        $path = parse_url($request->url(), PHP_URL_PATH);
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        if ($path === '/api/v2/mix/account/account' && $this->bitgetAccountUnavailable) {
            return Http::response([], 503);
        }
        if ($request->method() === 'POST' && in_array($path, ['/api/v2/mix/order/place-tpsl-order', '/api/v2/mix/order/cancel-plan-order'], true)) {
            $body = json_decode($request->body(), true, 64, JSON_THROW_ON_ERROR);
            $this->assertSame(0, DB::transactionLevel());
            if (str_ends_with($path, '/cancel-plan-order')) {
                $this->cancellations++;
                $entry = $body['orderIdList'][0];
                $this->assertCount(1, $body['orderIdList']);
                $this->assertNotNull(\App\Models\BotManualCoinProtectionOrder::query()->where('native_order_id', $entry['orderId'])->value('cancel_claimed_at'));
                $this->algos[$entry['clientOid']]['planStatus'] = 'cancelled';
                return Http::response(['code' => '00000', 'data' => ['successList' => [$entry]]], 200);
            }
            $this->posts++;
            $this->assertSame('send_uncertain', BotManualCoinDispatchFence::query()->latest('id')->value('status'));
            $this->algos[$body['clientOid']] = $body + ['orderId' => (string) (3000 + $this->posts),
                'side' => $body['holdSide'] === 'buy' ? 'sell' : 'buy', 'posMode' => 'one_way_mode',
                'marginMode' => 'isolated', 'orderType' => 'market', 'planStatus' => 'live', 'executeOrderId' => ''];
            return Http::response(['code' => '00000', 'data' => ['orderId' => (string) (3000 + $this->posts), 'clientOid' => $body['clientOid']]], 200);
        }
        if ($request->method() === 'POST') {
            $this->posts++;
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame('send_uncertain', BotManualCoinDispatchFence::query()->latest('id')->value('status'));
            $body = json_decode($request->body(), true, 64, JSON_THROW_ON_ERROR);
            $time = (string) now()->getTimestampMs();
            $qty = $this->next['quantity'] ?? $body['size'];
            $this->orders[$body['clientOid']] = [
                'symbol' => strtolower($body['symbol']), 'orderId' => (string) (1000 + $this->posts),
                'clientOid' => $body['clientOid'], 'side' => $body['side'], 'orderType' => 'market',
                'posSide' => 'net', 'posMode' => 'one_way_mode', 'marginCoin' => 'usdt', 'marginMode' => 'isolated',
                'reduceOnly' => strtolower($body['reduceOnly']), 'size' => $body['size'], 'baseVolume' => $qty,
                'state' => $this->next['status'] ?? 'filled', 'cTime' => $time, 'uTime' => $time,
            ];
            $this->exposure = $body['side'] === 'buy' ? bcadd($this->exposure, $qty, 8) : bcsub($this->exposure, $qty, 8);
            return Http::response(['code' => '00000', 'data' => ['orderId' => (string) (1000 + $this->posts), 'clientOid' => $body['clientOid']]], 200);
        }
        if (!str_contains($path, '/market/')) { $this->assertTrue($request->hasHeader('ACCESS-SIGN')); }
        $data = match ($path) {
            '/api/v2/spot/account/info' => ['authorities' => ['coow', 'cpow']],
            '/api/v2/mix/account/account' => ['marginCoin' => 'USDT', 'marginMode' => 'isolated', 'posMode' => 'one_way_mode',
                'assetMode' => 'single', 'isolatedLongLever' => '5',
                'isolatedShortLever' => $this->bitgetOtherCoinMismatch && $query['symbol'] === 'ETHUSDT'
                    && !$request->hasHeader('ACCESS-KEY', 'synthetic-other-account') ? '6' : '5',
                'isolatedMaxAvailable' => '1000'],
            '/api/v2/mix/market/contracts' => [['symbol' => 'BTCUSDT', 'quoteCoin' => 'USDT', 'symbolStatus' => 'normal',
                'symbolType' => 'perpetual', 'supportMarginCoins' => ['USDT'], 'maxLever' => '125',
                'maxMarketOrderQty' => '100', 'minTradeNum' => '0.001', 'sizeMultiplier' => '0.001', 'minTradeUSDT' => '5', 'pricePlace' => '1', 'priceEndStep' => '1']],
            '/api/v2/mix/market/ticker' => [['symbol' => 'BTCUSDT', 'lastPr' => '50000', 'markPrice' => '50000']],
            '/api/v2/mix/position/single-position' => bccomp($this->exposure, '0', 8) === 0 ? [] : [[
                'symbol' => 'BTCUSDT', 'marginCoin' => 'USDT', 'marginMode' => 'isolated', 'posMode' => 'one_way_mode',
                'total' => ltrim($this->exposure, '-'), 'holdSide' => bccomp($this->exposure, '0', 8) >= 0 ? 'long' : 'short']],
            '/api/v2/mix/order/orders-pending' => ['entrustedList' => [], 'endId' => ''],
            '/api/v2/mix/order/orders-plan-pending', '/api/v2/mix/order/orders-plan-history' => ['entrustedList' => array_values(array_filter($this->algos,
                fn ($row) => $query['planType'] === 'profit_loss' && (!isset($query['clientOid']) || $row['clientOid'] === $query['clientOid'])
                    && (str_ends_with($path, 'pending') ? $row['planStatus'] === 'live' : $row['planStatus'] !== 'live'))), 'endId' => ''],
            '/api/v2/mix/order/detail' => isset($query['orderId']) ? array_values(array_filter($this->orders, fn ($row) => $row['orderId'] === $query['orderId']))[0] : $this->orders[$query['clientOid']],
            '/api/v2/mix/order/fills' => ['fillList' => array_values(array_map(fn ($order) => [
                'symbol' => $order['symbol'], 'orderId' => $order['orderId'], 'tradeId' => 'trade-' . $order['orderId'],
                'side' => $order['side'], 'posMode' => 'one_way_mode', 'baseVolume' => $order['baseVolume'],
                'price' => $this->next['price'] ?? '50000', 'profit' => $this->next['pnl'] ?? '0', 'cTime' => $order['uTime'],
                'feeDetail' => [['deduction' => 'no', 'feeCoin' => 'USDT', 'totalFee' => '-0.01']],
            ], array_filter($this->orders, fn ($order) => $order['orderId'] === $query['orderId']))), 'endId' => ''],
            '/api/v2/mix/account/bill' => ['bills' => [], 'endId' => ''],
            default => throw new \LogicException('Unexpected Bitget endpoint ' . $path),
        };
        return Http::response(['code' => '00000', 'data' => $data], 200);
    }

    private function okx(Request $request)
    {
        $this->assertTrue($request->hasHeader('x-simulated-trading', '1'));
        $path = parse_url($request->url(), PHP_URL_PATH);
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        if ($request->method() === 'POST' && in_array($path, ['/api/v5/trade/order-algo', '/api/v5/trade/cancel-algos'], true)) {
            $body = json_decode($request->body(), true, 64, JSON_THROW_ON_ERROR);
            $this->assertSame(0, DB::transactionLevel());
            if (str_ends_with($path, '/cancel-algos')) {
                $this->cancellations++;
                $this->assertCount(1, $body);
                $this->assertNotNull(\App\Models\BotManualCoinProtectionOrder::query()->where('native_order_id', $body[0]['algoId'])->value('cancel_claimed_at'));
                foreach ($this->algos as &$algo) { if ($algo['algoId'] === $body[0]['algoId']) { $algo['state'] = 'canceled'; } }
                unset($algo);
                return Http::response(['code' => '0', 'data' => [['algoId' => $body[0]['algoId'], 'sCode' => '0']]], 200);
            }
            $this->posts++;
            $this->assertSame('send_uncertain', BotManualCoinDispatchFence::query()->latest('id')->value('status'));
            $this->assertSame('0.10000000', $body['sz']);
            $this->algos[$body['algoClOrdId']] = $body + ['algoId' => (string) (3000 + $this->posts), 'state' => 'live',
                'closeFraction' => '', 'ordIdList' => []];
            return Http::response(['code' => '0', 'data' => [['algoId' => (string) (3000 + $this->posts), 'sCode' => '0']]], 200);
        }
        if ($request->method() === 'POST') {
            $this->posts++;
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame('send_uncertain', BotManualCoinDispatchFence::query()->latest('id')->value('status'));
            $body = json_decode($request->body(), true, 64, JSON_THROW_ON_ERROR);
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{1,32}$/D', $body['clOrdId']);
            $this->assertSame('0.1', $body['sz'], '0.002 BTC at 0.01 * 2 BTC/contract requires 0.1 contracts.');
            $time = (string) now()->getTimestampMs();
            $this->orders[$body['clOrdId']] = ['instId' => $body['instId'], 'clOrdId' => $body['clOrdId'],
                'ordId' => (string) (1000 + $this->posts), 'side' => $body['side'], 'ordType' => 'market',
                'posSide' => 'net', 'tdMode' => 'isolated', 'reduceOnly' => $body['reduceOnly'],
                'sz' => $body['sz'], 'accFillSz' => $body['sz'], 'state' => 'filled', 'cTime' => $time, 'uTime' => $time];
            $base = bcmul($body['sz'], bcmul('0.01', $this->okxMultiplier, 8), 8);
            $this->exposure = $body['side'] === 'buy' ? bcadd($this->exposure, $base, 8) : bcsub($this->exposure, $base, 8);
            return Http::response(['code' => '0', 'data' => [['ordId' => (string) (1000 + $this->posts), 'clOrdId' => $body['clOrdId'], 'sCode' => '0']]], 200);
        }
        if (!str_contains($path, '/public/') && !str_contains($path, '/market/')) { $this->assertTrue($request->hasHeader('OK-ACCESS-SIGN')); }
        $data = match ($path) {
            '/api/v5/account/config' => [['posMode' => 'net_mode', 'acctLv' => '2', 'perm' => 'read_only,trade']],
            '/api/v5/public/instruments' => [['instId' => 'BTC-USDT-SWAP', 'instType' => 'SWAP', 'ctType' => 'linear',
                'settleCcy' => 'USDT', 'ctValCcy' => 'BTC', 'state' => 'live', 'ctVal' => '0.01', 'ctMult' => $this->okxMultiplier,
                'lotSz' => '0.1', 'minSz' => '0.1', 'maxMktSz' => '1000', 'tickSz' => '0.1']],
            '/api/v5/account/leverage-info' => [['instId' => 'BTC-USDT-SWAP', 'mgnMode' => 'isolated', 'posSide' => 'net', 'lever' => '5']],
            '/api/v5/market/ticker' => [['instId' => 'BTC-USDT-SWAP', 'last' => '50000']],
            '/api/v5/public/mark-price' => [['instId' => 'BTC-USDT-SWAP', 'markPx' => '50000']],
            '/api/v5/account/balance' => [['details' => [['ccy' => 'USDT', 'availBal' => '1000']]]],
            '/api/v5/account/max-size' => [['instId' => 'BTC-USDT-SWAP', 'maxBuy' => '1000', 'maxSell' => '1000']],
            '/api/v5/account/positions' => bccomp($this->exposure, '0', 8) === 0 ? [] : [[
                'instId' => 'BTC-USDT-SWAP', 'posSide' => 'net', 'mgnMode' => 'isolated',
                'pos' => bcdiv($this->exposure, bcmul('0.01', $this->okxMultiplier, 8), 8)]],
            '/api/v5/trade/orders-pending' => [],
            '/api/v5/trade/orders-algo-pending' => array_values(array_filter($this->algos, fn ($row) => $row['ordType'] === $query['ordType'] && $row['state'] === 'live')),
            '/api/v5/trade/order-algo' => [$this->algos[$query['algoClOrdId']]],
            '/api/v5/trade/order' => isset($query['ordId']) ? array_values(array_filter($this->orders, fn ($row) => $row['ordId'] === $query['ordId'])) : [$this->orders[$query['clOrdId']]],
            '/api/v5/trade/fills-history' => array_values(array_map(fn ($order) => [
                'instType' => 'SWAP', 'instId' => $order['instId'], 'ordId' => $order['ordId'], 'clOrdId' => $order['clOrdId'],
                'side' => $order['side'], 'posSide' => 'net', 'feeCcy' => 'USDT', 'fillTime' => $order['uTime'],
                'tradeId' => 'trade' . $order['ordId'], 'billId' => 'bill' . $order['ordId'], 'fillSz' => $order['accFillSz'],
                'fillPx' => $this->next['price'] ?? '50000', 'fee' => '-0.01', 'fillPnl' => $this->next['pnl'] ?? '0',
            ], array_filter($this->orders, fn ($order) => $order['ordId'] === $query['ordId']))),
            '/api/v5/account/bills-archive' => [],
            default => throw new \LogicException('Unexpected OKX endpoint ' . $path),
        };
        return Http::response(['code' => '0', 'data' => $data], 200);
    }

    private function copyFixture(): array
    {
        $this->isolateVenues = true;
        [$open, $fixture] = $this->prepared();
        $fixture[1]->update(['allow_copier_multi_exchange' => true, 'scale_in_enabled' => true]);
        $owner = $this->createSubscribedUser();
        $exchange = $this->createExchange(['name' => 'Bybit Futures', 'vendor' => 'bybit', 'driver' => 'bybit_futures', 'market_type' => 'futures']);
        $this->createSymbol($exchange, 'BTCUSDT');
        $account = $this->createExchangeApiKey($owner, $exchange, ['allowed_symbols' => 'BTCUSDT']);
        $share = \App\Models\BotShare::query()->create(['parent_bot_id' => $fixture[1]->id, 'owner_user_id' => $fixture[0]->id,
            'share_code' => (string) Str::uuid(), 'status' => 'active']);
        $child = $this->createBot($owner, $account, ['parent_bot_id' => $fixture[1]->id, 'is_child_bot' => true,
            'share_id' => $share->id, 'scale_in_enabled' => true, 'leverage' => 5]);
        $copier = \App\Models\BotCopier::query()->create(['share_id' => $share->id, 'parent_bot_id' => $fixture[1]->id,
            'child_bot_id' => $child->id, 'copier_user_id' => $owner->id, 'initial_margin' => '50', 'status' => 'active']);
        config(['manual_coin_execution.operator_ids' => [(int) $fixture[0]->id, (int) $owner->id],
            'manual_coin_execution.account_ids' => [(int) $fixture[2]->id, (int) $account->id]]);
        app(\App\Services\TradingBots\BotManualCoinCopyExecutionService::class)->configure($copier, (int) $owner->id, '50', 5, true, true);
        return [$open, $fixture, $copier, $child];
    }

    public function test_settled_parent_creates_one_independently_sized_cross_exchange_follower_and_books_once(): void
    {
        [$open, $fixture, $copier, $child] = $this->copyFixture();
        $this->execute($open, $fixture);
        $this->assertSame(0, DB::table('bot_manual_coin_copy_deliveries')->count(), 'An acknowledgement must never trigger a copy.');
        $this->reconcile($open, $fixture);
        $this->assertSame(1, DB::table('bot_manual_coin_copy_deliveries')->count());
        $service = app(\App\Services\TradingBots\BotManualCoinCopyExecutionService::class);
        $id = (int) DB::table('bot_manual_coin_copy_deliveries')->value('id');
        $this->assertSame('settled', $service->process($id)['status']);
        $position = BotPosition::query()->where('bot_id', $child->id)->firstOrFail();
        $this->assertSame('0.00500000', $position->contracts, 'Follower must use its own 50 USDT margin, not parent filled quantity.');
        $this->assertSame((int) $child->exchange_api_key_id, (int) $position->execution_exchange_api_key_id);
        $this->assertSame('-0.01000000', $position->pnl);
        $this->assertSame('settled', $service->process($id)['status']);
        $this->reconcile($open, $fixture);
        $this->assertSame(2, $this->posts);
        $this->assertSame(1, DB::table('bot_manual_coin_copy_deliveries')->count());
        $this->assertSame(2, DB::table('bot_manual_coin_fill_bookings')->count());
    }

    public function test_copy_scale_close_and_reversal_use_mapped_follower_position_cycles(): void
    {
        [$open, $fixture, $copier, $child] = $this->copyFixture();
        $service = app(\App\Services\TradingBots\BotManualCoinCopyExecutionService::class);
        $this->execute($open, $fixture);
        $parent = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $this->assertSame('settled', $service->process((int) DB::table('bot_manual_coin_copy_deliveries')->latest('id')->value('id'))['status']);
        $follower = BotPosition::query()->where('bot_id', $child->id)->firstOrFail();
        [$scale] = $this->prepared('scale_in', $parent, $fixture);
        $this->next = ['price' => '60000'];
        $this->execute($scale, $fixture); $this->reconcile($scale, $fixture);
        $this->assertSame('settled', $service->process((int) DB::table('bot_manual_coin_copy_deliveries')->latest('id')->value('id'))['status']);
        $this->assertSame('0.01000000', $follower->fresh()->contracts);
        $this->assertSame('55000.00000000', $follower->fresh()->price_entry);
        [$reverse] = $this->prepared('reverse', $parent->fresh(), $fixture);
        $this->next = ['price' => '55000', 'pnl' => '0'];
        $this->execute($reverse, $fixture); $this->reconcile($reverse, $fixture);
        $this->assertSame('settled', $service->process((int) DB::table('bot_manual_coin_copy_deliveries')->latest('id')->value('id'))['status']);
        $this->assertNotNull($follower->fresh()->price_exit);
        $this->assertSame('-0.03000000', $follower->fresh()->closed_pnl);
        app(BotManualCoinDemoExecutionService::class)->openReversal($reverse, (int) $fixture[0]->id, true);
        $continuation = \App\Models\BotManualCoinTradeIntent::query()->findOrFail($reverse->reversalLegs()->where('leg', 'open')->value('continuation_intent_id'));
        $this->next = ['price' => '55000'];
        $this->reconcile($continuation, $fixture);
        $this->assertSame('settled', $service->process((int) DB::table('bot_manual_coin_copy_deliveries')->latest('id')->value('id'))['status']);
        $new = BotPosition::query()->where('bot_id', $child->id)->whereNull('price_exit')->firstOrFail();
        $this->assertSame('short', $new->type);
        $this->assertNotSame($follower->id, $new->id);
        $this->assertSame(2, DB::table('bot_manual_coin_copy_cycles')->count());
        $this->assertSame(4, DB::table('bot_manual_coin_copy_deliveries')->count());
        $this->assertSame(8, $this->posts);
    }

    public function test_cross_exchange_permission_revocation_blocks_follower_without_touching_parent(): void
    {
        [$open, $fixture, $copier, $child] = $this->copyFixture();
        $this->execute($open, $fixture); $this->reconcile($open, $fixture);
        $fixture[1]->update(['allow_copier_multi_exchange' => false]);
        $service = app(\App\Services\TradingBots\BotManualCoinCopyExecutionService::class);
        $this->assertSame('blocked', $service->process((int) DB::table('bot_manual_coin_copy_deliveries')->value('id'))['status']);
        $this->assertSame(1, $this->posts);
        $this->assertSame(0, BotPosition::query()->where('bot_id', $child->id)->count());
        $this->assertSame('completed', $open->fresh()->status);
    }

    public function test_follower_partial_fill_and_revoked_grant_recover_original_order_without_resending(): void
    {
        [$open, $fixture, $copier, $child] = $this->copyFixture();
        $this->execute($open, $fixture); $this->reconcile($open, $fixture);
        $this->next = ['quantity' => '0.002'];
        $service = app(\App\Services\TradingBots\BotManualCoinCopyExecutionService::class);
        $id = (int) DB::table('bot_manual_coin_copy_deliveries')->value('id');
        $this->assertSame('partially_filled', $service->process($id)['status']);
        $intent = \App\Models\BotManualCoinTradeIntent::query()->findOrFail(DB::table('bot_manual_coin_copy_deliveries')->value('intent_id'));
        $clientId = $intent->executionAttempts()->value('client_order_id');
        $service->disable($copier, (int) $child->user_id);
        config(['manual_coin_execution.demo_enabled' => false]);
        $this->exposure = $this->venueExposures['api-demo.bybit.com'];
        $this->fillBybit($clientId, '0.003', '50000');
        $this->venueExposures['api-demo.bybit.com'] = $this->exposure;
        $this->assertSame('settled', $service->process($id)['status']);
        $this->assertSame('0.00500000', BotPosition::query()->where('bot_id', $child->id)->firstOrFail()->contracts);
        $this->assertSame(2, $this->posts);
    }

    public function test_partial_parent_close_uses_follower_step_and_retains_independent_remaining_exposure(): void
    {
        [$open, $fixture, $copier, $child] = $this->copyFixture();
        $this->execute($open, $fixture);
        $parent = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $copy = app(\App\Services\TradingBots\BotManualCoinCopyExecutionService::class);
        $copy->process((int) DB::table('bot_manual_coin_copy_deliveries')->latest('id')->value('id'));
        [$close] = $this->prepared('close', $parent, $fixture);
        $this->next = ['quantity' => '0.001', 'price' => '55000', 'pnl' => '5', 'status' => 'CANCELED'];
        $this->execute($close, $fixture); $this->reconcile($close, $fixture);
        $this->next = ['price' => '55000'];
        $this->assertSame('settled', $copy->process((int) DB::table('bot_manual_coin_copy_deliveries')->latest('id')->value('id'))['status']);
        $position = BotPosition::query()->where('bot_id', $child->id)->firstOrFail();
        $this->assertSame('0.00300000', $position->contracts, 'Half of 0.005 rounds down to 0.002 on the follower 0.001 step.');
        $this->assertNull($position->price_exit);
        $this->assertSame('9.98000000', $position->pnl);
        $this->assertSame('0.00100000', $parent->fresh()->contracts);
    }

    private function triggerBinanceStop(string $clientId, string $qty, string $state): void
    {
        $id = 88000 + count($this->orders);
        $this->algos[$clientId]['actualOrderId'] = (string) $id;
        $this->algos[$clientId]['algoStatus'] = 'FINISHED';
        $time = now()->getTimestampMs();
        $this->orders['trigger-' . $id] = ['order' => ['symbol' => 'BTCUSDT', 'clientOrderId' => 'native-' . $id,
            'side' => 'SELL', 'orderId' => $id, 'type' => 'MARKET', 'positionSide' => 'BOTH', 'reduceOnly' => true,
            'origQty' => $this->algos[$clientId]['quantity'], 'executedQty' => $qty, 'status' => $state, 'time' => $time, 'updateTime' => $time],
            'fills' => [['symbol' => 'BTCUSDT', 'orderId' => $id, 'id' => 98000 + count($this->orders), 'side' => 'SELL', 'positionSide' => 'BOTH',
                'qty' => $qty, 'price' => '45000', 'commission' => '0.01', 'commissionAsset' => 'USDT', 'realizedPnl' => bcmul($qty, '-5000', 8), 'time' => $time]]];
        if ($this->isolateVenues) { $this->venueExposures['demo-fapi.binance.com'] = bcsub($this->venueExposures['demo-fapi.binance.com'], $qty, 8); }
        else { $this->exposure = bcsub($this->exposure, $qty, 8); }
    }

    public function test_native_partial_stop_cancels_spawned_market_child_before_replacing_smaller_protection(): void
    {
        [$open, $fixture] = $this->prepared();
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $service = app(\App\Services\TradingBots\BotManualCoinProtectionService::class);
        $service->configure($position, (int) $fixture[0]->id, '45000', '55000', true);
        $sl = array_key_first(array_filter($this->algos, fn ($row) => $row['orderType'] === 'STOP_MARKET'));
        $this->triggerBinanceStop($sl, '0.001', 'PARTIALLY_FILLED');
        $this->assertSame('armed', $service->sync((int) $position->id, (int) $fixture[0]->id)['status']);
        $this->assertSame('0.00100000', $position->fresh()->contracts);
        $this->assertSame(2, $this->cancellations);
        $this->assertSame(5, $this->posts);
        $this->assertSame(2, \App\Models\BotManualCoinProtectionOrder::query()->where('status', 'live')->count());
        $this->assertSame('CANCELED', $this->orders[array_key_last($this->orders)]['order']['status']);
        foreach (\App\Models\BotManualCoinProtectionOrder::query()->where('status', 'live')->get() as $row) {
            $this->assertSame('0.00100000', BotManualCoinDemoExecution::query()->where('attempt_id', $row->attempt_id)->firstOrFail()->requested_quantity);
        }
    }

    public function test_native_stop_parent_propagates_one_verified_close_to_its_independent_follower(): void
    {
        [$open, $fixture, $copier, $child] = $this->copyFixture();
        $this->execute($open, $fixture);
        $parent = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $copy = app(\App\Services\TradingBots\BotManualCoinCopyExecutionService::class);
        $copy->process((int) DB::table('bot_manual_coin_copy_deliveries')->latest('id')->value('id'));
        $protection = app(\App\Services\TradingBots\BotManualCoinProtectionService::class);
        $protection->configure($parent, (int) $fixture[0]->id, '45000', '55000', true);
        $sl = array_key_first(array_filter($this->algos, fn ($row) => $row['orderType'] === 'STOP_MARKET'));
        $this->triggerBinanceStop($sl, '0.002', 'FILLED');
        $this->assertSame('closed', $protection->sync((int) $parent->id, (int) $fixture[0]->id)['status']);
        $this->assertSame(2, DB::table('bot_manual_coin_copy_deliveries')->count());
        $this->next = ['price' => '45000'];
        $this->assertSame('settled', $copy->process((int) DB::table('bot_manual_coin_copy_deliveries')->latest('id')->value('id'))['status']);
        $follower = BotPosition::query()->where('bot_id', $child->id)->firstOrFail();
        $this->assertNotNull($follower->price_exit);
        $this->assertSame('-25.02000000', $follower->closed_pnl);
        $this->assertSame(5, $this->posts);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('protectionVenues')]
    public function test_short_position_protection_obeys_native_price_and_direction_rules(string $venue): void
    {
        [$open, $fixture] = $this->prepared('open_short', null, null, $venue);
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $service = app(\App\Services\TradingBots\BotManualCoinProtectionService::class);
        $this->assertSame('armed', $service->configure($position, (int) $fixture[0]->id, '55000', '45000', true)['status']);
        $this->assertSame(3, $this->posts);
        $this->assertSame('disabled', $service->disable($position, (int) $fixture[0]->id, true)['status']);
        $this->assertSame(2, $this->cancellations);
        $this->assertNull($position->fresh()->price_exit);
        $this->assertSame('short', $position->fresh()->type);
    }

    public static function protectionVenues(): array { return [['binance'], ['bybit'], ['bitget'], ['okx']]; }

    public function test_bybit_bonus_is_excluded_from_certified_available_collateral(): void
    {
        [$open, $fixture] = $this->prepared('open_long', null, null, 'bybit');
        $this->bybitBonus = '999';
        $this->expectException(DomainException::class);
        try { $this->execute($open, $fixture); }
        finally { $this->assertSame(0, $this->posts); $this->assertSame(0, BotManualCoinDemoExecution::query()->count()); }
    }

    public function test_resuming_copy_grant_does_not_replay_parent_orders_from_the_paused_interval(): void
    {
        [$open, $fixture, $copier, $child] = $this->copyFixture();
        $copy = app(\App\Services\TradingBots\BotManualCoinCopyExecutionService::class);
        $copy->disable($copier, (int) $child->user_id);
        $this->execute($open, $fixture); $this->reconcile($open, $fixture);
        $this->assertSame(0, DB::table('bot_manual_coin_copy_deliveries')->count());
        $this->travel(1)->seconds();
        $copy->configure($copier, (int) $child->user_id, '50', 5, true, true);
        $copy->collect(BotManualCoinDemoExecution::query()->firstOrFail());
        $this->assertSame(0, DB::table('bot_manual_coin_copy_deliveries')->count());
        $this->assertSame(1, $this->posts);
        $this->assertSame(0, BotPosition::query()->where('bot_id', $child->id)->count());
    }

    public function test_owner_can_close_verified_follower_after_copying_and_child_activity_are_stopped(): void
    {
        [$open, $fixture, $copier, $child] = $this->copyFixture();
        $this->execute($open, $fixture);
        $parent = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $copy = app(\App\Services\TradingBots\BotManualCoinCopyExecutionService::class);
        $copy->process((int) DB::table('bot_manual_coin_copy_deliveries')->value('id'));
        $position = BotPosition::query()->where('bot_id', $child->id)->firstOrFail();
        $copy->disable($copier, (int) $child->user_id);
        $child->update(['status' => false]); $copier->update(['status' => 'stopped']);
        $key = (string) Str::uuid(); $this->next = ['price' => '55000'];
        $result = $copy->closeOwnedPosition($child, $position, (int) $child->user_id, $key, true);
        $this->assertSame('settled', $result['status']);
        $this->assertSame('24.98000000', $position->fresh()->closed_pnl);
        $this->assertSame(3, $this->posts);
        config(['manual_coin_execution.demo_enabled' => false]);
        $copy->closeOwnedPosition($child, $position, (int) $child->user_id, $key, true);
        $this->assertSame(3, $this->posts);
        $this->assertSame(1, DB::table('bot_manual_coin_copy_exits')->count());
        $this->assertSame('0.00200000', $parent->fresh()->contracts, 'Owner exit must never change the parent position.');
        config(['manual_coin_execution.demo_enabled' => true]);
        $child->update(['status' => true]); $copier->update(['status' => 'active']);
        $copy->configure($copier->fresh(), (int) $child->user_id, '50', 5, true, true);
        [$parentClose] = $this->prepared('close', $parent->fresh(), $fixture);
        $this->next = ['price' => '55000', 'pnl' => '10'];
        $this->execute($parentClose, $fixture); $this->reconcile($parentClose, $fixture);
        $lastDelivery = DB::table('bot_manual_coin_copy_deliveries')->latest('id')->first();
        $this->assertSame('close', $lastDelivery->action);
        $this->assertNotNull($lastDelivery->cycle_id);
        $this->assertSame(0, bccomp((string) DB::table('bot_manual_coin_demo_executions')->whereIn('attempt_id',
            \App\Models\BotManualCoinExecutionAttempt::query()->whereIn('manual_coin_trade_intent_id', DB::table('bot_manual_coin_copy_exits')->select('intent_id'))->select('id'))->value('post_quantity'), '0', 8));
        $this->assertSame('no_fill', $copy->process((int) DB::table('bot_manual_coin_copy_deliveries')->latest('id')->value('id'))['status']);
        $this->assertSame(4, $this->posts, 'A later parent close cannot close a replacement after the owner retired this follower cycle.');
    }

    public function test_follower_has_its_own_native_position_protection_even_after_copying_is_paused(): void
    {
        [$open, $fixture, $copier, $child] = $this->copyFixture();
        $this->execute($open, $fixture);
        $parent = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $copy = app(\App\Services\TradingBots\BotManualCoinCopyExecutionService::class);
        $copy->process((int) DB::table('bot_manual_coin_copy_deliveries')->value('id'));
        $position = BotPosition::query()->where('bot_id', $child->id)->firstOrFail();
        $copy->disable($copier, (int) $child->user_id);
        $protection = app(\App\Services\TradingBots\BotManualCoinProtectionService::class);
        $this->assertSame('armed', $protection->configure($position, (int) $child->user_id, '45000', '55000', true)['status']);
        $this->assertSame(4, $this->posts);
        $sl = array_key_first(array_filter($this->orders, fn ($row) => ($row['triggerPrice'] ?? null) === '45000.00000000'));
        $this->exposure = $this->venueExposures['api-demo.bybit.com'];
        $this->fillBybit($sl, '0.005', '45000'); $this->venueExposures['api-demo.bybit.com'] = $this->exposure;
        $this->assertSame('closed', $protection->sync((int) $position->id, (int) $child->user_id)['status']);
        $this->assertSame('-25.02000000', $position->fresh()->closed_pnl);
        $this->assertSame('0.00200000', $parent->fresh()->contracts);
        $this->assertSame(1, $this->cancellations);
        $this->assertSame(1, DB::table('bot_manual_coin_copy_deliveries')->count(), 'Child protection must never propagate another copy event.');
    }

    public function test_legacy_minute_pnl_and_close_sync_cannot_overwrite_the_verified_manual_ledger(): void
    {
        [$open, $fixture] = $this->prepared(); $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $position->update(['close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI, 'close_status' => BotPosition::CLOSE_STATUS_SYNC_FAILED]);
        $requests = Http::recorded()->count();
        $this->assertSame('skipped', app(\App\Services\TradingBots\BotPositionCloseSyncService::class)->sync($position, true));
        $this->assertSame($requests, Http::recorded()->count());
        $this->mock(\App\Services\TradingBots\BotPositionCloseSyncService::class, fn ($mock) => $mock->shouldNotReceive('sync'));
        $this->mock(\App\Services\TradingBots\BotMarketPriceService::class, fn ($mock) => $mock->shouldNotReceive('cachedPriceForBot'));
        $this->artisan('bots:update-pnl')->assertSuccessful();
        $this->assertSame('-0.01000000', $position->fresh()->pnl);
        $this->assertNull($position->fresh()->price_exit);
        $this->assertSame('0.01000000', DB::table('bot_manual_coin_position_accounts')->where('position_id', $position->id)->value('fees_usdt'));
        $this->assertSame(1, $this->posts);
    }

    public function test_background_command_defaults_to_no_requests_or_orders(): void
    {
        config(['manual_coin_execution.background_enabled' => false, 'manual_coin_execution.demo_enabled' => true]);
        $this->artisan('bots:maintain-manual-coin-demo')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_enabled_background_repairs_parent_commit_outbox_gap_without_replaying_its_order(): void
    {
        [$open, $fixture, $copier, $child] = $this->copyFixture();
        $this->execute($open, $fixture); $this->reconcile($open, $fixture);
        DB::table('bot_manual_coin_copy_deliveries')->delete(); // Simulated crash before durable outbox insertion, test DB only.
        config(['manual_coin_execution.background_enabled' => true]);
        $this->artisan('bots:maintain-manual-coin-demo')->assertSuccessful();
        $this->assertSame(2, $this->posts);
        $this->assertSame('settled', DB::table('bot_manual_coin_copy_deliveries')->value('status'));
        $this->artisan('bots:maintain-manual-coin-demo')->assertSuccessful();
        $this->assertSame(2, $this->posts);
        $this->assertSame(1, BotPosition::query()->where('bot_id', $child->id)->count());
    }

    public function test_protection_and_copy_http_controls_enforce_position_and_copier_ownership(): void
    {
        [$open, $fixture, $copier, $child] = $this->copyFixture();
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $this->actingAs($fixture[0])->get(route('user.bots.manual-coin-copy.index', $child))->assertNotFound();
        $this->actingAs($child->user)->postJson(route('user.bots.manual-coin-positions.protection', [$fixture[1], $position]),
            ['operation' => 'configure', 'authorize_protection' => 1, 'stop_loss_price' => '45000'])->assertNotFound();
        $this->actingAs($fixture[0])->postJson(route('user.bots.manual-coin-positions.protection', [$fixture[1], $position]),
            ['operation' => 'configure', 'stop_loss_price' => '45000'])->assertUnprocessable();
        $this->actingAs($child->user)->postJson(route('user.bots.manual-coin-copy.update', $child),
            ['operation' => 'process', 'delivery_id' => 9999, 'authorize_demo_copy' => 1])->assertNotFound();
        $this->assertSame(1, $this->posts);
        $this->assertSame(0, DB::table('bot_manual_coin_protection_configs')->count());
    }

    public function test_open_scale_and_close_book_exact_fills_fees_funding_once(): void
    {
        [$open, $fixture] = $this->prepared();
        $receipt = $this->execute($open, $fixture);
        $this->assertFalse($receipt['position_accounted']);
        $this->assertSame(0, BotPosition::query()->count(), 'An acknowledgement must never create a position.');
        $result = $this->reconcile($open, $fixture);
        $position = BotPosition::query()->findOrFail($result['position_id']);
        $this->assertSame('0.00200000', $position->contracts);
        $this->assertSame('50000.00000000', $position->price_entry);
        $this->assertSame(0, $this->reconcile($open, $fixture)['new_fills_booked']);
        [$scale] = $this->prepared('scale_in', $position, $fixture);
        $this->next = ['price' => '60000', 'fee' => '0.02'];
        $this->execute($scale, $fixture);
        $this->reconcile($scale, $fixture);
        $this->assertSame('0.00400000', $position->fresh()->contracts);
        $this->assertSame('55000.00000000', $position->fresh()->price_entry);
        [$close] = $this->prepared('close', $position->fresh(), $fixture);
        $this->next = ['price' => '65000', 'fee' => '0.03', 'pnl' => '40'];
        $this->execute($close, $fixture);
        $this->funding = [['symbol' => 'BTCUSDT', 'incomeType' => 'FUNDING_FEE', 'asset' => 'USDT',
            'tranId' => 7001, 'income' => '-0.125', 'time' => now()->getTimestampMs()]];
        $closed = $this->reconcile($close, $fixture);
        $this->assertSame('settled', $closed['status']);
        $this->assertSame('0.00000000', $position->fresh()->contracts);
        $this->assertSame('65000.00000000', $position->fresh()->price_exit);
        $this->assertSame('39.81500000', $position->fresh()->closed_pnl);
        $this->assertSame('synced', $position->fresh()->close_status);
        $this->assertSame(0, $this->reconcile($close, $fixture)['new_fills_booked']);
        $this->assertSame(3, DB::table('bot_manual_coin_fill_bookings')->count());
        $this->assertSame(1, DB::table('bot_manual_coin_funding_bookings')->count());
        $this->assertSame(3, $this->posts);
    }

    public function test_timeout_remains_uncertain_and_recovery_does_not_resubmit(): void
    {
        [$intent, $fixture] = $this->prepared();
        $this->timeout = true;
        $result = $this->execute($intent, $fixture);
        $this->assertSame('send_uncertain', $result['status']);
        $this->assertFalse($result['acknowledged']);
        config(['manual_coin_execution.demo_enabled' => false]);
        $this->assertSame('settled', $this->reconcile($intent, $fixture)['status']);
        $this->assertSame(1, $this->posts);
        $this->assertSame(1, BotPosition::query()->count());
    }

    public function test_feature_gate_and_explicit_operator_authorization_fail_before_network(): void
    {
        [$intent, $fixture] = $this->prepared();
        config(['manual_coin_execution.demo_enabled' => false]);
        $this->expectException(DomainException::class);
        try { $this->execute($intent, $fixture); }
        finally { Http::assertNothingSent(); $this->assertSame(0, BotManualCoinDemoExecution::query()->count()); }
    }

    public function test_invalid_permissions_prevent_post_without_burning_fence(): void
    {
        [$intent, $fixture] = $this->prepared();
        $this->permissions = false;
        $this->expectException(DomainException::class);
        try { $this->execute($intent, $fixture); }
        finally {
            $this->assertSame(0, $this->posts);
            $this->assertSame('prepared_no_send', BotManualCoinDispatchFence::query()->value('status'));
        }
    }

    public function test_non_usdt_fee_and_exposure_mismatch_preserve_positions(): void
    {
        [$intent, $fixture] = $this->prepared();
        $this->next = ['currency' => 'BNB'];
        $this->execute($intent, $fixture);
        $this->expectException(DomainException::class);
        try { $this->reconcile($intent, $fixture); }
        finally { $this->assertSame(0, BotPosition::query()->count()); $this->assertSame(0, DB::table('bot_manual_coin_fill_bookings')->count()); }
    }

    public function test_partial_open_books_only_confirmed_quantity_and_blocks_another_submission(): void
    {
        [$intent, $fixture] = $this->prepared();
        $this->next = ['quantity' => '0.001', 'status' => 'PARTIALLY_FILLED'];
        $this->execute($intent, $fixture);
        $result = $this->reconcile($intent, $fixture);
        $this->assertSame('partially_filled', $result['status']);
        $this->assertSame('0.00100000', BotPosition::query()->first()->contracts);
        $this->assertSame('unknown', $intent->fresh()->status);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try { $this->execute($intent, $fixture); }
        finally { $this->assertSame(1, $this->posts); }
    }

    public function test_outer_transaction_cannot_send_an_order(): void
    {
        [$intent, $fixture] = $this->prepared();
        $this->expectException(DomainException::class);
        try { DB::transaction(fn () => $this->execute($intent, $fixture)); }
        finally { Http::assertNothingSent(); }
    }

    public function test_partial_close_then_complete_close_preserves_entry_and_books_only_new_fills(): void
    {
        [$open, $fixture] = $this->prepared();
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        [$close] = $this->prepared('close', $position, $fixture);
        $this->next = ['quantity' => '0.001', 'status' => 'PARTIALLY_FILLED', 'price' => '55000', 'pnl' => '5'];
        $this->execute($close, $fixture);
        $this->assertSame('partially_filled', $this->reconcile($close, $fixture)['status']);
        $this->assertSame('0.00100000', $position->fresh()->contracts);
        $this->assertNull($position->fresh()->price_exit);
        $key = array_key_last($this->orders);
        $this->orders[$key]['order']['executedQty'] = '0.002';
        $this->orders[$key]['order']['status'] = 'FILLED';
        $second = $this->orders[$key]['fills'][0];
        $second['id'] = 10002;
        $this->orders[$key]['fills'][] = $second;
        $this->exposure = '0';
        $this->assertSame(1, $this->reconcile($close, $fixture)['new_fills_booked']);
        $this->assertSame('0.00000000', $position->fresh()->contracts);
        $this->assertSame('9.97000000', $position->fresh()->closed_pnl);
        $this->assertSame(0, $this->reconcile($close, $fixture)['new_fills_booked']);
    }

    public function test_reversal_closes_accounts_verifies_flat_then_opens_with_independent_identity(): void
    {
        [$open, $fixture] = $this->prepared();
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        [$reverse] = $this->prepared('reverse', $position, $fixture);
        $this->execute($reverse, $fixture);
        $this->assertSame(2, $this->posts, 'CLOSE must never automatically send an opposite OPEN.');
        $opened = app(BotManualCoinDemoExecutionService::class)->openReversal($reverse, (int) $fixture[0]->id, true);
        $this->assertSame(3, $this->posts);
        $this->assertFalse($opened['position_accounted']);
        $this->assertNotNull($position->fresh()->price_exit);
        $references = array_keys($this->orders);
        $this->assertCount(3, array_unique($references));
        $this->assertNotSame($references[1], $references[2]);
        $result = app(BotManualCoinDemoExecutionService::class)->openReversal($reverse, (int) $fixture[0]->id, true);
        $this->assertSame('settled', $result['status']);
        $this->assertSame('short', BotPosition::query()->findOrFail($result['position_id'])->type);
        $this->assertSame(3, $this->posts, 'Restart/repeated release reconciles the same continuation instead of re-sending.');
    }

    public function test_partial_reversal_close_never_releases_opposite_open(): void
    {
        [$open, $fixture] = $this->prepared();
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        [$reverse] = $this->prepared('reverse', $position, $fixture);
        $this->next = ['quantity' => '0.001', 'status' => 'CANCELED'];
        $this->execute($reverse, $fixture);
        $this->expectException(DomainException::class);
        try { app(BotManualCoinDemoExecutionService::class)->openReversal($reverse, (int) $fixture[0]->id, true); }
        finally { $this->assertSame(2, $this->posts); $this->assertSame('0.00100000', $position->fresh()->contracts); }
    }

    public function test_exposure_mismatch_keeps_uncertain_execution_and_never_books_fictitious_position(): void
    {
        [$intent, $fixture] = $this->prepared();
        $this->execute($intent, $fixture);
        $this->mismatch = true;
        $this->expectException(DomainException::class);
        try { $this->reconcile($intent, $fixture); }
        finally {
            $this->assertSame(0, BotPosition::query()->count());
            $this->assertSame('unknown', $intent->fresh()->status);
            $this->assertSame('send_uncertain', BotManualCoinDemoExecution::query()->value('status'));
        }
    }

    public function test_missing_explicit_consent_and_live_account_fail_before_network(): void
    {
        [$intent, $fixture] = $this->prepared();
        try {
            app(BotManualCoinDemoExecutionService::class)->execute($intent, (int) $fixture[0]->id, false);
            $this->fail('Missing consent must be rejected.');
        } catch (DomainException) { Http::assertNothingSent(); }
        $fixture[2]->update(['is_live' => true]);
        $this->expectException(DomainException::class);
        try { $this->execute($intent, $fixture); }
        finally { Http::assertNothingSent(); }
    }

    public function test_unauthorized_owner_cannot_submit_or_query_another_bot(): void
    {
        [$intent, $fixture] = $this->prepared();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        try { app(BotManualCoinDemoExecutionService::class)->execute($intent, (int) $fixture[0]->id + 1000, true); }
        finally { Http::assertNothingSent(); }
    }

    public function test_bybit_uses_its_own_demo_identity_fills_and_exact_close_cost_basis(): void
    {
        [$open, $fixture] = $this->prepared('open_long', null, null, 'bybit');
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $this->assertSame('0.00200000', $position->contracts);
        [$close] = $this->prepared('close', $position, $fixture);
        $this->next = ['price' => '55000'];
        $this->execute($close, $fixture);
        $this->assertSame('settled', $this->reconcile($close, $fixture)['status']);
        $this->assertSame('9.98000000', $position->fresh()->closed_pnl);
        $this->assertSame(0, $this->reconcile($close, $fixture)['new_fills_booked']);
        $this->assertSame(2, $this->posts);
    }

    public function test_reconcile_without_attempt_returns_controlled_error_without_exchange_calls(): void
    {
        [$intent, $fixture] = $this->prepared('open_long', null, null, 'bitget');
        $this->actingAs($fixture[0])->postJson(
            route('user.bots.manual-coin-trade-intents.demo-reconcile', [$fixture[1], $intent])
        )->assertUnprocessable()->assertJsonPath('retry_allowed', false)
            ->assertJsonPath('message', 'No reserved execution attempt exists for this intent. Reconciliation is unavailable; do not submit a replacement order.');
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame(0, $intent->executionAttempts()->count());
        $this->assertSame(0, BotManualCoinDemoExecution::query()->count());
        Http::assertNothingSent();
    }

    public function test_reconcile_reserved_no_send_without_execution_returns_controlled_error_and_preserves_records(): void
    {
        [$intent, $fixture] = $this->prepared('open_long', null, null, 'bitget');
        $attempt = app(\App\Services\TradingBots\BotManualCoinDemoAttemptService::class)->reserve($intent);
        $fence = app(\App\Services\TradingBots\BotManualCoinDispatchFenceService::class)->prepare($attempt);
        $this->assertSame('prepared_no_send', $fence->status);
        $this->actingAs($fixture[0])->postJson(
            route('user.bots.manual-coin-trade-intents.demo-reconcile', [$fixture[1], $intent])
        )->assertUnprocessable()->assertJsonPath('retry_allowed', false)
            ->assertJsonPath('message', 'No submitted DEMO execution exists for this prepared, no-send attempt. Reconciliation is unavailable; do not submit a replacement order.');
        $this->assertSame('prepared', $intent->fresh()->status);
        $this->assertSame('reserved_unsubmitted', $attempt->fresh()->status);
        $this->assertSame('prepared_no_send', $fence->fresh()->status);
        $this->assertSame(0, BotManualCoinDemoExecution::query()->count());
        Http::assertNothingSent();
    }

    public function test_reconcile_missing_execution_on_uncertain_fence_requires_operator_review(): void
    {
        [$intent, $fixture] = $this->prepared('open_long', null, null, 'bitget');
        $attempt = app(\App\Services\TradingBots\BotManualCoinDemoAttemptService::class)->reserve($intent);
        $fence = app(\App\Services\TradingBots\BotManualCoinDispatchFenceService::class)->prepare($attempt);
        $fence->forceFill(['status' => BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN])->save();
        $this->actingAs($fixture[0])->postJson(
            route('user.bots.manual-coin-trade-intents.demo-reconcile', [$fixture[1], $intent])
        )->assertUnprocessable()->assertJsonPath('retry_allowed', false)
            ->assertJsonPath('message', 'DEMO execution record missing or dispatch state uncertain. Reconciliation requires operator review; do not retry or submit a replacement order.');
        $this->assertSame('send_uncertain', $fence->fresh()->status);
        $this->assertSame(0, BotManualCoinDemoExecution::query()->count());
        Http::assertNothingSent();
    }

    public function test_owner_http_workflow_requires_consent_reports_uncertainty_then_verified_booking(): void
    {
        [$intent, $fixture] = $this->prepared();
        $url = route('user.bots.manual-coin-trade-intents.demo-execute', [$fixture[1], $intent]);
        $this->postJson($url, ['authorize_demo_post' => true])->assertUnauthorized();
        $this->actingAs($fixture[0])->postJson($url, [])->assertUnprocessable();
        Http::assertNothingSent();
        $this->postJson($url, ['authorize_demo_post' => true])->assertAccepted()
            ->assertJsonPath('status', 'send_uncertain')->assertJsonPath('position_accounted', false);
        $this->assertSame(0, BotPosition::query()->count());
        $this->postJson(route('user.bots.manual-coin-trade-intents.demo-reconcile', [$fixture[1], $intent]))
            ->assertOk()->assertJsonPath('status', 'settled')->assertJsonPath('new_fills_booked', 1);
        $this->assertSame(1, $this->posts);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('protectionVenues')]
    public function test_admin_enabled_demo_executes_with_environment_off_and_reconciles_after_revocation(string $venue): void
    {
        [$intent, $fixture] = $this->prepared('open_long', null, null, $venue);
        $settings = app(\App\Services\TradingBots\BotSettingsService::class);
        $settings->update(['testing_user_allowlist_ids' => [$fixture[0]->id], 'manual_coin_demo' => [
            'demo_enabled' => true, 'account_ids' => [$fixture[2]->id],
        ]]);
        config(['manual_coin_execution.demo_enabled' => false, 'manual_coin_execution.operator_ids' => [], 'manual_coin_execution.account_ids' => []]);
        $this->actingAs($fixture[0])->postJson(route('user.bots.manual-coin-trade-intents.demo-execute', [$fixture[1], $intent]), [
            'authorize_demo_post' => true,
        ])->assertAccepted()->assertJsonPath('position_accounted', false);
        $this->assertSame(1, $this->posts);
        $settings->update(['manual_coin_demo' => ['demo_enabled' => false, 'account_ids' => []]]);
        $this->postJson(route('user.bots.manual-coin-trade-intents.demo-reconcile', [$fixture[1], $intent]))
            ->assertOk()->assertJsonPath('status', 'settled');
        $this->postJson(route('user.bots.manual-coin-trade-intents.demo-execute', [$fixture[1], $intent]), [
            'authorize_demo_post' => true,
        ])->assertUnprocessable();
        $this->assertSame(1, $this->posts);
    }

    public function test_admin_revocation_after_execution_commit_prevents_the_wire_claim(): void
    {
        [$intent, $fixture] = $this->prepared();
        $settings = app(\App\Services\TradingBots\BotSettingsService::class);
        $settings->update(['testing_user_allowlist_ids' => [$fixture[0]->id], 'manual_coin_demo' => [
            'demo_enabled' => true, 'account_ids' => [$fixture[2]->id],
        ]]);
        $revoked = false;
        DB::listen(function (\Illuminate\Database\Events\QueryExecuted $query) use (&$revoked, $settings): void {
            if (!$revoked && str_starts_with(strtolower($query->sql), 'insert') && str_contains($query->sql, 'bot_manual_coin_demo_executions')) {
                $revoked = true;
                $settings->update(['manual_coin_demo' => ['demo_enabled' => false, 'account_ids' => []]]);
            }
        });
        $this->expectException(\LogicException::class);
        try { $this->execute($intent, $fixture); }
        finally {
            $this->assertTrue($revoked);
            $this->assertSame(0, $this->posts);
            $this->assertSame(1, BotManualCoinDemoExecution::query()->count());
            $this->assertNull(BotManualCoinDemoExecution::query()->firstOrFail()->wire_claimed_at);
            $this->assertSame(0, BotPosition::query()->count());
        }
    }

    public function test_bybit_position_cursor_is_completed_before_demo_execution_and_fill_accounting(): void
    {
        [$intent, $fixture] = $this->prepared('open_long', null, null, 'bybit');
        $this->paginateBybitPositions = true;
        $this->execute($intent, $fixture);
        $this->assertSame('settled', $this->reconcile($intent, $fixture)['status']);
        $this->assertSame(1, $this->posts);
        $this->assertSame(1, BotPosition::query()->count());
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && str_contains($request->url(), '/v5/position/list?') && str_contains($request->url(), 'cursor=native-next-position'));
    }

    public function test_cancel_cannot_rearm_a_dispatched_unknown_order(): void
    {
        [$intent, $fixture] = $this->prepared();
        $this->execute($intent, $fixture);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try { app(BotManualCoinTradeIntentService::class)->cancel($fixture[1], $intent->fresh()); }
        finally { $this->assertSame('unknown', $intent->fresh()->status); $this->assertSame(1, $this->posts); }
    }

    public function test_legacy_mutation_is_blocked_while_manual_execution_is_unresolved(): void
    {
        [$intent, $fixture] = $this->prepared();
        $service = app(\App\Services\TradingBots\BotOrderExecutionService::class);
        $method = new \ReflectionMethod($service, 'ordinaryMutationRejection');
        $result = $method->invoke($service, $fixture[1], null);
        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('manual coin intent', $result['message']);
        Http::assertNothingSent();
    }

    public function test_rejected_order_creates_no_position_and_keeps_its_dispatch_identity_burned(): void
    {
        [$intent, $fixture] = $this->prepared();
        $this->next = ['quantity' => '0', 'status' => 'REJECTED'];
        $this->execute($intent, $fixture);
        $result = $this->reconcile($intent, $fixture);
        $this->assertSame('rejected_or_canceled', $result['status']);
        $this->assertSame(0, BotPosition::query()->count());
        $this->assertSame('accounted_terminal', BotManualCoinDispatchFence::query()->value('status'));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try { $this->execute($intent, $fixture); }
        finally { $this->assertSame(1, $this->posts); }
    }

    public function test_native_duplicate_fills_are_deduplicated_but_conflicting_replays_are_not_booked(): void
    {
        [$intent, $fixture] = $this->prepared();
        $this->execute($intent, $fixture);
        $key = array_key_last($this->orders);
        $this->orders[$key]['fills'][] = $this->orders[$key]['fills'][0];
        $this->assertSame(1, $this->reconcile($intent, $fixture)['new_fills_booked']);
        $this->orders[$key]['fills'][1]['commission'] = '0.02';
        $this->expectException(DomainException::class);
        try { $this->reconcile($intent, $fixture); }
        finally {
            $this->assertSame(1, DB::table('bot_manual_coin_fill_bookings')->count());
            $this->assertSame('-0.01000000', BotPosition::query()->first()->pnl);
        }
    }

    public function test_private_production_http_factory_cannot_broadcast_sensitive_exchange_requests(): void
    {
        $this->app->instance('env', 'local');
        try {
            $client = \App\Services\Exchanges\Support\ManualCoinAuthenticatedDemoRead::http();
            $this->assertNull($client->getDispatcher(), 'Telescope/client events must never receive private signed traffic.');
        } finally { $this->app->instance('env', 'testing'); }
        Http::assertNothingSent();
    }

    public function test_mutated_attempt_cannot_book_using_the_original_authenticated_order(): void
    {
        [$intent, $fixture] = $this->prepared();
        $this->execute($intent, $fixture);
        $intent->executionAttempts()->update(['action' => 'scale_in']);
        $this->expectException(DomainException::class);
        try { $this->reconcile($intent, $fixture); }
        finally { $this->assertSame(0, BotPosition::query()->count()); $this->assertSame(0, DB::table('bot_manual_coin_fill_bookings')->count()); }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('compatibilityVenues')]
    public function test_compatibility_normalizes_each_demo_venue(string $venue, string $positionMode, string $scope): void
    {
        [$owner, $bot, $account, $allocation] = $this->fixture($venue);
        $check = route('user.bots.manual-coin-targets.compatibility', [$bot, $allocation]);
        $this->actingAs($owner)->postJson($check)->assertOk()
            ->assertJsonPath('status', 'Match')->assertJsonPath('margin_mode', 'Isolated')
            ->assertJsonPath('position_mode', $positionMode)->assertJsonPath('leverage.'.$scope, '5')
            ->assertJsonPath('account_id', (int) $account->id)->assertJsonPath('symbol', 'BTCUSDT');
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');

        $allocation->update(['leverage' => 4]);
        $stage = route('user.bots.manual-coin-trade-intents.stage', [$bot, $allocation]);
        $this->postJson($stage, ['action' => 'open_long', 'idempotency_key' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }

    public static function compatibilityVenues(): array
    {
        return [
            'Binance' => ['binance', 'One-way', 'shared'],
            'Bybit' => ['bybit', 'One-way', 'shared'],
            'Bitget' => ['bitget', 'One-way', 'long'],
            'OKX' => ['okx', 'Net', 'shared'],
        ];
    }

    public function test_compatibility_keeps_coin_and_account_bindings_independent(): void
    {
        [$owner, $bot, $account, $btc] = $this->fixture('bitget');
        $this->bitgetOtherCoinMismatch = true;
        $other = $this->createExchangeApiKey($owner, $account->exchange, [
            'key' => 'synthetic-other-account', 'passphrase' => 'synthetic-passphrase', 'allowed_symbols' => 'ETHUSDT',
        ]);
        $this->createSymbol($account->exchange, 'ETHUSDT');
        $account->update(['allowed_symbols' => 'BTCUSDT,ETHUSDT']);
        BotExecutionTarget::query()->create(['bot_id' => $bot->id, 'exchange_api_key_id' => $other->id,
            'investment_type' => 'Fixed', 'order_size' => 100, 'leverage' => 5, 'enabled' => true]);
        config(['manual_coin_execution.account_ids' => [(int) $account->id, (int) $other->id]]);
        $targets = app(BotManualCoinTargetService::class);
        $eth = $targets->create($bot, [
            'exchange_api_key_id' => $account->id, 'symbol' => 'ETHUSDT', 'margin_amount' => 25, 'leverage' => 5,
        ]);
        $otherEth = $targets->create($bot, [
            'exchange_api_key_id' => $other->id, 'symbol' => 'ETHUSDT', 'margin_amount' => 25, 'leverage' => 5,
        ]);
        $ethCheck = route('user.bots.manual-coin-targets.compatibility', [$bot, $eth]);
        $this->actingAs($this->createSubscribedUser())->postJson($ethCheck)->assertNotFound();
        Http::assertNothingSent();

        $this->actingAs($owner)->postJson($ethCheck)->assertOk()->assertJsonPath('status', 'Mismatch')
            ->assertJsonPath('account_id', (int) $account->id)->assertJsonPath('symbol', 'ETHUSDT')
            ->assertJsonPath('leverage.long', '5')->assertJsonPath('leverage.short', '6');
        $this->postJson(route('user.bots.manual-coin-targets.compatibility', [$bot, $btc]))
            ->assertOk()->assertJsonPath('status', 'Match');
        $this->postJson(route('user.bots.manual-coin-targets.compatibility', [$bot, $otherEth]))
            ->assertOk()->assertJsonPath('status', 'Match')->assertJsonPath('account_id', (int) $other->id);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->hasHeader('ACCESS-KEY', 'synthetic-other-account')
            && str_contains($request->url(), 'productType=USDT-FUTURES&symbol=ETHUSDT&marginCoin=USDT'));
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
    }

    public function test_compatibility_skips_live_accounts_without_exchange_reads(): void
    {
        [$owner, $bot, $account, $allocation] = $this->fixture('bitget');
        $account->update(['is_live' => true]);
        $this->actingAs($owner)->postJson(route('user.bots.manual-coin-targets.compatibility', [$bot, $allocation]))
            ->assertOk()->assertJsonPath('status', 'Unsupported');
        Http::assertNothingSent();
    }

    public function test_bitget_review_shows_the_selected_allocation_and_blocks_mismatch_or_unavailable_reads(): void
    {
        [$owner, $bot, $account, $allocation] = $this->fixture('bitget');
        $allocation->update(['leverage' => 4]);
        $check = route('user.bots.manual-coin-targets.compatibility', [$bot, $allocation]);
        $stage = route('user.bots.manual-coin-trade-intents.stage', [$bot, $allocation]);

        config(['manual_coin_execution.account_ids' => []]);
        $this->actingAs($owner)->postJson($check)->assertOk()->assertJsonPath('status', 'Unverified');
        Http::assertNothingSent();
        config(['manual_coin_execution.account_ids' => [(int) $account->id]]);

        $this->postJson($check)->assertOk()->assertJsonPath('status', 'Mismatch')
            ->assertJsonPath('account_id', (int) $account->id)
            ->assertJsonPath('symbol', 'BTCUSDT')
            ->assertJsonPath('saved_leverage', 4)
            ->assertJsonPath('leverage.long', '5')
            ->assertJsonPath('leverage.short', '5');
        $this->postJson($stage, ['action' => 'open_long', 'idempotency_key' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('action')->assertSee('Saved leverage 4x. Exchange leverage: Long 5x, Short 5x.');

        $this->bitgetAccountUnavailable = true;
        $this->postJson($stage, ['action' => 'open_short', 'idempotency_key' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('action')->assertSee('Authenticated DEMO evidence unavailable.');

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && str_contains($request->url(), '/api/v2/mix/account/account?productType=USDT-FUTURES&symbol=BTCUSDT&marginCoin=USDT'));
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
        $this->assertSame(0, BotManualCoinDispatchFence::query()->count());
    }

    public function test_bitget_open_rejects_a_leverage_edit_after_the_read_only_check(): void
    {
        [, $bot, , $allocation] = $this->fixture('bitget');
        $checked = app(BotManualCoinCompatibilityService::class)->assertOpenCompatible($bot, $allocation);
        $this->assertTrue($checked);
        $allocation->fresh()->update(['leverage' => 4]);

        try {
            app(BotManualCoinTradeIntentService::class)->stage(
                $bot, $allocation, 'open_short', (string) Str::uuid(), configurationChecked: $checked
            );
            $this->fail('An allocation with a different leverage was staged.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('allocation changed during the DEMO configuration check', $error->getMessage());
        }
        $this->assertSame(0, BotManualCoinTradeIntent::query()->count());
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }

    public function test_bitget_pending_intent_blocks_new_keys_and_replays_the_original_without_exchange_reads(): void
    {
        [$intent, [$owner, $bot, , $allocation]] = $this->prepared(venue: 'bitget');
        $stage = route('user.bots.manual-coin-trade-intents.stage', [$bot, $allocation]);
        $this->actingAs($owner)->postJson($stage, ['action' => 'open_long', 'idempotency_key' => (string) Str::uuid()])
            ->assertUnprocessable()->assertSee('An unresolved manual coin intent already exists.');
        $this->postJson($stage, ['action' => 'open_long', 'idempotency_key' => $intent->idempotency_key])
            ->assertOk()->assertJsonPath('intent_id', $intent->id);
        $this->assertSame(1, BotManualCoinTradeIntent::query()->count());
        $this->assertSame(5, $intent->fresh()->leverage);
        Http::assertNothingSent();
    }

    public function test_bitget_demo_header_native_fee_sign_and_scoped_close_accounting(): void
    {
        [$open, $fixture] = $this->prepared('open_long', null, null, 'bitget');
        $this->assertTrue($this->execute($open, $fixture)['acknowledged']);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $this->assertSame('0.00200000', $position->contracts);
        $this->assertSame('-0.01000000', $position->pnl);
        [$close] = $this->prepared('close', $position, $fixture);
        $this->next = ['price' => '55000', 'pnl' => '10'];
        $this->execute($close, $fixture);
        $this->assertSame('settled', $this->reconcile($close, $fixture)['status']);
        $this->assertSame('9.98000000', $position->fresh()->closed_pnl);
        $this->assertSame(0, $this->reconcile($close, $fixture)['new_fills_booked']);
        $this->assertSame(2, $this->posts);
    }

    public function test_okx_exact_contract_multiplier_native_identity_and_close_accounting(): void
    {
        [$open, $fixture] = $this->prepared('open_long', null, null, 'okx');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{1,32}$/D', $open->native_client_order_id);
        $this->assertTrue($this->execute($open, $fixture)['acknowledged']);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $this->assertSame('0.00200000', $position->contracts);
        [$close] = $this->prepared('close', $position, $fixture);
        $this->next = ['price' => '55000', 'pnl' => '10'];
        $this->execute($close, $fixture);
        $this->assertSame('settled', $this->reconcile($close, $fixture)['status']);
        $this->assertSame('9.98000000', $position->fresh()->closed_pnl);
        $this->assertSame(0, $this->reconcile($close, $fixture)['new_fills_booked']);
    }

    public function test_okx_changed_contract_multiplier_cannot_change_a_committed_order_quantity(): void
    {
        [$open, $fixture] = $this->prepared('open_long', null, null, 'okx');
        $this->execute($open, $fixture);
        $this->okxMultiplier = '4';
        $this->expectException(DomainException::class);
        try { $this->reconcile($open, $fixture); }
        finally { $this->assertSame(0, BotPosition::query()->count()); $this->assertSame('unknown', $open->fresh()->status); }
    }

    public function test_bybit_native_sl_tp_place_once_and_stop_fill_closes_original_position_and_cancels_sibling(): void
    {
        [$open, $fixture] = $this->prepared('open_long', null, null, 'bybit');
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $service = app(\App\Services\TradingBots\BotManualCoinProtectionService::class);
        $result = $service->configure($position, (int) $fixture[0]->id, '45000', '55000', true);
        $this->assertSame('armed', $result['status']);
        $this->assertSame(3, $this->posts);
        $service->sync((int) $position->id, (int) $fixture[0]->id);
        $this->assertSame(3, $this->posts, 'Restart/repeated sync must never duplicate protective orders.');
        $sl = array_key_first(array_filter($this->orders, fn ($order) => ($order['triggerPrice'] ?? null) === '45000.00000000'));
        $this->assertSame(2, $this->orders[$sl]['triggerDirection']);
        $this->fillBybit($sl, '0.002', '45000');
        $result = $service->sync((int) $position->id, (int) $fixture[0]->id);
        $this->assertSame('closed', $result['status']);
        $this->assertSame('-10.02000000', $position->fresh()->closed_pnl);
        $this->assertSame('stop_loss', $position->fresh()->closing_data['reason']);
        $this->assertSame(1, $this->cancellations);
        $this->assertSame(0, \App\Models\BotManualCoinProtectionOrder::query()->whereNotIn('status', ['canceled', 'filled'])->count());
    }

    public function test_binance_native_algo_links_actual_fill_order_and_cancels_only_original_sibling(): void
    {
        [$open, $fixture] = $this->prepared();
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $service = app(\App\Services\TradingBots\BotManualCoinProtectionService::class);
        $result = $service->configure($position, (int) $fixture[0]->id, '45000', '55000', true);
        $this->assertSame('armed', $result['status']);
        $service->sync((int) $position->id, (int) $fixture[0]->id);
        $this->assertSame(3, $this->posts);
        $sl = array_key_first(array_filter($this->algos, fn ($row) => $row['orderType'] === 'STOP_MARKET'));
        $this->algos[$sl]['actualOrderId'] = '88888';
        $this->algos[$sl]['algoStatus'] = 'FINISHED';
        $time = now()->getTimestampMs();
        $this->orders['native-trigger-child'] = ['order' => ['symbol' => 'BTCUSDT', 'clientOrderId' => 'exchange-generated-id',
            'side' => 'SELL', 'orderId' => 88888, 'type' => 'MARKET', 'positionSide' => 'BOTH', 'reduceOnly' => true,
            'origQty' => '0.002', 'executedQty' => '0.002', 'status' => 'FILLED', 'time' => $time, 'updateTime' => $time],
            'fills' => [['symbol' => 'BTCUSDT', 'orderId' => 88888, 'id' => 88889, 'side' => 'SELL', 'positionSide' => 'BOTH',
                'qty' => '0.002', 'price' => '45000', 'commission' => '0.01', 'commissionAsset' => 'USDT', 'realizedPnl' => '-10', 'time' => $time]]];
        $this->exposure = '0';
        $this->assertSame('closed', $service->sync((int) $position->id, (int) $fixture[0]->id)['status']);
        $this->assertSame('-10.02000000', $position->fresh()->closed_pnl);
        $this->assertSame('stop_loss', $position->fresh()->closing_data['reason']);
        $this->assertSame('88888', (string) DB::table('bot_manual_coin_fill_bookings')->where('trade_id', '88889')->value('exchange_order_id'));
        $this->assertSame(1, $this->cancellations);
        $service->sync((int) $position->id, (int) $fixture[0]->id);
        $this->assertSame(3, $this->posts);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('algoVenues')]
    public function test_native_algo_protection_on_bitget_and_okx_links_fills_and_cancels_sibling(string $venue): void
    {
        [$open, $fixture] = $this->prepared('open_long', null, null, $venue);
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $service = app(\App\Services\TradingBots\BotManualCoinProtectionService::class);
        $this->assertSame('armed', $service->configure($position, (int) $fixture[0]->id, '45000', '55000', true)['status']);
        $service->sync((int) $position->id, (int) $fixture[0]->id);
        $this->assertSame(3, $this->posts);
        $sl = array_key_first(array_filter($this->algos, fn ($row) => isset($row['slTriggerPx']) || ($row['planType'] ?? null) === 'loss_plan'));
        $time = (string) now()->getTimestampMs();
        if ($venue === 'okx') {
            $this->algos[$sl]['ordIdList'] = ['88888'];
            $this->algos[$sl]['state'] = 'effective';
            $this->orders['trigger-child'] = ['instId' => 'BTC-USDT-SWAP', 'clOrdId' => 'exchange-generated-id', 'ordId' => '88888',
                'side' => 'sell', 'ordType' => 'market', 'posSide' => 'net', 'tdMode' => 'isolated', 'reduceOnly' => true,
                'sz' => '0.1', 'accFillSz' => '0.1', 'state' => 'filled', 'cTime' => $time, 'uTime' => $time];
        } else {
            $this->algos[$sl]['executeOrderId'] = '88888';
            $this->algos[$sl]['planStatus'] = 'executed';
            $this->orders['trigger-child'] = ['symbol' => 'btcusdt', 'clientOid' => 'exchange-generated-id', 'orderId' => '88888',
                'side' => 'sell', 'orderType' => 'market', 'posSide' => 'net', 'posMode' => 'one_way_mode', 'marginCoin' => 'usdt',
                'marginMode' => 'isolated', 'reduceOnly' => 'yes', 'size' => '0.002', 'baseVolume' => '0.002', 'state' => 'filled', 'cTime' => $time, 'uTime' => $time];
        }
        $this->next = ['price' => '45000', 'pnl' => '-10'];
        $this->exposure = '0';
        $this->assertSame('closed', $service->sync((int) $position->id, (int) $fixture[0]->id)['status']);
        $this->assertSame('-10.02000000', $position->fresh()->closed_pnl);
        $this->assertSame('stop_loss', $position->fresh()->closing_data['reason']);
        $this->assertSame(1, $this->cancellations);
        $this->assertSame(1, DB::table('bot_manual_coin_fill_bookings')->where('exchange_order_id', '88888')->count());
        $service->sync((int) $position->id, (int) $fixture[0]->id);
        $this->assertSame(3, $this->posts);
    }

    public function test_okx_split_native_protective_children_aggregate_only_authenticated_individual_fills(): void
    {
        [$open, $fixture] = $this->prepared('open_long', null, null, 'okx');
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $service = app(\App\Services\TradingBots\BotManualCoinProtectionService::class);
        $service->configure($position, (int) $fixture[0]->id, '45000', '55000', true);
        $sl = array_key_first(array_filter($this->algos, fn ($row) => isset($row['slTriggerPx'])));
        $this->algos[$sl]['ordIdList'] = ['88881', '88882'];
        $this->algos[$sl]['state'] = 'effective';
        $time = (string) now()->getTimestampMs();
        foreach (['88881', '88882'] as $id) {
            $this->orders['child-' . $id] = ['instId' => 'BTC-USDT-SWAP', 'clOrdId' => 'native-' . $id, 'ordId' => $id,
                'side' => 'sell', 'ordType' => 'market', 'posSide' => 'net', 'tdMode' => 'isolated', 'reduceOnly' => true,
                'sz' => '0.05', 'accFillSz' => '0.05', 'state' => 'filled', 'cTime' => $time, 'uTime' => $time];
        }
        $this->next = ['price' => '45000', 'pnl' => '-5']; $this->exposure = '0';
        $this->assertSame('closed', $service->sync((int) $position->id, (int) $fixture[0]->id)['status']);
        $this->assertSame('-10.03000000', $position->fresh()->closed_pnl);
        $this->assertSame(['88881', '88882'], \App\Models\BotManualCoinProtectionOrder::query()->where('kind', 'sl')->firstOrFail()->execution_order_ids);
        $this->assertSame(2, DB::table('bot_manual_coin_fill_bookings')->whereIn('exchange_order_id', ['88881', '88882'])->count());
        $this->assertSame(1, $this->cancellations);
        $service->sync((int) $position->id, (int) $fixture[0]->id);
        $this->assertSame(3, DB::table('bot_manual_coin_fill_bookings')->count());
    }

    public static function algoVenues(): array { return [['bitget'], ['okx']]; }

    public function test_simultaneous_partial_protection_legs_reconcile_as_one_exposure_batch(): void
    {
        [$open, $fixture] = $this->prepared('open_long', null, null, 'bybit');
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $service = app(\App\Services\TradingBots\BotManualCoinProtectionService::class);
        $service->configure($position, (int) $fixture[0]->id, '45000', '55000', true);
        foreach ($this->orders as $clientId => $order) {
            if (isset($order['triggerPrice'])) { $this->fillBybit($clientId, '0.001', $order['triggerPrice']); }
        }
        $result = $service->sync((int) $position->id, (int) $fixture[0]->id);
        $this->assertSame('closed', $result['status']);
        $this->assertSame('0.00000000', $position->fresh()->contracts);
        $this->assertSame('-0.03000000', $position->fresh()->closed_pnl);
        $this->assertSame(3, DB::table('bot_manual_coin_fill_bookings')->count());
        $service->sync((int) $position->id, (int) $fixture[0]->id);
        $this->assertSame(3, DB::table('bot_manual_coin_fill_bookings')->count());
    }

    public function test_scale_in_cancels_original_protection_and_explicit_sync_uses_verified_new_quantity(): void
    {
        [$open, $fixture] = $this->prepared('open_long', null, null, 'bybit');
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $service = app(\App\Services\TradingBots\BotManualCoinProtectionService::class);
        $service->configure($position, (int) $fixture[0]->id, '45000', '60000', true);
        [$scale] = $this->prepared('scale_in', $position, $fixture);
        $this->next = ['price' => '55000'];
        $this->execute($scale, $fixture);
        $this->assertSame(2, $this->cancellations);
        $this->reconcile($scale, $fixture);
        $this->assertSame('0.00400000', $position->fresh()->contracts);
        $postsBeforeSync = $this->posts;
        $result = $service->sync((int) $position->id, (int) $fixture[0]->id);
        $this->assertSame('armed', $result['status']);
        $this->assertSame($postsBeforeSync + 2, $this->posts);
        $active = \App\Models\BotManualCoinProtectionOrder::query()->where('status', 'live')->get();
        $this->assertCount(2, $active);
        foreach ($active as $order) {
            $execution = BotManualCoinDemoExecution::query()->where('attempt_id', $order->attempt_id)->firstOrFail();
            $this->assertSame('0.00400000', $execution->requested_quantity);
            $this->assertSame(2, $order->generation);
        }
    }

    public function test_uncertain_protection_cancellation_never_retries_or_replaces_native_orders(): void
    {
        [$open, $fixture] = $this->prepared('open_long', null, null, 'bybit');
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $service = app(\App\Services\TradingBots\BotManualCoinProtectionService::class);
        $service->configure($position, (int) $fixture[0]->id, '45000', '55000', true);
        $this->cancelTimeout = true;
        $this->assertSame('cancellation_pending', $service->disable($position, (int) $fixture[0]->id, true)['status']);
        $this->assertSame(2, $this->cancellations);
        $this->assertSame('cancellation_pending', $service->sync((int) $position->id, (int) $fixture[0]->id)['status']);
        $this->assertSame(2, $this->cancellations);
        $this->assertSame(3, $this->posts);
        $this->assertNull($position->fresh()->price_exit);
    }

    public function test_exact_eight_decimal_fees_survive_database_hydration_and_reconciliation(): void
    {
        [$open, $fixture] = $this->prepared();
        $this->next = ['fee' => '0.00000001'];
        $this->execute($open, $fixture);
        $position = BotPosition::query()->findOrFail($this->reconcile($open, $fixture)['position_id']);
        $this->assertSame('-0.00000001', $position->pnl);
        $this->assertSame(0, $this->reconcile($open, $fixture)['new_fills_booked']);
        $this->assertSame('0.00000001', DB::table('bot_manual_coin_position_accounts')->where('position_id', $position->id)->value('fees_usdt'));
    }
}

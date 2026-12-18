<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\Exchange;
use App\Services\Exchanges\Bybit\Adapters\BybitFuturesAdapter;
use App\Services\Exchanges\Bybit\Adapters\BybitSpotAdapter;
use App\Services\Exchanges\Bybit\BybitFuturesDriver;
use App\Services\Exchanges\Bybit\BybitSpotDriver;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\Exchanges\ExchangeRegistry;
use App\Services\Exchanges\ExchangeSettingsService;
use App\Services\TradingBots\BotActivityDetailService;
use App\Services\TradingBots\BotActivityLogService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotSlTpService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotOrderExecutionServiceTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_open_flow_stores_local_position_side_in_lowercase(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'leverage' => 10,
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => 0],
        ]);
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('50000');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);
        $clientOrderId = null;
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->with(Mockery::any(), Mockery::on(function (array $order) use (&$clientOrderId): bool {
                $clientOrderId = (string) ($order['client_order_id'] ?? '');

                return true;
            }))
            ->andReturn([
            'ok' => true,
            'data' => ['avgPrice' => '50000'],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $position = BotPosition::query()->sole();
        $bot->refresh();

        $this->assertSame('success', $result['status']);
        $this->assertSame('buy', $position->side);
        $this->assertSame('long', $position->type);
        $openHistory = BotHistory::query()->where('name', 'open_success')->sole();
        $this->assertEqualsWithDelta(1000, (float) $openHistory->amount, 0.00000001);
        $displayHistory = app(BotActivityLogService::class)->recentForBot($bot)->firstWhere('name', 'open_success');
        $amounts = (new BotActivityDetailService())->resultFor($displayHistory)['amounts'];
        $this->assertSame('100.00 USDT', $amounts['Requested margin']);
        $this->assertSame('1,000.00 USDT', $amounts['Recorded opening amount']);
        $this->assertArrayNotHasKey('Executed notional', $amounts);
        $this->assertSame(Bot::POSITION_SYNC_READY, $bot->position_sync_state);
        $this->assertNull($bot->inherited_position_type);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{1,32}$/', $clientOrderId);
    }

    public function test_manual_open_rejects_short_position_for_spot_bot(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['leverage' => 1]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $result = (new BotOrderExecutionService($manager, app(BotSettingsService::class)))
            ->executeManualOpen($bot, 'short');

        $this->assertSame('failed', $result['status']);
        $this->assertSame('Spot bots can only open long positions.', $result['message']);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_open_flow_blocks_reopen_during_five_second_cooldown(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_closed' => now(),
            'bot_opened' => null,
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'sell',
            'position_type' => 'short',
        ]);

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString('Cooldown active after close', $result['message']);
    }

    public function test_open_flow_blocks_new_orders_when_the_api_key_no_longer_allows_the_bot_symbol(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'allowed_symbols' => 'ETHUSDT',
        ]);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_closed' => now()->subMinute(),
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $this->assertSame('failed', $result['status']);
        $this->assertSame(
            'This symbol is no longer enabled for the selected Exchange API key. New orders are blocked until the symbol is allowed again.',
            $result['message']
        );
        $this->assertDatabaseHas('bot_histories', [
            'bot_id' => $bot->id,
            'name' => 'open_failed',
            'description' => 'This symbol is no longer enabled for the selected Exchange API key. New orders are blocked until the symbol is allowed again.',
        ]);
        $this->assertDatabaseCount('bot_positions', 0);
    }

    public function test_futures_short_open_flow_sets_leverage_and_places_sell_order(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'description' => 'Binance USD-M Futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'leverage' => 10,
            'bot_closed' => now()->subMinute(),
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => 0],
        ]);
        $adapter->shouldReceive('changeLeverage')
            ->once()
            ->withArgs(fn ($passedAccount, string $symbol, int $leverage) => $passedAccount->is($account)
                && $symbol === 'BTCUSDT'
                && $leverage === 10)
            ->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('50000');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->withArgs(function ($passedAccount, array $order) use ($account) {
                return $passedAccount->is($account)
                    && $order['symbol'] === 'BTCUSDT'
                    && $order['side'] === 'SELL'
                    && $order['quantity'] === '0.02'
                    && $order['reduce_only'] === false;
            })
            ->andReturn([
                'ok' => true,
                'data' => ['avgPrice' => '50000'],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'sell',
            'position_type' => 'short',
        ]);

        $position = BotPosition::query()->sole();

        $this->assertSame('success', $result['status']);
        $this->assertSame('sell', $position->side);
        $this->assertSame('short', $position->type);
        $this->assertSame('0.02000000', $position->contracts);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('registeredExchangeDriverProvider')]
    public function test_every_registered_exchange_retries_tracked_protection_cleanup_before_a_new_open(
        string $driver,
        string $vendor,
        string $marketType
    ): void {
        $exchange = $this->createExchange([
            'name' => strtoupper($vendor) . ' ' . ucfirst($marketType),
            'driver' => $driver,
            'vendor' => $vendor,
            'market_type' => $marketType,
            'description' => 'Shared pre-open protection cleanup test',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $isSpot = $marketType === Exchange::MARKET_TYPE_SPOT;
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => $isSpot ? 100 : 1000,
            'leverage' => $isSpot ? 1 : 10,
            'bot_closed' => now()->subMinute(),
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => [
                'positionAmt' => 0,
                'quoteAsset' => 'USDT',
                'quoteAmount' => 1000,
            ],
        ]);
        if ($isSpot) {
            $adapter->shouldNotReceive('changeLeverage');
        } else {
            $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        }
        $adapter->shouldReceive('latestPrice')->once()->andReturn('100');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'status' => 'fulfilled',
            'data' => ['status' => 'FILLED', 'executedQty' => $isSpot ? '1' : '10', 'avgPrice' => '100'],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('driverForExchangeName')->zeroOrMoreTimes()->andReturn($adapter);
        $manager->shouldReceive('forAccount')->zeroOrMoreTimes()->andReturn($adapter);

        $slTpService = Mockery::mock(BotSlTpService::class);
        $slTpService->shouldReceive('retryTrackedProtectionCleanup')
            ->once()
            ->with(Mockery::on(fn ($candidate): bool => (int) $candidate->id === (int) $bot->id))
            ->andReturn(['ok' => true, 'status' => 'fulfilled']);
        $slTpService->shouldReceive('hasEffectiveConfiguration')->once()->andReturnFalse();

        $exchangeSettings = Mockery::mock(ExchangeSettingsService::class);
        $exchangeSettings->shouldReceive('canExecuteInMode')
            ->once()
            ->with(
                Mockery::on(fn ($candidate): bool => (int) $candidate->getKey() === (int) $account->getKey()),
                ExchangeSettingsService::MODE_TESTNET
            )
            ->andReturnTrue();

        $result = (new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            slTpService: $slTpService,
            exchangeSettings: $exchangeSettings
        ))->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $this->assertSame('success', $result['status'], $driver);
        $this->assertDatabaseCount('bot_positions', 1);
    }

    public function test_open_stops_before_exchange_configuration_when_tracked_protection_cleanup_fails(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'leverage' => 10,
            'bot_closed' => now()->subMinute(),
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => 0],
        ]);
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldNotReceive('latestPrice');
        $adapter->shouldNotReceive('placeMarketOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('driverForExchangeName')->zeroOrMoreTimes()->andReturn($adapter);
        $manager->shouldReceive('forAccount')->zeroOrMoreTimes()->andReturn($adapter);

        $slTpService = Mockery::mock(BotSlTpService::class);
        $slTpService->shouldReceive('retryTrackedProtectionCleanup')->once()->andReturn([
            'ok' => false,
            'status' => 'failed',
            'message' => 'Live exchange did not confirm cancellation of Algo order 9101.',
        ]);

        $result = (new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            slTpService: $slTpService
        ))->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('did not confirm cancellation', $result['message']);
        $this->assertDatabaseHas('bot_histories', [
            'bot_id' => $bot->id,
            'name' => 'open_failed',
            'description' => $result['message'],
        ]);
        $this->assertDatabaseCount('bot_positions', 0);
    }

    public function test_bybit_futures_open_flow_uses_registered_driver_and_normalized_order_response(): void
    {
        $history = [];
        $exchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => Exchange::DRIVER_BYBIT_FUTURES,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'description' => 'Bybit USDT Perpetual',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Primary Bybit',
            'key' => 'bybit-key-1234567',
            'secret' => 'bybit-secret-12345',
        ]);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'leverage' => 10,
            'bot_closed' => now()->subMinute(),
        ]);

        $manager = $this->bybitExchangeManager([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => ['list' => []],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 3,
                    'marginMode' => 'ISOLATED_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => ['list' => [['symbol' => 'BTCUSDT', 'lastPrice' => '50000']]],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [[
                        'symbol' => 'BTCUSDT',
                        'status' => 'Trading',
                        'quoteCoin' => 'USDT',
                        'lotSizeFilter' => [
                            'minOrderQty' => '0.001',
                            'maxMktOrderQty' => '1000',
                            'qtyStep' => '0.001',
                            'minNotionalValue' => '5',
                        ],
                    ]],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'unifiedMarginStatus' => 3,
                    'marginMode' => 'ISOLATED_MARGIN',
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'orderId' => 'bybit-open-1',
                    'orderLinkId' => 'bot-open-client-1',
                ],
            ]),
        ], $history);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $this->assertSame('success', $result['status'], $result['message'] ?? 'Bybit open flow failed.');
        $position = BotPosition::query()->sole();

        $this->assertSame('buy', $position->side);
        $this->assertSame('long', $position->type);
        $this->assertSame('0.02000000', $position->contracts);
        $this->assertSame('bybit-open-1', $position->opening_data['data']['orderId']);
        $this->assertSame('bot-open-client-1', $position->opening_data['data']['clientOrderId']);
        $this->assertSame('/v5/position/list', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/v5/account/info', $history[1]['request']->getUri()->getPath());
        $this->assertSame('/v5/position/set-leverage', $history[2]['request']->getUri()->getPath());
        $this->assertSame('/v5/market/tickers', $history[3]['request']->getUri()->getPath());
        $this->assertSame('/v5/market/instruments-info', $history[4]['request']->getUri()->getPath());
        $this->assertSame('/v5/account/info', $history[5]['request']->getUri()->getPath());
        $this->assertSame('/v5/order/create', $history[6]['request']->getUri()->getPath());
    }

    public function test_bybit_spot_open_flow_uses_registered_driver_without_leverage_and_sends_base_quantity_order(): void
    {
        $history = [];
        $exchange = $this->createExchange([
            'name' => 'Bybit Spot',
            'driver' => Exchange::DRIVER_BYBIT_SPOT,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
            'description' => 'Bybit Spot Trading',
        ]);
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Primary Bybit Spot',
            'key' => 'bybit-key-1234567',
            'secret' => 'bybit-secret-12345',
        ]);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'ETHUSDT',
            'order_size' => 100,
            'leverage' => 1,
            'bot_closed' => now()->subMinute(),
        ]);

        $manager = $this->bybitSpotExchangeManager([
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [[
                        'accountType' => 'UNIFIED',
                        'coin' => [
                            ['coin' => 'ETH', 'walletBalance' => '0', 'locked' => '0'],
                            ['coin' => 'USDT', 'walletBalance' => '250', 'locked' => '0'],
                        ],
                    ]],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => ['list' => [['symbol' => 'ETHUSDT', 'lastPrice' => '2500']]],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'list' => [[
                        'symbol' => 'ETHUSDT',
                        'status' => 'Trading',
                        'quoteCoin' => 'USDT',
                        'lotSizeFilter' => [
                            'minOrderQty' => '0.001',
                            'maxMktOrderQty' => '1000',
                            'basePrecision' => '0.001',
                            'minOrderAmt' => '5',
                        ],
                    ]],
                ],
            ]),
            $this->jsonResponse([
                'retCode' => 0,
                'retMsg' => 'OK',
                'result' => [
                    'orderId' => 'bybit-spot-open-1',
                    'orderLinkId' => 'bot-open-client-1',
                ],
            ]),
        ], $history);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $position = BotPosition::query()->sole();

        $this->assertSame('success', $result['status']);
        $this->assertSame('buy', $position->side);
        $this->assertSame('long', $position->type);
        $this->assertSame('0.04000000', $position->contracts);
        $this->assertSame('bybit-spot-open-1', $position->opening_data['data']['orderId']);
        $this->assertSame('/v5/account/wallet-balance', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/v5/market/tickers', $history[1]['request']->getUri()->getPath());
        $this->assertSame('/v5/market/instruments-info', $history[2]['request']->getUri()->getPath());
        $this->assertSame('/v5/order/create', $history[3]['request']->getUri()->getPath());
        $this->assertSame('spot', $this->requestJson($history[3])['category']);
        $this->assertSame('baseCoin', $this->requestJson($history[3])['marketUnit']);
    }

    public function test_spot_open_flow_fails_before_order_when_quote_balance_is_below_order_size(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bitget Spot',
            'driver' => Exchange::DRIVER_BITGET_SPOT,
            'vendor' => Exchange::VENDOR_BITGET,
            'market_type' => Exchange::MARKET_TYPE_SPOT,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Primary Bitget Spot',
        ]);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 100,
            'leverage' => 1,
            'bot_closed' => now()->subMinute(),
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => [
                'positionAmt' => 0,
                'quoteAsset' => 'USDT',
                'quoteAmount' => 0,
            ],
        ]);
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldNotReceive('latestPrice');
        $adapter->shouldNotReceive('symbolInfo');
        $adapter->shouldNotReceive('placeMarketOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('Insufficient USDT balance', $result['message']);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_reversal_close_flow_auto_opens_opposite_side(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_type' => 'reversal',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->times(2)->andReturn(
            ['data' => ['positionAmt' => 0.1]],
            ['data' => ['positionAmt' => 0]]
        );
        $adapter->shouldReceive('symbolInfo')->times(2)->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->times(2)->andReturn(
            ['ok' => true, 'data' => ['avgPrice' => '50500']],
            ['ok' => true, 'data' => ['avgPrice' => '49000']]
        );
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('49000');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'close',
            'side' => 'sell',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
        ]);

        $position->refresh();
        $bot->refresh();

        $this->assertSame('success', $result['status']);
        $this->assertSame('Closed the position and opened the reversal trade successfully.', $result['message']);
        $this->assertNull($position->price_exit);
        $this->assertSame(BotPosition::CLOSE_STATUS_PENDING_SYNC, $position->close_status);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $position->close_source);
        $this->assertSame(2, BotPosition::query()->count());
        $newPosition = BotPosition::query()->latest('id')->first();
        $this->assertNotNull($newPosition);
        $this->assertSame('short', $newPosition->type);
        $this->assertNull($newPosition->price_exit);
        $this->assertNotNull($bot->bot_opened);
        $this->assertNull($bot->bot_closed);
    }

    public function test_reversal_close_only_flow_closes_and_stays_flat(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_type' => 'reversal',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn(
            ['data' => ['positionAmt' => 0.1]]
        );
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn(
            ['ok' => true, 'data' => ['avgPrice' => '50500']]
        );
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldNotReceive('latestPrice');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'close_only',
            'side' => 'sell',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
        ]);

        $position->refresh();
        $bot->refresh();

        $this->assertSame('success', $result['status']);
        $this->assertSame('Closed position successfully.', $result['message']);
        $this->assertNull($position->price_exit);
        $this->assertSame(BotPosition::CLOSE_STATUS_PENDING_SYNC, $position->close_status);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $position->close_source);
        $this->assertSame(1, BotPosition::query()->count());
        $this->assertNull($bot->activePosition()->first());
        $this->assertNull($bot->bot_opened);
        $this->assertNotNull($bot->bot_closed);
    }

    public function test_spot_open_flow_uses_fill_data_for_entry_price_and_net_contracts(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 100,
            'leverage' => 1,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => 0, 'baseAmount' => 0],
        ]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('100');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => [
                'executedQty' => '1.00000000',
                'cummulativeQuoteQty' => '100.00000000',
                'fills' => [
                    [
                        'price' => '100.00000000',
                        'qty' => '1.00000000',
                        'commission' => '0.00100000',
                        'commissionAsset' => 'BTC',
                    ],
                ],
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $position = BotPosition::query()->sole();

        $this->assertSame('success', $result['status']);
        $this->assertEqualsWithDelta(0.999, (float) $position->contracts, 0.00000001);
        $this->assertEqualsWithDelta(100.1001001, (float) $position->price_entry, 0.0000001);
        $openHistory = BotHistory::query()->where('name', 'open_success')->sole();
        $this->assertEqualsWithDelta(100, (float) $openHistory->amount, 0.00000001);
        $this->assertSame('100.00 USDT', (new BotActivityDetailService())->resultFor($openHistory)['amounts']['Executed notional']);
    }

    public function test_adaptive_spot_open_requires_exchange_balance_to_be_flat(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 100,
            'leverage' => 1,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => 0.01, 'baseAmount' => 0.01],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [[
                'filterType' => 'MARKET_LOT_SIZE',
                'minQty' => '0.00001',
                'maxQty' => '1000',
                'stepSize' => '0.00001',
            ]],
        ]);
        $adapter->shouldNotReceive('placeMarketOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $result = (new BotOrderExecutionService($manager, app(BotSettingsService::class)))->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'expected_previous_position' => 'flat',
        ]);

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString('already has an open position', $result['message']);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_adaptive_close_rejects_opposite_exchange_direction_without_order(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['symbol' => 'BTCUSDT']);
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.1,
            'pnl' => 0,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => -0.1],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn(['filters' => []]);
        $adapter->shouldNotReceive('placeMarketOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $result = (new BotOrderExecutionService($manager, app(BotSettingsService::class)))->execute($bot, (object) [
            'action' => 'close_only',
            'side' => 'sell',
            'position_type' => 'long',
            'expected_previous_position' => 'long',
        ]);

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString('no longer matches', $result['message']);
        $this->assertNull(BotPosition::query()->sole()->price_exit);
    }

    public function test_spot_open_flow_ignores_unsellable_dust_and_allows_new_entry(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 100,
            'leverage' => 1,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => [
                'positionAmt' => 0.00000967,
                'baseAmount' => 0.00000967,
            ],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.00001000',
                    'maxQty' => '1000',
                    'stepSize' => '0.00001000',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('100');
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => [
                'executedQty' => '1.00000000',
                'cummulativeQuoteQty' => '100.00000000',
                'fills' => [
                    [
                        'price' => '100.00000000',
                        'qty' => '1.00000000',
                        'commission' => '0.00100000',
                        'commissionAsset' => 'BTC',
                    ],
                ],
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame(1, BotPosition::query()->count());
    }

    public function test_spot_open_flow_ignores_minimum_notional_dust_and_allows_new_entry(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 100,
            'leverage' => 1,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);

        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => [
                'positionAmt' => 0.00001088,
                'baseAmount' => 0.00001088,
            ],
        ]);

        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.00001000',
                    'maxQty' => '1000',
                    'stepSize' => '0.00001000',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);

        $adapter->shouldReceive('latestPrice')
            ->once()
            ->andReturn('100');

        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->andReturn([
                'ok' => true,
                'data' => [
                    'executedQty' => '1.00000000',
                    'cummulativeQuoteQty' => '100.00000000',
                    'fills' => [[
                        'price' => '100.00000000',
                        'qty' => '1.00000000',
                        'commission' => '0.00100000',
                        'commissionAsset' => 'BTC',
                    ]],
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $result = (new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class)
        ))->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertSame(1, BotPosition::query()->count());
    }

    public function test_reconcile_locally_closed_position_clears_stale_pnl_when_exchange_already_closed_it(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 123.45,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => [
                'positionAmt' => 0,
                'status' => 'liquidated by exchange',
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'close',
            'side' => 'sell',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
        ]);

        $position->refresh();

        $this->assertSame('ignored', $result['status']);
        $this->assertSame(BotPosition::CLOSE_SOURCE_EXCHANGE_LIQUIDATED, $position->close_source);
        $this->assertSame('0.00000000', $position->pnl);
        $this->assertNull($position->price_exit);
    }

    public function test_authoritative_reconciliation_closes_stale_local_position_without_submitting_close_order(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_READY,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 25,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $flatResponse = [
            'ok' => true,
            'data' => [
                'positionAmt' => 0,
                'markPrice' => '51000',
            ],
        ];

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')
            ->twice()
            ->withArgs(function ($apiKey, string $symbol) use ($account): bool {
                return (int) $apiKey->id === (int) $account->id
                    && $symbol === 'BTCUSDT';
            })
            ->andReturn($flatResponse);

        $adapter->shouldNotReceive('placeMarketOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->atLeast()
            ->once()
            ->andReturn($adapter);

        $service = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class)
        );

        $result = $service->reconcileAuthoritativeOpenPosition($bot);

        $position->refresh();
        $bot->refresh();

        $this->assertSame('reconciled_closed', $result['status']);
        $this->assertSame((int) $position->id, $result['position_id']);
        $this->assertSame(
            BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED,
            $position->close_source
        );
        $this->assertNull($position->price_exit);
        $this->assertSame('0.00000000', $position->pnl);
        $this->assertNull($bot->bot_opened);
        $this->assertFalse($bot->activePosition()->exists());
    }

    public function test_open_flow_fails_fast_when_exchange_position_lookup_fails(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 25,
            'leverage' => 1,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => false,
            'message' => 'cURL error 7: Failed to connect to demo-api.binance.com port 443 after 66 ms: Couldn\'t connect to server',
            'data' => [],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $this->assertSame('failed', $result['status']);
        $this->assertStringStartsWith('Unable to check Binance position for BTCUSDT.', $result['message']);
        $this->assertStringContainsString('cURL error 7', $result['message']);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_close_flow_does_not_reconcile_local_position_when_exchange_lookup_fails(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 12.34,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => false,
            'message' => 'cURL error 7: Failed to connect to demo-api.binance.com port 443 after 66 ms: Couldn\'t connect to server',
            'data' => [],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'close',
            'side' => 'sell',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
        ]);

        $position->refresh();

        $this->assertSame('failed', $result['status']);
        $this->assertStringStartsWith('Unable to check Binance position for BTCUSDT.', $result['message']);
        $this->assertNull($position->close_source);
        $this->assertSame('12.34000000', $position->pnl);
        $this->assertNull($position->closing_data);
    }

    public function test_manual_spot_close_sells_full_available_balance_and_records_fill_based_pnl(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
            'total_trades' => 1,
            'leverage' => 1,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 76000,
            'price_exit' => null,
            'contracts' => 0.00251,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => [
                'positionAmt' => 0.00251,
                'baseAmount' => 0.00251,
                'baseAsset' => 'BTC',
                'quoteAsset' => 'USDT',
            ],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.00001',
                    'maxQty' => '1000',
                    'stepSize' => '0.00001',
                ],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->withArgs(function ($passedAccount, $order) use ($account) {
                return $passedAccount->is($account)
                    && $order['symbol'] === 'BTCUSDT'
                    && $order['side'] === 'SELL'
                    && $order['quantity'] === '0.00251';
            })
            ->andReturn([
                'ok' => true,
                'status' => 'fulfilled',
                'data' => [
                    'symbol' => 'BTCUSDT',
                    'orderId' => 62943989753,
                    'clientOrderId' => 'psl21788837966mcDEUbtQ',
                    'status' => 'FILLED',
                    'executedQty' => '0.00251000',
                    'cummulativeQuoteQty' => '197.83611670',
                    'fills' => [
                        [
                            'price' => '78819.17000000',
                            'qty' => '0.00251000',
                            'commission' => '0.19783612',
                            'commissionAsset' => 'USDT',
                        ],
                    ],
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->executeManualClose($bot);

        $position->refresh();
        $bot->refresh();
        $history = BotHistory::query()
            ->where('bot_position_id', $position->id)
            ->where('name', 'manual_close_success')
            ->latest('id')
            ->firstOrFail();
        $activityResult = (new BotActivityDetailService())->resultFor($history);

        $this->assertSame('success', $result['status']);
        $this->assertEqualsWithDelta(78819.17, (float) $position->price_exit, 0.00000001);
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $position->close_status);
        $this->assertEqualsWithDelta(6.87828058, (float) $position->pnl, 0.00000001);
        $this->assertEqualsWithDelta(6.87828058, (float) $history->pnl, 0.00000001);
        $this->assertSame('Closed', $activityResult['label']);
        $this->assertSame('6.88 USDT', $activityResult['amounts']['Realized P&L']);
        $this->assertSame('text-success', $activityResult['tone']);
        $this->assertTrue($position->is_manual_close);
        $this->assertSame(BotPosition::CLOSE_SOURCE_MANUAL_UI, $position->close_source);
        $this->assertEqualsWithDelta(6.87828058, (float) $bot->cumulative_pnl, 0.00000001);
        $this->assertSame(1, $bot->total_wins);
        $this->assertNull($bot->bot_opened);
        $this->assertNotNull($bot->bot_closed);
    }

    public function test_manual_futures_close_records_exchange_realized_pnl_immediately(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
            'total_trades' => 1,
            'cumulative_pnl' => 0,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'contracts' => 0.01,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => 0.01],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [[
                'filterType' => 'MARKET_LOT_SIZE',
                'minQty' => '0.001',
                'maxQty' => '1000',
                'stepSize' => '0.001',
            ]],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'status' => 'fulfilled',
            'data' => [
                'status' => 'FILLED',
                'orderId' => 'futures-close-order',
                'clientOrderId' => 'futures-close-client',
            ],
        ]);
        $adapter->shouldReceive('closeOrderDetails')->once()->andReturn([
            'ok' => true,
            'status' => 'success',
            'data' => [
                'price_exit' => 51000,
                'net_pnl' => 9.5,
                'closing_pnl' => 10,
                'fee_total' => 0.5,
                'fee_asset' => 'USDT',
                'exchange_order_id' => 'futures-close-order',
                'client_order_id' => 'futures-close-client',
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $slTpService = Mockery::mock(BotSlTpService::class);
        $slTpService->shouldReceive('disarmOneTimeTargetPrice')->once()->andReturnFalse();
        $slTpService->shouldReceive('cancelSlTpOrders')
            ->once()
            ->with(
                Mockery::on(fn ($candidate) => (int) $candidate->id === (int) $bot->id),
                Mockery::on(function ($candidate) use ($position): bool {
                    $closedPosition = $candidate?->fresh();

                    return (int) $candidate?->id === (int) $position->id
                        && $closedPosition?->close_status === BotPosition::CLOSE_STATUS_SYNCED
                        && (float) $closedPosition?->price_exit === 51000.0;
                })
            )
            ->andReturn(['ok' => true, 'status' => 'fulfilled']);

        $result = (new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            slTpService: $slTpService
        ))
            ->executeManualClose($bot);

        $position->refresh();
        $history = BotHistory::query()
            ->where('bot_position_id', $position->id)
            ->where('name', 'manual_close_success')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('success', $result['status']);
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $position->close_status);
        $this->assertEqualsWithDelta(9.5, (float) $position->pnl, 0.00000001);
        $this->assertEqualsWithDelta(9.5, (float) $history->pnl, 0.00000001);
        $this->assertSame('9.50 USDT', (new BotActivityDetailService())->resultFor($history)['amounts']['Realized P&L']);
    }

    public function test_manual_spot_close_ignores_remaining_dust_when_position_is_already_closed(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_opened' => null,
            'bot_closed' => now(),
            'leverage' => 1,
        ]);

        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 76000,
            'price_exit' => null,
            'contracts' => 0.00125,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => ['status' => 'FILLED'],
            'is_manual_close' => true,
            'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => [
                'positionAmt' => 0.00000967,
                'baseAmount' => 0.00000967,
                'baseAsset' => 'BTC',
                'quoteAsset' => 'USDT',
            ],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.00001000',
                    'maxQty' => '1000',
                    'stepSize' => '0.00001000',
                ],
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->executeManualClose($bot);

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString('already closed', $result['message']);
        $this->assertStringContainsString('0.00000967', $result['message']);
    }

    public function test_manual_spot_close_does_not_submit_order_when_balance_is_below_minimum_notional(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
            'bot_closed' => null,
            'total_trades' => 1,
            'leverage' => 1,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 76000,
            'price_exit' => null,
            'contracts' => 0.00001088,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);

        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => [
                'positionAmt' => 0.00001088,
                'baseAmount' => 0.00001088,
                'baseAsset' => 'BTC',
                'quoteAsset' => 'USDT',
            ],
        ]);

        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.00001000',
                    'maxQty' => '1000',
                    'stepSize' => '0.00001000',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);

        $adapter->shouldReceive('latestPrice')
            ->once()
            ->andReturn('100');

        $adapter->shouldNotReceive('placeMarketOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $result = (new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class)
        ))->executeManualClose($bot);

        $position->refresh();

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('minimum size', $result['message']);
        $this->assertNull($position->price_exit);
        $this->assertNull($position->close_source);
    }

    public function test_close_flow_clears_inherited_open_state_when_exchange_is_already_flat(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => 0],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'close',
            'side' => 'sell',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
        ]);

        $bot->refresh();

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString('ready for the next entry signal', $result['message']);
        $this->assertNull($bot->bot_opened);
        $this->assertNotNull($bot->bot_closed);
        $this->assertSame(Bot::POSITION_SYNC_READY, $bot->position_sync_state);
        $this->assertNull($bot->inherited_position_type);
    }

    public function test_reversal_close_flow_does_not_open_opposite_trade_for_inherited_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_type' => 'reversal',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => 0.1],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['avgPrice' => '50000'],
        ]);
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldNotReceive('latestPrice');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'close',
            'side' => 'sell',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
        ]);

        $bot->refresh();

        $this->assertSame('success', $result['status']);
        $this->assertSame('Closed position successfully.', $result['message']);
        $this->assertSame(0, BotPosition::query()->count());
        $this->assertSame(0, $bot->total_trades);
        $this->assertNull($bot->bot_opened);
        $this->assertNotNull($bot->bot_closed);
        $this->assertSame(Bot::POSITION_SYNC_READY, $bot->position_sync_state);
        $this->assertNull($bot->inherited_position_type);
    }

    public function test_reverse_flow_does_not_open_opposite_trade_for_inherited_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'bot_type' => 'reversal',
            'bot_opened' => now(),
            'position_sync_state' => Bot::POSITION_SYNC_AWAITING_FLAT,
            'inherited_position_type' => 'long',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'data' => ['positionAmt' => 0.1],
        ]);
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['avgPrice' => '50000'],
        ]);
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldNotReceive('latestPrice');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'reverse',
            'side' => 'sell',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
        ]);

        $bot->refresh();

        $this->assertSame('success', $result['status']);
        $this->assertSame('Closed position successfully.', $result['message']);
        $this->assertSame(0, BotPosition::query()->count());
        $this->assertSame(0, $bot->total_trades);
        $this->assertNull($bot->bot_opened);
        $this->assertNotNull($bot->bot_closed);
        $this->assertSame(Bot::POSITION_SYNC_READY, $bot->position_sync_state);
        $this->assertNull($bot->inherited_position_type);
    }

    public function test_open_flow_is_serialized_per_bot_by_execution_lock(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'leverage' => 10,
        ]);

        $lock = Cache::lock('bot_execution_' . $bot->id, 60);
        $this->assertTrue($lock->get());

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $lock->release();

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString('Another order is already being processed', $result['message']);
        $this->assertSame(0, BotPosition::query()->count());
    }

    public function test_open_flow_does_not_open_or_reconcile_when_second_position_check_shows_open_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'leverage' => 10,
            'bot_opened' => now(),
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->times(2)->andReturn(
            ['data' => ['positionAmt' => 0]],
            ['data' => ['positionAmt' => 0.1]]
        );
        $adapter->shouldNotReceive('placeMarketOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $position->refresh();

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString('already has an open position', $result['message']);
        $this->assertNull($position->close_source);
        $this->assertNull($position->price_exit);
        $this->assertSame(1, BotPosition::query()->count());
    }

    public function test_open_flow_reconciles_and_opens_only_after_second_position_check_confirms_flat(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 1000,
            'leverage' => 10,
            'bot_opened' => now(),
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 50000,
            'price_exit' => null,
            'contracts' => 0.1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->times(2)->andReturn(
            ['data' => ['positionAmt' => 0]],
            ['data' => ['positionAmt' => 0]]
        );
        $adapter->shouldReceive('changeLeverage')->once()->andReturn(['ok' => true]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('50000');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                [
                    'filterType' => 'MARKET_LOT_SIZE',
                    'minQty' => '0.001',
                    'maxQty' => '1000',
                    'stepSize' => '0.001',
                ],
                [
                    'filterType' => 'MIN_NOTIONAL',
                    'notional' => '5',
                ],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['avgPrice' => '50000'],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
        ]);

        $position->refresh();

        $this->assertSame('success', $result['status']);
        $this->assertSame(BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED, $position->close_source);
        $this->assertSame(2, BotPosition::query()->count());
        $this->assertNotNull($bot->refresh()->bot_opened);
    }

    public function test_scale_in_transient_flat_recheck_preserves_local_position_when_exchange_is_open(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-transient-flat-recheck-open',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);

        $adapter->shouldReceive('position')
            ->twice()
            ->andReturn(
                [
                    'ok' => true,
                    'data' => [
                        'positionAmt' => '0',
                    ],
                ],
                [
                    'ok' => true,
                    'data' => [
                        'positionAmt' => '-25',
                        'entryPrice' => '20',
                    ],
                ]
            );

        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldNotReceive('latestPrice');
        $adapter->shouldNotReceive('symbolInfo');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->atLeast()
            ->once()
            ->andReturn($adapter);

        $service = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class)
        );

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ]);

        $position->refresh();

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString(
            'direction no longer matches',
            $result['message']
        );
        $this->assertNull($position->close_source);
        $this->assertNull($position->price_exit);
        $this->assertTrue(
            BotPosition::query()
                ->whereKey($position->id)
                ->whereNull('price_exit')
                ->whereNull('close_source')
                ->exists()
        );
    }

    public function test_scale_in_reconciles_stale_local_position_only_after_second_flat_confirmation(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);

        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
            'bot_opened' => now(),
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 15,
            'opening_data' => ['status' => 'open'],
        ]);

        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-confirmed-flat-recheck',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        $flatResponse = [
            'ok' => true,
            'data' => [
                'positionAmt' => '0',
            ],
        ];

        $adapter = Mockery::mock(ExchangeAdapter::class);

        $adapter->shouldReceive('position')
            ->twice()
            ->andReturn($flatResponse);

        $adapter->shouldNotReceive('placeMarketOrder');
        $adapter->shouldNotReceive('latestPrice');
        $adapter->shouldNotReceive('symbolInfo');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->atLeast()
            ->once()
            ->andReturn($adapter);

        $service = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class)
        );

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ]);

        $position->refresh();
        $bot->refresh();

        $this->assertSame('ignored', $result['status']);
        $this->assertStringContainsString(
            'confirmed flat',
            $result['message']
        );
        $this->assertSame(
            BotPosition::CLOSE_SOURCE_EXCHANGE_AUTO_CLOSED,
            $position->close_source
        );
        $this->assertNull($position->price_exit);
        $this->assertSame('0.00000000', $position->pnl);
        $this->assertNull($bot->bot_opened);
        $this->assertFalse($bot->activePosition()->exists());
    }

    public function test_same_direction_tradingview_open_scales_in_and_updates_the_existing_position(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'sell',
            'type' => 'short',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);
        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-order-service-1',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'sell',
            'position_type' => 'short',
            'status' => 'processing',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->twice()->andReturn(
            ['ok' => true, 'data' => ['positionAmt' => '-25', 'entryPrice' => '20']],
            ['ok' => true, 'data' => ['positionAmt' => '-35.526', 'entryPrice' => '19.7037']]
        );
        $adapter->shouldReceive('latestPrice')->once()->andReturn('19');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->with(Mockery::any(), Mockery::on(function (array $order): bool {
                return $order['side'] === 'SELL'
                    && $order['quantity'] === '10.526'
                    && $order['reduce_only'] === false
                    && $order['configure_position'] === false
                    && str_contains((string) $order['client_order_id'], 'si');
            }))
            ->andReturn(['ok' => true, 'data' => ['executedQty' => '10.526', 'avgPrice' => '19']]);
        $adapter->shouldReceive('queryOrder')->once()->andReturn([
            'ok' => true,
            'data' => [
                'status' => 'FILLED',
                'executedQty' => '10.526',
                'avgPrice' => '19',
                'orderId' => 'scale-order-1',
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $result = (new BotOrderExecutionService($manager, app(BotSettingsService::class)))->execute($bot, (object) [
            'action' => 'open',
            'side' => 'sell',
            'position_type' => 'short',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ]);

        $position->refresh();
        $history = \App\Models\BotHistory::query()->where('name', 'scale_in_success')->sole();

        $this->assertSame('success', $result['status']);
        $this->assertSame(1, BotPosition::query()->count());
        $this->assertSame('35.52600000', $position->contracts);
        $this->assertSame('19.70370000', $position->price_entry);
        $this->assertSame(20.0, (float) data_get($position->opening_data, 'scale_in_margin_total'));
        $this->assertCount(1, data_get($position->opening_data, 'scale_ins'));
        $this->assertSame('20.00000000', $history->amount);
        $this->assertSame('70.00000000', $history->margin_after);
    }

    public function test_manual_scale_in_ignores_legacy_count_limit_and_request_reference_is_idempotent(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 5,
            'max_scale_ins' => 1,
            'max_position_margin' => 110,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 30,
            'pnl' => 0,
            'opening_data' => [
                'status' => 'open',
                'scale_in_margin_total' => 10,
                'scale_ins' => [['created_at' => now()->subHour()->toIso8601String()]],
            ],
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->twice()->andReturn(
            ['ok' => true, 'data' => ['positionAmt' => '30', 'entryPrice' => '20']],
            ['ok' => true, 'data' => ['positionAmt' => '45', 'entryPrice' => '20']]
        );
        $adapter->shouldReceive('latestPrice')->once()->andReturn('20');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->with(Mockery::any(), Mockery::on(fn (array $order) => $order['side'] === 'BUY'
                && $order['quantity'] === '15'
                && $order['reduce_only'] === false))
            ->andReturn(['ok' => true, 'data' => ['executedQty' => '15', 'avgPrice' => '20']]);
        $adapter->shouldReceive('queryOrder')->once()->andReturn([
            'ok' => true,
            'data' => [
                'status' => 'FILLED',
                'executedQty' => '15',
                'avgPrice' => '20',
                'orderId' => 'manual-scale-order-1',
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));
        $reference = 'd3af34cc-d802-4af0-8585-0b2e919d2f84';

        $first = $service->executeManualScaleIn($bot, $reference, 50);
        $second = $service->executeManualScaleIn($bot->fresh(), $reference, 50);

        $this->assertSame('success', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertDatabaseCount('bot_scale_in_executions', 1);
        $this->assertSame(1, \App\Models\BotHistory::query()->where('name', 'scale_in_success')->count());
        $this->assertCount(2, data_get($position->fresh()->opening_data, 'scale_ins'));
        $this->assertSame(40.0, (float) data_get($position->fresh()->opening_data, 'scale_in_margin_total'));
        $this->assertSame('30.00000000', \App\Models\BotScaleInExecution::query()->sole()->requested_margin);
        $this->assertSame('manual_percentage', data_get(\App\Models\BotScaleInExecution::query()->sole()->request_payload, 'mode'));
        $this->assertSame(50, data_get(\App\Models\BotScaleInExecution::query()->sole()->request_payload, 'configured_value'));
    }

    public function test_confirmed_scale_in_uses_weighted_entry_when_position_endpoint_is_stale(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);
        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-stale-position-after-fill',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->twice()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => '25', 'entryPrice' => '20'],
        ]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('20');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['status' => 'NEW', 'orderId' => 'stale-fill-1'],
        ]);
        $adapter->shouldReceive('queryOrder')->once()->andReturn([
            'ok' => true,
            'data' => [
                'status' => 'FILLED',
                'executedQty' => '10',
                'avgPrice' => '19',
                'orderId' => 'stale-fill-1',
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $result = (new BotOrderExecutionService($manager, app(BotSettingsService::class)))->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ]);

        $position->refresh();

        $this->assertSame('success', $result['status']);
        $this->assertSame('35.00000000', $position->contracts);
        $this->assertSame('19.71428571', $position->price_entry);
        $this->assertSame(20.0, (float) data_get($position->opening_data, 'scale_in_margin_total'));
        $this->assertSame('20.00000000', \App\Models\BotHistory::query()->where('name', 'scale_in_success')->sole()->amount);
    }

    public function test_scale_in_ignores_legacy_position_cap_before_order(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 60,
        ]);
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);
        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-order-service-cap',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->twice()->andReturn(
            ['ok' => true, 'data' => ['positionAmt' => '25', 'entryPrice' => '20']],
            ['ok' => true, 'data' => ['positionAmt' => '35', 'entryPrice' => '20']]
        );
        $adapter->shouldReceive('latestPrice')->once()->andReturn('20');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['status' => 'NEW', 'orderId' => 'legacy-position-cap-1'],
        ]);
        $adapter->shouldReceive('queryOrder')->once()->andReturn([
            'ok' => true,
            'data' => [
                'status' => 'FILLED',
                'executedQty' => '10',
                'avgPrice' => '20',
                'orderId' => 'legacy-position-cap-1',
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $result = (new BotOrderExecutionService($manager, app(BotSettingsService::class)))->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertTrue($bot->fresh()->scale_in_enabled);
        $this->assertFalse(\App\Models\BotHistory::query()->where('name', 'scale_in_ignored')->exists());
        $this->assertArrayNotHasKey('max_position_margin', \App\Models\BotScaleInExecution::query()->sole()->request_payload);
    }

    public function test_scale_in_retries_reconcile_the_same_client_order_without_duplicate_mutation(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);
        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-async-1',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->times(3)->andReturn(
            ['ok' => true, 'data' => ['positionAmt' => '25', 'entryPrice' => '20']],
            ['ok' => true, 'data' => ['positionAmt' => '25', 'entryPrice' => '20']],
            ['ok' => true, 'data' => ['positionAmt' => '35', 'entryPrice' => '19.71428571']]
        );
        $adapter->shouldReceive('latestPrice')->once()->andReturn('19');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $clientOrderId = null;
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturnUsing(function ($account, array $order) use (&$clientOrderId): array {
            $clientOrderId = $order['client_order_id'];

            return ['ok' => true, 'data' => ['status' => 'NEW', 'orderId' => 'async-order-1']];
        });
        $adapter->shouldReceive('queryOrder')->twice()->with(
            Mockery::any(),
            'BTCUSDT',
            Mockery::on(fn (string $value): bool => $clientOrderId === null || $value === $clientOrderId)
        )->andReturn(
            ['ok' => true, 'data' => ['status' => 'NEW', 'executedQty' => '0', 'orderId' => 'async-order-1']],
            ['ok' => true, 'data' => ['status' => 'FILLED', 'executedQty' => '10', 'avgPrice' => '19', 'orderId' => 'async-order-1']]
        );

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));
        $event = (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ];

        $first = $service->execute($bot, $event);
        $second = $service->execute($bot->fresh(['exchangeApiKey', 'user.subscription']), $event);
        $third = $service->execute($bot->fresh(['exchangeApiKey', 'user.subscription']), $event);

        $this->assertSame('pending', $first['status']);
        $this->assertSame('success', $second['status']);
        $this->assertSame('success', $third['status']);
        $this->assertSame(1, \App\Models\BotScaleInExecution::query()->count());
        $this->assertSame('filled', \App\Models\BotScaleInExecution::query()->sole()->status);
        $execution = \App\Models\BotScaleInExecution::query()->sole();
        $this->assertSame($clientOrderId, $execution->client_order_id);
        $this->assertSame('NEW', data_get($execution->response_payload, 'submission.data.status'));
        $this->assertSame(1, \App\Models\BotHistory::query()->where('name', 'scale_in_success')->count());
        $this->assertCount(1, data_get($position->fresh()->opening_data, 'scale_ins'));
    }

    public function test_terminal_partial_scale_in_accounts_only_filled_exposure_and_propagates_that_ratio(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);
        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-terminal-partial-fill',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->twice()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => '25', 'entryPrice' => '20'],
        ]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('20');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['status' => 'NEW', 'orderId' => 'partial-fill-1'],
        ]);
        $adapter->shouldReceive('queryOrder')->once()->andReturn([
            'ok' => true,
            'data' => [
                'status' => 'PARTIALLY_FILLED_CANCELED',
                'executedQty' => '5',
                'avgPrice' => '19',
                'orderId' => 'partial-fill-1',
            ],
        ]);

        $copyService = Mockery::mock(\App\Services\TradingBots\BotCopyTradeExecutionService::class);
        $copyService->shouldReceive('propagateToChildren')
            ->once()
            ->with(
                Mockery::type(Bot::class),
                'scale_in',
                Mockery::on(function (array $context): bool {
                    return abs((float) ($context['scale_in_margin_ratio'] ?? 0) - 0.2) < 0.00000001;
                })
            );

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $service = new BotOrderExecutionService(
            $manager,
            app(BotSettingsService::class),
            null,
            null,
            null,
            null,
            $copyService
        );

        $result = $service->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ]);

        $position->refresh();
        $execution = \App\Models\BotScaleInExecution::query()->sole();
        $history = \App\Models\BotHistory::query()->where('name', 'scale_in_success')->sole();

        $this->assertSame('success', $result['status']);
        $this->assertSame('filled', $execution->status);
        $this->assertSame('30.00000000', $position->contracts);
        $this->assertSame('19.83333333', $position->price_entry);
        $this->assertSame(10.0, (float) data_get($position->opening_data, 'scale_in_margin_total'));
        $this->assertSame(10.0, (float) data_get($execution->request_payload, 'applied_margin'));
        $this->assertSame(60.0, (float) data_get($execution->request_payload, 'allocated_margin_after'));
        $this->assertSame(0.2, (float) data_get($execution->request_payload, 'applied_scale_in_margin_ratio'));
        $this->assertSame('10.00000000', $history->amount);
        $this->assertSame('60.00000000', $history->margin_after);
        $this->assertFalse(\App\Models\BotHistory::query()->where('name', 'scale_in_failed')->exists());
    }


    public function test_unresolved_scale_in_blocks_later_webhook_mutations_until_reconciled(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
        ]);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);
        \App\Models\BotScaleInExecution::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'execution_key' => 'scale:blocking-execution',
            'client_order_id' => 'pslsiblockingexecution000000001',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'position_type' => 'long',
            'status' => \App\Models\BotScaleInExecution::STATUS_UNKNOWN,
            'requested_margin' => 20,
            'requested_quantity' => 10,
            'contracts_before' => 25,
            'entry_price_before' => 20,
        ]);
        $laterEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'close-after-pending-scale-in',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'close',
            'side' => 'sell',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $result = (new BotOrderExecutionService($manager, app(BotSettingsService::class)))->execute($bot, (object) [
            'action' => 'close',
            'side' => 'sell',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $laterEvent->id,
        ]);

        $this->assertSame('pending', $result['status']);
        $this->assertSame('scale:blocking-execution', $result['scale_in_execution_key']);
        $this->assertStringContainsString('Scale-In is awaiting exchange confirmation', $result['message']);
        $this->assertSame(0, \App\Models\BotHistory::query()->count());
    }

    public function test_definitive_scale_in_exchange_rejection_fails_without_reconciliation(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
        ]);
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);
        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-rejected-1',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->once()->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => '25', 'entryPrice' => '20'],
        ]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('20');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => false,
            'status' => 'failed',
            'http_status' => 400,
            'message' => "Binance -4164: Order's notional must be no smaller than 50.",
        ]);
        $adapter->shouldNotReceive('queryOrder');

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $result = (new BotOrderExecutionService($manager, app(BotSettingsService::class)))->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ]);

        $execution = \App\Models\BotScaleInExecution::query()->sole();

        $this->assertSame('failed', $result['status']);
        $this->assertSame('failed', $execution->status);
        $this->assertSame(0, $execution->reconcile_attempts);
        $this->assertStringContainsString('-4164', $execution->status_message);
        $this->assertTrue(\App\Models\BotHistory::query()->where('name', 'scale_in_failed')->exists());
    }

    public function test_scale_in_transport_ambiguity_stays_pending_without_a_second_order(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 110,
        ]);
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);
        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-timeout-1',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->times(3)->andReturn([
            'ok' => true,
            'data' => ['positionAmt' => '25', 'entryPrice' => '20'],
        ]);
        $adapter->shouldReceive('latestPrice')->once()->andReturn('20');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn([
            'ok' => false,
            'status' => 'unknown',
            'message' => 'Connection timed out after request transmission.',
        ]);
        $adapter->shouldReceive('queryOrder')->twice()->andReturn([
            'ok' => false,
            'status' => 'failed',
            'message' => 'Order not found.',
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));
        $event = (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ];

        $first = $service->execute($bot, $event);
        $second = $service->execute($bot->fresh(['exchangeApiKey', 'user.subscription']), $event);

        $this->assertSame('pending', $first['status']);
        $this->assertSame('pending', $second['status']);
        $this->assertSame('unknown', \App\Models\BotScaleInExecution::query()->sole()->status);
        $this->assertDatabaseCount('bot_scale_in_executions', 1);
        $this->assertDatabaseCount('bot_histories', 0);
    }

    public function test_confirmed_scale_in_ignores_legacy_position_cap_and_keeps_scaling_enabled(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_scale_ins' => 3,
            'max_position_margin' => 70,
        ]);
        BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);
        $webhookEvent = \App\Models\BotWebhookEvent::query()->create([
            'bot_id' => $bot->id,
            'alert_id' => 'scale-in-slippage-cap',
            'webhook_token' => 'test-token',
            'webhook_id' => $bot->webhook_id,
            'symbol' => $bot->symbol,
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'status' => 'processing',
        ]);
        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->twice()->andReturn(
            ['ok' => true, 'data' => ['positionAmt' => '25', 'entryPrice' => '20']],
            ['ok' => true, 'data' => ['positionAmt' => '35', 'entryPrice' => '21.42857143']]
        );
        $adapter->shouldReceive('latestPrice')->once()->andReturn('20');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')->once()->andReturn(['ok' => true, 'data' => ['orderId' => 'slippage-1']]);
        $adapter->shouldReceive('queryOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['status' => 'FILLED', 'executedQty' => '10', 'avgPrice' => '25', 'orderId' => 'slippage-1'],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);

        $result = (new BotOrderExecutionService($manager, app(BotSettingsService::class)))->execute($bot, (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $webhookEvent->id,
        ]);

        $this->assertSame('success', $result['status']);
        $this->assertTrue($bot->fresh()->scale_in_enabled);
        $this->assertFalse(\App\Models\BotHistory::query()->where('name', 'scale_in_protection_degraded')->exists());
        $requestPayload = \App\Models\BotScaleInExecution::query()->sole()->request_payload;
        $this->assertArrayNotHasKey('max_position_margin', $requestPayload);
        $this->assertArrayNotHasKey('exposure_cap_breached', $requestPayload);
    }

    public function test_scale_in_ignores_legacy_count_limit_but_retains_cooldown_and_distance_guards(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $base = [
            'symbol' => 'BTCUSDT',
            'order_size' => 500,
            'leverage' => 10,
            'scale_in_enabled' => true,
            'scale_in_mode' => 'fixed',
            'scale_in_value' => 20,
            'max_position_margin' => 200,
        ];
        $makeEvent = function (Bot $bot, string $alertId): \App\Models\BotWebhookEvent {
            return \App\Models\BotWebhookEvent::query()->create([
                'bot_id' => $bot->id,
                'alert_id' => $alertId,
                'webhook_token' => 'test-token',
                'webhook_id' => $bot->webhook_id,
                'symbol' => $bot->symbol,
                'action' => 'open',
                'side' => 'buy',
                'position_type' => 'long',
                'status' => 'processing',
            ]);
        };
        $eventObject = fn (\App\Models\BotWebhookEvent $event): object => (object) [
            'action' => 'open',
            'side' => 'buy',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'bot_webhook_event_id' => $event->id,
        ];

        $maxBot = $this->createBot($user, $account, array_merge($base, ['max_scale_ins' => 1]));
        $maxPosition = BotPosition::query()->create([
            'bot_id' => $maxBot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['scale_ins' => [['created_at' => now()->subHour()->toIso8601String()]]],
        ]);

        $cooldownBot = $this->createBot($user, $account, array_merge($base, [
            'max_scale_ins' => 3,
            'scale_in_cooldown_minutes' => 30,
        ]));
        BotPosition::query()->create([
            'bot_id' => $cooldownBot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['scale_ins' => [['created_at' => now()->toIso8601String()]]],
        ]);

        $distanceBot = $this->createBot($user, $account, array_merge($base, [
            'max_scale_ins' => 3,
            'scale_in_min_distance_percent' => 2,
        ]));
        BotPosition::query()->create([
            'bot_id' => $distanceBot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 20,
            'contracts' => 25,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')->times(3)->andReturn(
            ['ok' => true, 'data' => ['positionAmt' => '25', 'entryPrice' => '20']],
            ['ok' => true, 'data' => ['positionAmt' => '35', 'entryPrice' => '20']],
            ['ok' => true, 'data' => ['positionAmt' => '25', 'entryPrice' => '20']]
        );
        $adapter->shouldReceive('latestPrice')->twice()->andReturn('20', '20.1');
        $adapter->shouldNotReceive('changeLeverage');
        $adapter->shouldReceive('symbolInfo')->once()->andReturn([
            'filters' => [
                ['filterType' => 'MARKET_LOT_SIZE', 'minQty' => '0.001', 'maxQty' => '1000', 'stepSize' => '0.001'],
                ['filterType' => 'MIN_NOTIONAL', 'notional' => '5'],
            ],
        ]);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->with(Mockery::any(), Mockery::on(
                fn (array $order): bool => $order['configure_position'] === false
            ))
            ->andReturn([
                'ok' => true,
                'data' => ['status' => 'FILLED', 'executedQty' => '10', 'avgPrice' => '20', 'orderId' => 'no-count-limit-1'],
            ]);
        $adapter->shouldReceive('queryOrder')->once()->andReturn([
            'ok' => true,
            'data' => ['status' => 'FILLED', 'executedQty' => '10', 'avgPrice' => '20', 'orderId' => 'no-count-limit-1'],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->atLeast()->once()->andReturn($adapter);
        $service = new BotOrderExecutionService($manager, app(BotSettingsService::class));

        $max = $service->execute($maxBot, $eventObject($makeEvent($maxBot, 'scale-guard-max')));
        $cooldown = $service->execute($cooldownBot, $eventObject($makeEvent($cooldownBot, 'scale-guard-cooldown')));
        $distance = $service->execute($distanceBot, $eventObject($makeEvent($distanceBot, 'scale-guard-distance')));

        $this->assertSame('success', $max['status']);
        $this->assertCount(2, data_get($maxPosition->fresh()->opening_data, 'scale_ins'));
        $this->assertSame('ignored', $cooldown['status']);
        $this->assertStringContainsString('cooldown', $cooldown['message']);
        $this->assertSame('ignored', $distance['status']);
        $this->assertStringContainsString('price distance', $distance['message']);
    }

    protected function bybitExchangeManager(array $responses, array &$history): ExchangeManager
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $adapter = new class(app(ExchangeSettingsService::class), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BybitFuturesAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }
        };

        return new ExchangeManager(new ExchangeRegistry([
            new BybitFuturesDriver($adapter),
        ]));
    }

    protected function bybitSpotExchangeManager(array $responses, array &$history): ExchangeManager
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $adapter = new class(app(ExchangeSettingsService::class), new Client([
            'handler' => $stack,
            'http_errors' => false,
        ])) extends BybitSpotAdapter {
            protected function resolveHostViaPublicDns(?string $host): ?string
            {
                return null;
            }
        };

        return new ExchangeManager(new ExchangeRegistry([
            new BybitSpotDriver($adapter),
        ]));
    }

    protected function requestJson(array $historyEntry): array
    {
        return json_decode((string) $historyEntry['request']->getBody(), true);
    }

    protected function jsonResponse(array $payload, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($payload));
    }

    public static function registeredExchangeDriverProvider(): array
    {
        return [
            'Binance Spot' => [Exchange::DRIVER_BINANCE_SPOT, Exchange::VENDOR_BINANCE, Exchange::MARKET_TYPE_SPOT],
            'Binance Futures' => [Exchange::DRIVER_BINANCE_FUTURES, Exchange::VENDOR_BINANCE, Exchange::MARKET_TYPE_FUTURES],
            'Bybit Spot' => [Exchange::DRIVER_BYBIT_SPOT, Exchange::VENDOR_BYBIT, Exchange::MARKET_TYPE_SPOT],
            'Bybit Futures' => [Exchange::DRIVER_BYBIT_FUTURES, Exchange::VENDOR_BYBIT, Exchange::MARKET_TYPE_FUTURES],
            'Bitget Spot' => [Exchange::DRIVER_BITGET_SPOT, Exchange::VENDOR_BITGET, Exchange::MARKET_TYPE_SPOT],
            'Bitget Futures' => [Exchange::DRIVER_BITGET_FUTURES, Exchange::VENDOR_BITGET, Exchange::MARKET_TYPE_FUTURES],
            'KuCoin Spot' => [Exchange::DRIVER_KUCOIN_SPOT, Exchange::VENDOR_KUCOIN, Exchange::MARKET_TYPE_SPOT],
            'KuCoin Futures' => [Exchange::DRIVER_KUCOIN_FUTURES, Exchange::VENDOR_KUCOIN, Exchange::MARKET_TYPE_FUTURES],
            'OKX Spot' => [Exchange::DRIVER_OKX_SPOT, Exchange::VENDOR_OKX, Exchange::MARKET_TYPE_SPOT],
            'OKX Futures' => [Exchange::DRIVER_OKX_FUTURES, Exchange::VENDOR_OKX, Exchange::MARKET_TYPE_FUTURES],
        ];
    }
}

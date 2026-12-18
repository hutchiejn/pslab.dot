<?php

namespace Tests\Unit\TradingBots;

use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Models\Exchange;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotPositionCloseSyncService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotPositionCloseSyncHistoryTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_sync_updates_matching_close_history_row_with_final_realized_pnl(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'cumulative_pnl' => 0,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'price_exit' => null,
            'contracts' => 2,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [
                'data' => [
                    'avgPrice' => '115',
                    'executedQty' => '2',
                    'commission' => '1.5',
                    'commissionAsset' => 'USDT',
                    'status' => 'FILLED',
                    'orderId' => 'close-order-1',
                    'clientOrderId' => 'close-client-1',
                ],
            ],
            'is_manual_close' => false,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'close-client-1',
            'close_exchange_order_id' => 'close-order-1',
            'close_requested_at' => now()->subMinute(),
        ]);

        $history = BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_success',
            'description' => 'Closed position successfully.',
            'pnl' => 0,
        ]);

        $failureHistory = BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_profit_sync_failed',
            'description' => 'Profit sync failed: KuCoin 400005: Invalid KC-API-SIGN (HTTP 401)',
            'pnl' => 0,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => true,
                'status' => 'success',
                'data' => [
                    'price_exit' => 115.0,
                    'net_pnl' => 30.0,
                    'fee_total' => 1.5,
                    'fee_asset' => 'USDT',
                    'exchange_order_id' => 'close-order-1',
                    'client_order_id' => 'close-client-1',
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $service = new BotPositionCloseSyncService($manager);

        $result = $service->sync($position);

        $this->assertSame('synced', $result);
        $this->assertSame('30.00000000', $position->fresh()->pnl);
        $this->assertSame('30.00000000', $history->fresh()->pnl);
    }

    public function test_spot_close_uses_actual_executed_quantity_quote_proceeds_and_quote_fee_and_records_dust(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
            'description' => 'Binance Spot Trading',
            'driver' => 'binance_spot',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['cumulative_pnl' => 0]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'contracts' => 1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => ['status' => 'submitted'],
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'spot-close-client',
            'close_exchange_order_id' => 'spot-close-order',
            'close_requested_at' => now(),
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')->once()->andReturn([
            'ok' => true,
            'status' => 'success',
            'data' => [
                'order_status' => 'FILLED',
                'price_exit' => 99.9,
                'executed_qty' => 0.9,
                'quote_qty' => 89.91,
                'exchange_order_id' => 'spot-close-order',
                'client_order_id' => 'spot-close-client',
                'trades' => [
                    ['price' => 99.9, 'qty' => 0.9, 'commission' => 0.09, 'commissionAsset' => 'USDT'],
                    ['price' => 99.9, 'qty' => 0.0, 'commission' => 0.001, 'commissionAsset' => 'BNB'],
                ],
            ],
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        $result = (new BotPositionCloseSyncService($manager))->sync($position);
        $fresh = $position->fresh();

        $this->assertSame('synced', $result);
        $this->assertEqualsWithDelta(-0.09, (float) $fresh->gross_pnl, 0.00000001);
        $this->assertEqualsWithDelta(-0.18, (float) $fresh->pnl, 0.00000001);
        $this->assertEqualsWithDelta(0.09, (float) $fresh->close_fee_amount, 0.00000001);
        $this->assertSame('USDT', $fresh->close_fee_asset);
        $this->assertEqualsWithDelta(0.9, (float) data_get($fresh->closing_data, 'final_sync.data.closed_quantity'), 0.00000001);
        $this->assertEqualsWithDelta(0.1, (float) data_get($fresh->closing_data, 'final_sync.data.residual_quantity'), 0.00000001);
        $this->assertCount(2, (array) data_get($fresh->closing_data, 'final_sync.data.fee_rows'));
    }

    public function test_sync_recovers_stop_loss_reason_beside_bitget_final_response(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'sell',
            'type' => 'short',
            'price_entry' => 65213.4,
            'price_exit' => null,
            'contracts' => 0.0038,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'Bitget 00000: success (HTTP 200)',
                'data' => [
                    'status' => 'NEW',
                    'orderId' => '1470633073291984897',
                    'avgPrice' => '0',
                    'executedQty' => '0',
                    'clientOrderId' => 'psl521786352168clfWvXXE',
                ],
                'http_status' => 200,
            ],
            'is_manual_close' => false,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'psl521786352168clfWvXXE',
            'close_exchange_order_id' => '1470633073291984897',
            'close_requested_at' => now(),
        ]);

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_success',
            'description' => 'Stop Loss triggered. Closed position successfully.',
            'pnl' => 0,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => true,
                'status' => 'success',
                'data' => [
                    'order_status' => 'FILLED',
                    'price_exit' => 65216.2,
                    'executed_qty' => 0.0038,
                    'quote_qty' => 247.8215,
                    'closing_pnl' => -0.01064,
                    'net_pnl' => -0.30801948,
                    'fee_total' => 0.14869293,
                    'fee_asset' => 'USDT',
                    'exchange_order_id' => '1470633073291984897',
                    'client_order_id' => 'psl521786352168clfWvXXE',
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        $result = (new BotPositionCloseSyncService($manager))->sync($position);
        $closingData = $position->fresh()->closing_data;

        $this->assertSame('synced', $result);
        $this->assertSame(BotPosition::CLOSE_SOURCE_BOT_SIGNAL, $closingData['close_source']);
        $this->assertSame('stop_loss', $closingData['close_reason']);
        $this->assertSame('Stop Loss triggered.', $closingData['close_reason_message']);
        $this->assertSame('Bitget 00000: success (HTTP 200)', $closingData['message']);
        $this->assertSame('FILLED', data_get($closingData, 'final_sync.data.order_status'));
    }

    public function test_sync_applies_configured_compounding_percentage_to_next_order_size(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'order_size' => 1000,
            'leverage' => 10,
            'investment_type' => 'Compounding',
            'compounding_percentage' => 50,
            'cumulative_pnl' => 0,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'price_exit' => null,
            'contracts' => 2,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [
                'data' => [
                    'avgPrice' => '115',
                    'executedQty' => '2',
                    'commission' => '1.5',
                    'commissionAsset' => 'USDT',
                    'status' => 'FILLED',
                    'orderId' => 'close-order-2',
                    'clientOrderId' => 'close-client-2',
                ],
            ],
            'is_manual_close' => false,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'close-client-2',
            'close_exchange_order_id' => 'close-order-2',
            'close_requested_at' => now()->subMinute(),
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => true,
                'status' => 'success',
                'data' => [
                    'price_exit' => 115.0,
                    'net_pnl' => 30.0,
                    'fee_total' => 1.5,
                    'fee_asset' => 'USDT',
                    'exchange_order_id' => 'close-order-2',
                    'client_order_id' => 'close-client-2',
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $service = new BotPositionCloseSyncService($manager);

        $result = $service->sync($position);

        $this->assertSame('synced', $result);
        $this->assertSame('1150.00000000', $bot->fresh()->order_size);
    }

    public function test_sync_prefers_bybit_futures_exchange_net_pnl_when_available(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => 'bybit_futures',
            'vendor' => 'bybit',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Primary Bybit Futures',
        ]);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'ETHUSDT',
            'cumulative_pnl' => 0,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 2258.17,
            'price_exit' => null,
            'contracts' => 1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [
                'data' => [
                    'avgPrice' => '2258.70',
                    'executedQty' => '1',
                    'commission' => '0.03',
                    'commissionAsset' => 'USDT',
                    'status' => 'FILLED',
                    'orderId' => 'close-order-bybit-1',
                    'clientOrderId' => 'close-client-bybit-1',
                ],
            ],
            'is_manual_close' => false,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'close-client-bybit-1',
            'close_exchange_order_id' => 'close-order-bybit-1',
            'close_requested_at' => now()->subMinute(),
        ]);

        $history = BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_success',
            'description' => 'Closed position successfully.',
            'pnl' => 0,
        ]);

        $failureHistory = BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_profit_sync_failed',
            'description' => 'Profit sync failed: KuCoin 400005: Invalid KC-API-SIGN (HTTP 401)',
            'pnl' => 0,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => true,
                'status' => 'success',
                'data' => [
                    'price_exit' => 2258.70,
                    'net_pnl' => -0.07,
                    'fee_total' => 0.03,
                    'fee_asset' => 'USDT',
                    'exchange_order_id' => 'close-order-bybit-1',
                    'client_order_id' => 'close-client-bybit-1',
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $service = new BotPositionCloseSyncService($manager);

        $result = $service->sync($position);

        $this->assertSame('synced', $result);
        $this->assertSame('-0.07000000', $position->fresh()->pnl);
        $this->assertSame('-0.07000000', $history->fresh()->pnl);
    }

    public function test_sync_does_not_fallback_before_retry_window_finishes_when_exchange_net_pnl_lookup_fails(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Bybit Futures',
            'driver' => 'bybit_futures',
            'vendor' => 'bybit',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange, [
            'name' => 'Primary Bybit Futures',
        ]);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'cumulative_pnl' => 0,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 79843.5,
            'price_exit' => null,
            'contracts' => 0.001,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [
                'data' => [
                    'avgPrice' => '79866.9',
                    'executedQty' => '0.001',
                    'commission' => '0.00',
                    'commissionAsset' => 'USDT',
                    'status' => 'FILLED',
                    'orderId' => 'close-order-bybit-retry-1',
                    'clientOrderId' => 'close-client-bybit-retry-1',
                ],
            ],
            'is_manual_close' => true,
            'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'close-client-bybit-retry-1',
            'close_exchange_order_id' => 'close-order-bybit-retry-1',
            'close_requested_at' => now()->subMinute(),
        ]);

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'manual_close_success',
            'description' => 'Closed the position manually.',
            'pnl' => 0,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => false,
                'status' => 'failed',
                'message' => 'temporary exchange lookup failure',
                'data' => null,
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $service = new BotPositionCloseSyncService($manager);

        $result = $service->sync($position);

        $position->refresh();

        $this->assertSame('retry', $result);
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNC_FAILED, $position->close_status);
        $this->assertSame('0.00000000', $position->pnl);
        $this->assertDatabaseHas('bot_histories', [
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_profit_sync_failed',
            'description' => 'Profit sync failed: temporary exchange lookup failure',
        ]);
    }

    public function test_sync_does_not_finalize_stored_fill_without_exit_price_when_market_metadata_is_inconsistent(): void
    {
        $exchange = $this->createExchange([
            'name' => 'Binance Futures',
            'driver' => 'binance_futures',
            'vendor' => 'binance',
            'market_type' => 'spot',
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['symbol' => 'BTCUSDT']);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 78419.7,
            'price_exit' => null,
            'contracts' => 0.0031,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [
                'data' => [
                    'price' => '0.00',
                    'executedQty' => '0.0031',
                    'status' => 'FILLED',
                    'orderId' => '28578860185',
                    'clientOrderId' => 'psl-close-test',
                ],
                'local_close_estimate' => [
                    'price_exit' => 78473.1,
                    'net_pnl' => 0.16554,
                    'source' => 'pre_close_position_snapshot',
                ],
            ],
            'is_manual_close' => false,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'psl-close-test',
            'close_exchange_order_id' => '28578860185',
            'close_requested_at' => now(),
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => true,
                'status' => 'pending',
                'message' => 'Close order is filled, but Binance trade details are not available yet.',
                'data' => ['trades' => []],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $result = (new BotPositionCloseSyncService($manager))->sync($position);
        $position->refresh();

        $this->assertSame('pending', $result);
        $this->assertSame(BotPosition::CLOSE_STATUS_PENDING_SYNC, $position->close_status);
        $this->assertNull($position->price_exit);
        $this->assertNull(data_get($position->closing_data, 'final_sync'));
    }

    public function test_sync_uses_local_close_estimate_immediately_after_exchange_detail_sync_fails(): void
    {
        $exchange = $this->createExchange([
            'name' => 'KuCoin Futures',
            'driver' => 'kucoin_futures',
            'vendor' => 'kucoin',
            'market_type' => 'futures',
        ]);
        $this->createSymbol($exchange, 'ETHUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'ETHUSDT',
            'cumulative_pnl' => 0,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'sell',
            'type' => 'short',
            'price_entry' => 1633.14,
            'price_exit' => null,
            'contracts' => 0.06,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [
                'data' => [
                    'status' => 'NEW',
                    'orderId' => 'kucoin-close-order-1',
                    'clientOrderId' => 'kucoin-close-client-1',
                ],
                'local_close_estimate' => [
                    'price_exit' => 1632.14,
                    'net_pnl' => 0.4615,
                    'source' => 'pre_close_position_snapshot',
                ],
            ],
            'is_manual_close' => false,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_SYNC_FAILED,
            'close_client_order_id' => 'kucoin-close-client-1',
            'close_exchange_order_id' => 'kucoin-close-order-1',
            'close_requested_at' => now()->subHour(),
        ]);

        $history = BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_success',
            'description' => 'Closed position successfully.',
            'pnl' => 0,
        ]);

        $failureHistory = BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_profit_sync_failed',
            'description' => 'Profit sync failed: KuCoin 400005: Invalid KC-API-SIGN (HTTP 401)',
            'pnl' => 0,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => false,
                'status' => 'failed',
                'message' => 'KuCoin 400005: Invalid KC-API-SIGN (HTTP 401)',
                'data' => null,
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $service = new BotPositionCloseSyncService($manager);

        $result = $service->sync($position);
        $position->refresh();

        $this->assertSame('synced_fallback', $result);
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $position->close_status);
        $this->assertSame('1632.14000000', $position->price_exit);
        $this->assertSame('0.46150000', $position->pnl);
        $this->assertSame('0.46150000', $history->fresh()->pnl);
        $this->assertSame('close_profit_sync_recovered', $failureHistory->fresh()->name);
        $this->assertTrue(data_get($position->closing_data, 'final_sync.data.fallback_applied'));
        $this->assertNull($position->close_sync_error);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('registeredExchangeDriverProvider')]
    public function test_sync_rejects_successful_exchange_details_without_exit_price_and_uses_local_estimate(
        string $driver,
        string $vendor,
        string $marketType
    ): void {
        $isSpot = $marketType === Exchange::MARKET_TYPE_SPOT;
        $exchange = $this->createExchange([
            'name' => strtoupper($vendor) . ' ' . ucfirst($marketType),
            'driver' => $driver,
            'vendor' => $vendor,
            'market_type' => $marketType,
        ]);
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'cumulative_pnl' => 0,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => $isSpot ? 'buy' : 'sell',
            'type' => $isSpot ? 'long' : 'short',
            'price_entry' => $isSpot ? 78419.7 : 78526.5,
            'price_exit' => null,
            'contracts' => 0.0031,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [
                'data' => [
                    'side' => $isSpot ? 'SELL' : 'BUY',
                    'type' => 'MARKET',
                    'price' => '0.00',
                    'executedQty' => '0.0031',
                    'status' => 'FILLED',
                    'orderId' => '28578860185',
                    'clientOrderId' => 'psl-close-no-price',
                ],
                'local_close_estimate' => [
                    'price_exit' => 78473.1,
                    'net_pnl' => 0.16554,
                    'source' => 'pre_close_position_snapshot',
                ],
            ],
            'is_manual_close' => false,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'psl-close-no-price',
            'close_exchange_order_id' => '28578860185',
            'close_requested_at' => now(),
        ]);

        $history = BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_success',
            'description' => 'Closed position successfully.',
            'pnl' => 0,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => true,
                'status' => 'success',
                'message' => null,
                'data' => [
                    'order_status' => 'FILLED',
                    'price_exit' => null,
                    'executed_qty' => 0.0031,
                    'net_pnl' => null,
                    'trades' => [],
                    'exchange_order_id' => '28578860185',
                    'client_order_id' => 'psl-close-no-price',
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        $result = (new BotPositionCloseSyncService($manager))->sync($position);
        $position->refresh();

        $this->assertSame('synced_fallback', $result);
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNCED, $position->close_status);
        $this->assertSame('78473.10000000', $position->price_exit);
        $this->assertSame('0.16554000', $position->pnl);
        $this->assertSame('0.16554000', $history->fresh()->pnl);
        $this->assertTrue(data_get($position->closing_data, 'final_sync.data.fallback_applied'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('storedCloseEstimateProvider')]
    public function test_incomplete_stored_close_without_account_cannot_finalize_without_exit_price(bool $hasEstimate): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['cumulative_pnl' => 0]);
        $bot->setRelation('exchangeApiKey', null);
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'sell',
            'type' => 'short',
            'price_entry' => 76854.3,
            'contracts' => 0.0032,
            'pnl' => 0,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'closing_data' => [
                'data' => [
                    'status' => 'FILLED',
                    'executedQty' => '0.0032',
                    'price' => '0.00',
                    'orderId' => '28579431974',
                ],
                'local_close_estimate' => $hasEstimate ? [
                    'price_exit' => 77076.37808817,
                    'net_pnl' => -0.71064988,
                ] : null,
            ],
        ]);
        $position->setRelation('bot', $bot);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');
        $result = (new BotPositionCloseSyncService($manager))->sync($position);

        $this->assertSame($hasEstimate ? 'synced_fallback' : 'retry', $result);
        $this->assertSame($hasEstimate ? '77076.37808817' : null, $position->fresh()->price_exit);
        $this->assertSame($hasEstimate ? '-0.71064988' : '0.00000000', $position->fresh()->pnl);
        $this->assertSame($hasEstimate ? BotPosition::CLOSE_STATUS_SYNCED : BotPosition::CLOSE_STATUS_SYNC_FAILED, $position->fresh()->close_status);
        $this->assertDatabaseCount('bot_cumulative_pnls', $hasEstimate ? 1 : 0);
    }

    public static function storedCloseEstimateProvider(): array
    {
        return ['saved estimate' => [true], 'no estimate' => [false]];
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

    public function test_sync_logs_profit_sync_error_when_close_summary_is_missing(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'cumulative_pnl' => 0,
        ]);

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'price_exit' => null,
            'contracts' => 1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [],
            'is_manual_close' => false,
            'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => null,
            'close_exchange_order_id' => null,
            'close_requested_at' => now()->subMinute(),
        ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $service = new BotPositionCloseSyncService($manager);

        $result = $service->sync($position);

        $position->refresh();

        $this->assertSame('failed', $result);
        $this->assertSame(BotPosition::CLOSE_STATUS_SYNC_FAILED, $position->close_status);
        $this->assertSame('Missing exchange close order reference.', $position->close_sync_error);
        $this->assertDatabaseHas('bot_histories', [
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'close_profit_sync_failed',
            'description' => 'Profit sync failed: Missing exchange close order reference.',
        ]);
    }

    public function test_sync_excludes_funding_fees_outside_position_lifecycle_window(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'cumulative_pnl' => 0,
        ]);

        $openedAt = now()->subMinutes(30);
        $closeRequestedAt = now()->subSeconds(5);
        $fundingInsideWindow = now()->subMinutes(15)->timestamp * 1000;
        $fundingOutsideWindow = now()->subHours(12)->timestamp * 1000;
        $openingFeeInsideWindow = now()->subMinutes(25)->timestamp * 1000;
        $openingFeeOutsideWindow = now()->subDays(1)->timestamp * 1000;

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'price_exit' => null,
            'contracts' => 1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [
                'data' => [
                    'status' => 'FILLED',
                    'orderId' => 'close-order-window-1',
                    'clientOrderId' => 'close-client-window-1',
                ],
            ],
            'is_manual_close' => true,
            'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'close-client-window-1',
            'close_exchange_order_id' => 'close-order-window-1',
            'close_requested_at' => $closeRequestedAt,
        ]);
        BotPosition::query()
            ->whereKey($position->id)
            ->update([
                'created_at' => $openedAt,
                'updated_at' => $openedAt,
            ]);
        $position->refresh();

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'manual_close_success',
            'description' => 'Closed the position manually.',
            'pnl' => 0,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => true,
                'status' => 'success',
                'data' => [
                    'price_exit' => 101.0,
                    'net_pnl' => 0.3,
                    'closing_pnl' => 1.0,
                    'commission_income_total' => -0.1,
                    'funding_fee_total' => -0.6,
                    'funding_fee_rows' => [
                        ['time' => $fundingInsideWindow, 'income' => -0.2, 'asset' => 'USDT', 'symbol' => 'BTCUSDT'],
                        ['time' => $fundingOutsideWindow, 'income' => -0.4, 'asset' => 'USDT', 'symbol' => 'BTCUSDT'],
                    ],
                    'opening_fee_total' => 0.5,
                    'opening_fee_rows' => [
                        ['time' => $openingFeeInsideWindow, 'fee' => 0.2, 'asset' => 'USDT', 'symbol' => 'BTCUSDT'],
                        ['time' => $openingFeeOutsideWindow, 'fee' => 0.3, 'asset' => 'USDT', 'symbol' => 'BTCUSDT'],
                    ],
                    'fee_total' => 0.1,
                    'fee_asset' => 'USDT',
                    'exchange_order_id' => 'close-order-window-1',
                    'client_order_id' => 'close-client-window-1',
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $service = new BotPositionCloseSyncService($manager);

        $result = $service->sync($position);
        $position->refresh();

        $this->assertSame('synced', $result);
        $this->assertSame('1.00000000', $position->pnl);
        $this->assertSame(-0.2, data_get($position->closing_data, 'final_sync.data.funding_fee_total'));
        $this->assertSame(0.2, data_get($position->closing_data, 'final_sync.data.opening_fee_total'));
    }

    public function test_sync_preserves_exchange_closed_pnl_when_funding_rows_need_window_filtering(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, ['cumulative_pnl' => 0]);

        $openedAt = now()->subMinutes(45);
        $closeRequestedAt = now()->subMinute();
        $insideWindow = now()->subMinutes(20)->timestamp * 1000;
        $outsideWindow = now()->subDays(3)->timestamp * 1000;
        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 100,
            'contracts' => 1,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => ['status' => 'submitted'],
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'bybit-close-client',
            'close_exchange_order_id' => 'bybit-close-order',
            'close_requested_at' => $closeRequestedAt,
        ]);
        BotPosition::query()->whereKey($position->id)->update([
            'created_at' => $openedAt,
            'updated_at' => $openedAt,
        ]);
        $position->refresh();

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')->once()->andReturn([
            'ok' => true,
            'status' => 'success',
            'data' => [
                'price_exit' => 110.0,
                'net_pnl' => 9.25,
                'net_pnl_source' => 'exchange_closed_pnl',
                'closing_pnl' => 9.25,
                'fee_total' => 0.5,
                'fee_asset' => 'USDT',
                'funding_fee_total' => -0.9,
                'funding_fee_rows' => [
                    ['time' => $insideWindow, 'income' => -0.2, 'asset' => 'USDT', 'symbol' => 'BTCUSDT'],
                    ['time' => $outsideWindow, 'income' => -0.7, 'asset' => 'USDT', 'symbol' => 'BTCUSDT'],
                ],
                'exchange_order_id' => 'bybit-close-order',
                'client_order_id' => 'bybit-close-client',
            ],
        ]);
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')->once()->andReturn($adapter);

        $result = (new BotPositionCloseSyncService($manager))->sync($position);
        $position->refresh();
        $this->assertSame('synced', $result);
        $this->assertSame('9.25000000', $position->pnl);
        $this->assertSame(-0.2, data_get($position->closing_data, 'final_sync.data.funding_fee_total'));
        $this->assertSame('exchange_closed_pnl', data_get($position->closing_data, 'final_sync.data.net_pnl_source'));
    }

    public function test_sync_reconciles_binance_commission_rows_with_position_lifecycle_window(): void
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT');
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $exchange);
        $bot = $this->createBot($user, $account, [
            'symbol' => 'BTCUSDT',
            'cumulative_pnl' => 0,
        ]);

        $openedAt = now()->subMinutes(50);
        $closeRequestedAt = now()->subMinute();
        $commissionOpenInsideWindow = now()->subMinutes(49)->timestamp * 1000;
        $commissionCloseInsideWindow = now()->subMinute()->timestamp * 1000;
        $commissionOutsideWindow = now()->subDays(2)->timestamp * 1000;
        $fundingInsideWindow = now()->subMinutes(20)->timestamp * 1000;

        $position = BotPosition::query()->create([
            'bot_id' => $bot->id,
            'side' => 'buy',
            'type' => 'long',
            'price_entry' => 77500,
            'price_exit' => null,
            'contracts' => 0.644,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => [
                'data' => [
                    'status' => 'FILLED',
                    'orderId' => 'close-order-binance-1',
                    'clientOrderId' => 'close-client-binance-1',
                ],
            ],
            'is_manual_close' => true,
            'close_source' => BotPosition::CLOSE_SOURCE_MANUAL_UI,
            'close_status' => BotPosition::CLOSE_STATUS_PENDING_SYNC,
            'close_client_order_id' => 'close-client-binance-1',
            'close_exchange_order_id' => 'close-order-binance-1',
            'close_requested_at' => $closeRequestedAt,
        ]);
        BotPosition::query()
            ->whereKey($position->id)
            ->update([
                'created_at' => $openedAt,
                'updated_at' => $openedAt,
            ]);
        $position->refresh();

        BotHistory::query()->create([
            'bot_id' => $bot->id,
            'bot_position_id' => $position->id,
            'type' => 'trade',
            'name' => 'manual_close_success',
            'description' => 'Closed the position manually.',
            'pnl' => 0,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('closeOrderDetails')
            ->once()
            ->andReturn([
                'ok' => true,
                'status' => 'success',
                'data' => [
                    'price_exit' => 77398.5,
                    'net_pnl' => -55.76604463,
                    'closing_pnl' => -53.04381991,
                    'fee_total' => 2.02661607,
                    'fee_asset' => 'USDT',
                    'funding_fee_total' => -0.69560865,
                    'funding_fee_rows' => [
                        ['time' => $fundingInsideWindow, 'income' => -0.69560865, 'asset' => 'USDT', 'symbol' => 'BTCUSDT'],
                    ],
                    'commission_income_total' => -2.02661607,
                    'commission_rows' => [
                        ['time' => $commissionOpenInsideWindow, 'income' => -2.0, 'asset' => 'USDT', 'symbol' => 'BTCUSDT', 'trade_id' => 'open-trade-id'],
                        ['time' => $commissionCloseInsideWindow, 'income' => -2.02661607, 'asset' => 'USDT', 'symbol' => 'BTCUSDT', 'trade_id' => 'close-trade-id'],
                        ['time' => $commissionOutsideWindow, 'income' => -1.0, 'asset' => 'USDT', 'symbol' => 'BTCUSDT', 'trade_id' => 'outside-trade-id'],
                    ],
                    'exchange_order_id' => 'close-order-binance-1',
                    'client_order_id' => 'close-client-binance-1',
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->once()
            ->andReturn($adapter);

        $service = new BotPositionCloseSyncService($manager);

        $result = $service->sync($position);
        $position->refresh();

        $this->assertSame('synced', $result);
        $this->assertSame('-57.76604463', $position->pnl);
        $this->assertSame(-4.02661607, data_get($position->closing_data, 'final_sync.data.commission_income_total'));
        $this->assertSame(4.02661607, data_get($position->closing_data, 'final_sync.data.fee_total'));
    }
}

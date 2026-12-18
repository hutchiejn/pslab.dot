<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotActivityDetailService;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use App\Services\TradingBots\BotOrderExecutionService;
use App\Services\TradingBots\BotSettingsService;
use App\Services\TradingBots\BotSlTpService;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotCloseReasonRecordingTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
        Queue::fake();
    }

    public function test_take_profit_market_close_persists_semantic_reason_beside_exchange_response(): void
    {
        [$result, $position, $history] = $this->executeReasonedClose('take_profit');

        $this->assertSame('success', $result['status']);
        $this->assertSame(
            'Take Profit reached. Closed position successfully.',
            $result['message']
        );

        $this->assertSame(
            BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            data_get($position->closing_data, 'close_source')
        );
        $this->assertSame(
            'take_profit',
            data_get($position->closing_data, 'close_reason')
        );
        $this->assertSame(
            'Take Profit reached.',
            data_get($position->closing_data, 'close_reason_message')
        );

        // The exchange transport message is intentionally retained as
        // technical evidence; it is no longer the user-facing Reason.
        $this->assertSame(
            'Bitget 00000: success (HTTP 200)',
            data_get($position->closing_data, 'message')
        );

        $this->assertSame(
            'Take Profit reached. Closed position successfully.',
            $history->description
        );
    }

    public function test_stop_loss_market_close_persists_semantic_reason_beside_exchange_response(): void
    {
        [$result, $position, $history] = $this->executeReasonedClose('stop_loss');

        $this->assertSame('success', $result['status']);
        $this->assertSame(
            'Stop Loss triggered. Closed position successfully.',
            $result['message']
        );
        $this->assertSame(
            'stop_loss',
            data_get($position->closing_data, 'close_reason')
        );
        $this->assertSame(
            'Stop Loss triggered.',
            data_get($position->closing_data, 'close_reason_message')
        );
        $this->assertSame(
            'Bitget 00000: success (HTTP 200)',
            data_get($position->closing_data, 'message')
        );
        $this->assertSame(
            'Stop Loss triggered. Closed position successfully.',
            $history->description
        );
    }

    public function test_activity_details_show_take_profit_as_reason_and_keep_bitget_message_technical(): void
    {
        $position = new BotPosition([
            'closing_data' => [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'Bitget 00000: success (HTTP 200)',
                'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
                'close_reason' => 'take_profit',
                'close_reason_message' => 'Take Profit reached.',
                'data' => [
                    'status' => 'FILLED',
                    'orderType' => 'market',
                    'tradeSide' => 'close',
                ],
            ],
        ]);

        $history = new BotHistory([
            'name' => 'close_success',
            'description' => 'Closed position successfully.',
        ]);
        $history->setRelation('position', $position);

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame('take_profit', $details['close_reason']);
        $this->assertSame('Take Profit reached.', $details['message']);
        $this->assertSame(
            'Bitget 00000: success (HTTP 200)',
            $details['technical_data']['message']
        );
        $this->assertSame(
            'take_profit',
            $details['technical_data']['close_reason']
        );
    }

    public function test_open_activity_does_not_inherit_later_take_profit_close_reason(): void
    {
        $position = new BotPosition([
            'opening_data' => [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'Bitget 00000: success (HTTP 200)',
                'data' => [
                    'status' => 'NEW',
                    'orderId' => 'open-order-1',
                ],
            ],
            'closing_data' => [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'Bitget 00000: success (HTTP 200)',
                'close_source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
                'close_reason' => 'take_profit',
                'close_reason_message' => 'Take Profit reached.',
                'data' => [
                    'status' => 'FILLED',
                    'orderId' => 'close-order-1',
                ],
            ],
        ]);

        $history = new BotHistory([
            'name' => 'open_success',
            'description' => 'Opened position successfully.',
        ]);
        $history->setRelation('position', $position);

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertNull($details['close_reason']);
        $this->assertSame('Bitget 00000: success (HTTP 200)', $details['message']);
        $this->assertSame('open-order-1', data_get($details, 'technical_data.data.orderId'));
        $this->assertArrayNotHasKey('close_reason', $details['technical_data']);
    }

    public function test_legacy_stop_loss_log_uses_history_prefix_instead_of_bitget_success_message(): void
    {
        $position = new BotPosition([
            'closing_data' => [
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'Bitget 00000: success (HTTP 200)',
                'data' => [
                    'status' => 'FILLED',
                ],
            ],
        ]);

        $history = new BotHistory([
            'name' => 'close_success',
            'description' => 'Stop Loss triggered. Closed position successfully.',
        ]);
        $history->setRelation('position', $position);

        $details = (new BotActivityDetailService())->detailsFor($history);

        $this->assertSame('stop_loss', $details['close_reason']);
        $this->assertSame('Stop Loss triggered.', $details['message']);
        $this->assertSame(
            'Bitget 00000: success (HTTP 200)',
            $details['technical_data']['message']
        );
    }

    private function executeReasonedClose(string $closeReason): array
    {
        $exchange = $this->createExchange();
        $this->createSymbol($exchange, 'BTCUSDT', false);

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
            'price_entry' => 65000,
            'price_exit' => null,
            'contracts' => 0.003,
            'pnl' => 0,
            'opening_data' => ['status' => 'open'],
            'closing_data' => null,
            'is_manual_close' => false,
            'close_source' => null,
        ]);

        $adapter = Mockery::mock(ExchangeAdapter::class);
        $adapter->shouldReceive('position')
            ->once()
            ->andReturn([
                'ok' => true,
                'data' => [
                    'positionAmt' => 0.003,
                    'markPrice' => 65280,
                    'unRealizedProfit' => 0.84,
                ],
            ]);
        $adapter->shouldReceive('symbolInfo')
            ->once()
            ->andReturn([
                'filters' => [
                    [
                        'filterType' => 'MARKET_LOT_SIZE',
                        'minQty' => '0.001',
                        'maxQty' => '1000',
                        'stepSize' => '0.001',
                    ],
                ],
            ]);
        $adapter->shouldReceive('placeMarketOrder')
            ->once()
            ->andReturn([
                'ok' => true,
                'status' => 'fulfilled',
                'message' => 'Bitget 00000: success (HTTP 200)',
                'data' => [
                    'status' => 'NEW',
                    'orderId' => '1470603117266632704',
                    'clientOid' => 'psl-test-close',
                ],
            ]);

        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldReceive('forAccount')
            ->atLeast()
            ->once()
            ->andReturn($adapter);

        $copyService = Mockery::mock(BotCopyTradeExecutionService::class);
        $copyService->shouldNotReceive('propagateToChildren');

        $slTpService = Mockery::mock(BotSlTpService::class);
        $slTpService->shouldReceive('cancelSlTpOrders')
            ->once()
            ->with(
                Mockery::on(fn ($candidate) => (int) $candidate->id === (int) $bot->id),
                Mockery::on(fn ($candidate) => (int) $candidate?->id === (int) $position->id)
            )
            ->andReturn(['ok' => true, 'status' => 'fulfilled']);
        $slTpService->shouldReceive('disarmOneTimeTargetPrice')
            ->once()
            ->with(
                Mockery::on(fn ($candidate) => (int) $candidate->id === (int) $bot->id),
                $closeReason,
                Mockery::on(fn ($candidatePosition) => (int) $candidatePosition?->id === (int) $position->id)
            )
            ->andReturnFalse();

        $service = new BotOrderExecutionService(
            exchangeManager: $manager,
            settings: app(BotSettingsService::class),
            copyService: $copyService,
            slTpService: $slTpService,
        );

        $result = $service->execute($bot, (object) [
            'action' => 'close_only',
            'side' => 'sell',
            'position_type' => 'long',
            'source' => BotPosition::CLOSE_SOURCE_BOT_SIGNAL,
            'propagate_to_children' => false,
            'close_reason' => $closeReason,
        ]);

        $position->refresh();

        $history = BotHistory::query()
            ->where('bot_id', $bot->id)
            ->where('bot_position_id', $position->id)
            ->where('name', 'close_success')
            ->latest('id')
            ->firstOrFail();

        return [$result, $position, $history];
    }
}

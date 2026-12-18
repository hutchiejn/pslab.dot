<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\ExchangeManager;
use App\Services\TradingBots\BotDetailPositionPnlService;
use Mockery;
use Tests\TestCase;

class BotDetailPositionPnlServiceTest extends TestCase
{
    public function test_each_position_uses_its_own_exchange_account_and_authoritative_pnl(): void
    {
        $bot = new Bot();
        $bot->forceFill(['id' => 11, 'user_id' => 95, 'symbol' => 'ETHUSDT']);
        $bot->setRelation('exchangeApiKey', null);
        $manager = Mockery::mock(ExchangeManager::class);
        $targets = [];
        $positions = [];
        foreach ([18 => [9, 'AGTUSDT', 0.049, -0.1162], 19 => [11, 'ETHUSDT', -0.030, 0.4217]] as $targetId => [$accountId, $symbol, $qty, $pnl]) {
            $account = new ExchangeApiKey();
            $account->forceFill(['id' => $accountId, 'user_id' => 95]);
            $account->setRelation('exchange', new Exchange(['name' => 'Binance Futures', 'market_type' => 'futures']));
            $target = new BotExecutionTarget();
            $target->forceFill(['id' => $targetId, 'bot_id' => 11, 'exchange_api_key_id' => $accountId]);
            $target->setRelation('exchangeApiKey', $account);
            $position = new BotPosition();
            $position->forceFill(['id' => $targetId + 100, 'bot_id' => 11, 'bot_execution_target_id' => $targetId,
                'execution_symbol' => $symbol, 'execution_exchange_api_key_id' => $accountId,
                'side' => $qty > 0 ? 'buy' : 'sell', 'contracts' => abs($qty), 'price_entry' => 2380]);
            $position->setRelation('executionTarget', $target);
            $targets[] = $target;
            $positions[] = $position;
            $adapter = Mockery::mock(ExchangeAdapter::class);
            $adapter->shouldReceive('position')->once()->with($account, $symbol)->andReturn([
                'ok' => true,
                'data' => ['normalized_position' => ['quantity' => $qty, 'unrealized_pnl' => $pnl]],
            ]);
            $manager->shouldReceive('forAccount')->once()->with($account)->andReturn($adapter);
        }
        $bot->setRelation('executionTargets', new \Illuminate\Database\Eloquent\Collection($targets));

        $result = (new BotDetailPositionPnlService($manager))->forPositions($bot, collect($positions));

        $this->assertSame('live', $result[118]['status']);
        $this->assertEqualsWithDelta(-0.1162, $result[118]['pnl'], 0.00000001);
        $this->assertSame('live', $result[119]['status']);
        $this->assertEqualsWithDelta(0.4217, $result[119]['pnl'], 0.00000001);
    }

    public function test_missing_mark_and_authoritative_pnl_withhold_the_stored_value(): void
    {
        $position = new BotPosition(['side' => 'buy', 'contracts' => 2, 'price_entry' => 100, 'pnl' => 99]);
        $service = new BotDetailPositionPnlService(Mockery::mock(ExchangeManager::class));
        $result = $service->projectResponse($position, [
            'ok' => true,
            'data' => ['normalized_position' => ['quantity' => 2]],
        ]);

        $this->assertSame('unavailable', $result['status']);
        $this->assertNull($result['pnl']);
        $this->assertNull($result['calculated_at']);
    }

    public function test_foreign_account_and_manual_demo_positions_never_fall_back_to_the_bot_account(): void
    {
        $bot = new Bot(['symbol' => 'BTCUSDT', 'user_id' => 10]);
        $bot->id = 1;
        $bot->setRelation('executionTargets', collect());
        $bot->setRelation('exchangeApiKey', new ExchangeApiKey(['user_id' => 10]));
        $foreign = new BotPosition(['bot_id' => 1, 'side' => 'buy', 'contracts' => 2, 'price_entry' => 100]);
        $foreign->forceFill(['id' => 1, 'execution_exchange_api_key_id' => 3, 'execution_symbol' => 'ETHUSDT']);
        $foreign->setRelation('executionExchangeApiKey', new ExchangeApiKey(['user_id' => 11]));
        $foreign->setRelation('executionTarget', null);
        $demo = new BotPosition(['bot_id' => 1, 'opening_data' => ['source' => 'authenticated_manual_coin_demo']]);
        $demo->id = 2;
        $manager = Mockery::mock(ExchangeManager::class);
        $manager->shouldNotReceive('forAccount');

        $result = (new BotDetailPositionPnlService($manager))->forPositions($bot, collect([$foreign, $demo]));

        $this->assertNull($result[1]['pnl']);
        $this->assertNull($result[2]['pnl']);
    }

    public function test_missing_wrong_direction_or_mismatched_quantities_never_appear_as_live_zero(): void
    {
        $position = new BotPosition();
        $position->forceFill(['side' => 'buy', 'contracts' => 0.04, 'price_entry' => 2300]);
        $service = new BotDetailPositionPnlService(Mockery::mock(ExchangeManager::class));
        foreach ([0.0, -0.04, 0.02] as $invalid) {
            $result = $service->projectResponse($position, ['ok' => true,
                'data' => ['normalized_position' => ['quantity' => $invalid, 'unrealized_pnl' => 0]],
            ]);
            $this->assertSame('unavailable', $result['status']);
            $this->assertNull($result['pnl']);
        }
    }

    public function test_mark_price_estimation_is_labelled_as_estimated_and_short_direction_is_respected(): void
    {
        $position = new BotPosition();
        $position->forceFill(['side' => 'sell', 'contracts' => 0.03, 'price_entry' => 2380]);
        $service = new BotDetailPositionPnlService(Mockery::mock(ExchangeManager::class));
        $result = $service->projectResponse($position, [
            'ok' => true,
            'data' => ['normalized_position' => [
                'quantity' => -0.03,
                'average_entry_price' => 2380,
                'current_price' => 2375,
                'unrealized_pnl' => null,
            ]],
        ]);
        $this->assertSame('estimated', $result['status']);
        $this->assertEqualsWithDelta(0.15, $result['pnl'], 0.00000001);
        $this->assertStringContainsString('Estimated', $result['message']);
    }

    public function test_unverified_exchange_response_does_not_display_stale_position_pnl(): void
    {
        $position = new BotPosition();
        $position->forceFill(['side' => 'buy', 'contracts' => 0.03, 'price_entry' => 2380, 'pnl' => 777]);
        $service = new BotDetailPositionPnlService(Mockery::mock(ExchangeManager::class));
        $result = $service->projectResponse($position, ['ok' => false]);
        $this->assertSame('unavailable', $result['status']);
        $this->assertNull($result['pnl']);
    }
}

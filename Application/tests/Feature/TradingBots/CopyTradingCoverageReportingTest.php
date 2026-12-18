<?php

namespace Tests\Feature\TradingBots;

use App\Jobs\ExecuteChildBotAction;
use App\Models\BotExecutionTarget;
use App\Models\BotHistory;
use App\Services\TradingBots\BotCopyExecutionCoverageService;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class CopyTradingCoverageReportingTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    public function test_five_exchange_partial_copy_is_recorded_without_sensitive_data_or_resizing_orders(): void
    {
        $owner = $this->createSubscribedUser();
        $parentExchange = $this->createExchange(['name' => 'Binance Futures']);
        $parentAccount = $this->createExchangeApiKey($owner, $parentExchange);
        $parent = $this->createBot($owner, $parentAccount);
        $copier = $this->createSubscribedUser();
        $child = $this->createBot($copier, $this->createExchangeApiKey($copier, $parentExchange), [
            'is_child_bot' => true,
            'parent_bot_id' => $parent->id,
        ]);

        $ids = [];
        foreach (['Binance Futures', 'Bybit Futures', 'Bitget Futures', 'OKX Futures', 'KuCoin Futures'] as $exchangeName) {
            $exchange = $this->createExchange([
                'name' => $exchangeName,
                'driver' => strtolower(str_replace(' ', '_', $exchangeName)),
                'vendor' => strtolower(strtok($exchangeName, ' ')),
                'market_type' => 'futures',
            ]);
            $account = $this->createExchangeApiKey($copier, $exchange);
            $ids[] = BotExecutionTarget::query()->create([
                'bot_id' => $child->id,
                'exchange_api_key_id' => $account->id,
                'enabled' => true,
                'investment_type' => 'Fixed',
                'order_size' => 25,
                'leverage' => 5,
            ])->id;
        }

        $fake = Mockery::mock(BotCopyTradeExecutionService::class);
        $fake->shouldReceive('executeForChild')->once()->andReturn([
            'status' => 'success',
            'completion_status' => 'partial',
            'target_results' => array_map(fn ($id, $i) => [
                'bot_execution_target_id' => $id,
                'status' => $i === 1 ? 'skipped_insufficient_balance' : 'success',
                'error_code' => $i === 1 ? 'insufficient_balance' : null,
                'message' => 'api_key=never-store-me',
            ], $ids, array_keys($ids)),
        ]);

        (new ExecuteChildBotAction($child->id, 'scale_in', ['symbol' => 'BTCUSDT']))->handle($fake);

        $record = BotHistory::query()->where('bot_id', $child->id)
            ->where('name', 'copy_scale_in_coverage')->sole();
        $this->assertSame('partial', $record->configuration_snapshot['completion_status']);
        $this->assertSame(4, $record->configuration_snapshot['successful_target_count']);
        $this->assertSame(5, $record->configuration_snapshot['target_count']);
        $this->assertStringNotContainsString('never-store-me', json_encode($record->configuration_snapshot));
        $this->assertSame(1, BotHistory::query()->where('bot_id', $child->id)
            ->where('name', 'copy_scale_in_skipped_insufficient_balance')->count());
        $this->assertTrue($child->fresh()->isActive());

        $summary = app(BotCopyExecutionCoverageService::class)
            ->latestForBotIds([$child->id])[$child->id];
        $this->assertSame('partial', $summary['completion_status']);
        $this->assertSame(4, $summary['successful_target_count']);
        $this->assertSame(5, $summary['target_count']);
        $this->assertTrue($summary['has_funds_skip']);
        $this->assertSame('Bybit Futures', $summary['targets'][1]['label']);
        $this->assertSame('KuCoin Futures', $summary['targets'][4]['label']);
    }

    public function test_pending_targets_are_not_recorded_as_completed_coverage(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();
        $child = $this->createBot($user, $this->createExchangeApiKey($user, $exchange), ['is_child_bot' => true]);

        $record = app(BotCopyExecutionCoverageService::class)->record($child, 'open', [
            'target_results' => [
                ['bot_execution_target_id' => 1, 'status' => 'success'],
                ['bot_execution_target_id' => 2, 'status' => 'pending'],
            ],
        ]);

        $this->assertNull($record);
        $this->assertSame([], app(BotCopyExecutionCoverageService::class)->latestForBotIds([$child->id]));
    }
}

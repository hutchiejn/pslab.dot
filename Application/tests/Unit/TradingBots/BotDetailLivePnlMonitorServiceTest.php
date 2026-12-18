<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Models\ExchangeApiKey;
use App\Services\TradingBots\BotDetailLivePnlMonitorService;
use Tests\TestCase;

class BotDetailLivePnlMonitorServiceTest extends TestCase
{
    private function fixture(array $targetIds = [18, 19, 20, 21]): array
    {
        $bot = new Bot();
        $bot->forceFill(['id' => 11]);
        $targets = [];
        $positions = [];
        foreach ($targetIds as $targetId) {
            $account = new ExchangeApiKey();
            $account->forceFill(['id' => $targetId, 'name' => 'account-' . $targetId]);
            $target = new BotExecutionTarget();
            $target->forceFill(['id' => $targetId, 'bot_id' => 11]);
            $target->setRelation('exchangeApiKey', $account);
            $targets[] = $target;
            $position = new BotPosition();
            $position->forceFill(['id' => $targetId + 85, 'bot_id' => 11,
                'bot_execution_target_id' => $targetId, 'price_entry' => 2380,
                'contracts' => '0.02', 'side' => 'buy']);
            $positions[] = $position;
        }
        $bot->setRelation('executionTargets', new \Illuminate\Database\Eloquent\Collection($targets));
        return [$bot, collect($positions)];
    }

    public function test_seven_independent_targets_are_projected_without_a_four_exchange_limit(): void
    {
        [$bot, $positions] = $this->fixture(range(18, 24));
        $results = [];
        foreach ($positions as $p) {
            $results[$p->id] = ['status' => 'live', 'pnl' => 0.1, 'margin' => 20.0,
                'calculated_at' => '2026-10-20T09:00:00Z'];
        }
        $monitor = (new BotDetailLivePnlMonitorService())->project($bot, $positions, $results, 7);
        $this->assertTrue($monitor['complete']);
        $this->assertCount(7, $monitor['targets']);
        $this->assertSame(7, $monitor['available_count']);
        $this->assertEqualsWithDelta(0.7, $monitor['combined_pnl'], 0.000001);
        $this->assertEqualsWithDelta(0.5, $monitor['combined_roi'], 0.000001);
        $this->assertSame('24', $monitor['targets'][6]['id']);
        $this->assertEqualsWithDelta(2380, $monitor['targets'][6]['entry'], 0.001);
        $this->assertEqualsWithDelta(0.02, $monitor['targets'][6]['quantity'], 0.000001);
    }

    public function test_one_execution_target_uses_the_same_projection(): void
    {
        [$bot, $positions] = $this->fixture([18]);
        $actual = (new BotDetailLivePnlMonitorService())->project($bot, $positions,
            [103 => ['status' => 'live', 'pnl' => 0.2, 'margin' => 20]], 1);
        $this->assertTrue($actual['complete']);
        $this->assertCount(1, $actual['targets']);
        $this->assertEqualsWithDelta(0.2, $actual['combined_pnl'], 0.000001);
    }

    public function test_many_targets_with_a_capped_inventory_never_claim_full_coverage(): void
    {
        [$bot, $positions] = $this->fixture(range(18, 72));
        $results = [];
        foreach ($positions as $p) {
            $results[$p->id] = ['status' => 'live', 'pnl' => 1.0, 'margin' => 20];
        }
        $monitor = (new BotDetailLivePnlMonitorService())->project($bot, $positions->take(50), $results, 55);
        $this->assertTrue($monitor['limited']);
        $this->assertNull($monitor['combined_pnl']);
        $this->assertNull($monitor['combined_roi']);
        $this->assertSame(50, $monitor['available_count']);
        $this->assertCount(55, $monitor['targets']);
    }

    public function test_complete_aggregate_uses_all_four_positions_and_verified_margin(): void
    {
        [$bot, $positions] = $this->fixture();
        $results = [];
        foreach ($positions as $pos) {
            $results[$pos->id] = ['status' => 'live', 'pnl' => 0.25, 'margin' => 25.0,
                'message' => 'Exchange-reported unrealized P&L', 'calculated_at' => '2026-10-20T09:00:00Z'];
        }
        $result = (new BotDetailLivePnlMonitorService())->project($bot, $positions, $results, 4);
        $this->assertTrue($result['complete']);
        $this->assertEqualsWithDelta(1.0, $result['combined_pnl'], 0.00000001);
        $this->assertEqualsWithDelta(1.0, $result['combined_roi'], 0.00000001);
        $this->assertSame(4, $result['available_count']);
        $this->assertCount(4, $result['targets']);
    }

    public function test_missing_exchange_does_not_get_summed_as_zero(): void
    {
        [$bot, $positions] = $this->fixture();
        $results = [];
        foreach ($positions as $pos) $results[$pos->id] = ['status' => 'live', 'pnl' => 0.25, 'margin' => 25];
        $results[105] = ['status' => 'unavailable', 'pnl' => null, 'message' => 'Not verified'];
        $result = (new BotDetailLivePnlMonitorService())->project($bot, $positions, $results, 4);
        $this->assertFalse($result['complete']);
        $this->assertNull($result['combined_pnl']);
        $this->assertNull($result['combined_roi']);
        $this->assertSame(3, $result['available_count']);
        $this->assertSame('Partial P&L', $result['label']);
    }

    public function test_margin_missing_suppresses_roi_but_keeps_complete_pnl(): void
    {
        [$bot, $positions] = $this->fixture();
        $results = [];
        foreach ($positions as $pos) $results[$pos->id] = ['status' => 'live', 'pnl' => -0.05, 'margin' => null];
        $result = (new BotDetailLivePnlMonitorService())->project($bot, $positions, $results, 4);
        $this->assertTrue($result['complete']);
        $this->assertEqualsWithDelta(-0.2, $result['combined_pnl'], 0.00000001);
        $this->assertNull($result['combined_roi']);
    }

    public function test_estimates_are_labelled_and_capped_inventory_suppresses_total(): void
    {
        [$bot, $positions] = $this->fixture();
        $results = [];
        foreach ($positions as $pos) $results[$pos->id] = ['status' => 'estimated', 'pnl' => 0.05, 'margin' => 25];
        $service = new BotDetailLivePnlMonitorService();
        $estimated = $service->project($bot, $positions, $results, 4);
        $this->assertTrue($estimated['complete']);
        $this->assertSame('Includes estimated P&L', $estimated['label']);
        $limited = $service->project($bot, $positions, $results, 51);
        $this->assertNull($limited['combined_pnl']);
        $this->assertSame('Inventory limit reached', $limited['label']);
    }

    public function test_unattributed_position_disables_total(): void
    {
        [$bot, $positions] = $this->fixture();
        $orphan = new BotPosition();
        $orphan->forceFill(['id' => 106, 'bot_id' => 11, 'bot_execution_target_id' => null, 'price_entry' => 2380, 'contracts' => 0.02]);
        $positions->push($orphan);
        $results = [];
        foreach ($positions as $pos) $results[$pos->id] = ['status' => 'live', 'pnl' => 0.05, 'margin' => 25];
        $actual = (new BotDetailLivePnlMonitorService())->project($bot, $positions, $results, 5);
        $this->assertNull($actual['combined_pnl']);
        $this->assertSame('unattributed', $actual['targets'][array_key_last($actual['targets'])]['id']);
    }
}

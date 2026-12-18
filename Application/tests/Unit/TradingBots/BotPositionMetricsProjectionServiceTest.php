<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\TradingBots\BotPositionMetricsProjectionService;
use Tests\TestCase;

class BotPositionMetricsProjectionServiceTest extends TestCase
{
    public function test_futures_prefers_authoritative_unrealized_pnl_and_initial_margin(): void
    {
        $bot = $this->bot('futures', 10);
        $position = $this->position('buy', 2, 100);

        $metrics = (new BotPositionMetricsProjectionService())->project($bot, $position, [
            'quantity' => 2,
            'average_entry_price' => 100,
            'current_price' => 110,
            'unrealized_pnl' => 17.5,
            'position_initial_margin' => 22,
        ]);

        $this->assertSame(17.5, $metrics['unrealized_pnl']);
        $this->assertSame(22.0, $metrics['position_initial_margin']);
        $this->assertSame(79.5455, $metrics['unrealized_roi_percentage']);
    }

    public function test_futures_fallback_supports_long_and_short_and_ignores_added_collateral(): void
    {
        $service = new BotPositionMetricsProjectionService();
        $bot = $this->bot('futures', 10);
        $long = $this->position('buy', 2, 100, ['manual_added_margin_total' => 500]);
        $short = $this->position('sell', 2, 100, ['manual_added_margin_total' => 500]);

        $longMetrics = $service->project($bot, $long, [
            'quantity' => 2,
            'average_entry_price' => 100,
            'current_price' => 110,
        ]);
        $shortMetrics = $service->project($bot, $short, [
            'quantity' => -2,
            'average_entry_price' => 100,
            'current_price' => 90,
        ]);

        $this->assertSame(20.0, $longMetrics['unrealized_pnl']);
        $this->assertSame(22.0, $longMetrics['position_initial_margin']);
        $this->assertSame(90.9091, $longMetrics['unrealized_roi_percentage']);
        $this->assertSame(20.0, $shortMetrics['unrealized_pnl']);
        $this->assertSame(18.0, $shortMetrics['position_initial_margin']);
        $this->assertSame(111.1111, $shortMetrics['unrealized_roi_percentage']);
    }

    public function test_spot_uses_weighted_cost_basis_and_scale_in_increases_roi_denominator(): void
    {
        $service = new BotPositionMetricsProjectionService();
        $bot = $this->bot('spot', 1);
        $position = $this->position('buy', 1, 100);

        $before = $service->project($bot, $position, [], 110);
        $weightedEntry = $service->weightedAverageEntry(1, 100, 1, 110);
        $position->contracts = 2;
        $position->price_entry = $weightedEntry;
        $after = $service->project($bot, $position, [], 110);

        $this->assertSame(100.0, $before['position_cost_basis']);
        $this->assertSame(10.0, $before['unrealized_pnl']);
        $this->assertSame(10.0, $before['unrealized_roi_percentage']);
        $this->assertSame(105.0, $weightedEntry);
        $this->assertSame(210.0, $after['position_cost_basis']);
        $this->assertSame(10.0, $after['unrealized_pnl']);
        $this->assertSame(4.7619, $after['unrealized_roi_percentage']);
    }

    public function test_spot_unrealized_pnl_after_fee_adjusted_scale_in_matches_cost_basis(): void
    {
        $service = new BotPositionMetricsProjectionService();
        $bot = $this->bot('spot', 1);
        $position = $this->position('buy', 0.00255744, 77825.42042042);

        $metrics = $service->project($bot, $position, [], 77723.64);

        $this->assertEqualsWithDelta(199.03384320, $metrics['position_cost_basis'], 0.00000001);
        $this->assertEqualsWithDelta(-0.26029732, $metrics['unrealized_pnl'], 0.00000001);
    }

    public function test_scale_in_basis_uses_spot_investment_and_futures_position_initial_margin(): void
    {
        $service = new BotPositionMetricsProjectionService();
        $spot = $this->bot('spot', 1);
        $futures = $this->bot('futures', 10);
        $position = $this->position('buy', 2, 100);

        $this->assertSame(200.0, $service->scaleInBasis($spot, $position, [], 120));
        $this->assertSame(25.0, $service->scaleInBasis($futures, $position, [
            'quantity' => 2,
            'average_entry_price' => 100,
            'current_price' => 120,
            'position_initial_margin' => 25,
        ]));
    }

    private function bot(string $marketType, int $leverage): Bot
    {
        $exchange = new Exchange([
            'name' => 'Test ' . ucfirst($marketType),
            'driver' => 'test_' . $marketType,
            'vendor' => 'test',
            'market_type' => $marketType,
        ]);
        $account = new ExchangeApiKey();
        $account->setRelation('exchange', $exchange);

        $bot = new Bot(['leverage' => $leverage]);
        $bot->setRelation('exchangeApiKey', $account);

        return $bot;
    }

    private function position(string $side, float $contracts, float $entry, array $openingData = []): BotPosition
    {
        return new BotPosition([
            'side' => $side,
            'type' => $side === 'sell' ? 'short' : 'long',
            'contracts' => $contracts,
            'price_entry' => $entry,
            'pnl' => 0,
            'opening_data' => $openingData,
        ]);
    }
}

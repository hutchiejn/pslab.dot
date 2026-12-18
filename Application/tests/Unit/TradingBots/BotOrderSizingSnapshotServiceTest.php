<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\BotOrderSizingSnapshotService;
use PHPUnit\Framework\TestCase;

class BotOrderSizingSnapshotServiceTest extends TestCase
{
    public function test_fifteen_margin_at_ten_x_generates_one_hundred_fifty_notional_intent(): void
    {
        $snapshot = (new BotOrderSizingSnapshotService())->fromFill([
            'requested_notional' => 150,
            'leverage' => 10,
        ], [
            'amount' => 149.98,
            'price_entry' => 0.02462,
            'contracts' => 6092,
        ]);

        $this->assertSame(150.0, $snapshot['requested_notional']);
        $this->assertSame(15.0, $snapshot['requested_initial_margin']);
        $this->assertSame(14.998, $snapshot['executed_initial_margin_estimate']);
        $this->assertFalse($snapshot['is_exchange_margin_proof']);
    }

    public function test_fifteen_notional_is_only_one_point_five_margin_at_ten_x(): void
    {
        $service = new BotOrderSizingSnapshotService();
        $snapshot = $service->fromFill([
            'requested_notional' => 15,
            'leverage' => 10,
        ], [
            'amount' => 609 * 0.02462,
            'price_entry' => 0.02462,
            'contracts' => 609,
        ]);

        $this->assertEqualsWithDelta(1.499358, $snapshot['executed_initial_margin_estimate'], 0.0000001);
        $this->assertSame(1.5, $snapshot['requested_initial_margin']);
        $this->assertSame($snapshot['executed_initial_margin_estimate'],
            $service->executedMarginFromOpeningData([BotOrderSizingSnapshotService::KEY => $snapshot]));
    }

    public function test_old_pending_order_does_not_invent_requested_notional(): void
    {
        $snapshot = (new BotOrderSizingSnapshotService())->fromFill(['leverage' => 10], [
            'amount' => 15,
            'price_entry' => 5,
            'contracts' => 3,
        ]);
        $this->assertNull($snapshot['requested_notional']);
        $this->assertSame(1.5, $snapshot['executed_initial_margin_estimate']);
    }
}

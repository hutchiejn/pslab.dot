<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotPosition;
use App\Services\TradingBots\BotPositionCloseSyncService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class BotScheduledClosePositionScopedAccountingTest extends TestCase
{
    private function position(): BotPosition
    {
        $position = new BotPosition();
        $position->forceFill([
            'side' => 'buy',
            'price_entry' => '2450.00000000',
            'contracts' => '0.03000000',
            'created_at' => CarbonImmutable::parse('2026-10-21T05:50:10Z'),
            'close_requested_at' => CarbonImmutable::parse('2026-10-21T06:04:10Z'),
        ]);

        return $position;
    }

    private function exchangeData(int $feeAtMs): array
    {
        return [
            'order_status' => 'FILLED',
            'executed_qty' => 0.03,
            'price_exit' => 2440.99,
            'net_pnl' => -0.31687436,
            'opening_fee_total' => 0.11973320,
            'opening_fee_rows' => [
                ['time' => $feeAtMs, 'fee' => 0.11973320],
            ],
        ];
    }

    public function test_it_uses_position_lifetime_when_bitget_returns_historical_opening_fees(): void
    {
        $historicalFee = CarbonImmutable::parse('2026-10-20T05:50:10Z')->getTimestamp() * 1000;
        $result = app(BotPositionCloseSyncService::class)
            ->previewPositionScopedCloseAccounting($this->position(), $this->exchangeData($historicalFee));

        $this->assertNotNull($result);
        $this->assertSame(2440.99, $result['price_exit']);
        $this->assertSame(-0.31687436, $result['exchange_window_net_pnl']);
        $this->assertEqualsWithDelta(-0.19714116, $result['position_net_pnl'], 0.000000001);
    }

    public function test_it_preserves_valid_fees_inside_the_actual_position_lifetime(): void
    {
        $validFee = CarbonImmutable::parse('2026-10-21T05:55:00Z')->getTimestamp() * 1000;
        $result = app(BotPositionCloseSyncService::class)
            ->previewPositionScopedCloseAccounting($this->position(), $this->exchangeData($validFee));

        $this->assertNotNull($result);
        $this->assertSame(-0.31687436, $result['position_net_pnl']);
    }

    public function test_it_rejects_missing_or_invalid_verified_net_pnl(): void
    {
        $fee = CarbonImmutable::parse('2026-10-21T05:55:00Z')->getTimestamp() * 1000;
        foreach ([null, 'NaN', INF] as $invalid) {
            $data = $this->exchangeData($fee);
            $data['net_pnl'] = $invalid;
            $this->assertNull(app(BotPositionCloseSyncService::class)
                ->previewPositionScopedCloseAccounting($this->position(), $data));
        }
    }

    public function test_no_adjustment_when_billing_rows_are_absent(): void
    {
        $data = [
            'price_exit' => 2440.99,
            'net_pnl' => -0.31687436,
        ];
        $result = app(BotPositionCloseSyncService::class)
            ->previewPositionScopedCloseAccounting($this->position(), $data);
        $this->assertSame(-0.31687436, $result['position_net_pnl']);
    }
}

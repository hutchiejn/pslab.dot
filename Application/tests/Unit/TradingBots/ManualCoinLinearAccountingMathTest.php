<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\BotManualCoinLinearAccountingMath;
use DomainException;
use PHPUnit\Framework\TestCase;

final class ManualCoinLinearAccountingMathTest extends TestCase
{
    private function math(): BotManualCoinLinearAccountingMath
    {
        return new BotManualCoinLinearAccountingMath();
    }

    public function test_open_is_not_booked_as_realized_profit(): void
    {
        $r = $this->math()->project('open_long', 'long', '0', '0', '0.002', '50000', '0', '0', '0');
        $this->assertSame('0.002', $r['position_quantity_base']);
        $this->assertSame('50000', $r['average_entry_usdt']);
        $this->assertNull($r['net_realized_pnl_usdt']);
        $this->assertFalse($r['position_recorded']);
    }

    public function test_scale_in_weighted_entry_uses_exact_decimal_math(): void
    {
        $r = $this->math()->project('scale_in', 'long', '0.002', '50000', '0.001', '53000', '0', '0', '0');
        $this->assertSame('0.003', $r['position_quantity_base']);
        $this->assertSame('51000', $r['average_entry_usdt']);
    }

    public function test_long_close_includes_explicit_fee_and_funding(): void
    {
        $r = $this->math()->project('close', 'long', '0.002', '50000', '0.002', '51000', '0.05', '0.03', '-0.01');
        $this->assertSame('2', $r['gross_realized_pnl_usdt']);
        $this->assertSame('1.91', $r['net_realized_pnl_usdt']);
        $this->assertSame('0', $r['position_quantity_base']);
    }

    public function test_short_close_profit_uses_opposite_price_sign(): void
    {
        $r = $this->math()->project('close', 'short', '0.002', '50000', '0.002', '49000', '0.05', '0.03', '-0.01');
        $this->assertSame('2', $r['gross_realized_pnl_usdt']);
        $this->assertSame('1.91', $r['net_realized_pnl_usdt']);
    }

    public function test_loss_does_not_change_sign_from_fees(): void
    {
        $r = $this->math()->project('close', 'long', '1', '100', '1', '99', '0.1', '0.1', '0');
        $this->assertSame('-1', $r['gross_realized_pnl_usdt']);
        $this->assertSame('-1.2', $r['net_realized_pnl_usdt']);
    }

    public function test_high_price_small_size_does_not_overflow_float_product(): void
    {
        $r = $this->math()->project('close', 'long', '0.0001', '99999999', '0.0001', '99999998', '0', '0', '0');
        $this->assertSame('-0.0001', $r['gross_realized_pnl_usdt']);
    }

    public function test_partial_close_cannot_be_silently_treated_as_flat(): void
    {
        $this->expectException(DomainException::class);
        $this->math()->project('close', 'long', '1', '100', '0.5', '101', '0', '0', '0');
    }

    public function test_reversal_must_be_split(): void
    {
        $this->expectException(DomainException::class);
        $this->math()->project('reverse', 'long', '1', '100', '1', '101', '0', '0', '0');
    }

    public function test_invalid_fee_precision_fails_closed(): void
    {
        $this->expectException(DomainException::class);
        $this->math()->project('close', 'long', '1', '100', '1', '101', '0.000000001', '0', '0');
    }

    public function test_open_does_not_claim_preexisting_exposure(): void
    {
        $this->expectException(DomainException::class);
        $this->math()->project('open_short', 'short', '0.1', '100', '1', '99', '0', '0', '0');
    }

    public function test_scale_in_does_not_book_funding_as_realized_pnl(): void
    {
        $this->expectException(DomainException::class);
        $this->math()->project('scale_in', 'long', '1', '100', '1', '99', '0', '0', '0.1');
    }
}

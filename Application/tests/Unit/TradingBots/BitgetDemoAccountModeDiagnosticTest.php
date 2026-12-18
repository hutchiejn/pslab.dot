<?php

namespace Tests\Unit\TradingBots;

use App\Console\Commands\InspectBitgetDemoAccountMode;
use App\Services\Exchanges\Support\ManualCoinAuthenticatedDemoRead;
use PHPUnit\Framework\TestCase;

final class BitgetDemoAccountModeDiagnosticTest extends TestCase
{
    public function test_only_exact_signed_bitget_v3_settings_get_is_added_to_the_read_allowlist(): void
    {
        $this->assertTrue(ManualCoinAuthenticatedDemoRead::allowsReadPath('bitget_futures', '/api/v3/account/settings', [], true));
        $this->assertFalse(ManualCoinAuthenticatedDemoRead::allowsReadPath('bitget_futures', '/api/v3/account/settings', [], false));
        $this->assertFalse(ManualCoinAuthenticatedDemoRead::allowsReadPath('bitget_futures', '/api/v3/account/settings', ['uid' => 'x'], true));
        $this->assertFalse(ManualCoinAuthenticatedDemoRead::allowsReadPath('okx_futures', '/api/v3/account/settings', [], true));
        $this->assertFalse(ManualCoinAuthenticatedDemoRead::allowsReadPath('bitget_futures', '/api/v3/account/set-hold-mode', [], true));
        $this->assertTrue(ManualCoinAuthenticatedDemoRead::allowsReadPath('bitget_futures', '/api/v2/mix/account/account', ['symbol' => 'BTCUSDT'], true));
    }

    public function test_diagnostic_accepts_only_known_mode_values(): void
    {
        $this->assertSame('one_way_mode', InspectBitgetDemoAccountMode::mode('one_way_mode'));
        $this->assertSame('hedge_mode', InspectBitgetDemoAccountMode::mode('hedge_mode'));
        $this->assertSame('UNKNOWN', InspectBitgetDemoAccountMode::mode('')); 
        $this->assertSame('UNKNOWN', InspectBitgetDemoAccountMode::mode(['secret' => 'sensitive']));
    }

    public function test_classic_and_uta_disagreement_is_never_treated_as_certification(): void
    {
        $this->assertSame('CLASSIC_UTA_CONTEXT_DISAGREE', InspectBitgetDemoAccountMode::assess('hedge_mode', 'one_way_mode'));
        $this->assertSame('CLASSIC_STILL_HEDGE', InspectBitgetDemoAccountMode::assess('hedge_mode', 'UNKNOWN'));
        $this->assertSame('BOTH_REPORT_ONE_WAY_UNCERTIFIED', InspectBitgetDemoAccountMode::assess('one_way_mode', 'one_way_mode'));
        $this->assertSame('CLASSIC_MODE_UNVERIFIED', InspectBitgetDemoAccountMode::assess('UNKNOWN', 'one_way_mode'));
    }
}

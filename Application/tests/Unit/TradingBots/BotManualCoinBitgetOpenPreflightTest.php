<?php

namespace Tests\Unit\TradingBots;

use App\Services\Exchanges\Bitget\BitgetManualCoinDemoClient as Bitget;
use DomainException;
use PHPUnit\Framework\TestCase;

final class BotManualCoinBitgetOpenPreflightTest extends TestCase
{
    private function mode(): array
    {
        return ['marginCoin' => 'USDT', 'marginMode' => 'isolated',
            'posMode' => 'one_way_mode', 'assetMode' => 'single',
            'isolatedLongLever' => '4', 'isolatedShortLever' => '4'];
    }

    public function test_exact_account_evidence_passes_read_only_guard(): void
    {
        Bitget::assertConfigurationEvidence(['authorities' => ['coow']], $this->mode(), '4');
        $this->addToAssertionCount(1);
    }

    public function test_both_exchange_leverages_five_when_saved_four_is_blocked(): void
    {
        $mode = $this->mode();
        $mode['isolatedLongLever'] = '5';
        $mode['isolatedShortLever'] = '5';
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('isolatedLongLever mismatch');
        Bitget::assertConfigurationEvidence(['authorities' => ['coow']], $mode, '4');
    }

    public function test_short_leverage_mismatch_blocks_even_when_long_matches(): void
    {
        $mode = $this->mode();
        $mode['isolatedShortLever'] = '5';
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('isolatedShortLever mismatch');
        Bitget::assertConfigurationEvidence(['authorities' => ['coow']], $mode, '4');
    }

    public function test_hedge_mode_blocks_even_when_leverage_matches(): void
    {
        $mode = $this->mode();
        $mode['posMode'] = 'hedge_mode';
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('posMode mismatch');
        Bitget::assertConfigurationEvidence(['authorities' => ['coow']], $mode, '4');
    }

    public function test_missing_order_authority_blocks(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('coow missing or unverified');
        Bitget::assertConfigurationEvidence(['authorities' => ['cpow']], $this->mode(), '4');
    }

    public function test_absent_leverage_evidence_blocks(): void
    {
        $mode = $this->mode();
        unset($mode['isolatedLongLever']);
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('isolatedLongLever missing');
        Bitget::assertConfigurationEvidence(['authorities' => ['coow']], $mode, '4');
    }

    public function test_numeric_format_differences_do_not_silently_certify(): void
    {
        $mode = $this->mode();
        $mode['isolatedLongLever'] = '4.0';
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('numeric-format mismatch');
        Bitget::assertConfigurationEvidence(['authorities' => ['coow']], $mode, '4');
    }
}

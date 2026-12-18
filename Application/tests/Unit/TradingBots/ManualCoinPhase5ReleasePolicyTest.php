<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\BotManualCoinPhase5ReleaseReadinessService;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ManualCoinPhase5ReleasePolicyTest extends TestCase
{
    private function service(): BotManualCoinPhase5ReleaseReadinessService
    {
        return new BotManualCoinPhase5ReleaseReadinessService();
    }

    public function test_all_five_venues_are_audited_but_never_authorized(): void
    {
        $p = $this->service()->policy();
        self::assertSame('BLOCKED', $p['status']);
        self::assertCount(5, $p['scope']);
        self::assertTrue($p['existing_submission_and_booking_gates_closed']);
        foreach (['demo_orders_authorized', 'live_orders_authorized', 'position_booking_authorized',
            'reversal_open_authorized', 'sltp_orders_authorized', 'copy_orders_authorized',
            'rollback_or_retry_authorized'] as $key) {
            self::assertFalse($p[$key], $key);
        }
    }

    public function test_release_blockers_explicitly_include_every_unfinished_lifecycle(): void
    {
        $codes = $this->service()->policy()['blocker_codes'];
        self::assertCount(8, $codes);
        foreach (['REAL_DEMO_SUBMISSION_NOT_CERTIFIED', 'KUCOIN_SUPPORTED_DEMO_ENDPOINT_UNAVAILABLE',
            'MYSQL_CONCURRENCY_AND_CRASH_ACCEPTANCE_NOT_RECORDED',
            'REVERSAL_EXCHANGE_ACCEPTANCE_NOT_RECORDED',
            'NATIVE_PROTECTION_EXCHANGE_ACCEPTANCE_NOT_RECORDED',
            'CROSS_EXCHANGE_COPY_ACCEPTANCE_NOT_RECORDED',
            'FIVE_VENUE_DEMO_ACCEPTANCE_NOT_RECORDED',
            'SECURITY_AND_ROLLBACK_SIGNOFF_NOT_RECORDED'] as $required) {
            self::assertContains($required, $codes);
        }
    }

    public function test_audit_cannot_authorize_demo(): void
    {
        $this->expectException(LogicException::class);
        $this->service()->authorizeDemo();
    }

    public function test_audit_cannot_authorize_live(): void
    {
        $this->expectException(LogicException::class);
        $this->service()->authorizeLive();
    }
}

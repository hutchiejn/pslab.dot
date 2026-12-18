<?php

namespace Tests\Feature\TradingBots;

use App\Services\TradingBots\BotManualCoinPhase5ReleaseReadinessService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** No fixture drops or migrations; these tests must never change trading data. */
final class ManualMultiCoinPhase5ReleaseReadinessTest extends TestCase
{
    public function test_release_inspection_is_read_only_and_always_blocked(): void
    {
        $sql = [];
        DB::listen(static function ($query) use (&$sql): void {
            $sql[] = strtolower(ltrim((string) $query->sql));
        });
        $report = app(BotManualCoinPhase5ReleaseReadinessService::class)->inspect();
        $this->assertSame('BLOCKED', $report['status']);
        $this->assertTrue($report['read_only']);
        $this->assertFalse($report['external_requests_made']);
        $this->assertFalse($report['demo_orders_authorized']);
        $this->assertFalse($report['live_orders_authorized']);
        $this->assertFalse($report['copy_orders_authorized']);
        $this->assertNotEmpty($report['blocker_codes']);
        foreach ($sql as $statement) {
            $this->assertDoesNotMatchRegularExpression('/\A(?:insert|update|delete|replace|alter|drop|truncate|create)\b/i', $statement);
        }
    }

    public function test_report_has_no_private_trade_or_exchange_credentials(): void
    {
        $report = app(BotManualCoinPhase5ReleaseReadinessService::class)->inspect();
        $json = json_encode($report, JSON_THROW_ON_ERROR);
        foreach (['api_secret', 'passphrase', 'private_key', 'client_order_id',
            'signed_request', 'raw_response', 'access_token'] as $secretField) {
            $this->assertStringNotContainsString($secretField, $json);
        }
        foreach ($report['aggregate_counts'] as $count) {
            $this->assertIsInt($count);
            $this->assertGreaterThanOrEqual(0, $count);
        }
    }

    public function test_release_audit_command_returns_failure_exit_and_sanitized_json(): void
    {
        $exit = Artisan::call('bots:audit-manual-coin-release', ['--json' => true]);
        $this->assertSame(1, $exit, 'BLOCKED is expected; this must not report deployment success.');
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('BLOCKED', $report['status']);
        $this->assertFalse($report['demo_orders_authorized']);
        $this->assertFalse($report['live_orders_authorized']);
        $this->assertSame($report['blocker_codes'], array_values(array_unique($report['blocker_codes'])));
    }
}

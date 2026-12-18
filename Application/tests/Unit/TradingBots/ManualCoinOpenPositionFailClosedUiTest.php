<?php

namespace Tests\Unit\TradingBots;

use PHPUnit\Framework\TestCase;

/** Static UI safety contract: these assertions do not boot Laravel or contact exchanges. */
final class ManualCoinOpenPositionFailClosedUiTest extends TestCase
{
    private function view(): string
    {
        $path = dirname(__DIR__, 3).'/resources/views/user/bots/partials/manual-coin-open-position.blade.php';
        $contents = file_get_contents($path);
        $this->assertNotFalse($contents);
        return $contents;
    }

    public function test_pending_intent_disables_open_position_even_without_demo_execution(): void
    {
        $source = $this->view();
        $this->assertStringContainsString('$canSubmitOpen = $manualCoinOpenEnabled && !$manualCoinPendingIntent;', $source);
        $this->assertStringContainsString('data-can-submit="{{ $canSubmitOpen ? \'1\' : \'0\' }}"', $source);
        $this->assertStringContainsString('@disabled(!$canSubmitOpen)>Open Position', $source);
    }

    public function test_reconcile_button_remains_hidden_until_execute_succeeds(): void
    {
        $source = $this->view();
        $execute = strpos($source, "await request(urlFor('execute'),");
        $unhide = strpos($source, 'reconcile.hidden = false;');
        $reconcile = strpos($source, "await request(urlFor('reconcile'),", $execute === false ? 0 : $execute);
        $this->assertNotFalse($execute);
        $this->assertNotFalse($unhide);
        $this->assertNotFalse($reconcile);
        $this->assertSame(1, substr_count($source, 'reconcile.hidden = false;'));
        $this->assertTrue($execute < $unhide && $unhide < $reconcile);
        $this->assertStringContainsString('@if(!$manualCoinPendingExecution) hidden @endif>Reconcile trade', $source);
    }

    public function test_pending_without_execution_shows_no_send_review_guidance(): void
    {
        $source = $this->view();
        $this->assertStringContainsString('@if(!$manualCoinPendingExecution)', $source);
        $this->assertStringContainsString('Reconciliation is unavailable. Do not resubmit', $source);
    }
}

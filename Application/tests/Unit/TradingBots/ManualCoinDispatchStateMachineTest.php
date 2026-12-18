<?php

namespace Tests\Unit\TradingBots;

use App\Services\TradingBots\BotManualCoinDispatchStateMachine;
use DomainException;
use PHPUnit\Framework\TestCase;

final class ManualCoinDispatchStateMachineTest extends TestCase
{
    public function test_fence_must_be_written_before_any_potential_send(): void
    {
        $s = new BotManualCoinDispatchStateMachine();
        $this->assertSame($s::UNCERTAIN, $s->next($s::PREPARED, 'fence_before_network'));
        $this->assertFalse($s->canSubmit($s::PREPARED));
        $this->assertFalse($s->canSubmit($s::UNCERTAIN));
    }

    public function test_unknown_exchange_result_requires_reconciliation_without_retry(): void
    {
        $s = new BotManualCoinDispatchStateMachine();
        $this->assertSame($s::REVIEW, $s->next($s::UNCERTAIN, 'query_unavailable'));
        $this->assertSame($s::REVIEW, $s->next($s::REVIEW, 'query_unavailable'));
        $this->assertFalse($s->canSubmit($s::REVIEW));
    }

    public function test_matching_fill_remains_unaccounted(): void
    {
        $s = new BotManualCoinDispatchStateMachine();
        $this->assertSame($s::FILL_EVIDENCE, $s->next($s::UNCERTAIN, 'matching_fill_observed'));
        $this->assertSame($s::FILL_EVIDENCE, $s->next($s::REVIEW, 'matching_fill_observed'));
        $this->assertFalse($s->canSubmit($s::FILL_EVIDENCE));
    }

    public function test_cannot_rewind_uncertain_to_prepared(): void
    {
        $s = new BotManualCoinDispatchStateMachine();
        $this->expectException(DomainException::class);
        $s->next($s::UNCERTAIN, 'fence_before_network');
    }

    public function test_cannot_reuse_filled_order_for_new_send(): void
    {
        $s = new BotManualCoinDispatchStateMachine();
        $this->expectException(DomainException::class);
        $s->next($s::FILL_EVIDENCE, 'fence_before_network');
    }

    public function test_unknown_event_blocks(): void
    {
        $s = new BotManualCoinDispatchStateMachine();
        $this->expectException(DomainException::class);
        $s->next($s::PREPARED, 'submit_without_fence');
    }
}

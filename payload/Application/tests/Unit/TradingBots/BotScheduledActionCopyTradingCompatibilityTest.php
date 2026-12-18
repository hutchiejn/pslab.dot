<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Services\TradingBots\BotScheduledActionExchangeCompatibilityService;
use App\Services\TradingBots\BotScheduledActionService;
use Illuminate\Validation\ValidationException;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class BotScheduledActionCopyTradingCompatibilityTest extends TestCase
{
    private const PHASE_MARKER = 'SCHEDULED_ACTION_PHASE5_V2';

    public function test_scheduled_action_and_copy_trade_architecture_invariants_are_intact(): void
    {
        $compatibility = app(BotScheduledActionExchangeCompatibilityService::class);
        $checks = $compatibility->architectureChecks();

        $this->assertNotEmpty($checks);
        $this->assertTrue($compatibility->architectureReady());

        foreach ($checks as $check) {
            $this->assertTrue(
                $check['ready'],
                $check['key'] . ': ' . $check['detail']
            );
        }
    }

    public function test_parent_close_propagation_check_recognizes_locked_delegation(): void
    {
        $checks = collect(app(BotScheduledActionExchangeCompatibilityService::class)->architectureChecks())
            ->keyBy('key');

        $this->assertTrue(
            $checks->get('parent_close_propagates_to_copiers')['ready'] ?? false,
            'Close propagation must be verified through the ownership-locked wrapper and delegated implementation.'
        );
    }

    public function test_child_bot_cannot_own_a_scheduled_action(): void
    {
        $service = (new ReflectionClass(BotScheduledActionService::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(BotScheduledActionService::class, 'assertParentBot');

        $child = new Bot();
        $child->setAttribute('is_child_bot', true);

        $this->expectException(ValidationException::class);
        $method->invoke($service, $child);
    }

    public function test_parent_bot_passes_the_schedule_ownership_guard(): void
    {
        $service = (new ReflectionClass(BotScheduledActionService::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(BotScheduledActionService::class, 'assertParentBot');

        $parent = new Bot();
        $parent->setAttribute('is_child_bot', false);

        $method->invoke($service, $parent);

        $this->addToAssertionCount(1);
    }
}
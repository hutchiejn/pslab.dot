<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Models\BotScheduledAction;
use App\Services\TradingBots\BotScheduledActionTriggerService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class BotScheduledActionTriggerBindingTest extends TestCase
{
    public function test_unbound_close_binds_to_position_open_when_trigger_is_reached(): void
    {
        $service = (new ReflectionClass(BotScheduledActionTriggerService::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(BotScheduledActionTriggerService::class, 'closePositionIdAtTrigger');

        $position = new BotPosition();
        $position->setAttribute('id', 811);

        $bot = new Bot();
        $bot->setRelation('activePosition', $position);

        $scheduledAction = new BotScheduledAction();
        $scheduledAction->setAttribute('bot_position_id', null);
        $scheduledAction->setRelation('bot', $bot);

        $this->assertSame(811, $method->invoke($service, $scheduledAction));
    }

    public function test_unbound_close_has_no_target_when_bot_is_flat_at_trigger_time(): void
    {
        $service = (new ReflectionClass(BotScheduledActionTriggerService::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(BotScheduledActionTriggerService::class, 'closePositionIdAtTrigger');

        $bot = new Bot();
        $bot->setRelation('activePosition', null);

        $scheduledAction = new BotScheduledAction();
        $scheduledAction->setAttribute('bot_position_id', null);
        $scheduledAction->setRelation('bot', $bot);

        $this->assertNull($method->invoke($service, $scheduledAction));
    }

    public function test_bound_close_rejects_a_replacement_position_at_trigger_time(): void
    {
        $service = (new ReflectionClass(BotScheduledActionTriggerService::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(BotScheduledActionTriggerService::class, 'closePositionIdAtTrigger');

        $replacementPosition = new BotPosition();
        $replacementPosition->setAttribute('id', 912);

        $bot = new Bot();
        $bot->setRelation('activePosition', $replacementPosition);

        $scheduledAction = new BotScheduledAction();
        $scheduledAction->setAttribute('bot_position_id', 911);
        $scheduledAction->setRelation('bot', $bot);

        $this->assertNull($method->invoke($service, $scheduledAction));
    }
}

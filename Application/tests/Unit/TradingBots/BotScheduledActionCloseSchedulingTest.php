<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotPosition;
use App\Services\TradingBots\BotScheduledActionService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class BotScheduledActionCloseSchedulingTest extends TestCase
{
    public function test_close_schedule_can_be_unbound_when_bot_is_currently_flat(): void
    {
        $service = (new ReflectionClass(BotScheduledActionService::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(BotScheduledActionService::class, 'trackedClosePositionId');

        $bot = new Bot();
        $bot->setRelation('activePosition', null);

        $this->assertNull($method->invoke($service, $bot));
    }

    public function test_close_schedule_tracks_the_current_position_when_one_exists(): void
    {
        $service = (new ReflectionClass(BotScheduledActionService::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(BotScheduledActionService::class, 'trackedClosePositionId');

        $position = new BotPosition();
        $position->setAttribute('id', 417);

        $bot = new Bot();
        $bot->setRelation('activePosition', $position);

        $this->assertSame(417, $method->invoke($service, $bot));
    }
}
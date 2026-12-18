<?php

namespace Tests\Unit\TradingBots;

use App\Models\User;
use App\Services\TradingBots\BotScheduledActionService;
use App\Services\UserTimezoneService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

class BotScheduledActionTimezoneTest extends TestCase
{
    public function test_valid_browser_timezone_overrides_stale_account_timezone(): void
    {
        $service = (new ReflectionClass(BotScheduledActionService::class))->newInstanceWithoutConstructor();

        $timezoneProperty = new ReflectionProperty(BotScheduledActionService::class, 'timezoneService');
        $timezoneProperty->setValue($service, new UserTimezoneService());

        $method = new ReflectionMethod(BotScheduledActionService::class, 'resolveScheduleTimezone');

        $user = new User();
        $user->timezone = 'America/New_York';

        $this->assertSame(
            'Asia/Manila',
            $method->invoke($service, $user, ['scheduled_timezone' => 'Asia/Manila'])
        );
    }

    public function test_missing_or_invalid_browser_timezone_falls_back_to_account_timezone(): void
    {
        $service = (new ReflectionClass(BotScheduledActionService::class))->newInstanceWithoutConstructor();

        $timezoneProperty = new ReflectionProperty(BotScheduledActionService::class, 'timezoneService');
        $timezoneProperty->setValue($service, new UserTimezoneService());

        $method = new ReflectionMethod(BotScheduledActionService::class, 'resolveScheduleTimezone');

        $user = new User();
        $user->timezone = 'America/New_York';

        $this->assertSame(
            'America/New_York',
            $method->invoke($service, $user, [])
        );

        $this->assertSame(
            'America/New_York',
            $method->invoke($service, $user, ['scheduled_timezone' => 'Not/A_Timezone'])
        );
    }
}
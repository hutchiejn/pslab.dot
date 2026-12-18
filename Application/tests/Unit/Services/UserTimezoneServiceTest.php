<?php

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\UserTimezoneService;
use Tests\TestCase;

class UserTimezoneServiceTest extends TestCase
{
    public function test_user_timezone_resolution_prefers_the_users_saved_timezone(): void
    {
        config(['app.timezone' => 'Asia/Manila']);

        $service = app(UserTimezoneService::class);
        $user = new User([
            'timezone' => 'Asia/Singapore',
        ]);

        $this->assertSame('Asia/Singapore', $service->resolveForUser($user));
    }

    public function test_user_timezone_resolution_falls_back_to_utc_when_no_user_timezone_or_country_exists(): void
    {
        config(['app.timezone' => 'Asia/Manila']);

        $service = app(UserTimezoneService::class);
        $user = new User();

        $this->assertSame('UTC', $service->resolveForUser($user));
    }
}

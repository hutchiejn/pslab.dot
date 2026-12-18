<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use PHPUnit\Framework\TestCase;

class PublicBotPlanAccessTest extends TestCase
{
    public function test_null_or_empty_plan_ids_means_all_active_plans(): void
    {
        $bot = new Bot();
        $bot->public_access_plan_ids = null;

        $this->assertTrue($bot->isPublicAccessAvailableToAllPlans());
        $this->assertTrue($bot->allowsPublicAccessForPlanId(1));
        $this->assertFalse($bot->allowsPublicAccessForPlanId(null));

        $bot->public_access_plan_ids = [];

        $this->assertTrue($bot->isPublicAccessAvailableToAllPlans());
        $this->assertTrue($bot->allowsPublicAccessForPlanId(999));
    }

    public function test_selected_plan_ids_are_normalized_and_enforced(): void
    {
        $bot = new Bot();
        $bot->public_access_plan_ids = ['2', 3, '3', 0, null];

        $this->assertFalse($bot->isPublicAccessAvailableToAllPlans());
        $this->assertSame([2, 3], $bot->getPublicAccessPlanIds());
        $this->assertTrue($bot->allowsPublicAccessForPlanId(2));
        $this->assertTrue($bot->allowsPublicAccessForPlanId(3));
        $this->assertFalse($bot->allowsPublicAccessForPlanId(4));
        $this->assertFalse($bot->allowsPublicAccessForPlanId(null));
    }
}
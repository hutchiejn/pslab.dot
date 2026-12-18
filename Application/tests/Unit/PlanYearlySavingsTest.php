<?php

namespace Tests\Unit;

use App\Models\Plan;
use App\Services\PlanDisplayService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class PlanYearlySavingsTest extends TestCase
{
    public function test_it_calculates_yearly_savings_from_the_matching_monthly_plan(): void
    {
        $result = (new PlanDisplayService)->getYearlySavings(
            new Collection([$this->plan(1, ' Investor ', Plan::INTERVAL_MONTHLY, 59)]),
            new Collection([$this->plan(2, 'investor', Plan::INTERVAL_YEARLY, 531)])
        );

        $this->assertSame(25, $result['badge_percentage']);
        $this->assertFalse($result['badge_is_up_to']);
        $this->assertSame([
            'annual_price' => 531.0,
            'monthly_equivalent' => 44.25,
            'annual_savings' => 177.0,
            'percentage' => 25,
        ], $result['by_plan_id'][2]);
    }

    public function test_badge_uses_up_to_when_tier_percentages_differ(): void
    {
        $result = (new PlanDisplayService)->getYearlySavings(
            new Collection([
                $this->plan(1, 'Starter', Plan::INTERVAL_MONTHLY, 20),
                $this->plan(2, 'Trader', Plan::INTERVAL_MONTHLY, 50),
            ]),
            new Collection([
                $this->plan(3, 'Starter', Plan::INTERVAL_YEARLY, 192),
                $this->plan(4, 'Trader', Plan::INTERVAL_YEARLY, 450),
            ])
        );

        $this->assertSame(25, $result['badge_percentage']);
        $this->assertTrue($result['badge_is_up_to']);
        $this->assertSame(20, $result['by_plan_id'][3]['percentage']);
        $this->assertSame(25, $result['by_plan_id'][4]['percentage']);
    }

    public function test_it_omits_unmatched_or_non_discounted_yearly_plans(): void
    {
        $result = (new PlanDisplayService)->getYearlySavings(
            new Collection([$this->plan(1, 'Starter', Plan::INTERVAL_MONTHLY, 20)]),
            new Collection([
                $this->plan(2, 'Different tier', Plan::INTERVAL_YEARLY, 180),
                $this->plan(3, 'Starter', Plan::INTERVAL_YEARLY, 240),
            ])
        );

        $this->assertSame([], $result['by_plan_id']);
        $this->assertNull($result['badge_percentage']);
        $this->assertFalse($result['badge_is_up_to']);
    }

    private function plan(int $id, string $name, int $interval, float $price): Plan
    {
        $plan = new Plan([
            'name' => $name,
            'interval' => $interval,
            'price' => $price,
            'is_free' => false,
        ]);
        $plan->setAttribute($plan->getKeyName(), $id);

        return $plan;
    }
}

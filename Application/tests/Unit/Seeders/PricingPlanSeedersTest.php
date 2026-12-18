<?php

namespace Tests\Unit\Seeders;

use App\Models\Plan;
use Database\Seeders\PlansTableSeeder;
use Database\Seeders\SampleFeaturedPlansSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalPlanScriptSchema;
use Tests\TestCase;

class PricingPlanSeedersTest extends TestCase
{
    use UsesMinimalPlanScriptSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalPlanScriptSchema();

        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('max_tradingview_usernames')->nullable();
        });

        DB::table('scripts')->insert([
            'name' => 'Seeder Script',
            'slug' => 'seeder-script',
            'is_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_plans_table_seeder_does_not_overwrite_existing_pricing_plan_values(): void
    {
        $plan = Plan::query()->create([
            'name' => 'Monthly Basic',
            'short_description' => 'Admin edited description',
            'interval' => Plan::INTERVAL_MONTHLY,
            'price' => 44.00,
            'scripts' => [99],
            'advertisements' => false,
            'custom_features' => [
                ['name' => 'Admin edited feature'],
            ],
            'max_tradingview_usernames' => 7,
            'is_free' => false,
            'is_featured' => true,
        ]);

        (new PlansTableSeeder())->run();

        $plan->refresh();

        $this->assertSame(44.00, (float) $plan->price);
        $this->assertSame('Admin edited description', $plan->short_description);
        $this->assertSame([99], $plan->scripts);
        $this->assertSame(7, $plan->max_tradingview_usernames);
        $this->assertTrue((bool) $plan->is_featured);
    }

    public function test_sample_featured_plans_seeder_does_not_overwrite_existing_pricing_or_stripe_values(): void
    {
        $plan = Plan::query()->create([
            'name' => 'Featured Monthly Pro',
            'short_description' => 'Admin edited pro plan',
            'interval' => Plan::INTERVAL_MONTHLY,
            'price' => 88.00,
            'stripe_product_id' => 'prod_existing',
            'stripe_price_id' => 'price_existing',
            'scripts' => [123],
            'advertisements' => true,
            'custom_features' => [
                ['name' => 'Admin pro feature'],
            ],
            'max_tradingview_usernames' => 9,
            'is_free' => false,
            'is_featured' => false,
        ]);

        (new SampleFeaturedPlansSeeder())->run();

        $plan->refresh();

        $this->assertSame(88.00, (float) $plan->price);
        $this->assertSame('prod_existing', $plan->stripe_product_id);
        $this->assertSame('price_existing', $plan->stripe_price_id);
        $this->assertSame([123], $plan->scripts);
        $this->assertSame(9, $plan->max_tradingview_usernames);
        $this->assertFalse((bool) $plan->is_featured);
    }

}

<?php

namespace Tests\Unit;

use App\Models\Exchange;
use App\Models\Plan;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalBillingSchema;
use Tests\TestCase;

class PlanExchangeDisplayTest extends TestCase
{
    use UsesMinimalBillingSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalBillingSchema();

        Schema::create('exchanges', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('driver')->nullable();
            $table->string('vendor')->nullable();
            $table->string('market_type')->nullable();
            $table->string('logo_url')->nullable();
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
        });
    }

    public function test_pricing_cards_name_multi_exchange_bots_and_show_the_effective_limit(): void
    {
        $singleExchange = Plan::factory()->create([
            'multi_exchange_enabled' => false,
            'max_exchanges_per_bot' => 9,
        ]);
        $multiExchange = Plan::factory()->create([
            'multi_exchange_enabled' => true,
            'max_exchanges_per_bot' => 4,
        ]);

        $cards = $this->view('partials.pricing.plan-cards', [
            'planGroups' => collect([['plans' => collect([$singleExchange, $multiExchange])]]),
        ]);

        $cards->assertSeeTextInOrder([
            'One exchange account per bot.',
            'Multi-exchange bots are unavailable.',
            'Multi-Exchange Bots',
            'Up to 4 accounts per bot',
        ]);
        $cards->assertDontSeeText('Up to 9 accounts per bot');
    }

    public function test_limited_plan_exchange_display_items_include_selected_logos(): void
    {
        $binance = Exchange::query()->create([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'logo_url' => 'https://cdn.example.test/binance.png',
            'is_visible' => true,
        ]);
        Exchange::query()->create([
            'name' => 'Bybit Futures',
            'driver' => Exchange::DRIVER_BYBIT_FUTURES,
            'vendor' => Exchange::VENDOR_BYBIT,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'logo_url' => 'https://cdn.example.test/bybit.png',
            'is_visible' => true,
        ]);
        $plan = Plan::factory()->create([
            'allowed_exchange_ids' => [(int) $binance->id],
        ]);

        $items = $plan->getAllowedExchangeDisplayItems();

        $this->assertSame([
            [
                'label' => 'Binance',
                'logo_url' => 'https://cdn.example.test/binance.png',
                'market_types' => ['futures'],
            ],
        ], $items);

        $this->view('partials.pricing.plan-cards', ['planGroups' => collect([['plans' => collect([$plan])]])])
            ->assertSee('aria-label="Futures exchanges"', false)
            ->assertDontSee('aria-label="Spot exchanges"', false);
    }

    public function test_all_exchange_plan_display_items_include_visible_exchange_logos(): void
    {
        Exchange::query()->create([
            'name' => 'Binance Futures',
            'driver' => Exchange::DRIVER_BINANCE_FUTURES,
            'vendor' => Exchange::VENDOR_BINANCE,
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'logo_url' => 'https://cdn.example.test/binance.png',
            'is_visible' => true,
        ]);
        Exchange::query()->create([
            'name' => 'Hidden Exchange',
            'driver' => 'hidden_exchange',
            'vendor' => 'hidden',
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'logo_url' => 'https://cdn.example.test/hidden.png',
            'is_visible' => false,
        ]);
        $plan = Plan::factory()->create([
            'allowed_exchange_ids' => [],
        ]);

        $items = $plan->getAllowedExchangeDisplayItems();

        $this->assertContains([
            'label' => 'Binance',
            'logo_url' => 'https://cdn.example.test/binance.png',
            'market_types' => ['futures'],
        ], $items);
        $this->assertNotContains('Hidden Exchange', array_column($items, 'label'));
    }

    public function test_spot_and_futures_variants_are_grouped_under_one_exchange_vendor(): void
    {
        $futures = Exchange::query()->create([
            'name' => 'Acme Futures',
            'driver' => 'acme_futures',
            'vendor' => 'acme',
            'market_type' => Exchange::MARKET_TYPE_FUTURES,
            'logo_url' => 'https://cdn.example.test/acme.png',
            'is_visible' => true,
        ]);
        $spot = Exchange::query()->create([
            'name' => 'Acme Spot',
            'driver' => 'acme_spot',
            'vendor' => 'acme',
            'market_type' => Exchange::MARKET_TYPE_SPOT,
            'logo_url' => 'https://cdn.example.test/acme.png',
            'is_visible' => true,
        ]);
        $plan = Plan::factory()->create([
            'allowed_exchange_ids' => [(int) $futures->id, (int) $spot->id],
        ]);

        $this->assertSame([
            [
                'label' => 'Acme',
                'logo_url' => 'https://cdn.example.test/acme.png',
                'market_types' => ['futures', 'spot'],
            ],
        ], $plan->getAllowedExchangeDisplayItems());
    }
}

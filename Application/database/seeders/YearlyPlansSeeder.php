<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class YearlyPlansSeeder extends Seeder
{
    private const TIERS = [
        'starter' => [
            'name' => 'Starter',
            'description' => 'Perfect to get started',
            'monthly_price' => 29.00,
            'max_active_bots' => 10,
            'max_margin_per_bot' => 150.00,
            'allow_bot_sharing' => false,
            'is_featured' => false,
        ],
        'investor' => [
            'name' => 'Investor',
            'description' => 'Best for disciplined traders',
            'monthly_price' => 59.00,
            'max_active_bots' => 30,
            'max_margin_per_bot' => 500.00,
            'allow_bot_sharing' => true,
            'is_featured' => true,
        ],
        'trader' => [
            'name' => 'Trader',
            'description' => 'For active traders',
            'monthly_price' => 99.00,
            'max_active_bots' => 50,
            'max_margin_per_bot' => 2000.00,
            'allow_bot_sharing' => true,
            'is_featured' => false,
        ],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('YearlyPlansSeeder is for testing only.');
        }

        DB::transaction(function () {
            foreach (self::TIERS as $key => $tier) {
                $periods = [
                    Plan::INTERVAL_MONTHLY => ['name' => 'monthly', 'price' => $tier['monthly_price']],
                    Plan::INTERVAL_YEARLY => [
                        'name' => 'yearly',
                        'price' => round($tier['monthly_price'] * 12 * 0.75, 2),
                    ],
                ];

                foreach ($periods as $interval => $period) {
                    Plan::query()->updateOrCreate(
                        [
                            'name' => $tier['name'],
                            'interval' => $interval,
                        ],
                        [
                            'short_description' => $tier['description'],
                            'price' => $period['price'],
                            'stripe_product_id' => 'prod_test_'.$key,
                            'stripe_price_id' => 'price_test_'.$period['name'].'_'.$key,
                            'scripts' => [],
                            'advertisements' => false,
                            'custom_features' => [],
                            'max_tradingview_usernames' => null,
                            'max_active_bots' => $tier['max_active_bots'],
                            'max_margin_per_bot' => $tier['max_margin_per_bot'],
                            'allow_bot_sharing' => $tier['allow_bot_sharing'],
                            'allowed_exchange_ids' => [],
                            'is_free' => false,
                            'is_featured' => $tier['is_featured'],
                        ]
                    );
                }
            }
        });
    }
}

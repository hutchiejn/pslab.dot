<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlansTableSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Monthly Plan',
                'short_description' => 'Full access to all features, billed monthly.',
                'interval' => Plan::INTERVAL_MONTHLY,
                'price' => 200.00,
                'stripe_product_id' => 'prod_UrG6XSjJ1WKQHq',
                'stripe_price_id' => 'price_1TrXaRRtsOGIIsiiWjfAShLx',
                'is_free' => false,
                'is_featured' => true,
            ],
            [
                'name' => 'Daily Plan',
                'short_description' => 'Full access to all features, billed daily.',
                'interval' => Plan::INTERVAL_DAILY,
                'price' => 100.00,
                'stripe_product_id' => 'prod_UCrz59PpT9yFFe',
                'stripe_price_id' => 'price_1TrVOKRtsOGIIsii8FodFej9',
                'is_free' => false,
                'is_featured' => false,
            ],
        ];

        foreach ($plans as $data) {
            Plan::updateOrCreate(
                ['stripe_price_id' => $data['stripe_price_id']],
                $data
            );
        }
    }
}

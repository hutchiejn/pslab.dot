<?php

namespace Database\Seeders;

use App\Models\Market;
use Illuminate\Database\Seeder;

class MarketSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $markets = [
            [
                'name' => 'Crypto',
                'slug' => 'crypto',
                'description' => 'Cryptocurrency trading scripts for Bitcoin, Ethereum, and other digital assets',
            ],
            [
                'name' => 'Stocks',
                'slug' => 'stocks',
                'description' => 'Stock market trading scripts for equities and shares',
            ],
            [
                'name' => 'Forex',
                'slug' => 'forex',
                'description' => 'Foreign exchange trading scripts for currency pairs',
            ],
            [
                'name' => 'Commodities',
                'slug' => 'commodities',
                'description' => 'Commodity trading scripts for gold, oil, and other raw materials',
            ],
            [
                'name' => 'Indices',
                'slug' => 'indices',
                'description' => 'Index trading scripts for S&P 500, NASDAQ, and other market indices',
            ],
        ];

        foreach ($markets as $market) {
            Market::updateOrCreate(
                ['slug' => $market['slug']],  // Search by slug
                $market                         // Update or insert this data
            );
        }
        
        $this->command->info('Markets seeded successfully!');
    }
}

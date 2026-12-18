<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Ensure we have Binance Futures and Binance Spot exchanges
        $existsFutures = DB::table('exchanges')->where('name', 'Binance Futures')->exists();
        $existsSpot = DB::table('exchanges')->where('name', 'Binance Spot')->exists();

        if (!$existsFutures) {
            DB::table('exchanges')->insert([
                'name' => 'Binance Futures',
                'description' => 'Binance Perpetual Futures',
                'link' => 'https://www.binance.com/en/futures',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/270.png',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (!$existsSpot) {
            DB::table('exchanges')->insert([
                'name' => 'Binance Spot',
                'description' => 'Binance Spot Trading',
                'link' => 'https://www.binance.com/en/trade',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/270.png',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('exchanges')->where('name', 'Binance Futures')->delete();
        DB::table('exchanges')->where('name', 'Binance Spot')->delete();
    }
};

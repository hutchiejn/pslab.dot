<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exchange = DB::table('exchanges')->where('name', 'Bybit Futures')->first();

        $metadata = [
            'driver' => 'bybit_futures',
            'vendor' => 'bybit',
            'market_type' => 'futures',
            'description' => 'Bybit USDT Perpetual Futures',
            'link' => 'https://www.bybit.com',
            'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/524.png',
            'updated_at' => now(),
        ];

        if ($exchange) {
            DB::table('exchanges')
                ->where('id', $exchange->id)
                ->update($metadata);

            return;
        }

        DB::table('exchanges')->insert(array_merge($metadata, [
            'name' => 'Bybit Futures',
            'is_visible' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    public function down(): void
    {
        DB::table('exchanges')
            ->where('driver', 'bybit_futures')
            ->update([
                'driver' => null,
                'vendor' => null,
                'market_type' => null,
            ]);
    }
};

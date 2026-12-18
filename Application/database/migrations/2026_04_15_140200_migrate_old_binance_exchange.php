<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Get the Binance Spot and Binance Futures exchange IDs
        $binanceSpot = DB::table('exchanges')->where('name', 'Binance Spot')->first();
        $binanceFutures = DB::table('exchanges')->where('name', 'Binance Futures')->first();
        $binance = DB::table('exchanges')->where('name', 'Binance')->first();

        // If old Binance exchange exists and we have the new ones, map old accounts to Futures (default behavior)
        if ($binance && $binanceFutures) {
            DB::table('exchange_api_keys')
                ->where('exchange_id', $binance->id)
                ->update(['exchange_id' => $binanceFutures->id]);
        }
    }

    public function down(): void
    {
        // No rollback needed for this migration
    }
};

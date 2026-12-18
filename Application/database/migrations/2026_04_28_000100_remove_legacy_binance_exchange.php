<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $legacyBinance = DB::table('exchanges')->where('name', 'Binance')->first();
        $binanceFutures = DB::table('exchanges')->where('name', 'Binance Futures')->first();

        if (!$legacyBinance || !$binanceFutures) {
            return;
        }

        DB::transaction(function () use ($legacyBinance, $binanceFutures): void {
            DB::table('exchange_api_keys')
                ->where('exchange_id', $legacyBinance->id)
                ->update(['exchange_id' => $binanceFutures->id]);

            $legacySymbols = DB::table('symbols')
                ->where('exchange_id', $legacyBinance->id)
                ->orderBy('id')
                ->get();

            foreach ($legacySymbols as $symbol) {
                $symbolExistsOnFutures = DB::table('symbols')
                    ->where('exchange_id', $binanceFutures->id)
                    ->where('name', $symbol->name)
                    ->exists();

                if ($symbolExistsOnFutures) {
                    DB::table('symbols')->where('id', $symbol->id)->delete();
                    continue;
                }

                DB::table('symbols')
                    ->where('id', $symbol->id)
                    ->update(['exchange_id' => $binanceFutures->id]);
            }

            $hasReferences = DB::table('exchange_api_keys')->where('exchange_id', $legacyBinance->id)->exists()
                || DB::table('symbols')->where('exchange_id', $legacyBinance->id)->exists();

            if (!$hasReferences) {
                DB::table('exchanges')->where('id', $legacyBinance->id)->delete();
            }
        });
    }

    public function down(): void
    {
        // Irreversible cleanup migration.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $addMarketType = !Schema::hasColumn('symbol_prices', 'market_type');
        $addMode = !Schema::hasColumn('symbol_prices', 'mode');

        if ($addMarketType || $addMode) {
            Schema::table('symbol_prices', function (Blueprint $table) use ($addMarketType, $addMode) {
                if ($addMarketType) {
                    $table->string('market_type', 20)->default('futures')->after('symbol');
                }

                if ($addMode) {
                    $table->string('mode', 20)->default('testnet')->after('market_type');
                }
            });
        }

        // symbol_prices is an ephemeral cache. Existing rows do not carry enough
        // information to distinguish Spot/Futures and Live/Testnet safely.
        DB::table('symbol_prices')->delete();

        if (Schema::hasIndex('symbol_prices', 'symbol_prices_exchange_symbol_unique')) {
            Schema::table('symbol_prices', function (Blueprint $table) {
                $table->dropUnique('symbol_prices_exchange_symbol_unique');
            });
        }

        if (!Schema::hasIndex('symbol_prices', 'symbol_prices_market_identity_unique')) {
            Schema::table('symbol_prices', function (Blueprint $table) {
                $table->unique(
                    ['exchange', 'symbol', 'market_type', 'mode'],
                    'symbol_prices_market_identity_unique'
                );
            });
        }
    }

    public function down(): void
    {
        DB::table('symbol_prices')->delete();

        if (Schema::hasIndex('symbol_prices', 'symbol_prices_market_identity_unique')) {
            Schema::table('symbol_prices', function (Blueprint $table) {
                $table->dropUnique('symbol_prices_market_identity_unique');
            });
        }

        $dropMarketType = Schema::hasColumn('symbol_prices', 'market_type');
        $dropMode = Schema::hasColumn('symbol_prices', 'mode');

        if ($dropMarketType || $dropMode) {
            Schema::table('symbol_prices', function (Blueprint $table) use ($dropMarketType, $dropMode) {
                if ($dropMode) {
                    $table->dropColumn('mode');
                }

                if ($dropMarketType) {
                    $table->dropColumn('market_type');
                }
            });
        }

        if (!Schema::hasIndex('symbol_prices', 'symbol_prices_exchange_symbol_unique')) {
            Schema::table('symbol_prices', function (Blueprint $table) {
                $table->unique(['exchange', 'symbol']);
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exchanges', function (Blueprint $table) {
            if (!Schema::hasColumn('exchanges', 'driver')) {
                $table->string('driver', 80)->nullable()->after('name')->index();
            }

            if (!Schema::hasColumn('exchanges', 'vendor')) {
                $table->string('vendor', 80)->nullable()->after('driver')->index();
            }

            if (!Schema::hasColumn('exchanges', 'market_type')) {
                $table->string('market_type', 30)->nullable()->after('vendor')->index();
            }
        });

        DB::table('exchanges')
            ->select(['id', 'name'])
            ->orderBy('id')
            ->get()
            ->each(function ($exchange) {
                $name = strtolower(trim((string) $exchange->name));

                if (!str_contains($name, 'binance')) {
                    return;
                }

                $isSpot = str_contains($name, 'spot');

                DB::table('exchanges')
                    ->where('id', $exchange->id)
                    ->update([
                        'driver' => $isSpot ? 'binance_spot' : 'binance_futures',
                        'vendor' => 'binance',
                        'market_type' => $isSpot ? 'spot' : 'futures',
                    ]);
            });
    }

    public function down(): void
    {
        Schema::table('exchanges', function (Blueprint $table) {
            foreach (['market_type', 'vendor', 'driver'] as $column) {
                if (Schema::hasColumn('exchanges', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

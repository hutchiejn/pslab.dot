<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('symbols') || Schema::hasColumn('symbols', 'ranking')) {
            return;
        }

        Schema::table('symbols', function (Blueprint $table) {
            $table->unsignedInteger('ranking')->nullable()->after('logo_url')->index();
        });

        $this->backfillRankings();
    }

    protected function backfillRankings(): void
    {
        $exchangeIds = DB::table('symbols')
            ->select('exchange_id')
            ->distinct()
            ->pluck('exchange_id');

        foreach ($exchangeIds as $exchangeId) {
            $symbols = DB::table('symbols')
                ->where('exchange_id', $exchangeId)
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id']);

            foreach ($symbols as $index => $symbol) {
                DB::table('symbols')
                    ->where('id', $symbol->id)
                    ->whereNull('ranking')
                    ->update(['ranking' => $index + 1]);
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('symbols') || !Schema::hasColumn('symbols', 'ranking')) {
            return;
        }

        Schema::table('symbols', function (Blueprint $table) {
            $table->dropColumn('ranking');
        });
    }
};

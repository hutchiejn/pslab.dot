<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('symbols') || !Schema::hasColumn('symbols', 'ranking')) {
            return;
        }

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
                    ->where(function ($query) {
                        $query->whereNull('ranking')->orWhere('ranking', '<=', 0);
                    })
                    ->update(['ranking' => $index + 1]);
            }
        }
    }

    public function down(): void
    {
        //
    }
};

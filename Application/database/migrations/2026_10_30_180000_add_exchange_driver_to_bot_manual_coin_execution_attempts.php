<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bot_manual_coin_execution_attempts')
            || Schema::hasColumn('bot_manual_coin_execution_attempts', 'exchange_driver')) {
            throw new \RuntimeException('Attempt table is absent or exchange-driver column already exists; inspect before migration.');
        }
        // Legacy Binance attempts remain nullable and may NOT be silently adopted.
        // New attempts MUST store the driver to detect exchange-record configuration drift.
        Schema::table('bot_manual_coin_execution_attempts', static function (Blueprint $table): void {
            $table->string('exchange_driver', 32)->nullable()->after('exchange_api_key_id');
        });
    }

    public function down(): void
    {
        // Explicit rollback only; do not automatically repair or backfill old attempts.
        Schema::table('bot_manual_coin_execution_attempts', static function (Blueprint $table): void {
            $table->dropColumn('exchange_driver');
        });
    }
};

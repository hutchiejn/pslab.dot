<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Explicit identity for FUTURE manual multi-coin positions. No historical
        // backfill: guessing which coin/account owned an old fill is unsafe.
        Schema::table('bot_positions', function (Blueprint $table): void {
            $table->foreignId('manual_coin_target_id')->nullable()
                ->constrained('bot_manual_coin_targets')->nullOnDelete();
            $table->string('execution_symbol', 30)->nullable();
            $table->foreignId('execution_exchange_api_key_id')->nullable()
                ->constrained('exchange_api_keys')->nullOnDelete();
            $table->index(
                ['bot_id', 'execution_exchange_api_key_id', 'execution_symbol', 'price_exit'],
                'bot_position_coin_account_lookup'
            );
        });
    }

    public function down(): void
    {
        Schema::table('bot_positions', function (Blueprint $table): void {
            $table->dropIndex('bot_position_coin_account_lookup');
            $table->dropConstrainedForeignId('manual_coin_target_id');
            $table->dropConstrainedForeignId('execution_exchange_api_key_id');
            $table->dropColumn('execution_symbol');
        });
    }
};

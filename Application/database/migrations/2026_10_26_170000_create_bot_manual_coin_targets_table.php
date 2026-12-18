<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Additive configuration only. Legacy bots, webhook routing and position
        // ownership remain unchanged until coin-scoped execution is audited.
        Schema::create('bot_manual_coin_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('exchange_api_key_id')->constrained('exchange_api_keys')->cascadeOnDelete();
            $table->string('symbol', 30);
            $table->decimal('margin_amount', 20, 8);
            $table->unsignedSmallInteger('leverage');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['bot_id', 'exchange_api_key_id', 'symbol'], 'bot_manual_coin_target_unique');
            $table->index(['bot_id', 'symbol', 'enabled'], 'bot_manual_coin_symbol_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_manual_coin_targets');
    }
};

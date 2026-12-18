<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();

        Schema::dropIfExists('bot_order_executions');
        Schema::dropIfExists('bot_webhook_events');
        Schema::dropIfExists('user_bots');
        Schema::dropIfExists('exchange_accounts');
        Schema::dropIfExists('bot_histories');
        Schema::dropIfExists('bot_order_size_histories');
        Schema::dropIfExists('bot_cumulative_pnls');
        Schema::dropIfExists('bot_leverage_histories');
        Schema::dropIfExists('bot_position_pnls');
        Schema::dropIfExists('bot_positions');
        Schema::dropIfExists('bots');
        Schema::dropIfExists('exchange_api_keys');
        Schema::dropIfExists('exchanges');

        Schema::create('exchanges', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('link')->nullable();
            $table->string('logo_url')->nullable();
            $table->timestamps();
        });

        Schema::create('exchange_api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exchange_id')->constrained('exchanges')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_live')->default(1);
            $table->text('key');
            $table->text('secret');
            $table->timestamps();
        });

        Schema::create('bots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exchange_api_key_id')->constrained('exchange_api_keys')->cascadeOnDelete();
            $table->string('hash', 64)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('symbol', 30);
            $table->decimal('order_size', 24, 8)->default(0);
            $table->decimal('cumulative_pnl', 24, 8)->default(0);
            $table->unsignedSmallInteger('leverage')->default(1);
            $table->boolean('is_live')->default(0);
            $table->boolean('status')->default(1);
            $table->string('bot_type', 30)->default('oneway');
            $table->string('investment_type', 30)->default('Fixed');
            $table->unsignedInteger('total_trades')->default(0);
            $table->unsignedInteger('total_wins')->default(0);
            $table->unsignedInteger('total_losses')->default(0);
            $table->string('webhook_url')->nullable();
            $table->string('webhook_id')->nullable();
            $table->timestamp('bot_opened')->nullable();
            $table->timestamp('bot_closed')->nullable();
            $table->timestamps();
        });

        Schema::create('bot_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->string('side', 10);
            $table->string('type', 10);
            $table->decimal('price_entry', 24, 8);
            $table->decimal('price_exit', 24, 8)->nullable();
            $table->decimal('contracts', 24, 8);
            $table->decimal('pnl', 24, 8)->default(0);
            $table->json('opening_data')->nullable();
            $table->json('closing_data')->nullable();
            $table->boolean('is_manual_close')->default(0);
            $table->timestamps();
        });

        Schema::create('bot_position_pnls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('bot_position_id')->constrained('bot_positions')->cascadeOnDelete();
            $table->decimal('amount', 24, 8);
            $table->timestamps();
        });

        Schema::create('bot_leverage_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->unsignedSmallInteger('leverage');
            $table->timestamps();
        });

        Schema::create('bot_cumulative_pnls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->decimal('net_pnl', 24, 8);
            $table->decimal('net_pnl_percentage', 10, 4);
            $table->decimal('total_cumulative_pnl', 24, 8);
            $table->decimal('total_cumulative_pnl_percentage', 10, 4);
            $table->timestamps();
        });

        Schema::create('bot_order_size_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->decimal('amount', 24, 8);
            $table->timestamps();
        });

        Schema::create('bot_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('bot_position_id')->nullable()->constrained('bot_positions')->nullOnDelete();
            $table->string('type', 30);
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('pnl', 24, 8)->nullable();
            $table->timestamps();
        });

        Schema::enableForeignKeyConstraints();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::disableForeignKeyConstraints();

        Schema::dropIfExists('bot_histories');
        Schema::dropIfExists('bot_order_size_histories');
        Schema::dropIfExists('bot_cumulative_pnls');
        Schema::dropIfExists('bot_leverage_histories');
        Schema::dropIfExists('bot_position_pnls');
        Schema::dropIfExists('bot_positions');
        Schema::dropIfExists('bots');
        Schema::dropIfExists('exchange_api_keys');
        Schema::dropIfExists('exchanges');

        Schema::enableForeignKeyConstraints();
    }
};

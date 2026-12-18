<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_imported_trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->string('source', 40)->default('tradingview_import');
            $table->string('source_trade_number', 64);
            $table->string('direction', 10);
            $table->dateTime('entry_at');
            $table->dateTime('exit_at');
            $table->string('entry_signal', 160)->nullable();
            $table->string('exit_signal', 160)->nullable();
            $table->decimal('entry_price', 24, 8);
            $table->decimal('exit_price', 24, 8);
            $table->decimal('position_size_qty', 24, 8)->nullable();
            $table->decimal('position_size_value', 24, 8)->nullable();
            $table->decimal('net_pnl_usdt', 24, 8);
            $table->decimal('net_pnl_percent', 24, 8)->nullable();
            $table->string('source_file_name');
            $table->char('source_file_hash', 64);
            $table->string('source_symbol', 100)->nullable();
            $table->foreignId('imported_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['bot_id', 'source', 'source_trade_number'],
                'bot_imported_trades_source_trade_unique'
            );
            $table->index(['bot_id', 'exit_at'], 'bot_imported_trades_bot_exit_index');
            $table->index('source_file_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_imported_trades');
    }
};
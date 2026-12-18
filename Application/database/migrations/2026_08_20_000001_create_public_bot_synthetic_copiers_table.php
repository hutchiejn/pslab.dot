<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_bot_synthetic_copiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->foreignId('exchange_id')->nullable()->constrained('exchanges')->nullOnDelete();
            $table->string('first_name', 100);
            $table->string('email');
            $table->decimal('initial_margin', 20, 8);
            $table->unsignedSmallInteger('leverage')->default(1);
            $table->string('start_source_trade_number', 64);
            $table->dateTime('started_at');
            $table->timestamps();

            $table->unique(
                ['bot_id', 'start_source_trade_number'],
                'synthetic_copiers_bot_trade_unique'
            );
            $table->index(['bot_id', 'started_at'], 'synthetic_copiers_bot_start_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_bot_synthetic_copiers');
    }
};

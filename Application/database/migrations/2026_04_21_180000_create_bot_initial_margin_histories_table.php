<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_initial_margin_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
            $table->decimal('amount', 24, 8);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_initial_margin_histories');
    }
};

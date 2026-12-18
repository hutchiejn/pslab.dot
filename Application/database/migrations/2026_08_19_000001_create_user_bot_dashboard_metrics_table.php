<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_bot_dashboard_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('total_bots')->default(0);
            $table->unsignedInteger('active_bots')->default(0);
            $table->unsignedInteger('total_trades')->default(0);
            $table->unsignedInteger('total_wins')->default(0);
            $table->unsignedInteger('total_losses')->default(0);
            $table->decimal('cumulative_pnl', 24, 8)->default(0);
            $table->decimal('win_rate', 8, 4)->nullable();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamps();

            $table->index('calculated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_bot_dashboard_metrics');
    }
};
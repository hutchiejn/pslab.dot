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
        Schema::table('scripts', function (Blueprint $table) {
            // Add performance metrics columns
            $table->integer('total_trades')->nullable()->after('analysis_data');
            $table->integer('wins')->nullable()->after('total_trades');
            $table->integer('losses')->nullable()->after('wins');
            $table->decimal('win_rate', 5, 2)->nullable()->after('losses');
            $table->decimal('average_trade_duration', 10, 2)->nullable()->after('win_rate');
            $table->decimal('highest_holding_position', 10, 2)->nullable()->after('average_trade_duration');
            $table->decimal('profit_factor', 10, 4)->nullable()->after('highest_holding_position');
            $table->integer('longest_no_profit_streak')->nullable()->after('profit_factor');
            $table->integer('longest_profitable_streak')->nullable()->after('longest_no_profit_streak');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('scripts', function (Blueprint $table) {
            $table->dropColumn([
                'total_trades',
                'wins',
                'losses',
                'win_rate',
                'average_trade_duration',
                'highest_holding_position',
                'profit_factor',
                'longest_no_profit_streak',
                'longest_profitable_streak'
            ]);
        });
    }
};

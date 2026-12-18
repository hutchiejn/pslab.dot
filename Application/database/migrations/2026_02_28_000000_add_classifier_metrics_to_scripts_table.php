<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds columns needed for the RAM Trend Preset Classifier
     */
    public function up(): void
    {
        Schema::table('scripts', function (Blueprint $table) {
            // Classifier input metrics (if not already present)
            $table->decimal('win_rate_pct', 5, 2)->nullable()->after('win_rate')->comment('Win rate as percentage for classifier');
            $table->decimal('total_return_pct', 10, 2)->nullable()->after('return_on_initial_capital')->comment('Total return percentage');
            $table->decimal('max_equity_dd_pct', 5, 2)->nullable()->after('max_drawdown_percent')->comment('Max equity drawdown percentage');
            
            // Backtest date range for years_tested calculation
            $table->date('backtest_start')->nullable()->after('backtesting_info')->comment('Backtest start date');
            $table->date('backtest_end')->nullable()->after('backtest_start')->comment('Backtest end date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('scripts', function (Blueprint $table) {
            $table->dropColumn([
                'win_rate_pct',
                'total_return_pct',
                'max_equity_dd_pct',
                'backtest_start',
                'backtest_end',
            ]);
        });
    }
};

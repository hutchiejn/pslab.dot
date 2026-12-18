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
            // Add analysis_data column to store JSON analysis data separately from user notes
            if (!Schema::hasColumn('scripts', 'analysis_data')) {
                $table->longText('analysis_data')->nullable()->after('backtesting_info');
            }
        });
        
        // Migrate existing data: move JSON from backtesting_info to analysis_data
        $scripts = DB::table('scripts')->whereNotNull('backtesting_info')->orderBy('id')->get();
        
        foreach ($scripts as $script) {
            $backtestingInfo = $script->backtesting_info;
            
            // Check if it's JSON (starts with { or [)
            if (is_string($backtestingInfo) && (str_starts_with(trim($backtestingInfo), '{') || str_starts_with(trim($backtestingInfo), '['))) {
                // Validate it's valid JSON
                $decoded = json_decode($backtestingInfo, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    // Move to analysis_data and clear backtesting_info
                    DB::table('scripts')
                        ->where('id', $script->id)
                        ->update([
                            'analysis_data' => $backtestingInfo,
                            'backtesting_info' => null
                        ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Move data back before dropping column
        $scripts = DB::table('scripts')->whereNotNull('analysis_data')->orderBy('id')->get();
        
        foreach ($scripts as $script) {
            DB::table('scripts')
                ->where('id', $script->id)
                ->update([
                    'backtesting_info' => $script->analysis_data
                ]);
        }
        
        Schema::table('scripts', function (Blueprint $table) {
            $table->dropColumn('analysis_data');
        });
    }
};

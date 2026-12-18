<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('scripts', function (Blueprint $table) {
            // Marketplace status (Verified Core, Promising, Experimental)
            $table->string('marketplace_status')->nullable()->after('average_profit');
            
            // Marketplace card data (category, profile, PF, win rate, etc.)
            $table->json('marketplace_card')->nullable()->after('marketplace_status');
            
            // Performance profile classification data
            $table->json('performance_profile')->nullable()->after('marketplace_card');
            
            // Drawdown tier classification data
            $table->json('drawdown_tier')->nullable()->after('performance_profile');
            
            // Performance badges array
            $table->json('badges')->nullable()->after('drawdown_tier');
            
            // Marketplace CTA copy text
            $table->text('marketplace_cta_copy')->nullable()->after('badges');
            
            // Warning level (low, medium, high)
            $table->string('preset_warning_level')->nullable()->after('marketplace_cta_copy');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('scripts', function (Blueprint $table) {
            $table->dropColumn([
                'marketplace_status',
                'marketplace_card',
                'performance_profile',
                'drawdown_tier',
                'badges',
                'marketplace_cta_copy',
                'preset_warning_level',
            ]);
        });
    }
};

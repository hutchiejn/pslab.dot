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
        if (Schema::hasTable('plans')) {
            Schema::table('plans', function (Blueprint $table) {
                if (!Schema::hasColumn('plans', 'max_tradingview_usernames')) {
                    $table->unsignedInteger('max_tradingview_usernames')
                        ->nullable()
                        ->default(null)
                        ->after('custom_features');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('plans')) {
            Schema::table('plans', function (Blueprint $table) {
                if (Schema::hasColumn('plans', 'max_tradingview_usernames')) {
                    $table->dropColumn('max_tradingview_usernames');
                }
            });
        }
    }
};

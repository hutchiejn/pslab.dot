<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            if (!Schema::hasColumn('plans', 'allow_bot_sharing')) {
                $table->boolean('allow_bot_sharing')
                    ->default(false)
                    ->after('max_margin_per_bot');
            }
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            if (Schema::hasColumn('plans', 'allow_bot_sharing')) {
                $table->dropColumn('allow_bot_sharing');
            }
        });
    }
};

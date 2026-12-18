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
        Schema::table('bot_histories', function (Blueprint $table) {
            $table->decimal('amount', 24, 8)->nullable()->after('pnl');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bot_histories', function (Blueprint $table) {
            $table->dropColumn('amount');
        });
    }
};

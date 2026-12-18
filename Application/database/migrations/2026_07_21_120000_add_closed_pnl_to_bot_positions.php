<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_positions', function (Blueprint $table) {
            $table->decimal('closed_pnl', 24, 8)->nullable()->after('gross_pnl');
        });
    }

    public function down(): void
    {
        Schema::table('bot_positions', function (Blueprint $table) {
            $table->dropColumn('closed_pnl');
        });
    }
};

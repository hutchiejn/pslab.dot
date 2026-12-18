<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->json('trade_symbol_allowlist')->nullable();
        });
        Schema::table('bot_copiers', function (Blueprint $table) {
            $table->json('symbol_filter')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bot_copiers', fn (Blueprint $table) => $table->dropColumn('symbol_filter'));
        Schema::table('bots', fn (Blueprint $table) => $table->dropColumn('trade_symbol_allowlist'));
    }
};

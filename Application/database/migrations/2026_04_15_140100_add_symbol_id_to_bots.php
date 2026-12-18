<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            if (!Schema::hasColumn('bots', 'symbol_id')) {
                $table->foreignId('symbol_id')->nullable()->constrained('symbols')->onDelete('set null')->after('exchange_api_key_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            if (Schema::hasColumn('bots', 'symbol_id')) {
                // Drop the foreign key first
                $table->dropForeign('bots_symbol_id_foreign');
                $table->dropColumn('symbol_id');
            }
        });
    }
};

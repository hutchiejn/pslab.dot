<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exchange_api_keys', function (Blueprint $table) {
            $table->text('allowed_symbols')->nullable()->after('secret');
        });
    }

    public function down(): void
    {
        Schema::table('exchange_api_keys', function (Blueprint $table) {
            $table->dropColumn('allowed_symbols');
        });
    }
};

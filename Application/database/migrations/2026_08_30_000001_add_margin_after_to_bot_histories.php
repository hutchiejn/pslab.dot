<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_histories', function (Blueprint $table) {
            $table->decimal('margin_after', 24, 8)->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('bot_histories', function (Blueprint $table) {
            $table->dropColumn('margin_after');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_histories', function (Blueprint $table): void {
            $table->json('configuration_snapshot')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('bot_histories', function (Blueprint $table): void {
            $table->dropColumn('configuration_snapshot');
        });
    }
};

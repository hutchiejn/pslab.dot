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
        Schema::table('scripts', function (Blueprint $table) {
            $table->json('pros')->nullable()->after('backtesting_info');
            $table->json('cons')->nullable()->after('pros');
            $table->json('who_its_for')->nullable()->after('cons');
            $table->json('not_for')->nullable()->after('who_its_for');
            $table->text('important_note')->nullable()->after('not_for');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('scripts', function (Blueprint $table) {
            $table->dropColumn(['pros', 'cons', 'who_its_for', 'not_for', 'important_note']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedSmallInteger('trial_days')->default(0);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedSmallInteger('trial_days')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('trial_days'));
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('trial_days'));
    }
};

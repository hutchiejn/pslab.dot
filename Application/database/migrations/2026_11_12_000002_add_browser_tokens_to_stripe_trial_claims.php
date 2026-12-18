<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->char('trial_browser_token_hash', 64)->nullable();
        });

        Schema::table('stripe_trial_claims', function (Blueprint $table) {
            $table->char('browser_token_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('stripe_trial_claims', function (Blueprint $table) {
            $table->dropUnique(['browser_token_hash']);
        });
        Schema::table('stripe_trial_claims', fn (Blueprint $table) => $table->dropColumn('browser_token_hash'));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('trial_browser_token_hash'));
    }
};

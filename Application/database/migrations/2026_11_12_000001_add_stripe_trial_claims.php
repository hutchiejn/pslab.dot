<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->char('trial_browser_hash', 64)->nullable();
        });

        Schema::create('stripe_trial_claims', function (Blueprint $table) {
            $table->unsignedBigInteger('transaction_id')->primary();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->char('browser_hash', 64)->unique();
            $table->char('card_hash', 64)->unique();
            $table->string('stripe_subscription_id')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_trial_claims');
        Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('trial_browser_hash'));
    }
};

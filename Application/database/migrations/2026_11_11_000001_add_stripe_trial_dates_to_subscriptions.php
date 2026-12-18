<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('stripe_trial_start_at')->nullable();
            $table->timestamp('stripe_trial_end_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', fn (Blueprint $table) =>
            $table->dropColumn(['stripe_trial_start_at', 'stripe_trial_end_at'])
        );
    }
};

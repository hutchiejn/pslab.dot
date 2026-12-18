<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_notification_customers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('country_code', 2);
            $table->string('subscribed_plan');
            $table->decimal('subscribed_price', 10, 2);
            $table->timestamps();
        });

        DB::table('sales_notification_customers')->insert($this->defaultSeedRows());
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_notification_customers');
    }

    private function defaultSeedRows(): array
    {
        $timestamp = now();

        return [
            [
                'first_name' => 'Ethan',
                'last_name' => 'Walker',
                'country_code' => 'US',
                'subscribed_plan' => 'Momentum Breakout Pro',
                'subscribed_price' => 89.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Sofia',
                'last_name' => 'Reed',
                'country_code' => 'GB',
                'subscribed_plan' => 'Liquidity Sweep Detector',
                'subscribed_price' => 74.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Lucas',
                'last_name' => 'Nguyen',
                'country_code' => 'CA',
                'subscribed_plan' => 'Trend Matrix Oscillator',
                'subscribed_price' => 59.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Mia',
                'last_name' => 'Tan',
                'country_code' => 'SG',
                'subscribed_plan' => 'Session Scalper Suite',
                'subscribed_price' => 99.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Noah',
                'last_name' => 'Schmidt',
                'country_code' => 'DE',
                'subscribed_plan' => 'Smart Money Zones',
                'subscribed_price' => 79.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Olivia',
                'last_name' => 'Patel',
                'country_code' => 'AU',
                'subscribed_plan' => 'ATR Trend Engine',
                'subscribed_price' => 69.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Daniel',
                'last_name' => 'Costa',
                'country_code' => 'BR',
                'subscribed_plan' => 'Reversal Confirmation Pack',
                'subscribed_price' => 54.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Ava',
                'last_name' => 'Dubois',
                'country_code' => 'FR',
                'subscribed_plan' => 'High Probability Entries',
                'subscribed_price' => 92.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ];
    }
};

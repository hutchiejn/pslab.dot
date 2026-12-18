<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('country_code', 2);
            $table->unsignedTinyInteger('rating')->default(5);
            $table->string('product_name');
            $table->decimal('price', 10, 2);
            $table->timestamps();
        });

        $timestamp = now();

        DB::table('sales_notifications')->insert([
            [
                'first_name' => 'Ethan',
                'last_name' => 'Walker',
                'country_code' => 'US',
                'rating' => 5,
                'product_name' => 'Momentum Breakout Pro',
                'price' => 89.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Sofia',
                'last_name' => 'Reed',
                'country_code' => 'GB',
                'rating' => 5,
                'product_name' => 'Liquidity Sweep Detector',
                'price' => 74.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Lucas',
                'last_name' => 'Nguyen',
                'country_code' => 'CA',
                'rating' => 4,
                'product_name' => 'Trend Matrix Oscillator',
                'price' => 59.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Mia',
                'last_name' => 'Tan',
                'country_code' => 'SG',
                'rating' => 5,
                'product_name' => 'Session Scalper Suite',
                'price' => 99.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Noah',
                'last_name' => 'Schmidt',
                'country_code' => 'DE',
                'rating' => 4,
                'product_name' => 'Smart Money Zones',
                'price' => 79.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Olivia',
                'last_name' => 'Patel',
                'country_code' => 'AU',
                'rating' => 5,
                'product_name' => 'ATR Trend Engine',
                'price' => 69.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Daniel',
                'last_name' => 'Costa',
                'country_code' => 'BR',
                'rating' => 4,
                'product_name' => 'Reversal Confirmation Pack',
                'price' => 54.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'first_name' => 'Ava',
                'last_name' => 'Dubois',
                'country_code' => 'FR',
                'rating' => 5,
                'product_name' => 'High Probability Entries',
                'price' => 92.00,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_notifications');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_notification_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name_format')->default('initial');
            $table->string('position_vertical')->default('bottom');
            $table->string('position_horizontal')->default('left');
            $table->unsignedInteger('delay_seconds')->default(8);
            $table->boolean('is_enabled')->default(true);
            $table->string('mode')->default('manual');
            $table->timestamps();
        });

        $timestamp = now();

        DB::table('sales_notification_settings')->insert([
            'name_format' => 'initial',
            'position_vertical' => 'bottom',
            'position_horizontal' => 'left',
            'delay_seconds' => 8,
            'is_enabled' => true,
            'mode' => 'manual',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_notification_settings');
    }
};

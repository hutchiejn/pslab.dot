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
        if (!Schema::hasTable('scripts')) {
            Schema::create('scripts', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->text('short_description');
            $table->longText('description');
            $table->string('thumbnail')->nullable();
            $table->longText('screenshots')->nullable();
            $table->string('instrument')->nullable();
            $table->string('backtesting_info')->nullable();
            $table->string('chart_url')->nullable();
            $table->boolean('is_paid')->default(1);
            $table->longText('features')->nullable();
            $table->longText('performance_summary')->nullable();
            $table->longText('settings')->nullable();
            $table->longText('coins')->nullable();
            $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scripts');
    }
};

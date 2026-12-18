<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('symbol_prices', function (Blueprint $table) {
            $table->id();
            $table->string('exchange');
            $table->string('symbol');
            $table->decimal('current_price', 20, 8);
            $table->timestamp('current_price_updated_at');
            $table->timestamps();

            $table->unique(['exchange', 'symbol']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('symbol_prices');
    }
};

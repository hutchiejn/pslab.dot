<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('sales_notifications');
    }

    public function down(): void
    {
        if (Schema::hasTable('sales_notifications')) {
            return;
        }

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
    }
};

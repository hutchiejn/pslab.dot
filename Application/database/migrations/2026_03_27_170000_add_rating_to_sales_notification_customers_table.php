<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_notification_customers', function (Blueprint $table) {
            $table->unsignedTinyInteger('rating')->default(5)->after('country_code');
        });
    }

    public function down(): void
    {
        Schema::table('sales_notification_customers', function (Blueprint $table) {
            $table->dropColumn('rating');
        });
    }
};

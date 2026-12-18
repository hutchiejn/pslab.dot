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
        Schema::table('tradingview_usernames', function (Blueprint $table) {
            $table->tinyInteger('status')->default(1)->comment('1:Pending 2:Approved 3:Declined 4:Removed 5:Partial')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tradingview_usernames', function (Blueprint $table) {
            $table->tinyInteger('status')->default(1)->comment('1:Pending 2:Approved 3:Declined 4:Removed')->change();
        });
    }
};

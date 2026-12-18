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
        if (Schema::hasTable('plans')) {
            Schema::table('plans', function (Blueprint $table) {
                if (Schema::hasColumn('plans', 'images')) {
                    $table->dropColumn('images');
                }
                if (Schema::hasColumn('plans', 'max_images')) {
                    $table->dropColumn('max_images');
                }
                if (Schema::hasColumn('plans', 'expiration')) {
                    $table->dropColumn('expiration');
                }
                if (Schema::hasColumn('plans', 'watermark')) {
                    $table->dropColumn('watermark');
                }
                if (Schema::hasColumn('plans', 'login_require')) {
                    $table->dropColumn('login_require');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // 
    }
};

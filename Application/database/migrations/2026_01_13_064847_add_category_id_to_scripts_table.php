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
        if (Schema::hasTable('scripts') && !Schema::hasColumn('scripts', 'category_id')) {
            Schema::table('scripts', function (Blueprint $table) {
                $table->unsignedBigInteger('category_id')->after('name');
                $table->foreign("category_id")->references("id")->on('script_categories')->onDelete('cascade');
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

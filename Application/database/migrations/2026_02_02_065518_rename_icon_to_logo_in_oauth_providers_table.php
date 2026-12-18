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
        Schema::table('oauth_providers', function (Blueprint $table) {
            // Check if 'icon' column exists before renaming
            if (Schema::hasColumn('oauth_providers', 'icon')) {
                $table->renameColumn('icon', 'logo');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('oauth_providers', function (Blueprint $table) {
            // Check if 'logo' column exists before renaming back
            if (Schema::hasColumn('oauth_providers', 'logo')) {
                $table->renameColumn('logo', 'icon');
            }
        });
    }
};

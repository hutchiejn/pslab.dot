<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->string('public_short_description', 200)
                ->nullable()
                ->after('public_description');

            $table->string('public_seo_keywords', 500)
                ->nullable()
                ->after('public_short_description');
        });
    }

    public function down(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->dropColumn([
                'public_short_description',
                'public_seo_keywords',
            ]);
        });
    }
};
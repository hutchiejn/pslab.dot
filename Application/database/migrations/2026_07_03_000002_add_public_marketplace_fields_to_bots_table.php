<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->boolean('is_public')->default(false)->after('status')->index();
            $table->string('public_title')->nullable()->after('name');
            $table->text('public_description')->nullable()->after('description');
            $table->json('public_features')->nullable()->after('public_description');
            $table->string('public_slug')->nullable()->unique()->after('public_title');
        });
    }

    public function down(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->dropUnique(['public_slug']);
            $table->dropColumn([
                'is_public',
                'public_title',
                'public_slug',
                'public_description',
                'public_features',
            ]);
        });
    }
};

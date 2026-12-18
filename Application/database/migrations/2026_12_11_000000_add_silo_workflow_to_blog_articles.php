<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_articles', function (Blueprint $table): void {
            $table->boolean('is_published')->default(true);
            $table->foreignId('parent_article_id')->nullable()->constrained('blog_articles')->restrictOnDelete();
            $table->string('silo_path')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('blog_articles', function (Blueprint $table): void {
            $table->dropForeign(['parent_article_id']);
            $table->dropUnique(['silo_path']);
            $table->dropColumn(['is_published', 'parent_article_id', 'silo_path']);
        });
    }
};

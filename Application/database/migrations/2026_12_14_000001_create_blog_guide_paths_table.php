<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_guide_paths', function (Blueprint $table): void {
            $table->string('path', 255)->primary();
            $table->foreignId('article_id')->constrained('blog_articles')->cascadeOnDelete();
        });
        DB::table('blog_guide_paths')->insertUsing(['path', 'article_id'],
            DB::table('blog_articles')->select('silo_path', 'id')->whereNotNull('silo_path'));
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_guide_paths');
    }
};

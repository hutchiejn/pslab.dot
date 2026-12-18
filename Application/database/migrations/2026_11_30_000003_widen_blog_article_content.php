<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('blog_articles', function (Blueprint $table): void {
            $table->longText('content')->change();
        });
    }

    public function down(): void
    {
        // Keep the expanded column so articles over the old byte limit survive rollback.
    }
};

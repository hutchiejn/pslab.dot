<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bot_shares', function (Blueprint $table) {
            $table->string('source', 30)->default('manual')->after('share_code')->index();
        });
    }

    public function down(): void
    {
        Schema::table('bot_shares', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', fn (Blueprint $table) => $table->string('entry_direction', 5)->default('both'));
    }

    public function down(): void
    {
        Schema::table('bots', fn (Blueprint $table) => $table->dropColumn('entry_direction'));
    }
};

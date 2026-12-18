<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', fn (Blueprint $table) => $table->boolean('execution_settings_editable')->default(false));
    }

    public function down(): void
    {
        Schema::table('bots', fn (Blueprint $table) => $table->dropColumn('execution_settings_editable'));
    }
};

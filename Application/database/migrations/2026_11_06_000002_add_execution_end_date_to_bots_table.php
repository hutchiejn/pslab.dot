<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->date('execution_end_date')->nullable();
            $table->string('execution_end_timezone', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bots', fn (Blueprint $table) => $table->dropColumn(['execution_end_date', 'execution_end_timezone']));
    }
};

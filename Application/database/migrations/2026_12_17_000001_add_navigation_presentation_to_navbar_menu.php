<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('navbar_menu', function (Blueprint $table) {
            $table->string('placement', 12)->default('auto');
            $table->string('audience', 12)->default('all');
        });
    }

    public function down(): void
    {
        Schema::table('navbar_menu', function (Blueprint $table) {
            $table->dropColumn(['placement', 'audience']);
        });
    }
};

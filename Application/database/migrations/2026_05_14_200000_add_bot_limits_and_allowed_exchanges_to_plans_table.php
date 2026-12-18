<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            if (!Schema::hasColumn('plans', 'max_active_bots')) {
                $table->unsignedInteger('max_active_bots')
                    ->nullable();
            }

            if (!Schema::hasColumn('plans', 'allowed_exchange_ids')) {
                $table->text('allowed_exchange_ids')
                    ->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            if (Schema::hasColumn('plans', 'allowed_exchange_ids')) {
                $table->dropColumn('allowed_exchange_ids');
            }

            if (Schema::hasColumn('plans', 'max_active_bots')) {
                $table->dropColumn('max_active_bots');
            }
        });
    }
};

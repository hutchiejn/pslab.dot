<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('bots', 'scale_in_enabled')) {
            return;
        }

        $bots = DB::table('bots')->where('scale_in_enabled', false);

        if (Schema::hasTable('bot_histories') && Schema::hasColumn('bot_histories', 'name')) {
            $bots->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('bot_histories')
                    ->whereColumn('bot_histories.bot_id', 'bots.id')
                    ->where('bot_histories.name', 'scale_in_protection_degraded');
            });
        }

        $bots->update(['scale_in_enabled' => true]);
    }

    public function down(): void
    {
        // Existing user and protection state cannot be safely reconstructed by disabling every bot.
    }
};

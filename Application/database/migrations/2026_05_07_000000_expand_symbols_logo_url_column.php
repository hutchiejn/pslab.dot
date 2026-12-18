<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('symbols') || !Schema::hasColumn('symbols', 'logo_url')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        // This migration is primarily for MySQL/MariaDB production where CoinGecko
        // image URLs can exceed 255 characters (varchar default).
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE `symbols` MODIFY `logo_url` TEXT NULL');
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('symbols') || !Schema::hasColumn('symbols', 'logo_url')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE `symbols` MODIFY `logo_url` VARCHAR(255) NULL');
        }
    }
};


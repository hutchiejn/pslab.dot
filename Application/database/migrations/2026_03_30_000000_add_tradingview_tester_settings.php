<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'tradingview_tester'],
            [
                'value' => json_encode([
                    'enabled' => 0,
                    'custom_url' => '',
                    'tool_only_mode' => 0,
                ]),
            ]
        );
    }

    public function down(): void
    {
        DB::table('settings')
            ->where('key', 'tradingview_tester')
            ->delete();
    }
};

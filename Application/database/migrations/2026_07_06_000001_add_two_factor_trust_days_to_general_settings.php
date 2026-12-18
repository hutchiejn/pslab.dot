<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('settings')->where('key', 'general')->first();

        if (!$row) {
            return;
        }

        $value = json_decode((string) $row->value, true) ?: [];
        $value['two_factor_trust_days'] = $value['two_factor_trust_days'] ?? '15';

        DB::table('settings')->where('key', 'general')->update([
            'value' => json_encode($value),
        ]);
    }

    public function down(): void
    {
        $row = DB::table('settings')->where('key', 'general')->first();

        if (!$row) {
            return;
        }

        $value = json_decode((string) $row->value, true) ?: [];
        unset($value['two_factor_trust_days']);

        DB::table('settings')->where('key', 'general')->update([
            'value' => json_encode($value),
        ]);
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('settings')->where('key', 'affiliate')->exists();

        if ($exists) {
            return;
        }

        DB::table('settings')->insert([
            'key' => 'affiliate',
            'value' => json_encode([
                'default_commission_percentage' => '20',
                'commission_duration_model' => 'recurring_forever',
                'referral_cookie_duration_days' => '60',
                'allowed_payout_methods' => ['paypal', 'gcash', 'bank_transfer', 'wise', 'crypto'],
            ]),
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'affiliate')->delete();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $gateway = DB::table('payment_gateways')
            ->where('alias', 'stripe_checkout')
            ->first();

        if (!$gateway) {
            return;
        }

        $credentials = json_decode($gateway->credentials ?? '{}', true) ?: [];

        if (!array_key_exists('webhook_secret', $credentials)) {
            $credentials['webhook_secret'] = '';

            DB::table('payment_gateways')
                ->where('id', $gateway->id)
                ->update([
                    'credentials' => json_encode($credentials),
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        $gateway = DB::table('payment_gateways')
            ->where('alias', 'stripe_checkout')
            ->first();

        if (!$gateway) {
            return;
        }

        $credentials = json_decode($gateway->credentials ?? '{}', true) ?: [];

        if (array_key_exists('webhook_secret', $credentials)) {
            unset($credentials['webhook_secret']);

            DB::table('payment_gateways')
                ->where('id', $gateway->id)
                ->update([
                    'credentials' => json_encode($credentials),
                    'updated_at' => now(),
                ]);
        }
    }
};

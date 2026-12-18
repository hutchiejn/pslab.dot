<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('settings') || !Schema::hasTable('exchanges')) {
            return;
        }

        $payload = json_decode((string) DB::table('settings')->where('key', 'trading_bots')->value('value'), true);

        if (!is_array($payload)) {
            return;
        }

        $shared = [
            'enabled' => filter_var($payload['binance_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'testnet_enabled' => filter_var($payload['binance_testnet_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'live_enabled' => filter_var($payload['binance_live_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'ca_bundle_path' => (string) ($payload['binance_ca_bundle'] ?? ''),
            'ssl_verify' => filter_var($payload['binance_ssl_verify'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];

        $this->upsertExchangeSettings(
            ['Binance Futures', 'Binance USD-M Futures', 'Binance USDM Futures', 'Binance'],
            array_merge([
                'testnet_base_url' => (string) ($payload['binance_testnet_base_url'] ?? 'https://testnet.binancefuture.com'),
                'demo_base_url' => (string) ($payload['binance_demo_base_url'] ?? 'https://demo-fapi.binance.com'),
                'live_base_url' => (string) ($payload['binance_live_base_url'] ?? 'https://fapi.binance.com'),
            ], $shared)
        );

        $this->upsertExchangeSettings(
            ['Binance Spot'],
            array_merge([
                'demo_base_url' => (string) ($payload['binance_spot_demo_base_url'] ?? 'https://demo-api.binance.com'),
                'legacy_testnet_base_url' => (string) ($payload['binance_spot_testnet_base_url'] ?? ''),
                'live_base_url' => (string) ($payload['binance_spot_live_base_url'] ?? 'https://api.binance.com'),
            ], $shared)
        );
    }

    public function down(): void
    {
        // Intentionally left empty to avoid deleting user-managed exchange settings.
    }

    protected function upsertExchangeSettings(array $exchangeNames, array $settings): void
    {
        $exchange = DB::table('exchanges')
            ->whereIn('name', $exchangeNames)
            ->orderBy('id')
            ->first();

        if (!$exchange) {
            return;
        }

        DB::table('settings')->updateOrInsert(
            ['key' => 'exchange_' . $exchange->id],
            ['value' => json_encode($settings)]
        );
    }
};

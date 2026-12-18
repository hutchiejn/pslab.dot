<?php

namespace Database\Seeders;

use App\Models\Exchange;
use Illuminate\Database\Seeder;

class ExchangesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $exchanges = [
            [
                'name' => 'Binance Futures',
                'driver' => Exchange::DRIVER_BINANCE_FUTURES,
                'vendor' => Exchange::VENDOR_BINANCE,
                'market_type' => Exchange::MARKET_TYPE_FUTURES,
                'description' => 'Binance Perpetual Futures',
                'link' => 'https://www.binance.com/en/futures',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/270.png',
                'is_visible' => true,
            ],
            [
                'name' => 'Binance Spot',
                'driver' => Exchange::DRIVER_BINANCE_SPOT,
                'vendor' => Exchange::VENDOR_BINANCE,
                'market_type' => Exchange::MARKET_TYPE_SPOT,
                'description' => 'Binance Spot Trading',
                'link' => 'https://www.binance.com/en/trade',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/270.png',
                'is_visible' => true,
            ],
            [
                'name' => 'Bybit Futures',
                'driver' => Exchange::DRIVER_BYBIT_FUTURES,
                'vendor' => Exchange::VENDOR_BYBIT,
                'market_type' => Exchange::MARKET_TYPE_FUTURES,
                'description' => 'Bybit USDT Perpetual Futures',
                'link' => 'https://www.bybit.com',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/521.png',
                'is_visible' => true,
            ],
            [
                'name' => 'Bybit Spot',
                'driver' => Exchange::DRIVER_BYBIT_SPOT,
                'vendor' => Exchange::VENDOR_BYBIT,
                'market_type' => Exchange::MARKET_TYPE_SPOT,
                'description' => 'Bybit Spot Trading',
                'link' => 'https://www.bybit.com',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/521.png',
                'is_visible' => true,
            ],
            [
                'name' => 'Bitget Futures',
                'driver' => Exchange::DRIVER_BITGET_FUTURES,
                'vendor' => Exchange::VENDOR_BITGET,
                'market_type' => Exchange::MARKET_TYPE_FUTURES,
                'description' => 'Bitget Perpetual Futures',
                'link' => 'https://www.bitget.com',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/513.png',
                'is_visible' => true,
            ],
            [
                'name' => 'Bitget Spot',
                'driver' => Exchange::DRIVER_BITGET_SPOT,
                'vendor' => Exchange::VENDOR_BITGET,
                'market_type' => Exchange::MARKET_TYPE_SPOT,
                'description' => 'Bitget Spot Trading',
                'link' => 'https://www.bitget.com',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/513.png',
                'is_visible' => true,
            ],
            [
                'name' => 'KuCoin Futures',
                'driver' => Exchange::DRIVER_KUCOIN_FUTURES,
                'vendor' => Exchange::VENDOR_KUCOIN,
                'market_type' => Exchange::MARKET_TYPE_FUTURES,
                'description' => 'KuCoin USDT Perpetual Futures',
                'link' => 'https://www.kucoin.com/futures',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/311.png',
                'is_visible' => true,
            ],
            [
                'name' => 'KuCoin Spot',
                'driver' => Exchange::DRIVER_KUCOIN_SPOT,
                'vendor' => Exchange::VENDOR_KUCOIN,
                'market_type' => Exchange::MARKET_TYPE_SPOT,
                'description' => 'KuCoin Spot Trading',
                'link' => 'https://www.kucoin.com',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/311.png',
                'is_visible' => true,
            ],
            [
                'name' => 'OKX Futures',
                'driver' => Exchange::DRIVER_OKX_FUTURES,
                'vendor' => Exchange::VENDOR_OKX,
                'market_type' => Exchange::MARKET_TYPE_FUTURES,
                'description' => 'OKX USDT Perpetual Futures',
                'link' => 'https://www.okx.com',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/294.png',
                'is_visible' => true,
            ],
            [
                'name' => 'OKX Spot',
                'driver' => Exchange::DRIVER_OKX_SPOT,
                'vendor' => Exchange::VENDOR_OKX,
                'market_type' => Exchange::MARKET_TYPE_SPOT,
                'description' => 'OKX Spot Trading',
                'link' => 'https://www.okx.com',
                'logo_url' => 'https://s2.coinmarketcap.com/static/img/exchanges/64x64/294.png',
                'is_visible' => true,
            ],
        ];

        foreach ($exchanges as $exchange) {
            $existing = Exchange::query()
                ->where('name', $exchange['name'])
                ->first();

            if ($existing) {
                $updates = $exchange;

                if (!empty($existing->logo_url)) {
                    unset($updates['logo_url']);
                }

                $existing->fill($updates)->save();

                continue;
            }

            Exchange::query()->create($exchange);
        }
    }
}

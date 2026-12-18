<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class RegisteredExchangeNormalizedMetricsContractTest extends TestCase
{
    public function test_every_registered_user_selectable_adapter_emits_normalized_position_and_order_data(): void
    {
        foreach ($this->adapterFiles() as $label => $relativePath) {
            $source = file_get_contents(app_path($relativePath));

            $this->assertStringContainsString('NormalizedExchangeData', $source, $label);
            $this->assertStringContainsString("'normalized_position'", $source, $label);
            $this->assertStringContainsString("'normalized_order'", $source, $label);
        }
    }

    public function test_generic_bot_services_do_not_parse_registered_exchange_vendor_position_fields(): void
    {
        $genericFiles = [
            'Services/TradingBots/BotOrderExecutionService.php',
            'Services/TradingBots/BotDetailSnapshotService.php',
            'Services/TradingBots/BotPositionCloseSyncService.php',
            'Services/TradingBots/BotActivationService.php',
            'Services/TradingBots/BotMarginModeService.php',
            'Services/TradingBots/BotPositionMetricsProjectionService.php',
        ];
        $vendorFields = [
            "'positionAmt'",
            "'entryPrice'",
            "'markPrice'",
            "'unRealizedProfit'",
            "'unrealisedPnl'",
            "'positionIM'",
            "'marginSize'",
            "'avgEntryPrice'",
            "'markPx'",
            "'posInit'",
            "'upl'",
            "'avgPx'",
        ];

        foreach ($genericFiles as $relativePath) {
            $source = file_get_contents(app_path($relativePath));
            foreach ($vendorFields as $vendorField) {
                $this->assertStringNotContainsString($vendorField, $source, $relativePath . ' leaked ' . $vendorField);
            }
        }
    }

    public function test_shared_projection_owns_pnl_roi_cost_basis_and_weighted_entry_formulas(): void
    {
        $source = file_get_contents(app_path('Services/TradingBots/BotPositionMetricsProjectionService.php'));

        $this->assertStringContainsString('($unrealizedPnl / $positionInitialMargin) * 100', $source);
        $this->assertStringContainsString('($unrealizedPnl / $costBasis) * 100', $source);
        $this->assertStringContainsString('($currentPrice - $averageEntry) * $quantity', $source);
        $this->assertStringContainsString('($quantity * $currentPrice) / max(1, (int) $bot->leverage)', $source);
        $this->assertStringContainsString('weightedAverageEntry(', $source);
    }

    private function adapterFiles(): array
    {
        return [
            'Binance Futures' => 'Services/Exchanges/Binance/Adapters/BinanceFuturesAdapter.php',
            'Binance Spot' => 'Services/Exchanges/Binance/Adapters/BinanceSpotAdapter.php',
            'Bybit Futures' => 'Services/Exchanges/Bybit/Adapters/BybitFuturesAdapter.php',
            'Bybit Spot' => 'Services/Exchanges/Bybit/Adapters/BybitSpotAdapter.php',
            'Bitget Futures' => 'Services/Exchanges/Bitget/Adapters/BitgetFuturesAdapter.php',
            'Bitget Spot' => 'Services/Exchanges/Bitget/Adapters/BitgetSpotAdapter.php',
            'KuCoin Futures' => 'Services/Exchanges/Kucoin/Adapters/KucoinFuturesAdapter.php',
            'KuCoin Spot' => 'Services/Exchanges/Kucoin/Adapters/KucoinSpotAdapter.php',
            'OKX Futures' => 'Services/Exchanges/Okx/Adapters/OkxFuturesAdapter.php',
            'OKX Spot' => 'Services/Exchanges/Okx/Adapters/OkxSpotAdapter.php',
        ];
    }
}

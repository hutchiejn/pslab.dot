<?php

namespace Tests\Unit\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Services\TradingBots\BotCoinSelectionService;
use Tests\TestCase;

class BotCoinSelectionServiceTest extends TestCase
{
    public function test_blank_copier_selection_follows_any_actual_parent_coin(): void
    {
        $service = new BotCoinSelectionService();
        $copier = new BotCopier(['symbol_filter' => null]);
        $this->assertTrue($service->acceptsCopierEntry($copier, 'SOLUSDT'));
        $this->assertTrue($service->acceptsCopierEntry($copier, 'ETHUSDT'));
    }

    public function test_selected_coins_filter_entries_case_insensitively(): void
    {
        $service = new BotCoinSelectionService();
        $copier = new BotCopier(['symbol_filter' => ['BTCUSDT', 'ETHUSDT']]);
        $this->assertTrue($service->acceptsCopierEntry($copier, 'ethusdt'));
        $this->assertFalse($service->acceptsCopierEntry($copier, 'SOLUSDT'));
    }

    public function test_parent_selection_falls_back_to_legacy_primary_symbol(): void
    {
        $service = new BotCoinSelectionService();
        $parent = new Bot(['symbol' => 'BTCUSDT']);
        $this->assertSame(['BTCUSDT'], $service->parentSymbols($parent));
    }
}

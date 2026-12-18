<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotSlTpPreviewIntegrityTest extends TestCase
{
    public function test_target_price_never_requires_an_editable_reference_entry_or_side(): void
    {
        $template = file_get_contents(resource_path('views/user/bots/show.blade.php'));

        $this->assertIsString($template);
        $this->assertStringNotContainsString('Reference Entry Price', $template);
        $this->assertStringNotContainsString('Reference Position Side', $template);
        $this->assertStringNotContainsString('slTpEstimateEntry', $template);
        $this->assertStringNotContainsString('slTpEstimateSide', $template);
        $this->assertStringContainsString('Target exit price (USDT)', $template);
        $this->assertStringContainsString("type === 'target_price' ? value : null", $template);
        $this->assertStringContainsString('P&L available after a position opens', $template);
    }

    public function test_preview_is_readable_and_shows_market_move_roi_and_liquidation_caution(): void
    {
        $template = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $this->assertStringNotContainsString('table table-dark table-sm align-middle mb-0', $template);
        $this->assertStringContainsString('bot-sltp-preview-table', $template);
        $this->assertStringContainsString('data-sltp-cell="stop-movement"', $template);
        $this->assertStringContainsString('data-sltp-cell="take-profit-movement"', $template);
        $this->assertStringContainsString('data-sltp-cell="stop-risk"', $template);
        $this->assertStringContainsString('function adverseMoveWarning(result)', $template);
        $this->assertStringContainsString('How Percentage (%) works:', $template);
        $this->assertStringContainsString('10% Percentage (%) means a 10% price move', $template);
        $this->assertStringContainsString('Existing leveraged ROI (%) — preserved', $template);
        $this->assertStringContainsString('data-sltp-existing-roi-warning', $template);
        $this->assertStringContainsString('data-sltp-percentage-hint', $template);
        $this->assertStringContainsString('data-sltp-target-leverage', $template);
        $this->assertSame(2, substr_count($template, '>Percentage (%)</option>'));
        $this->assertStringNotContainsString('ROI (%) — leverage-adjusted</option>', $template);
        $this->assertStringContainsString("<option value=\"percentage\"", $template);
        $this->assertStringContainsString("<option value=\"roi_percentage\" selected>Existing leveraged ROI", $template);
    }

    public function test_preview_is_scoped_to_each_tracked_open_position_and_exchange(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/User/BotController.php'));
        $template = file_get_contents(resource_path('views/user/bots/show.blade.php'));

        $this->assertStringContainsString('$slTpPreviewPositions = $monitorPositions->values();', $controller);
        $this->assertStringContainsString("'slTpPreviewPositions',", $controller);
        $this->assertStringContainsString('data-sltp-position', $template);
        $this->assertStringContainsString('data-entry="{{ (float) $slTpPosition->price_entry }}"', $template);
        $this->assertStringContainsString('data-contracts="{{ (float) $slTpPosition->contracts }}"', $template);
        $this->assertStringContainsString('data-side="{{ $slTpSide }}"', $template);
        $this->assertStringContainsString('$slTpPosition->executionTarget?->exchangeApiKey?->exchange?->displayLabel()', $template);
        $this->assertStringContainsString('row.dataset.entry', $template);
        $this->assertStringContainsString('row.dataset.contracts', $template);
        $this->assertStringContainsString('row.dataset.side', $template);
        $this->assertStringContainsString('row.dataset.attributed', $template);
        $this->assertStringContainsString('row.dataset.inheritsSltp', $template);
        $this->assertStringContainsString('direction * (price - entry) * contracts', $template);
        $this->assertStringContainsString('direction * (price - entry) * pnlDirection <= 0', $template);
        $this->assertStringContainsString('See per-exchange estimates below', $template);
        $this->assertStringContainsString('KuCoin Futures', $template);
    }
}

<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotManualScaleInModalUiTest extends TestCase
{
    public function test_manual_scale_in_modal_collects_a_percentage_without_edit_settings(): void
    {
        $show = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $createScript = file_get_contents(base_path('../assets/extra/js/bot-create.js'));
        $runtimeCreateScript = file_get_contents(public_path('assets/extra/js/bot-create.js'));

        $this->assertStringContainsString('title="Confirm Scale-In"', $show);
        $this->assertStringContainsString('class="bot-scale-in-intro"', $show);
        $this->assertStringContainsString('id="botScaleInPercentage"', $show);
        $this->assertStringContainsString('name="margin_percentage"', $show);
        $this->assertStringContainsString('Enter a percentage of the current position margin for this same-direction market order.', $show);
        $this->assertStringContainsString('The new order uses this percentage of the current position margin.', $show);
        $this->assertStringContainsString('Enter a percentage of the current position investment for this additional Spot BUY.', $show);
        $this->assertStringContainsString('The new BUY uses this percentage of the current position investment.', $show);
        $this->assertStringContainsString("{{ \$isSpotBot ? 'Investment Percentage' : 'Margin Percentage' }}", $show);
        $this->assertStringContainsString('Position risk will increase', $show);
        $this->assertStringNotContainsString("route('user.bots.edit', \$bot) }}#scaleInSection", $show);
        $this->assertStringNotContainsString('Edit settings', $show);
        $this->assertStringNotContainsString("window.location.hash !== '#scaleInSection'", $createScript);
        $this->assertSame($createScript, $runtimeCreateScript);
    }


    public function test_authenticated_bot_detail_renders_normalized_position_metrics(): void
    {
        $show = file_get_contents(resource_path('views/user/bots/show.blade.php'));

        $this->assertStringContainsString('Current Unrealized P&amp;L', $show);
        $this->assertStringContainsString('Current ROI', $show);
        $this->assertStringContainsString('Weighted Entry Price', $show);
        $this->assertStringContainsString("\$isSpotBot ? 'Quantity' : 'Contracts'", $show);
        $this->assertStringContainsString("\$isSpotBot ? 'Price / Quantity' : 'Price / Contracts'", $show);
        $this->assertStringContainsString("\$currentUnrealizedPnl > 0 ? 'text-success'", $show);
        $this->assertStringContainsString("\$currentUnrealizedRoi > 0 ? 'text-success'", $show);
    }

    public function test_manual_scale_in_modal_styles_exist_in_source_and_runtime_assets(): void
    {
        foreach ([
            base_path('../assets/extra/css/extra.css'),
            public_path('assets/extra/css/extra.css'),
        ] as $path) {
            $css = file_get_contents($path);

            $this->assertStringContainsString('/* Manual Scale-In confirmation modal */', $css);
            $this->assertStringContainsString('#botScaleInModal .bot-scale-in-settings', $css);
            $this->assertStringContainsString('#botScaleInModal .bot-scale-in-warning', $css);
            $this->assertMatchesRegularExpression(
                '/#botScaleInModal \.bot-scale-in-settings\s*\{[^}]*border-radius: 8px;[^}]*background: var\(--dashboard-modal-header, var\(--bot-surface-strong\)\);/s',
                $css
            );
            $this->assertMatchesRegularExpression(
                '/#botScaleInModal \.bot-scale-in-warning\s*\{[^}]*border-radius: 8px;[^}]*background: var\(--bot-warn-soft\);/s',
                $css
            );
            $this->assertStringContainsString('color: var(--dashboard-modal-muted, var(--bot-muted));', $css);
            $this->assertStringContainsString('color: var(--bot-warn);', $css);
            $this->assertStringContainsString('@media (max-width: 575.98px)', $css);
        }
    }
}

<?php

namespace Tests\Feature\TradingBots;

use Tests\TestCase;

class TradingViewPineStarterGuideTest extends TestCase
{
    public function test_webhook_setup_includes_reference_pine_v6_strategy_and_indicator_workflows(): void
    {
        $template = file_get_contents(resource_path('views/partials/trading-bots/webhook-setup.blade.php'));
        $botUiJs = file_get_contents(base_path('../assets/extra/js/bot-ui.js'));

        $this->assertStringContainsString('data-tradingview-pine-starter-guide', $template);
        $this->assertStringContainsString('Pine Script v6 starter examples', $template);
        $this->assertStringContainsString('Reference integration examples only', $template);
        $this->assertStringContainsString('not a trading recommendation', $template);

        $this->assertStringContainsString('strategy("PSLAB EMA Starter - Long Only"', $template);
        $this->assertStringContainsString('pyramiding = 0', $template);
        $this->assertStringContainsString('barstate.isconfirmed', $template);
        $this->assertStringContainsString('alert_message = "Action: Long Entry"', $template);
        $this->assertStringContainsString("Action: Long Exit Only", $template);

        $this->assertStringContainsString('indicator("PSLAB EMA Alert Starter - Long Only"', $template);
        $this->assertStringContainsString('alertcondition(longEntry, "PSLAB Long Entry"', $template);
        $this->assertStringContainsString('alertcondition(longExit, "PSLAB Long Exit"', $template);
        $this->assertStringContainsString('contains no Tradeless webhook ID', $template);
        $this->assertStringContainsString('Copy Strategy Starter', $template);
        $this->assertStringContainsString('Copy Indicator Starter', $template);
        $this->assertStringContainsString('[data-copy-target]', $botUiJs);

        $this->assertStringContainsString('data-tradingview-end-to-end-workflow', $template);
        $this->assertStringContainsString('Order fills only', $template);
        $this->assertStringContainsString('Once Per Bar Close', $template);
        $this->assertStringContainsString('recreate the TradingView alert', $template);
        $this->assertStringContainsString('action = open', $template);
        $this->assertStringContainsString('action</code> to <code>{{ $nativeLongExitAction }}', $template);
        $this->assertStringContainsString('Native connection test', $template);
        $this->assertStringContainsString('do not demonstrate Scale-In or cross-direction switching', $template);

        $this->assertStringContainsString('TradingView Native Template', $template);
        $this->assertStringContainsString('@{{strategy.order.alert_message}}', $template);
    }
}

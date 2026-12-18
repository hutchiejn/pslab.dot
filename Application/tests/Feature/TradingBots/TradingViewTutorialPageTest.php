<?php

namespace Tests\Feature\TradingBots;

use Tests\TestCase;

class TradingViewTutorialPageTest extends TestCase
{
    public function test_authenticated_tradingview_tutorial_route_is_registered(): void
    {
        $route = app('router')->getRoutes()->getByName('user.tutorials.tradingview');

        $this->assertNotNull($route);
        $this->assertSame('user/tutorials/tradingview', $route->uri());
        $this->assertContains('GET', $route->methods());

        $middleware = $route->gatherMiddleware();
        $this->assertContains('auth', $middleware);
        $this->assertContains('verified', $middleware);
        $this->assertContains('2fa.verify', $middleware);
    }

    public function test_tutorial_is_discoverable_and_documents_the_supported_integration_contract(): void
    {
        $tutorial = file_get_contents(resource_path('views/user/tutorials/tradingview.blade.php'));
        $botIndex = file_get_contents(resource_path('views/user/bots/index.blade.php'));
        $webhookSetup = file_get_contents(resource_path('views/partials/trading-bots/webhook-setup.blade.php'));

        $this->assertStringContainsString('data-tradingview-integration-tutorial', $tutorial);
        $this->assertStringContainsString('3. Automation Standards', $tutorial);
        $this->assertDoesNotMatchRegularExpression('/pine\s*script\s*lab|PSLAB/i', $tutorial);
        $this->assertStringContainsString('Pine Script basics you need', $tutorial);
        $this->assertStringContainsString('Strategy starter — Pine Script v6', $tutorial);
        $this->assertStringContainsString('Indicator starter — TradingView Native v1', $tutorial);
        $this->assertStringContainsString('strategy.order.alert_message', $tutorial);
        $this->assertStringContainsString('alertcondition(longEntry', $tutorial);
        $this->assertStringContainsString('Action: Long Entry', $tutorial);
        $this->assertStringContainsString('tradingview_native_v1', $tutorial);
        $this->assertStringContainsString('close_only', $tutorial);
        $this->assertStringContainsString('Scale-In', $tutorial);
        $this->assertStringContainsString('alert_id + timestamp', $tutorial);
        $this->assertStringContainsString('Connection test first', $tutorial);
        $this->assertStringContainsString('YOUR_BOT_WEBHOOK_ID', $tutorial);
        $this->assertStringNotContainsString('$bot->webhook_id', $tutorial);
        $this->assertStringContainsString('data-copy-target="tradingViewStrategyStarterTutorial"', $tutorial);
        $this->assertStringContainsString('data-copy-target="tradingViewIndicatorStarterTutorial"', $tutorial);
        $this->assertStringContainsString("route('user.tutorials.tradingview')", $botIndex);
        $this->assertStringContainsString('TradingView Tutorial', $botIndex);
        $this->assertStringContainsString("route('user.tutorials.tradingview')", $webhookSetup);
        $this->assertStringContainsString('Full Tutorial', $webhookSetup);
    }
}

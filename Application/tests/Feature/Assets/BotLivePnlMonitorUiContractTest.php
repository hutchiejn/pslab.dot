<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotLivePnlMonitorUiContractTest extends TestCase
{
    public function test_unified_monitor_reuses_one_position_snapshot_and_does_not_render_legacy_tracker(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/User/BotController.php'));
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $script = file_get_contents(base_path('../assets/extra/js/bot-position-pnl.js'));
        $service = file_get_contents(app_path('Services/TradingBots/BotDetailLivePnlMonitorService.php'));
        foreach (['data-bot-live-pnl-monitor','data-bot-monitor-total','data-bot-monitor-roi',
            'data-bot-monitor-coverage','data-bot-monitor-target',
            'data-bot-monitor-target-position','data-bot-monitor-quantity-unit','botChartExchangeContext'] as $marker) {
            $this->assertStringContainsString($marker, $view);
        }
        foreach (['Legacy Snapshot History', 'Recent tracking points',
            'Saved every minute while the position stays open.', 'data-bot-pnl-history',
            'data-bot-pnl-details'] as $removed) {
            $this->assertStringNotContainsString($removed, $view);
        }
        $this->assertSame(1, substr_count($view, 'data-bot-live-pnl-monitor'));
        $this->assertStringContainsString('foreach ($executionTargets as $monitorScopeTarget)', $view);
        $this->assertStringContainsString('@if ($botLivePnlMonitor)', $view);
        $this->assertStringNotContainsString('if ($bot->executionTargets->count() > 1)', $controller);
        $this->assertStringContainsString("'botLivePnlMonitor',", $controller);
        $this->assertStringContainsString("$" . "snapshot['live_pnl_monitor']", $controller);
        $this->assertStringContainsString('limit(50)', $controller);
        $this->assertStringContainsString('updateMonitor(monitor, lastMonitorData)', $script);
        $this->assertStringContainsString('updateMonitor(monitor, null)', $script);
        $this->assertStringContainsString('30' . '000', $script);
        $this->assertStringContainsString('updateMonitor(monitor, lastMonitorData);', $script);
        $this->assertStringNotContainsString('->dispatch(', $service);
        $this->assertStringNotContainsString('->update(', $service);
    }
}

<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotPositionMultiExchangeUnrealizedPnlContractTest extends TestCase
{
    public function test_positions_table_uses_position_scoped_exchange_pnl_and_read_only_refresh(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/User/BotController.php'));
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'))
            . "\n" . file_get_contents(resource_path('views/user/bots/partials/position-explorer.blade.php'));
        $entrypoint = file_get_contents(resource_path('js/bot-show.js'));
        $javascript = file_get_contents(base_path('../assets/extra/js/bot-position-pnl.js'));
        $service = file_get_contents(app_path('Services/TradingBots/BotDetailPositionPnlService.php'));

        $this->assertStringContainsString("'positionUnrealizedPnl',", $controller);
        $this->assertStringContainsString("$" . "snapshot['positions_pnl']", $controller);
        $this->assertStringContainsString('data-bot-position-snapshot-url', $view);
        $this->assertStringContainsString('$positionUnrealizedPnl[$position->id]', $view);
        $this->assertStringContainsString('data-bot-position-pnl-meta', $view);
        $this->assertStringNotContainsString('$isTrackedOpenPosition =', $view);
        $this->assertStringContainsString("import '../../../assets/extra/js/bot-position-pnl.js'", $entrypoint);
        $this->assertStringContainsString('credentials: \'same-origin\'', $javascript);
        $this->assertStringContainsString('document.hidden', $javascript);
        $this->assertStringContainsString('$position->marketContext($bot)', $service);
        $this->assertStringContainsString('position($account, $context->symbol)', $service);
        $this->assertStringNotContainsString('->update(', $service);
        $this->assertStringNotContainsString('->dispatch(', $service);
    }
}

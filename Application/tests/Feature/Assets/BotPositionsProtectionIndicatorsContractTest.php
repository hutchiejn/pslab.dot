<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotPositionsProtectionIndicatorsContractTest extends TestCase
{
    public function test_open_and_history_rows_expose_protection_without_changing_execution(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'))
            . "\n" . file_get_contents(resource_path('views/user/bots/partials/position-explorer.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/User/BotController.php'));
        $css = file_get_contents(base_path('../assets/extra/css/bot-positions-table.css'));
        $service = file_get_contents(app_path('Services/TradingBots/BotPositionProtectionViewService.php'));

        foreach (['<th scope="col">SL / TP</th>', 'data-bot-position-protection>',
            'data-bot-position-protection-details', 'Historical settings',
            'monitoring unverified', 'Calculated trigger:', 'colspan="6"'] as $marker) {
            $this->assertStringContainsString($marker, $view);
        }
        $this->assertStringContainsString('->forPositions($bot, $positions->items())', $controller);
        $this->assertStringContainsString("'positionProtection',", $controller);
        $this->assertStringContainsString('bot-protection-chip--sl', $css);
        $this->assertStringContainsString('bot-protection-chip--tp', $css);
        $this->assertStringContainsString("'protection protection'", $css);
        $this->assertStringContainsString('resolveEffectiveConfiguration', $service);
        $this->assertStringContainsString('calculateSlTriggerPrice', $service);
        $this->assertStringContainsString('calculateTpTriggerPrice', $service);
        $this->assertStringNotContainsString('ExchangeManager', $service);
        $this->assertStringNotContainsString('->save(', $service);
    }
}

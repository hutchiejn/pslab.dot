<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotCreationWizardContractTest extends TestCase
{
    public function test_one_bot_multiple_exchange_wizard_keeps_server_form_contracts(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/create.blade.php'));

        foreach (['name="exchange_api_key_id"', 'name="additional_exchange_api_key_ids[]"',
            'name="execution_target_configs[', 'name="symbol"', 'name="bot_type"',
            'name="margin_mode"', 'data-target-investment-value', 'data-target-leverage-input',
            'data-target-compounding-percentage', 'id="botWizardForm"', 'id="botSubmit"',
            'data-review-targets', 'data-review="name"', 'data-allocation-margin',
            'data-review-notional', 'data-bot-is-edit', 'id="webhookUrl"', 'id="botChecklist"',
            "route('user.bots.store')", 'route(\'user.bots.update\', $bot)',
        ] as $marker) {
            $this->assertStringContainsString($marker, $view, "Missing wizard contract: {$marker}");
        }
        $this->assertSame(5, substr_count($view, 'data-step-panel="'));
        $this->assertStringContainsString('One bot, multiple exchange accounts', $view);
        $this->assertStringContainsString('Save enables the bot', $view);
    }

    public function test_edit_mode_allocation_safety_without_global_flag_contract(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/create.blade.php'));
        $js = file_get_contents(base_path('../assets/extra/js/bot-create.js'));
        $service = file_get_contents(app_path('Services/TradingBots/BotCreationService.php'));
        $config = file_get_contents(config_path('trading_bots.php'));

        $this->assertStringContainsString('phase34-allocation-edit-20261014', $view);
        $this->assertStringContainsString('Editing exchange allocations:', $view);
        $this->assertStringContainsString('Save changes to this bot', $view);
        $this->assertStringContainsString('data-review-targets', $view);
        $this->assertStringContainsString('data-review-margin', $view);
        $this->assertStringContainsString('field.disabled = !selected;', $js);
        $this->assertStringNotContainsString('execution_target_allocation_editing_enabled', $config);
        $this->assertStringNotContainsString('execution_target_allocation_editing_enabled', $service);
        $this->assertStringNotContainsString('data-target-allocations-editable', $view);
        $this->assertStringContainsString('BotExecutionTargetAllocationEditService::class', $service);
        $this->assertStringContainsString('assertExchangesFlat', $service);
    }

    public function test_creation_wizard_has_additive_js_css_and_safe_review(): void
    {
        $entry = file_get_contents(resource_path('js/bot-create.js'));
        $js = file_get_contents(base_path('../assets/extra/js/bot-create.js'));
        $css = file_get_contents(resource_path('css/bot-create-wizard.css'));

        $this->assertStringContainsString("import '../css/bot-create-wizard.css';", $entry);
        $this->assertStringContainsString('function refreshAllocationSummary(', $js);
        $this->assertStringContainsString('function selectedInvestmentCards(', $js);
        $this->assertStringContainsString("link.setAttribute('aria-current'", $js);
        $this->assertStringContainsString('for (let index = 0; index < target; index++)', $js);
        $this->assertStringContainsString('data-review-margin', file_get_contents(resource_path('views/user/bots/create.blade.php')));
        $this->assertStringContainsString('.bot-ui .bot-step-strip .bot-step-nav', $css);
        $this->assertSame(hash('sha256', $js), hash_file('sha256', public_path('assets/extra/js/bot-create.js')));
        $this->assertStringContainsString('bot-review-accounts-table', $js);
        $this->assertStringContainsString("td.dataset.label = heading", $js);
        $this->assertStringContainsString('bot-review-identity', file_get_contents(resource_path('views/user/bots/create.blade.php')));
        $this->assertStringContainsString('bot-review-confirmation-edit', file_get_contents(resource_path('views/user/bots/create.blade.php')));
        $this->assertStringContainsString('.bot-review-accounts-table td::before', $css);
    }
}

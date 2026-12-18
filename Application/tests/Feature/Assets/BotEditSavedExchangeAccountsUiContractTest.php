<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotEditSavedExchangeAccountsUiContractTest extends TestCase
{
    public function test_edit_page_displays_all_saved_execution_targets_without_membership_picker(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/create.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/User/BotController.php'));
        $service = file_get_contents(app_path('Services/TradingBots/BotCreationService.php'));

        $this->assertStringContainsString("loadMissing('executionTargets.exchangeApiKey.exchange')", $controller);
        $this->assertStringContainsString('$editExchangeTargets = $isEdit', $view);
        $this->assertStringContainsString('$bot->executionTargets->sortBy(', $view);
        $this->assertStringContainsString('@foreach ($editExchangeTargets as $savedTarget)', $view);
        foreach (['data-edit-exchange-targets', 'data-edit-target-count',
            'data-edit-target-id', 'data-edit-target-primary',
            'Connected exchange accounts', 'Primary Exchange Account (locked)',
            'Why can\'t I add or remove an exchange here?',
            "@elseif (\$maxExchangeTargets > 1)",
        ] as $marker) {
            $this->assertStringContainsString($marker, $view);
        }
        $this->assertStringContainsString('Existing bot execution accounts cannot be changed', $service);
        $this->assertStringNotContainsString('name="additional_exchange_api_key_ids[]" disabled', $view);
    }

    public function test_checkbox_and_radio_hover_halo_is_removed_without_hiding_keyboard_focus(): void
    {
        $css = file_get_contents(resource_path('css/bot-create-wizard.css'));
        $this->assertStringContainsString('.bot-choice > input:is([type="checkbox"],[type="radio"]):is(:hover,:focus,:active)', $css);
        $this->assertStringContainsString('box-shadow:none !important', $css);
        $this->assertStringContainsString(':focus-visible)', $css);
        $this->assertStringContainsString('outline-offset:3px', $css);
    }
}

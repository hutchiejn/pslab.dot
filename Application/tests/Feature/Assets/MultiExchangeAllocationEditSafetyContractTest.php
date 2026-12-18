<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class MultiExchangeAllocationEditSafetyContractTest extends TestCase
{
    public function test_multi_exchange_edit_requires_checklist_from_list_and_details_but_single_target_does_not(): void
    {
        $index = file_get_contents(resource_path('views/user/bots/index.blade.php'));
        $show = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $partial = file_get_contents(resource_path('views/user/bots/partials/multi-exchange-edit-safety-modal.blade.php'));
        $create = file_get_contents(resource_path('views/user/bots/create.blade.php'));

        $this->assertStringContainsString('$bot->executionTargets->count() > 1', $index);
        $this->assertStringContainsString('$isMultiTargetBot', $show);
        $this->assertStringContainsString('data-multi-exchange-edit', $index);
        $this->assertStringContainsString('data-multi-exchange-edit', $show);
        $this->assertStringContainsString('data-multi-exchange-edit-check', $partial);
        $this->assertStringContainsString('checks.every', $partial);
        $this->assertStringContainsString('does <strong>not</strong> verify any exchange is flat', $partial);
        $this->assertStringContainsString('Pausing a bot can itself close positions', $partial);
        $this->assertStringContainsString('Editing exchange allocations:', $create);
        $this->assertStringContainsString('data-multi-exchange-edit-form', $partial);
        $this->assertStringContainsString('data-processing-submit', $partial);
        $this->assertStringContainsString('data-processing-text="Opening editor..."', $partial);
        $this->assertStringContainsString('navigateForm.addEventListener(\'submit\'', $partial);
        $this->assertStringContainsString('window.addEventListener(\'pageshow\', resetProcessing)', $partial);
        $this->assertStringNotContainsString('spinner-border', $partial);
        $this->assertStringNotContainsString('server-side feature flag', $partial);
    }
}

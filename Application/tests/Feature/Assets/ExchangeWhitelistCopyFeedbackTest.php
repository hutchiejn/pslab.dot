<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class ExchangeWhitelistCopyFeedbackTest extends TestCase
{
    public function test_exchange_whitelist_copy_button_shows_visible_success_and_failure_feedback(): void
    {
        foreach ($this->exchangeAccountScriptPaths() as $scriptPath) {
            $script = file_get_contents($scriptPath);

            $this->assertStringContainsString('event.preventDefault();', $script);
            $this->assertStringContainsString('event.stopPropagation();', $script);
            $this->assertStringContainsString('copyTextToClipboard(target.value, target)', $script);
            $this->assertStringContainsString('function copyFromSourceElement(sourceElement)', $script);
            $this->assertStringContainsString('sourceElement.select();', $script);
            $this->assertStringContainsString('sourceElement.setSelectionRange(0, sourceElement.value.length);', $script);
            $this->assertStringContainsString('fas fa-check', $script);
            $this->assertStringContainsString('IP address copied', $script);
            $this->assertStringContainsString('toastr.success', $script);
            $this->assertStringContainsString('toastr.error', $script);
            $this->assertStringContainsString('Copy failed', $script);
        }
    }

    /**
     * @return array<int, string>
     */
    protected function exchangeAccountScriptPaths(): array
    {
        return [
            base_path('../assets/extra/js/exchange-accounts.js'),
            public_path('assets/extra/js/exchange-accounts.js'),
        ];
    }
}

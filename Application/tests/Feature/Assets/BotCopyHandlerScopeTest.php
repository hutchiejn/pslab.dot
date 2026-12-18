<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotCopyHandlerScopeTest extends TestCase
{
    public function test_generic_bot_copy_handler_ignores_exchange_whitelist_copy_buttons(): void
    {
        foreach ($this->botUiScriptPaths() as $scriptPath) {
            $script = file_get_contents($scriptPath);

            $this->assertStringContainsString(
                'data-exchange-api-whitelist-copy',
                $script,
                $scriptPath . ' must explicitly exclude exchange whitelist copy buttons.'
            );

            $this->assertMatchesRegularExpression(
                '/button\\.matches\\(\\s*[\\\'"]\\[data-exchange-api-whitelist-copy=\\\\?[\\\'"]true\\\\?[\\\'"]\\][\\\'"]\\s*\\)/',
                $script,
                $scriptPath . ' must guard the generic copy handler before changing button text.'
            );
        }
    }

    public function test_opt_in_processing_buttons_are_locked_by_the_shared_handler(): void
    {
        $script = file_get_contents(base_path('../assets/extra/js/processing-submit.js'));

        $this->assertStringContainsString("document.addEventListener('submit'", $script);
        $this->assertStringContainsString('[data-processing-submit]', $script);
        $this->assertStringContainsString('window.pslProcessingPendingForms', $script);
        $this->assertStringContainsString('pendingForms = new WeakSet()', $script);
        $this->assertStringContainsString('pendingForms.has(form)', $script);
        $this->assertStringContainsString('pendingForms.add(form)', $script);
        $this->assertStringNotContainsString(
            "if (form.dataset.isSubmitting === 'true') return event.preventDefault();",
            $script
        );
        $this->assertStringContainsString("submitButton.disabled = true;", $script);
        $this->assertStringContainsString("submitButton.setAttribute('aria-busy', 'true');", $script);
        $this->assertStringContainsString("'Processing...'", $script);

        foreach ([
            resource_path('views/copy-trade/accept.blade.php'),
            resource_path('views/user/bots/show.blade.php'),
            resource_path('views/user/bots/shares.blade.php'),
        ] as $viewPath) {
            $view = file_get_contents($viewPath);

            $this->assertStringContainsString('data-processing-submit', $view);
            $this->assertStringNotContainsString('onsubmit="const submitButton', $view);
        }
    }

    /**
     * @return array<int, string>
     */
    protected function botUiScriptPaths(): array
    {
        return [
            base_path('../assets/extra/js/bot-ui.js'),
            public_path('assets/extra/js/bot-ui.js'),
        ];
    }
}

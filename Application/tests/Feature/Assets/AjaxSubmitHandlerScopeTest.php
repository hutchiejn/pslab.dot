<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class AjaxSubmitHandlerScopeTest extends TestCase
{
    public function test_ajax_submit_handler_contract_is_present(): void
    {
        $script = file_get_contents(base_path('../assets/extra/js/ajax-submit.js'));

        $this->assertStringContainsString("document.addEventListener('submit', handleAjaxSubmit, true)", $script);
        $this->assertStringContainsString('[data-ajax-submit]', $script);
        $this->assertStringContainsString('event.preventDefault();', $script);
        $this->assertStringContainsString('event.stopImmediatePropagation();', $script);
        $this->assertStringContainsString('window.pslAjaxPendingRequestKeys', $script);
        $this->assertStringContainsString("form.getAttribute('action')", $script);
        $this->assertStringContainsString('pendingRequestKeys.has(requestKey)', $script);
        $this->assertStringContainsString('pendingRequestKeys.add(requestKey)', $script);
        $this->assertStringContainsString('pendingRequestKeys.delete(requestKey)', $script);
        $this->assertStringContainsString("form.dataset.ajaxSubmitting === 'true'", $script);
        $this->assertStringContainsString('fetch(action,', $script);
        $this->assertStringContainsString("'Accept': 'application/json'", $script);
        $this->assertStringContainsString('function navigateTo(destination)', $script);
        $this->assertStringContainsString('target.href === window.location.href', $script);
        $this->assertStringContainsString('window.location.assign(target.href)', $script);
        $this->assertStringContainsString('window.location.reload()', $script);
        $this->assertStringContainsString('data-ajax-no-reload', $script);
    }

    public function test_global_modal_reset_handles_both_bootstrap_event_systems(): void
    {
        $script = file_get_contents(base_path('../assets/extra/js/modal-reset.js'));

        $this->assertStringContainsString('form.reset();', $script);
        $this->assertStringContainsString("document.addEventListener('hidden.bs.modal', handleModalHidden);", $script);
        $this->assertStringContainsString("window.jQuery(document).on('hidden.bs.modal', '.modal', handleModalHidden);", $script);
        $this->assertStringContainsString("modal.dataset.modalResetHandled === 'true'", $script);
        $this->assertStringNotContainsString("if (form.dataset.ajaxSubmitting === 'true') return;", $script);
    }

    public function test_modal_and_submit_forms_are_tagged_ajax(): void
    {
        $viewsWithAjaxForms = [
            'user/bots/show.blade.php',
            'user/bots/index.blade.php',
            'user/bots/shares.blade.php',
            'user/exchange-accounts/index.blade.php',
            'user/includes/modals/user-tradingview-username-modal.blade.php',
            'user/settings/2fa.blade.php',
            'user/layouts/app.blade.php',
        ];

        foreach ($viewsWithAjaxForms as $viewPath) {
            $view = file_get_contents(resource_path('views/' . $viewPath));

            $this->assertStringContainsString(
                'data-ajax-submit',
                $view,
                $viewPath . ' must tag its modal/submit forms with data-ajax-submit.'
            );
        }
    }
}
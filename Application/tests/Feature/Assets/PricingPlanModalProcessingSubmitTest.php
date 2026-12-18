<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class PricingPlanModalProcessingSubmitTest extends TestCase
{
    public function test_pricing_confirmation_button_uses_shared_processing_submit_flow(): void
    {
        $view = str_replace(
            "\r\n",
            "\n",
            file_get_contents(resource_path('views/partials/pricing/plan-cards.blade.php'))
        );

        $this->assertStringContainsString(
            'type="submit" class="btn btn-primary ldp-btn-gradient btn-sm px-4" id="planActionConfirmSubmit"',
            $view
        );

        $this->assertStringContainsString(
            'data-processing-submit data-processing-text="Processing..."',
            $view
        );

        $this->assertStringContainsString(
            "submit.setAttribute('form', form.id);",
            $view
        );

        $this->assertStringContainsString(
            "form.id = 'planActionConfirmForm-' + planActionFormSequence;",
            $view
        );

        $this->assertStringNotContainsString(
            'HTMLFormElement.prototype.submit.call(form);',
            $view
        );
    }

    public function test_pricing_modal_keeps_meta_pixel_tracking_before_native_submit(): void
    {
        $view = file_get_contents(
            resource_path('views/partials/pricing/plan-cards.blade.php')
        );

        $this->assertStringContainsString(
            'window.trackMetaPixelEvent(eventName, payload ? JSON.parse(payload) : {});',
            $view
        );

        $this->assertStringContainsString(
            "submit.addEventListener('click'",
            $view
        );
    }

    public function test_public_main_bundle_loads_shared_processing_submit_module(): void
    {
        $main = file_get_contents(resource_path('js/main.js'));

        $this->assertStringContainsString(
            "import '../../../assets/extra/js/processing-submit.js';",
            $main
        );
    }

    public function test_shared_processing_submit_uses_real_submitter_and_processing_text(): void
    {
        $script = file_get_contents(
            base_path('../assets/extra/js/processing-submit.js')
        );

        $this->assertStringContainsString(
            'var submitButton = event.submitter',
            $script
        );

        $this->assertStringContainsString(
            "event.target.closest('[data-processing-submit]')",
            $script
        );

        $this->assertStringContainsString(
            "submitButton.textContent = submitButton.dataset.processingText || 'Processing...';",
            $script
        );

        $this->assertStringContainsString(
            "submitButton.setAttribute('aria-busy', 'true');",
            $script
        );
    }

    public function test_pricing_plan_submit_remains_native_redirect_submission_not_ajax_fetch(): void
    {
        $view = file_get_contents(
            resource_path('views/partials/pricing/plan-cards.blade.php')
        );

        // SubscribeController returns redirects to checkout / billing routes.
        // The modal must therefore use the shared processing-submit UI without
        // converting this pricing POST into the fetch-based data-ajax-submit flow.
        $this->assertStringNotContainsString('data-ajax-submit', $view);
        $this->assertStringNotContainsString('fetch(', $view);
    }
}
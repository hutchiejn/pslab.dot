<?php

namespace Tests\Feature\Assets;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class ScheduledActionHistoryTabTest extends TestCase
{
    public function test_bot_detail_separates_pending_highlights_from_schedule_history(): void
    {
        $controller = file_get_contents(
            app_path('Http/Controllers/User/BotController.php')
        );
        $view = file_get_contents(
            resource_path('views/user/bots/show.blade.php')
        );
        $list = file_get_contents(
            resource_path('views/user/bots/partials/scheduled-action-list.blade.php')
        );
        $css = file_get_contents(base_path('../assets/extra/css/extra.css'));

        $this->assertStringContainsString('pendingForBot($bot)', $controller);
        $this->assertStringContainsString('historyForBot($bot, cutoff: $demoCutoff)', $controller);
        $this->assertStringContainsString("'scheduleItems' => \$pendingScheduledActions", $view);
        $this->assertStringContainsString('id="bot-schedule-history-tab"', $view);
        $this->assertStringContainsString('id="bot-schedule-history-pane"', $view);
        $this->assertStringContainsString("'scheduleItems' => \$scheduledActionHistory", $view);
        $this->assertStringContainsString('class="bot-panel-body bot-schedule-history-scroll p-0"', $view);
        $this->assertStringContainsString('aria-label="Schedule history entries"', $view);
        $this->assertStringContainsString('.bot-ui .bot-schedule-history-scroll {', $css);
        $this->assertStringContainsString('max-height: min(560px, 60vh);', $css);
        $this->assertStringContainsString('overflow-y: auto;', $css);
        $this->assertStringContainsString('overscroll-behavior: contain;', $css);
        $this->assertMatchesRegularExpression(
            '/\.bot-ui \.bot-schedule-history-scroll\s*\{[^}]*scrollbar-gutter:\s*auto;/s',
            $css
        );
        $this->assertStringContainsString('$allowCancellation', $list);
        $this->assertStringContainsString('No pending scheduled actions', $view);
    }

    public function test_schedule_history_uses_a_responsive_table_and_the_shared_details_modal(): void
    {
        $view = file_get_contents(
            resource_path('views/user/bots/show.blade.php')
        );
        $list = file_get_contents(
            resource_path('views/user/bots/partials/scheduled-action-list.blade.php')
        );
        $js = file_get_contents(base_path('../assets/extra/js/bot-show.js'));
        $css = file_get_contents(base_path('../assets/extra/css/extra.css'));

        $this->assertStringContainsString('class="table bot-table bot-schedule-history-table', $list);
        $this->assertStringContainsString('<th scope="col">Action</th>', $list);
        $this->assertStringContainsString('<th scope="col">Trigger</th>', $list);
        $this->assertStringContainsString('<th scope="col">Status</th>', $list);
        $this->assertStringContainsString('<th scope="col">Updated</th>', $list);
        $this->assertStringContainsString('<th scope="col">Details</th>', $list);
        $this->assertStringContainsString('data-label="Details"', $list);
        $this->assertStringContainsString('data-label="Details" class="bot-schedule-history-details"', $list);
        $this->assertStringNotContainsString('<th scope="col" class="text-end">Details</th>', $list);
        $this->assertStringNotContainsString('class="text-end bot-schedule-history-details"', $list);
        $this->assertStringContainsString('class="btn btn-bot-details btn-xs btn-details"', $list);
        $this->assertStringContainsString('data-resolved-label="Schedule details"', $list);
        $this->assertStringContainsString('data-resolved-badge="Schedule"', $list);
        $this->assertStringContainsString('data-payload-label="Execution result"', $list);
        $this->assertSame(1, substr_count($view, '<x-modal id="detailsModal"'));
        $this->assertStringContainsString('id="resolvedSectionLabel"', $view);
        $this->assertStringContainsString('id="resolvedSectionBadge"', $view);
        $this->assertStringContainsString('id="messageLabel"', $view);
        $this->assertStringNotContainsString("detailsButton.textContent = detailsButton.dataset.processingText || 'Processing...';", $js);
        $this->assertStringContainsString("detailsButton.setAttribute('aria-busy', 'true');", $js);
        $this->assertStringContainsString("modalElement.addEventListener('shown.bs.modal', restoreDetailsButton);", $js);
        $this->assertStringContainsString("modalElement.addEventListener('hidden.bs.modal', restoreDetailsButton);", $js);
        $this->assertStringContainsString("copyDetailsButton?.classList.toggle('d-none', !hasPayload);", $js);
        $this->assertStringContainsString('.bot-ui .bot-schedule-history-table {', $css);
        $this->assertStringContainsString('content: attr(data-label);', $css);
        $this->assertMatchesRegularExpression(
            '/\.bot-ui \.bot-schedule-history-table-wrap\s*\{[^}]*overflow-x:\s*hidden;/s',
            $css
        );
        $this->assertMatchesRegularExpression(
            '/\.bot-ui \.bot-schedule-history-table\s*\{[^}]*max-width:\s*100%;[^}]*min-width:\s*0;/s',
            $css
        );
        $this->assertMatchesRegularExpression(
            '/\.bot-ui \.bot-schedule-history-table thead th\s*\{[^}]*text-align:\s*left;/s',
            $css
        );
    }

    public function test_scheduled_action_list_compiles_to_valid_php(): void
    {
        $blade = file_get_contents(
            resource_path('views/user/bots/partials/scheduled-action-list.blade.php')
        );
        $compiledPath = tempnam(sys_get_temp_dir(), 'scheduled-action-list-');

        $this->assertNotFalse($compiledPath);

        try {
            file_put_contents($compiledPath, app('blade.compiler')->compileString($blade));

            $lint = new Process([PHP_BINARY, '-l', $compiledPath]);
            $lint->run();

            $this->assertTrue($lint->isSuccessful(), $lint->getErrorOutput() ?: $lint->getOutput());
        } finally {
            @unlink($compiledPath);
        }
    }

    public function test_pending_action_cancel_uses_the_static_shared_confirmation_modal(): void
    {
        $view = file_get_contents(
            resource_path('views/user/bots/show.blade.php')
        );
        $list = file_get_contents(
            resource_path('views/user/bots/partials/scheduled-action-list.blade.php')
        );
        $js = file_get_contents(base_path('../assets/extra/js/bot-show.js'));
        $appBundle = file_get_contents(resource_path('js/app.js'));
        $processingSubmit = file_get_contents(base_path('../assets/extra/js/processing-submit.js'));

        $this->assertStringContainsString('id="botScheduledActionCancelModal"', $view);
        $this->assertStringContainsString('backdrop="static"', $view);
        $this->assertStringContainsString(':keyboard="false"', $view);
        $this->assertStringContainsString('data-scheduled-action-cancel-confirm', $view);
        $this->assertStringContainsString('data-processing-submit', $view);
        $this->assertStringContainsString('data-processing-text="Processing..."', $view);
        $this->assertStringNotContainsString('data-processing-text="Cancelling..."', $view);
        $this->assertStringContainsString(
            "import '../../../assets/extra/js/processing-submit.js';",
            $appBundle
        );
        $this->assertStringContainsString(
            "submitButton.textContent = submitButton.dataset.processingText || 'Processing...';",
            $processingSubmit
        );
        $this->assertStringContainsString('data-scheduled-action-cancel-form', $list);
        $this->assertStringContainsString('data-scheduled-action-cancel-trigger', $list);
        $this->assertStringContainsString('data-bs-target="#botScheduledActionCancelModal"', $list);
        $this->assertStringContainsString("modal.addEventListener('show.bs.modal'", $js);
        $this->assertStringContainsString("modal.addEventListener('hidden.bs.modal', resetConfirmation)", $js);
        $this->assertStringContainsString("confirmButton.setAttribute('form', formId)", $js);
    }
}

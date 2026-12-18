<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotDetailsDisclosureContractTest extends TestCase
{
    public function test_execution_rule_saves_use_a_shared_confirmation_and_keep_separate_forms(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $rules = file_get_contents(resource_path('views/user/bots/partials/execution-rules.blade.php'));
        $script = file_get_contents(base_path('../assets/extra/js/bot-show.js'));
        $this->assertStringContainsString('id="botExecutionRuleConfirmModal"', $view);
        $this->assertStringContainsString('data-rule-confirm-submit data-processing-submit', $view);
        foreach (['bot-entry-direction', 'bot-execution-end-date', 'bot-entry-execution-limit'] as $form) {
            $this->assertStringContainsString('id="' . $form . '" method="POST"', $rules);
        }
        $this->assertStringNotContainsString('data-processing-submit', $rules);
        $this->assertSame(3, substr_count($rules, '@if ($executionSettingsEditable) action='));
        $this->assertStringContainsString("event.submitter === confirm && modal.classList.contains('show')", $script);
        $this->assertStringContainsString("confirm.setAttribute('form', form.id)", $script);
    }

    public function test_existing_trading_and_webhook_controls_remain_in_page(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        foreach ([
            'botOpenPositionModal', 'botClosePositionConfirmModal', 'botScaleInModal',
            'botScheduleActionModal', 'botDetailTabs', 'botChartTabs',
            'rotateWebhookTokenForm', 'partials.trading-bots.webhook-setup',
            'botSlTpForm', 'botTargetPriceNoticeModal', 'botScheduledActionsCollapse',
            'user.bots.partials.target-overview',
        ] as $marker) {
            $this->assertStringContainsString($marker, $view, $marker);
        }
    }

    public function test_sidebar_templates_and_target_settings_collapse_without_hiding_configuration_notes(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $webhook = file_get_contents(resource_path('views/partials/trading-bots/webhook-setup.blade.php'));
        $rules = file_get_contents(resource_path('views/user/bots/partials/execution-rules.blade.php'));
        $this->assertStringContainsString('id="botExecutionTargetSettings"', $view);
        $this->assertStringContainsString('Full execution target settings', $view);
        $this->assertStringContainsString('id="botWebhookTemplatesDisclosure"', $webhook);
        $this->assertStringContainsString('Webhook URL &amp; TradingView templates', $webhook);
        $this->assertStringContainsString('<details class="bot-panel bot-detail-disclosure bot-execution-target-panel"', $view);
        $this->assertStringContainsString('<details class="bot-detail-disclosure bot-webhook-templates-panel', $webhook);
        $this->assertStringContainsString('<details class="bot-detail-disclosure bot-tutorial-guide"', $webhook);
        $this->assertStringNotContainsString('<details', $rules);
        $this->assertStringNotContainsString('data-bot-detail-disclosure="targets"', $view);
        $this->assertStringNotContainsString('data-bot-detail-disclosure="webhook"', $webhook);
        $this->assertStringContainsString('@unless ($isMultiTargetBot)', $view);
        $this->assertStringContainsString('botMoreMetricsPanel', $view);
    }

    public function test_full_tutorial_preserves_all_topics_and_opens_linked_disclosures(): void
    {
        $view = file_get_contents(resource_path('views/user/tutorials/tradingview.blade.php'));
        $this->assertSame(8, substr_count($view, '<details class="bot-panel bot-detail-disclosure mb-3"'));
        $this->assertStringContainsString('id="overview" open', $view);
        $this->assertStringContainsString("window.addEventListener('hashchange', openLinkedTopic)", $view);
        $this->assertStringNotContainsString('data-bs-spy=', $view);
        foreach (['tradingViewStrategyStarterTutorial', 'tradingViewAdaptiveStrategyTutorial',
            'tradingViewIndicatorStarterTutorial', 'tradingViewNativeEntryTutorial',
            'tradingViewNativeConnectionTestTutorial'] as $field) {
            $this->assertStringContainsString('id="' . $field . '"', $view);
            $this->assertStringContainsString('data-copy-target="' . $field . '"', $view);
        }
    }

    public function test_exchange_overview_tabs_and_charts_render_without_optional_external_javascript(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $partial = file_get_contents(resource_path('views/user/bots/partials/target-overview.blade.php'));

        $this->assertStringNotContainsString("asset('assets/extra/js/bot-details-overview.js')", $view);
        $this->assertStringContainsString('data-overview-tab=', $partial);
        $this->assertStringContainsString('data-overview-panel=', $partial);
        $this->assertStringContainsString('document.currentScript', $partial);
        $this->assertStringContainsString("tab.addEventListener('click'", $partial);
        $this->assertStringContainsString('class="bot-target-overview-svg"', $partial);
        $this->assertStringContainsString('foreach ($plotPoints as $plotIndex', $partial);
        $this->assertStringContainsString("$" . "stats['chart']", $partial);
        $this->assertStringContainsString('Recorded cumulative closed P&amp;L', $partial);
    }

    public function test_pending_schedule_auto_expands_and_webhook_deep_link_anchor_is_preserved(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $script = file_get_contents(resource_path('views/user/bots/partials/target-overview.blade.php'));
        $this->assertStringContainsString('$hasPendingSchedule', $view);
        $this->assertStringContainsString('aria-expanded="{{ $hasPendingSchedule', $view);
        $this->assertStringContainsString('collapse {{ $hasPendingSchedule', $view);
        $webhook = file_get_contents(resource_path('views/partials/trading-bots/webhook-setup.blade.php'));
        $this->assertStringContainsString('id="botWebhookTemplatesDisclosure"', $webhook);
        $this->assertStringNotContainsString('initializeWebhookShortcuts', $script);
        $this->assertStringContainsString("'#' + panel.id === window.location.hash", $script);
        $this->assertStringContainsString("select(selectedPanel ? selectedPanel.dataset.overviewPanel : 'overall')", $script);
    }
}

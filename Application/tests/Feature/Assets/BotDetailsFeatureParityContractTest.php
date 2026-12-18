<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotDetailsFeatureParityContractTest extends TestCase
{
    public function test_original_bot_detail_controls_routes_and_modal_ids_are_preserved(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $routes = file_get_contents(base_path('routes/web.php'));
        $breakdown = file_get_contents(resource_path('views/user/bots/partials/performance-breakdown.blade.php'));
        $this->assertStringContainsString('botBreakdownTabNav', $breakdown);

        foreach ([
            'botStatusConfirmModal', 'botOpenPositionModal', 'botClosePositionConfirmModal',
            'botScaleInModal', 'botScheduleActionModal', 'botScheduledActionCancelModal',
            'botSlTpForm', 'botTargetPriceNoticeModal', 'rotateWebhookTokenForm',
            'createShareModal', 'botDuplicateConfirmModal', 'detailsModal',
            'botDetailTabs', 'botChartTabs',
            'bot-positions-pane', 'bot-performance-breakdown-pane',
            'bot-activity-pane', 'bot-charts-pane', 'bot-sltp-pane',
            'bot-shares-pane', 'bot-schedule-history-pane',
            'user.bots.partials.scheduled-action-list',
            'user.bots.partials.performance-breakdown',
            'partials.trading-bots.webhook-setup',
            'user.bots.partials.target-overview',
        ] as $idOrPartial) {
            $this->assertStringContainsString($idOrPartial, $view, $idOrPartial);
        }

        foreach ([
            "'user.bots.pause'", "'user.bots.resume'", "'user.bots.open-position'",
            "'user.bots.close-position'", "'user.bots.scale-in'",
            "'user.bots.scheduled-actions.store'", "'user.bots.rotate-webhook-token'",
            "'user.bots.sl-tp'", "'user.bots.duplicate'",
            "'user.bots.logs'", "'user.bots.edit'",
        ] as $route) {
            $this->assertStringContainsString($route, $view, $route);
        }

        foreach ([
            "->name('open-position')", "->name('close-position')",
            "->name('scale-in')", "->name('rotate-webhook-token')",
            "->name('scheduled-actions.store')", "->name('scheduled-actions.destroy')",
            "->name('sl-tp')", "->name('duplicate')",
        ] as $routeDeclaration) {
            $this->assertStringContainsString($routeDeclaration, $routes);
        }
    }

    public function test_bot_overview_remains_read_only_and_legacy_charts_remain_identified(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $partial = file_get_contents(resource_path('views/user/bots/partials/target-overview.blade.php'));
        $projection = file_get_contents(app_path('Services/TradingBots/BotDetailTargetOverviewService.php'));

        foreach (['botClosedPnlChart', 'botCumulativePnlChart', 'botInitialMarginChart',
            'botLeverageChart', 'botDetailSnapshot', 'recentActivityLogs',
            'botScaleInForm', 'botScheduleActionForm'] as $marker) {
            $this->assertStringContainsString($marker, $view);
        }
        // Closed/cumulative charts are target-scoped. Legacy charts are explicitly
        // labelled as bot-level events instead of silently attributed to a target.
        foreach ([
            'botExchangeChartPayload',
            'botChartExchangeContext',
            'data-bot-scoped-chart="closed"',
            'data-bot-scoped-chart="cumulative"',
            'bot-level legacy events without target identifiers',
            'per-target views show current configuration instead',
        ] as $marker) {
            $this->assertStringContainsString($marker, $view, $marker);
        }
        $this->assertStringContainsString('data-bot-target-overview', $partial);
        $this->assertStringContainsString('Unattributed history', $projection);
        $this->assertStringContainsString("'has_unattributed_history'", $projection);
        $this->assertStringNotContainsString('order(', $projection);
        $this->assertStringNotContainsString('placeOrder(', $projection);
    }

    public function test_tab_deep_links_and_browser_tab_state_have_one_coordinated_owner(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $script = file_get_contents(base_path('../assets/extra/js/bot-show.js'));
        $entry = file_get_contents(resource_path('js/bot-show.js'));

        $this->assertStringContainsString("import '../../../assets/extra/js/bot-show.js'", $entry);
        $this->assertStringContainsString('function initBotDetailTabNavigation()', $script);
        $this->assertStringContainsString('initBotDetailTabNavigation();', $script);
        $this->assertStringContainsString("'#bot-charts-pane'", $script);
        $this->assertStringContainsString("chartsParent.addEventListener('shown.bs.tab'", $script);
        $this->assertStringContainsString("window.addEventListener('hashchange'", $script);
        $this->assertStringContainsString('if (!revealHash(window.location.hash))', $script);
        $this->assertStringContainsString('try { return window.localStorage.getItem(storageKey); }', $script);
        $this->assertStringContainsString('try { window.localStorage.setItem(storageKey', $script);
        $this->assertStringNotContainsString("var tabStorageKey = 'bot-active-tab-'", $view);
        $this->assertStringNotContainsString("var tabs = document.querySelectorAll('#botDetailTabs", $view);
    }
}

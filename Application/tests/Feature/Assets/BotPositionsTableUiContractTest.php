<?php

namespace Tests\Feature\Assets;

use Tests\TestCase;

class BotPositionsTableUiContractTest extends TestCase
{
    public function test_positions_explorer_shares_one_fragment_and_filters_before_pagination(): void
    {
        $view = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $fragment = file_get_contents(resource_path('views/user/bots/partials/position-explorer.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/User/BotController.php'));
        $entry = file_get_contents(resource_path('js/bot-show.js'));

        $this->assertStringContainsString("@include('user.bots.partials.position-explorer')", $view);
        foreach ([
            'data-bot-positions-fragment', 'data-bot-position-workspace',
            'data-bot-positions-view="open"', 'data-bot-positions-view="pending"',
            'data-bot-positions-view="history"', 'data-bot-positions-exchange',
            'data-bot-positions-pagination', 'data-bot-position-state=',
            'data-bot-position-exchange=', 'data-bot-position-id=',
            'data-bot-position-pnl', 'data-bot-position-pnl-meta',
            'data-bot-position-snapshot-url', 'data-bot-position-detail-toggle',
            'data-bot-position-details=', 'data-bot-positions-empty',
            'Filters apply before pagination',
        ] as $marker) {
            $this->assertStringContainsString($marker, $fragment, $marker);
        }
        $this->assertStringNotContainsString('onchange="this.form.requestSubmit()"', $fragment);
        $this->assertStringContainsString('->forBotView($bot, $positionView, $targetId, $demoCutoff)', $controller);
        $this->assertStringContainsString("->paginate(20, ['*'], 'positions_page')", $controller);
        $this->assertStringContainsString("request()->header('X-PSLab-Positions') === 'fragment'", $controller);
        $this->assertStringContainsString("response()->view('user.bots.partials.position-explorer'", $controller);
        $this->assertStringContainsString("'Cache-Control', 'no-store, private'", $controller);
        $this->assertStringContainsString("import '../../../assets/extra/js/bot-positions-table.js'", $entry);
        $this->assertStringContainsString("import '../../../assets/extra/js/bot-position-pnl.js'", $entry);
    }

    public function test_tab_exchange_pagination_are_ajax_only_and_do_not_touch_order_execution(): void
    {
        $js = file_get_contents(base_path('../assets/extra/js/bot-positions-table.js'));
        $pnl = file_get_contents(base_path('../assets/extra/js/bot-position-pnl.js'));
        $fragment = file_get_contents(resource_path('views/user/bots/partials/position-explorer.blade.php'));

        foreach (['win.fetch(next.toString()', "'X-PSLab-Positions': 'fragment'",
            'new DOMParser()', 'region.innerHTML = updated.innerHTML',
            'win.history.pushState(', "win.addEventListener('popstate'",
            "region.addEventListener('click'", "region.addEventListener('change'",
            'positions_page', "event.preventDefault()", "aria-busy",
            'bot:positions-updated', 'data-bot-position-detail-toggle',
        ] as $marker) {
            $this->assertStringContainsString($marker, $js, $marker);
        }
        $this->assertStringNotContainsString('location.assign(', $js);
        $this->assertStringNotContainsString("row.classList.toggle('d-none', !match)", $js);
        $this->assertStringNotContainsString('placeOrder(', $js);
        $this->assertStringNotContainsString('openPosition(', $js);
        $this->assertStringContainsString("document.addEventListener('bot:positions-updated', refresh)", $pnl);
        $this->assertStringContainsString("const liveTable = currentTable()", $pnl);
        foreach (['position_view' => ['open','pending','history']] as $attribute => $statuses) {
            foreach ($statuses as $status) {
                $this->assertStringContainsString("'{$attribute}' => '{$status}', 'positions_page' => 1", $fragment);
            }
        }
    }
}

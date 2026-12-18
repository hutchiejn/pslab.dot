<?php

namespace Tests\Feature\Assets;

use App\Models\Bot;
use App\Models\BotManualCoinTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ManualMultiCoinOpenPositionDialogTest extends TestCase
{
    private function data(array $overrides = []): array
    {
        config(['manual_coin_execution.account_ids' => [6, 9, 10, 11]]);
        $targets = collect();
        foreach ([6 => 'Bitget', 9 => 'Binance', 10 => 'OKX', 11 => 'Bybit'] as $accountId => $name) {
            $account = (new ExchangeApiKey())->forceFill(['id' => $accountId, 'name' => $name . ' demo', 'is_live' => false]);
            $account->setRelation('exchange', (new Exchange())->forceFill(['name' => $name]));
            foreach (['BTCUSDT', 'ETHUSDT', 'SOLUSDT'] as $symbol) {
                $target = (new BotManualCoinTarget())->forceFill(['id' => 100 + $targets->count(), 'bot_id' => 11,
                    'exchange_api_key_id' => $accountId, 'symbol' => $symbol, 'margin_amount' => '25', 'leverage' => 3, 'enabled' => true]);
                $targets->push($target->setRelation('exchangeApiKey', $account));
            }
        }
        return array_replace([
            'bot' => (new Bot())->forceFill(['id' => 11, 'hash' => 'test-bot']),
            'manualCoinOpenTargets' => $targets, 'manualCoinOpenEnabled' => true,
            'manualCoinPendingIntent' => null, 'manualCoinPendingExecution' => false,
            'openRequestId' => '00000000-0000-4000-8000-000000000001',
        ], $overrides);
    }

    private function render(array $data): \DOMXPath
    {
        $data['manualCoinDemoPolicy'] ??= app(\App\Services\TradingBots\BotSettingsService::class)->manualCoinDemoSettings();
        Http::preventStrayRequests();
        Http::fake();
        $html = view('user.bots.partials.manual-coin-open-position', $data)->render();
        Http::assertNothingSent();
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return new \DOMXPath($document);
    }

    private function pending(string $action, string $status): BotManualCoinTradeIntent
    {
        return (new BotManualCoinTradeIntent())->forceFill(['id' => 77, 'manual_coin_target_id' => 104,
            'action' => $action, 'status' => $status, 'position_type' => 'short',
            'idempotency_key' => '00000000-0000-4000-8000-000000000077']);
    }

    public function test_dialog_offers_all_twelve_coin_account_pairs_and_requires_consent_without_exchange_reads(): void
    {
        $xpath = $this->render($this->data());
        $this->assertSame(12, $xpath->query('//input[@name="allocation_ids[]" and not(@disabled)]')->length);
        $this->assertSame(1, $xpath->query('//select[@name="exchange_account_id"]/option[@value="all"]')->length);
        $this->assertSame(1, $xpath->query('//input[@data-open-select-all]')->length);
        foreach (['Bitget', 'Binance', 'OKX', 'Bybit'] as $name) {
            $this->assertSame(3, $xpath->query('//input[@name="allocation_ids[]" and contains(@data-label,"' . $name . '")]')->length);
        }
        $this->assertSame(1, $xpath->query('//input[@name="authorize_demo_post" and @required]')->length);
        $this->assertSame(1, $xpath->query('//button[@type="submit" and not(@disabled)]')->length);
        $this->assertSame(0, $xpath->query('//form[@data-ajax-submit]')->length);
    }

    public function test_disabled_gate_keeps_choices_visible_but_disables_submission(): void
    {
        $xpath = $this->render($this->data(['manualCoinOpenEnabled' => false]));
        $this->assertSame(12, $xpath->query('//input[@name="allocation_ids[]" and not(@disabled)]')->length);
        $this->assertSame(5, $xpath->query('//select[@name="exchange_account_id"]/option[@value!="" and not(@disabled)]')->length);
        $this->assertSame(1, $xpath->query('//button[@type="submit" and @disabled]')->length);
        $this->assertSame(0, $xpath->query('//input[@name="authorize_demo_post"]')->length);
    }

    public function test_live_and_disabled_allocations_are_unavailable_but_selection_is_separate_from_authorization(): void
    {
        $data = $this->data();
        $data['manualCoinOpenTargets'][0]->enabled = false;
        $data['manualCoinOpenTargets'][3]->exchangeApiKey->is_live = true;
        config(['manual_coin_execution.account_ids' => [6, 9, 10]]);
        $xpath = $this->render($data);
        $this->assertSame(4, $xpath->query('//input[@name="allocation_ids[]" and @disabled]')->length);
        $this->assertSame(3, $xpath->query('//input[@name="allocation_ids[]" and @data-executable="0" and not(@disabled)]')->length);
    }

    public function test_prepared_open_restores_the_same_identity_and_locks_account_and_direction(): void
    {
        $xpath = $this->render($this->data(['manualCoinPendingIntent' => $this->pending('open_short', 'prepared')]));
        $this->assertSame(1, $xpath->query('//input[@value="104" and @data-request-id="00000000-0000-4000-8000-000000000077" and @disabled and @checked]')->length);
        $this->assertSame(1, $xpath->query('//select[@name="exchange_account_id" and @disabled]/option[@value="9" and @selected]')->length);
        $this->assertSame(1, $xpath->query('//select[@name="position_type" and @disabled]/option[@value="short" and @selected]')->length);
        $this->assertSame(1, $xpath->query('//button[@type="submit" and not(@disabled)]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-open-cancel and not(@hidden)]')->length);
    }

    public function test_unknown_execution_allows_only_reconciliation_even_with_gate_disabled(): void
    {
        $xpath = $this->render($this->data(['manualCoinPendingIntent' => $this->pending('open_short', 'unknown'),
            'manualCoinPendingExecution' => true, 'manualCoinOpenEnabled' => false]));
        $this->assertSame(1, $xpath->query('//button[@type="submit" and @disabled]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-open-reconcile and not(@hidden)]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-open-cancel and @hidden]')->length);
    }

    public function test_pending_close_cannot_be_submitted_as_an_open(): void
    {
        $xpath = $this->render($this->data(['manualCoinPendingIntent' => $this->pending('close', 'prepared')]));
        $this->assertSame(1, $xpath->query('//button[@type="submit" and @disabled]')->length);
        $this->assertSame(0, $xpath->query('//input[@name="authorize_demo_post"]')->length);
    }

    public function test_main_dialog_and_button_remain_available_with_other_coin_positions_and_preserve_legacy_form(): void
    {
        $show = file_get_contents(resource_path('views/user/bots/show.blade.php'));
        $this->assertSame(2, substr_count($show, '@if ($canOpenPosition || $manualCoinOpenTargets->isNotEmpty())'));
        $this->assertStringContainsString("@include('user.bots.partials.manual-coin-open-position')", $show);
        $this->assertStringContainsString("route('user.bots.open-position', \$bot)", $show);
    }

    public function test_one_maximum_batch_fits_the_limits_and_reconciliation_does_not_consume_the_order_budget(): void
    {
        $request = \Illuminate\Http\Request::create('/manual-coin-limit-test', 'POST');
        $request->setUserResolver(fn () => new \Illuminate\Auth\GenericUser(['id' => 95]));
        $throttle = app(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $parameters = function (string $name): array {
            $route = app('router')->getRoutes()->getByName('user.bots.manual-coin-trade-intents.' . $name);
            $middleware = collect($route->gatherMiddleware())->first(fn ($entry) => str_starts_with($entry, 'throttle:'));
            return explode(',', substr($middleware, strlen('throttle:')));
        };
        $next = fn () => response('ok');
        for ($i = 0; $i < 100; $i++) {
            $this->assertSame(200, $throttle->handle($request, $next, ...$parameters('demo-reconcile'))->getStatusCode());
        }
        for ($i = 0; $i < \App\Services\TradingBots\BotManualCoinTargetService::MAX_TARGETS_PER_BOT; $i++) {
            $this->assertSame(200, $throttle->handle($request, $next, ...$parameters('stage'))->getStatusCode());
            $this->assertSame(200, $throttle->handle($request, $next, ...$parameters('demo-execute'))->getStatusCode());
        }
        $this->expectException(\Illuminate\Http\Exceptions\ThrottleRequestsException::class);
        $throttle->handle($request, $next, ...$parameters('demo-execute'));
    }
}

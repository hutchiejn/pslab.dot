<?php

namespace Tests\Feature\TradingBots;

use App\Services\TradingBots\BotSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class AdminSymbolStatusTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
        (require database_path('migrations/2026_11_11_000001_create_symbol_status_audits_table.php'))->up();
    }

    public function test_admin_can_toggle_a_single_record_without_overriding_account_policy_or_paused_bots(): void
    {
        $binance = $this->createExchange();
        $bybit = $this->createExchange(['name' => 'Bybit Futures', 'market_type' => 'futures']);
        $symbol = $this->createSymbol($binance, 'BTCUSDT');
        $other = $this->createSymbol($bybit, 'BTCUSDT');
        $owner = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($owner, $binance, ['allowed_symbols' => 'BTCUSDT']);
        $restricted = $this->createExchangeApiKey($owner, $binance, ['allowed_symbols' => 'ETHUSDT']);
        $paused = $this->createBot($owner, $account, ['status' => false]);
        $admin = $this->createAdmin();

        $this->actingAs($admin, 'admin')->postJson(route('admin.trading-bots.symbols.disable', $symbol))
            ->assertOk()->assertJsonPath("states.{$symbol->id}", false);
        $this->assertFalse($account->allowsSymbol('BTCUSDT'));
        $this->assertTrue($other->fresh()->is_enabled);
        View::share('settings', settings());
        $this->actingAs($owner)->get(route('user.bots.index'))->assertOk()->assertSee('Entries blocked on Binance Futures');
        $this->get(route('user.bots.show', $paused))->assertOk()->assertSee('BTCUSDT disabled by the administrator');

        $this->actingAs($admin, 'admin')->postJson(route('admin.trading-bots.symbols.enable', $symbol))
            ->assertOk()->assertJsonPath("states.{$symbol->id}", true);
        $this->assertTrue($account->allowsSymbol('BTCUSDT'));
        $this->assertFalse($restricted->allowsSymbol('BTCUSDT'));
        $this->assertFalse($paused->fresh()->isActive());
        $this->assertDatabaseHas('symbol_status_audits', [
            'admin_id' => $admin->id, 'action' => 'disable', 'scope' => 'single', 'affected_count' => 1,
        ]);
        $this->assertDatabaseHas('symbol_status_audits', [
            'admin_id' => $admin->id, 'action' => 'enable', 'scope' => 'single', 'affected_count' => 1,
        ]);
    }

    public function test_bulk_actions_match_symbol_and_market_pairs_without_a_cross_product(): void
    {
        $binance = $this->createExchange();
        $bybit = $this->createExchange(['name' => 'Bybit Futures', 'market_type' => 'futures']);
        $spot = $this->createExchange(['name' => 'Binance Spot']);
        $btcFuture = $this->createSymbol($binance, 'BTCUSDT');
        $btcBybit = $this->createSymbol($bybit, 'BTCUSDT');
        $ethSpot = $this->createSymbol($spot, 'ETHUSDT');
        $btcSpot = $this->createSymbol($spot, 'BTCUSDT');
        $ethFuture = $this->createSymbol($binance, 'ETHUSDT');
        $ids = [$btcFuture->id, $ethSpot->id];
        $admin = $this->createAdmin();
        $this->actingAs($admin, 'admin');
        $url = route('admin.trading-bots.symbols.status');
        $scope = ['scope' => 'selected', 'exchange_scope' => 'matching', 'ids' => $ids];

        $this->postJson($url, $scope + ['enabled' => false, 'preview' => true])
            ->assertOk()->assertJsonPath('affected_count', 3);
        $this->assertDatabaseCount('symbol_status_audits', 0);
        $this->assertTrue($btcBybit->fresh()->is_enabled);

        $this->postJson($url, $scope + ['enabled' => false, 'visible_ids' => [$btcBybit->id, $btcSpot->id]])
            ->assertOk()->assertJsonPath('affected_count', 3)
            ->assertJsonPath("states.{$btcBybit->id}", false)->assertJsonPath("states.{$btcSpot->id}", true);
        $this->assertFalse($btcFuture->fresh()->is_enabled);
        $this->assertFalse($ethSpot->fresh()->is_enabled);
        $this->assertTrue($ethFuture->fresh()->is_enabled);
        $audit = DB::table('symbol_status_audits')->sole();
        $this->assertSame($admin->id, $audit->admin_id);
        $this->assertSame('disable', $audit->action);
        $this->assertSame('selected', $audit->scope);
        $this->assertSame(3, $audit->affected_count);
        $this->assertEqualsCanonicalizing([...$ids, $btcBybit->id], json_decode($audit->symbol_ids, true));
        $this->assertNotEmpty($audit->created_at);

        $this->postJson($url, ['scope' => 'selected', 'exchange_scope' => 'exchange', 'ids' => $ids, 'enabled' => true])
            ->assertOk()->assertJsonPath('affected_count', 2);
        $this->assertTrue($btcFuture->fresh()->is_enabled);
        $this->assertTrue($ethSpot->fresh()->is_enabled);
        $this->assertFalse($btcBybit->fresh()->is_enabled);
    }

    public function test_all_actions_ignore_search_and_pagination_and_require_confirmation(): void
    {
        $futures = $this->createExchange();
        $spot = $this->createExchange(['name' => 'Binance Spot']);
        for ($i = 1; $i <= 22; $i++) {
            $this->createSymbol($futures, "QA{$i}USDT");
        }
        $spotSymbol = $this->createSymbol($spot, 'QA1USDT');
        $this->actingAs($this->createAdmin(), 'admin');
        View::share('settings', settings());
        $this->get(route('admin.trading-bots.symbols.index', ['page' => 2]))->assertOk()
            ->assertSee('Select All Visible')->assertSee('Disable All Symbols');
        $url = route('admin.trading-bots.symbols.status', ['search' => 'QA1USDT', 'page' => 2]);
        $scope = ['scope' => 'all', 'exchange_scope' => 'exchange', 'exchange_id' => $futures->id];

        $this->postJson($url, $scope + ['enabled' => false, 'preview' => true])
            ->assertOk()->assertJsonPath('affected_count', 22);
        $this->postJson($url, $scope + ['enabled' => false])->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->postJson($url, $scope + ['enabled' => false, 'confirmed' => true, 'expected_count' => 21])
            ->assertUnprocessable()->assertJsonValidationErrors('expected_count');
        $this->assertDatabaseCount('symbol_status_audits', 0);
        $this->postJson($url, $scope + ['enabled' => false, 'confirmed' => true])
            ->assertOk()->assertJsonPath('affected_count', 22);
        $this->assertTrue($spotSymbol->fresh()->is_enabled);

        $this->postJson($url, ['scope' => 'all', 'exchange_scope' => 'all', 'enabled' => false, 'confirmed' => true])
            ->assertOk()->assertJsonPath('affected_count', 1);
        $this->assertSame([], app(BotSettingsService::class)->allowedSymbols());
        $this->postJson($url, ['scope' => 'all', 'exchange_scope' => 'all', 'enabled' => true, 'confirmed' => true])
            ->assertOk()->assertJsonPath('affected_count', 23);
        $this->assertDatabaseHas('symbol_status_audits', [
            'scope' => 'all', 'exchange_scope' => 'all', 'affected_count' => 23, 'symbol_ids' => '[]',
        ]);
    }

    public function test_non_admin_and_invalid_requests_cannot_mutate_any_record(): void
    {
        $symbol = $this->createSymbol($this->createExchange(), 'BTCUSDT');
        $url = route('admin.trading-bots.symbols.status');
        $payload = ['scope' => 'selected', 'exchange_scope' => 'exchange', 'enabled' => false];

        $this->actingAs($this->createSubscribedUser())->postJson($url, $payload + ['ids' => [$symbol->id]])->assertUnauthorized();
        $this->postJson(route('admin.trading-bots.symbols.disable', $symbol))->assertUnauthorized();
        $this->actingAs($this->createAdmin(), 'admin');
        $this->postJson($url, $payload + ['ids' => [$symbol->id, $symbol->id + 100]])
            ->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->postJson($url, $payload + ['ids' => [$symbol->id, $symbol->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('ids.0');
        $this->postJson($url, ['scope' => 'all', 'exchange_scope' => 'matching', 'enabled' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors(['exchange_scope', 'enabled']);
        $this->postJson(route('admin.trading-bots.symbols.disable', $symbol->id + 100))->assertNotFound();
        $this->assertTrue($symbol->fresh()->is_enabled);
        $this->assertDatabaseCount('symbol_status_audits', 0);
    }
}

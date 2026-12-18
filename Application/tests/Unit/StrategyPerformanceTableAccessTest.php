<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Env;
use Tests\TestCase;

class StrategyPerformanceTableAccessTest extends TestCase
{
    use RefreshDatabase;

    private mixed $originalAllowedEmails;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalAllowedEmails = Env::get('STRATEGY_PERFORMANCE_TABLE_EMAILS');
    }

    protected function tearDown(): void
    {
        $repository = Env::getRepository();

        if ($this->originalAllowedEmails === null) {
            $repository->clear('STRATEGY_PERFORMANCE_TABLE_EMAILS');
        } else {
            $repository->set(
                'STRATEGY_PERFORMANCE_TABLE_EMAILS',
                (string) $this->originalAllowedEmails
            );
        }

        parent::tearDown();
    }

    public function test_empty_allowlist_hides_tool_from_guest_and_direct_routes(): void
    {
        $this->setAllowedEmails('');

        $this->assertFalse(canAccessStrategyPerformanceTable());

        $this->get(route('tools'))
            ->assertOk()
            ->assertDontSee(route('tools.strategy-performance-table'), false);

        $this->get(route('tools.strategy-performance-table'))
            ->assertNotFound();

        $this->post(route('tools.strategy-performance-table.calculate'))
            ->assertNotFound();
    }

    public function test_empty_allowlist_hides_tool_from_regular_user(): void
    {
        $this->setAllowedEmails('');

        $user = User::factory()->create([
            'email' => 'member@example.com',
        ]);

        $this->actingAs($user);

        $this->assertFalse(canAccessStrategyPerformanceTable());

        $this->get(route('tools'))
            ->assertOk()
            ->assertDontSee(route('tools.strategy-performance-table'), false);

        $this->get(route('tools.strategy-performance-table'))
            ->assertNotFound();
    }

    public function test_allowlisted_web_user_cannot_see_or_open_internal_tool(): void
    {
        $this->setAllowedEmails('internal@example.com, tester@example.com');

        $user = User::factory()->create([
            'email' => 'internal@example.com',
        ]);

        $this->actingAs($user);

        $this->assertFalse(canAccessStrategyPerformanceTable());

        $this->get(route('tools'))
            ->assertOk()
            ->assertDontSee(route('tools.strategy-performance-table'), false);

        $this->get(route('tools.strategy-performance-table'))
            ->assertNotFound();

        $this->post(route('tools.strategy-performance-table.calculate'))
            ->assertNotFound();
    }

    public function test_non_allowlisted_web_user_cannot_open_tool(): void
    {
        $this->setAllowedEmails('internal@example.com');

        $user = User::factory()->create([
            'email' => 'other@example.com',
        ]);

        $this->actingAs($user);

        $this->assertFalse(canAccessStrategyPerformanceTable());

        $this->get(route('tools.strategy-performance-table'))
            ->assertNotFound();
    }

    public function test_admin_retains_internal_access_with_empty_allowlist(): void
    {
        $this->setAllowedEmails('');

        $admin = Admin::factory()->create([
            'email' => 'admin@example.com',
        ]);

        // Log into the admin guard without changing Laravel's default web guard.
        // TestCase::actingAs(..., 'admin') calls Auth::shouldUse('admin'), which
        // can make the public route's web 2FA middleware treat the admin model
        // as the default user and redirect before the controller is reached.
        Auth::guard('admin')->login($admin);

        $this->assertTrue(canAccessStrategyPerformanceTable());

        $this->get(route('tools.strategy-performance-table'))
            ->assertOk();
    }

    public function test_hidden_tool_is_not_advertised_in_tools_json_ld(): void
    {
        $this->setAllowedEmails('');

        $response = $this->get(route('tools'))->assertOk();

        $this->assertPublicToolsDirectory($response->getContent());
    }

    public function test_tools_view_resolves_catalog_when_caller_does_not_supply_it(): void
    {
        $this->setAllowedEmails('');

        // Establish the normal public request/layout context before a direct render.
        $this->get(route('tools'))->assertOk();

        $this->assertPublicToolsDirectory(view('tools')->render());
    }

    private function assertPublicToolsDirectory(string $html): void
    {
        $expectedCount = count(config('crypto-tools')) + 2;
        $this->assertSame($expectedCount, substr_count($html, 'class="ct-card"'));
        $this->assertStringContainsString('Crypto Profit Calculator', $html);
        $this->assertStringContainsString('Strategy Analyzer', $html);
        $this->assertStringContainsString('TradingView Strategy Tester', $html);
        $this->assertStringNotContainsString(route('tools.strategy-performance-table'), $html);

        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches);
        $schemas = array_map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $matches[1]);
        $directory = collect($schemas)->first(fn ($schema) =>
            ($schema['@type'] ?? null) === 'WebPage'
            && ($schema['mainEntity']['@type'] ?? null) === 'ItemList'
        );

        $this->assertIsArray($directory);
        $items = $directory['mainEntity']['itemListElement'];
        $this->assertCount($expectedCount, $items);
        $this->assertContains(route('tools.crypto', 'crypto-profit-calculator'), array_column($items, 'url'));
        $this->assertNotContains(route('tools.strategy-performance-table'), array_column($items, 'url'));
    }

    public function test_helper_function_exists(): void
    {
        $this->assertTrue(function_exists('canAccessStrategyPerformanceTable'));
    }

    public function test_internal_table_sources_public_marketplace_bots_instead_of_scripts(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/GlobalController.php'));
        $start = strpos($controller, 'public function strategyPerformanceTable()');
        $end = strpos($controller, 'public function tradingviewAnalyzer(', $start);
        $tableActions = substr($controller, $start, $end - $start);

        $this->assertSame(2, substr_count($tableActions, 'Bot::publicMarketplace()'));
        $this->assertStringContainsString("'public_access_plan_ids'", $tableActions);
        $this->assertStringNotContainsString('Script::enabled()', $tableActions);

        $view = file_get_contents(resource_path('views/tools/strategy-performance-table.blade.php'));
        $this->assertStringContainsString('Marketplace Bot Performance Dashboard', $view);
        $this->assertStringContainsString('$strategy->public_title ?: $strategy->name', $view);
        $this->assertStringNotContainsString('No enabled scripts with uploaded Excel/backtest files', $view);
    }

    private function setAllowedEmails(string $emails): void
    {
        Env::getRepository()->set('STRATEGY_PERFORMANCE_TABLE_EMAILS', $emails);
    }
}

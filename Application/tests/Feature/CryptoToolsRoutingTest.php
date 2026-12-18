<?php

namespace Tests\Feature;

use App\Http\Controllers\CryptoToolsController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CryptoToolsRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_and_calculator_routes_use_the_dedicated_controller(): void
    {
        $this->assertSame(CryptoToolsController::class.'@index', Route::getRoutes()->getByName('tools')->getActionName());
        $this->assertSame(CryptoToolsController::class.'@show', Route::getRoutes()->getByName('tools.crypto')->getActionName());

        $catalog = config('crypto-tools');
        $this->assertCount(12, $catalog);
        $this->get(route('tools'))->assertOk()->assertSee('Crypto Profit Calculator');

        foreach ($catalog as $slug => $tool) {
            $this->get(route('tools.crypto', $slug))
                ->assertOk()
                ->assertSee('data-crypto-tool="'.$slug.'"', false)
                ->assertSee($tool['name']);
        }

        $this->get('/tools/not-a-configured-tool')->assertNotFound();
    }

    public function test_strategy_routes_remain_separate_and_internal_tool_stays_protected(): void
    {
        $this->assertSame('App\\Http\\Controllers\\GlobalController@strategyAnalyzer', Route::getRoutes()->getByName('tools.strategy-analyzer')->getActionName());
        $this->assertSame('App\\Http\\Controllers\\GlobalController@tradingviewAnalyzer', Route::getRoutes()->getByName('tools.tradingview-strategy-tester')->getActionName());
        $this->assertSame('App\\Http\\Controllers\\GlobalController@strategyPerformanceTable', Route::getRoutes()->getByName('tools.strategy-performance-table')->getActionName());
        $this->get(route('tools.strategy-performance-table'))->assertNotFound();
        $this->post(route('tools.strategy-performance-table.calculate'))->assertNotFound();
    }
}

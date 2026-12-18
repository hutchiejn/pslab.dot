<?php

namespace Tests\Feature\Admin;

use App\Services\ToolAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ToolAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_analytics_catalog_and_counts_are_separate_from_quotas(): void
    {
        $service = app(ToolAnalyticsService::class);
        $this->assertCount(count(config('crypto-tools')) + 3, $service->catalog());
        $quotaBefore = DB::table('daily_tool_usage')->count();
        $logBefore = DB::table('tool_usage_logs')->count();
        $slug = 'position-size-calculator';
        $this->assertTrue($service->record($slug, ToolAnalyticsService::VIEW));
        $this->assertTrue($service->record($slug, ToolAnalyticsService::ACTION));
        $this->assertTrue($service->record($slug, ToolAnalyticsService::ACTION));
        $this->assertFalse($service->record('invalid-tool', ToolAnalyticsService::ACTION));
        $this->assertFalse($service->record($slug, 'invalid-event'));
        $report = $service->report(7, $slug);
        $this->assertCount(7, $report['dates']);
        $this->assertSame(1, $report['views']);
        $this->assertSame(2, $report['actions']);
        $this->assertSame(1, $report['activeTools']);
        $this->assertSame($quotaBefore, DB::table('daily_tool_usage')->count());
        $this->assertSame($logBefore, DB::table('tool_usage_logs')->count());
        $this->assertCount(count($service->catalog()), $service->report(7)['byTool']);
    }

    public function test_route_events_exclude_metadata_and_unknown_tools(): void
    {
        $service = app(ToolAnalyticsService::class);
        foreach (array_keys(config('crypto-tools')) as $slug) {
            $this->assertSame($slug, $service->pageTool('tools.crypto', $slug));
        }
        $this->assertNull($service->pageTool('tools.crypto', 'bad-slug'));
        $this->assertNull($service->pageTool('tools'));
        $this->assertNull($service->actionTool('tools.tradingview-strategy-tester.render'));
        $this->assertSame('strategy-performance-table', $service->actionTool('tools.strategy-performance-table.calculate'));
        $this->assertSame(30, $service->report(999999)['days']);
        $this->assertSame(30, $service->report(0)['days']);
        foreach ([1, 17, 365] as $days) {
            $report = $service->report($days);
            $this->assertSame($days, $report['days']);
            $this->assertCount($days, $report['dates']);
            $this->assertSame(now()->subDays($days - 1)->toDateString(), $report['dates'][0]);
            $this->assertSame(now()->toDateString(), $report['dates'][$days - 1]);
        }
    }

    public function test_date_boundaries_and_zero_usage_tools(): void
    {
        $service = app(ToolAnalyticsService::class);
        $slug = 'crypto-profit-calculator';
        foreach ([6, 7, -1] as $offset) {
            DB::table('tool_analytics_daily')->insert([
                'usage_date' => now()->subDays($offset)->toDateString(), 'tool_name' => $slug,
                'event_type' => ToolAnalyticsService::VIEW, 'event_count' => 3,
            ]);
        }
        $report = $service->report(7);
        $this->assertSame(3, $report['views']);
        $this->assertSame(0, $report['byTool']['position-size-calculator']['views']);
    }
}

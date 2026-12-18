<?php

namespace App\Services;

use Illuminate\Support\Collection;

class ToolsDirectoryService
{
    public function __construct(
        private readonly TradingviewToolDomainService $toolDomainService
    ) {
    }

    /**
     * Public directory catalog shared by the page and its SEO structured data.
     * The internal performance table is intentionally not part of this catalog.
     */
    public function catalog(): Collection
    {
        $tools = collect(config('crypto-tools'))->map(fn ($tool, $slug) => [
            ...$tool, 'url' => route('tools.crypto', $slug),
        ]);

        return $tools->push(
            ['name' => 'Strategy Analyzer', 'group' => 'Strategy analysis', 'icon' => 'chart-line',
                'description' => 'Explore historical results from the strategy library, including drawdown and win rate.',
                'url' => route('tools.strategy-analyzer')],
            ['name' => 'TradingView Strategy Tester', 'group' => 'Strategy analysis', 'icon' => 'file-import',
                'description' => 'Import a TradingView backtest report to analyze trades with your own order size and leverage.',
                'url' => $this->toolDomainService->getPublicTesterUrl()],
        );
    }
}

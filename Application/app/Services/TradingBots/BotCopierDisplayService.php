<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Services\Exchanges\ExchangeCapabilityService;

class BotCopierDisplayService
{
    private ExchangeCapabilityService $exchangeCapabilities;

    public function __construct(?ExchangeCapabilityService $exchangeCapabilities = null)
    {
        $this->exchangeCapabilities = $exchangeCapabilities ?? new ExchangeCapabilityService();
    }

    public function copiersForParent(Bot $bot, int $perPage = 15)
    {
        $page = BotCopier::query()
            ->with(['childBot', 'copier', 'share'])
            ->where('parent_bot_id', $bot->id)
            ->latest()
            ->paginate($perPage);

        // Fetch only the latest persisted coverage event for each visible copier.
        // The displayed execution result is independent of its active/paused status.
        $summaries = app(BotCopyExecutionCoverageService::class)->latestForBotIds(
            $page->getCollection()->pluck('child_bot_id')->filter()->all()
        );

        return $page->through(fn (BotCopier $copier) => array_merge(
            $this->formatCopierData($copier),
            ['copy_execution_summary' => $summaries[(int) $copier->child_bot_id] ?? null]
        ));
    }

    public function formatCopierData(BotCopier $copier): array
    {
        $childBot = $copier->childBot;
        $isSpot = $childBot ? $this->exchangeCapabilities->isSpotBot($childBot) : false;

        return [
            'id' => $copier->id,
            'copier_email' => $copier->copier?->email ?? '--',
            'copier_name' => trim(($copier->copier?->firstname ?? '') . ' ' . ($copier->copier?->lastname ?? '')),
            'started_at' => $copier->started_at ?? $copier->created_at,
            'initial_margin' => (float) $copier->initial_margin,
            'total_copied_pnl' => (float) ($childBot->cumulative_pnl ?? 0),
            'is_spot' => $isSpot,
            'is_futures' => !$isSpot,
            'investment_type' => $childBot?->investment_type ?? 'Fixed',
            'days_copied' => $copier->daysCopied(),
            'status' => $copier->status,
            'child_bot_id' => $childBot?->id,
            'child_bot_hash' => $childBot?->hash,
            'child_bot_name' => $childBot?->name,
            'investment_value' => (float) $copier->initial_margin,
            'leverage' => (int) ($childBot?->leverage ?? 1),
            'created_at' => $copier->started_at ?? $copier->created_at,
        ];
    }
}

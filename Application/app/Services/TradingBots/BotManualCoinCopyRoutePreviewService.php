<?php

namespace App\Services\TradingBots;

use App\Models\BotCopier;
use App\Models\BotManualCoinTarget;

/**
 * A no-dispatch preview of coin-matched copy eligibility. Existing child bots
 * have one stored symbol; they cannot safely represent multi-coin allocations
 * until a separate child position/intent ledger is implemented.
 */
final class BotManualCoinCopyRoutePreviewService
{
    /** @return array<string, mixed> */
    public function inspect(BotManualCoinTarget $allocation): array
    {
        $copiers = BotCopier::query()
            ->with(['childBot.exchangeApiKey'])
            ->where('parent_bot_id', $allocation->bot_id)
            ->where('status', 'active')->whereNull('parent_paused_at')
            ->get();
        $rows = [];
        foreach ($copiers as $copier) {
            $child = $copier->childBot;
            $symbolMatched = $child !== null
                && strtoupper(trim((string) $child->symbol)) === strtoupper(trim((string) $allocation->symbol));
            $accountHasExplicitCoin = $symbolMatched && $child->exchangeApiKey !== null
                && in_array((string) $allocation->symbol, $child->exchangeApiKey->allowedSymbols(), true);
            $rows[] = [
                'child_bot_id' => $child?->id,
                'symbol_matches' => $symbolMatched,
                'account_explicitly_allows_symbol' => $accountHasExplicitCoin,
                // Preview only: there is no child manual-coin execution or fill mapping.
                'copy_execution_authorized' => false,
                'reason' => !$symbolMatched ? 'Child bot symbol differs.'
                    : (!$accountHasExplicitCoin ? 'Child account does not explicitly allow this coin.'
                    : 'Coin matches, but isolated child intent and fill propagation are not implemented.'),
            ];
        }
        return [
            'parent_bot_id' => (int) $allocation->bot_id,
            'source_allocation_id' => (int) $allocation->id,
            'source_account_id' => (int) $allocation->exchange_api_key_id,
            'source_symbol' => (string) $allocation->symbol,
            'active_copier_count' => $copiers->count(),
            'symbol_matched_count' => count(array_filter($rows, fn (array $row) => $row['symbol_matches'])),
            'copiers' => $rows,
            'execution_enabled' => false,
            'jobs_dispatched' => false,
            'notice' => 'Read-only routing preview. The legacy single-symbol copy worker is not invoked.',
        ];
    }
}

<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotManualCoinTarget;
use App\Models\BotManualCoinTradeIntent;
use App\Models\BotPosition;
use Illuminate\Support\Facades\Schema;
use LogicException;

/**
 * Phase 4: no-write copy routing review. The legacy single-symbol copier MUST NOT
 * execute manual-coin signals. A route here is NOT a child trade or an authorization.
 * Exchange-authenticated parent settlement and an isolated child intent ledger are
 * deliberately required before any production copier may be built on this review.
 */
final class BotManualCoinPhase4CopyIsolationReviewService
{
    private const DRIVERS = [
        'binance_futures', 'bybit_futures', 'bitget_futures',
        'okx_futures', 'kucoin_futures',
    ];
    private const MAX_COPIERS = 200;

    /** @return array<string, mixed> */
    public function inspect(BotManualCoinTradeIntent $source): array
    {
        return $this->routes($source);
    }

    /** Same route rules for the authenticated lifecycle; this review itself never authorizes or sends. */
    public function inspectSettled(BotManualCoinTradeIntent $source, ?int $childIntentId = null): array
    {
        return $this->routes($source, true, $childIntentId);
    }

    private function routes(BotManualCoinTradeIntent $source, bool $settled = false, ?int $childIntentId = null): array
    {
        $source = BotManualCoinTradeIntent::query()
            ->with(['bot', 'allocation.exchangeApiKey.exchange'])
            ->findOrFail($source->id);
        $parent = $source->bot;
        $allocation = $source->allocation;
        $sourceAccount = $allocation?->exchangeApiKey;
        $sourceDriver = (string) ($sourceAccount?->exchange?->driver ?? '');
        $symbol = (string) $source->symbol;

        $sourceBlockers = [];
        if (!$parent || $parent->is_child_bot || !$parent->status || $parent->is_live
            || !$parent->user?->subscription?->isActive()) {
            $sourceBlockers[] = 'Parent must be an active DEMO master bot.';
        }
        if (!$allocation || !$allocation->enabled
            || (int) $allocation->bot_id !== (int) $source->bot_id
            || (int) $allocation->exchange_api_key_id !== (int) $source->exchange_api_key_id
            || $allocation->symbol !== $symbol) {
            $sourceBlockers[] = 'Parent intent is not bound to its enabled coin/account allocation.';
        }
        if (!$sourceAccount || $sourceAccount->is_live
            || !$sourceAccount->exchange?->is_visible
            || (int) $sourceAccount->user_id !== (int) ($parent?->user_id ?? 0)
            || !$this->futuresDriver($sourceAccount)
            || !$this->explicitSymbol($sourceAccount, $symbol)) {
            $sourceBlockers[] = 'Parent account must explicitly permit this coin on a supported DEMO Futures venue.';
        }
        if (!$settled && ($source->status !== BotManualCoinTradeIntent::STATUS_PREPARED
            || !in_array($source->action, ['open_long', 'open_short'], true)
            || $source->bot_position_id !== null)) {
            $sourceBlockers[] = 'Only prepared parent OPEN intents can be reviewed; CLOSE, scale-in and reversal need settled child exposure mapping.';
        }
        if ($settled && ($source->status !== 'completed' || !Schema::hasTable('bot_manual_coin_demo_executions')
            || !\App\Models\BotManualCoinDemoExecution::query()->whereIn('attempt_id', $source->executionAttempts()->select('id'))
                ->where('status', 'settled')->whereNotNull('reconciled_at')->whereNotNull('wire_claimed_at')->exists())) {
            $sourceBlockers[] = 'Parent has no authenticated settled execution.';
        }
        if (!$parent || $parent->margin_mode !== Bot::MARGIN_MODE_ISOLATED || $parent->bot_type !== 'oneway') {
            $sourceBlockers[] = 'Parent must be isolated one-way Futures.';
        }

        $copiers = BotCopier::query()
            ->with(['childBot.exchangeApiKey.exchange', 'share'])
            ->where('parent_bot_id', $source->bot_id)
            ->orderBy('id')->limit(self::MAX_COPIERS + 1)->get();
        $truncated = $copiers->count() > self::MAX_COPIERS;
        $childCounts = array_count_values($copiers->map(fn (BotCopier $c): string => (string) $c->child_bot_id)->all());
        $rows = [];
        foreach ($copiers->take(self::MAX_COPIERS) as $copier) {
            $child = $copier->childBot;
            $account = $child?->exchangeApiKey;
            $childDriver = (string) ($account?->exchange?->driver ?? '');
            $blockers = $sourceBlockers;
            if ($truncated) {
                $blockers[] = 'Copier count exceeds bounded review limit; route discovery is incomplete.';
            }
            if ($copier->status !== 'active' || $copier->parent_paused_at !== null || $copier->stopped_at !== null
                || !$copier->share || !$copier->share->isActive()
                || (int) $copier->share->parent_bot_id !== (int) $source->bot_id) {
                $blockers[] = 'Copier subscription is inactive, paused or disconnected from the parent share.';
            }
            if (!$child || !$child->is_child_bot || !$child->status || $child->is_live
                || (int) $child->parent_bot_id !== (int) $source->bot_id
                || (int) $child->share_id !== (int) $copier->share_id
                || (int) $child->user_id !== (int) $copier->copier_user_id
                || (int) $child->id === (int) $source->bot_id
                || !$child->user?->subscription?->isActive()) {
                $blockers[] = 'Child bot identity, ownership or DEMO status is invalid.';
            }
            if ($child && ($childCounts[(string) $child->id] ?? 0) !== 1) {
                $blockers[] = 'Duplicate subscriptions for the same child bot require operator review.';
            }
            if (!$child || $child->symbol !== $symbol) {
                $blockers[] = 'Child bot coin does not exactly match the parent allocation.';
            }
            if (!$child || $child->margin_mode !== Bot::MARGIN_MODE_ISOLATED || $child->bot_type !== 'oneway') {
                $blockers[] = 'Child bot must be isolated one-way Futures.';
            }
            if (!$account || $account->is_live
                || !$account->exchange?->is_visible
                || (int) $account->id !== (int) ($child?->exchange_api_key_id ?? 0)
                || (int) $account->user_id !== (int) ($child?->user_id ?? 0)
                || !$this->futuresDriver($account)
                || !$this->explicitSymbol($account, $symbol)) {
                $blockers[] = 'Child account must independently allow the exact coin on a DEMO Futures venue.';
            }
            if ($sourceDriver !== $childDriver && !($parent?->allow_copier_multi_exchange ?? false)) {
                $blockers[] = 'Cross-exchange copying requires explicit parent multi-exchange permission.';
            }
            if ($child && $child->executionTargets()->exists()
                && !$child->enabledExecutionTargets()->where('exchange_api_key_id', $child->exchange_api_key_id)->exists()) {
                $blockers[] = 'Configured child execution targets do not enable its selected account.';
            }
            if ($child && (!$settled || (str_starts_with($source->action, 'open_') && $childIntentId === null))
                && BotPosition::query()->where('bot_id', $child->id)
                ->whereNull('price_exit')->whereNull('close_source')->exists()) {
                $blockers[] = 'Existing or unattributed child exposure needs exchange reconciliation before a new copy OPEN.';
            }
            if ($child && Schema::hasTable('bot_manual_coin_trade_intents')
                && BotManualCoinTradeIntent::query()->where('bot_id', $child->id)
                    ->when($childIntentId !== null, fn ($query) => $query->where('id', '!=', $childIntentId))
                    ->whereIn('status', BotManualCoinTradeIntent::UNRESOLVED_STATUSES)->exists()) {
                $blockers[] = 'Unresolved child trade intent blocks a new copy.';
            }
            $identity = [
                'parent_intent_id' => (int) $source->id,
                'parent_bot_id' => (int) $source->bot_id,
                'source_allocation_id' => (int) ($allocation?->id ?? 0),
                'source_account_id' => (int) $source->exchange_api_key_id,
                'source_driver' => $sourceDriver,
                'source_symbol' => $symbol,
                'source_action' => (string) $source->action,
                'source_idempotency_key' => (string) $source->idempotency_key,
                'copier_id' => (int) $copier->id,
                'child_bot_id' => (int) ($child?->id ?? 0),
                'child_account_id' => (int) ($account?->id ?? 0),
                'child_driver' => $childDriver,
                'child_symbol' => (string) ($child?->symbol ?? ''),
            ];
            $blockers = array_values(array_unique($blockers));
            $rows[] = [
                ...$identity,
                'route_digest' => hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR)),
                'structurally_matched' => $blockers === [],
                'parent_fill_authenticated' => false,
                'child_position_booked' => false,
                'child_intent_created' => false,
                'copy_execution_authorized' => false,
                'blockers' => $blockers,
            ];
        }
        return [
            'parent_intent_id' => (int) $source->id,
            'source_symbol' => $symbol,
            'source_driver' => $sourceDriver,
            'route_count' => count($rows),
            'route_scan_truncated' => $truncated,
            'structurally_matched_count' => count(array_filter($rows, fn (array $r): bool => $r['structurally_matched'])),
            'routes' => $rows,
            'execution_enabled' => false,
            'jobs_dispatched' => false,
            'positions_written' => false,
            'notice' => 'No-write copy review only. Parent fills are not authenticated; child size, allocation/intent, fill and recovery ledgers are not established. Legacy copier remains isolated.',
        ];
    }

    /** Production copy execution MUST remain hard blocked. */
    public function submit(): never
    {
        throw new LogicException('Manual Multi-Coin copy orders are disabled until parent fill booking and isolated child execution/recovery are complete.');
    }

    private function futuresDriver($account): bool
    {
        $exchange = $account->exchange;
        return $exchange !== null && in_array((string) $exchange->driver, self::DRIVERS, true)
            && !$exchange->isSpotMarket();
    }

    private function explicitSymbol($account, string $symbol): bool
    {
        return preg_match('/\A[A-Z0-9]{3,30}\z/D', $symbol) === 1
            && in_array($symbol, $account->allowedSymbols(), true);
    }
}

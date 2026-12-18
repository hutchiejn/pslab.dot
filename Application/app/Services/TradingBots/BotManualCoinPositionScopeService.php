<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinTarget;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Phase 2A: explicitly symbol/account-scoped position ownership, read-only
 * reporting, and fail-closed validation. Does not execute exchange orders.
 */
class BotManualCoinPositionScopeService
{
    private const MAX_AUDIT_OPEN_POSITIONS = 1000;

    /** Strictly scoped; legacy rows with null identity are NEVER implicitly matched. */
    public function openPositionsFor(BotManualCoinTarget $allocation): Builder
    {
        return BotPosition::query()
            ->where('bot_id', $allocation->bot_id)
            ->where('manual_coin_target_id', $allocation->id)
            ->where('execution_exchange_api_key_id', $allocation->exchange_api_key_id)
            ->where('execution_symbol', $allocation->symbol)
            ->where(function (Builder $query) use ($allocation): void {
                $query->whereNull('bot_execution_target_id')
                    ->orWhereIn('bot_execution_target_id', BotExecutionTarget::query()
                        ->select('id')->where('bot_id', $allocation->bot_id)
                        ->where('exchange_api_key_id', $allocation->exchange_api_key_id));
            })
            ->whereNull('price_exit')
            ->whereNull('close_source');
    }

    /**
     * Must be used by future Scale-In, CLOSE and automation paths before
     * touching a position. Unattributed historical rows fail closed.
     */
    public function assertPositionBelongsTo(BotManualCoinTarget $allocation, BotPosition $position): void
    {
        if ($position->bot_id === null
            || (int) $position->bot_id !== (int) $allocation->bot_id
            || $position->manual_coin_target_id === null
            || (int) $position->manual_coin_target_id !== (int) $allocation->id
            || $position->execution_exchange_api_key_id === null
            || (int) $position->execution_exchange_api_key_id !== (int) $allocation->exchange_api_key_id
            || (string) $position->execution_symbol !== (string) $allocation->symbol
            || ($position->bot_execution_target_id !== null && (
                $position->executionTarget === null
                || (int) $position->executionTarget->bot_id !== (int) $allocation->bot_id
                || (int) $position->executionTarget->exchange_api_key_id !== (int) $allocation->exchange_api_key_id
            ))
        ) {
            throw ValidationException::withMessages([
                'position' => 'Position coin/exchange ownership is missing or does not match this manual allocation.',
            ]);
        }
    }

    /** Mutation guard for a future CLOSE/Scale-In path: a closed row is not actionable. */
    public function assertOpenPositionBelongsTo(BotManualCoinTarget $allocation, BotPosition $position): void
    {
        $this->assertPositionBelongsTo($allocation, $position);
        if ($position->price_exit !== null || $position->close_source !== null) {
            throw ValidationException::withMessages([
                'position' => 'This position is no longer open and cannot be mutated by this allocation.',
            ]);
        }
    }

    /**
     * Read-only, bounded query. Never infer a symbol from $bot->symbol for a
     * legacy position. A single unattributed or mismatched OPEN position blocks
     * certainty for all allocations until independently reconciled.
     *
     * @return array<string, mixed>
     */
    public function audit(Bot $bot): array
    {
        $allocations = $bot->manualCoinTargets()
            ->orderBy('id')->limit(BotManualCoinTargetService::MAX_TARGETS_PER_BOT + 1)
            ->get(['id', 'bot_id', 'exchange_api_key_id', 'symbol', 'enabled']);

        $open = BotPosition::query()
            ->where('bot_id', $bot->id)
            ->whereNull('price_exit')->whereNull('close_source')
            ->limit(self::MAX_AUDIT_OPEN_POSITIONS + 1)
            ->get(['id', 'bot_id', 'bot_execution_target_id', 'manual_coin_target_id', 'execution_exchange_api_key_id', 'execution_symbol']);

        $truncated = $open->count() > self::MAX_AUDIT_OPEN_POSITIONS
            || $allocations->count() > BotManualCoinTargetService::MAX_TARGETS_PER_BOT;
        $allocationsById = $allocations->keyBy('id');
        $exchangeByExecutionTarget = BotExecutionTarget::query()
            ->where('bot_id', $bot->id)->pluck('exchange_api_key_id', 'id');
        $exactCounts = [];
        $unscoped = 0;

        foreach ($open as $position) {
            $allocation = $allocationsById->get((int) $position->manual_coin_target_id);
            if ($allocation === null
                || $position->manual_coin_target_id === null
                || $position->execution_exchange_api_key_id === null
                || !is_string($position->execution_symbol)
                || (int) $position->bot_id !== (int) $allocation->bot_id
                || (int) $position->execution_exchange_api_key_id !== (int) $allocation->exchange_api_key_id
                || $position->execution_symbol !== $allocation->symbol
                || ($position->bot_execution_target_id !== null
                    && (int) $exchangeByExecutionTarget->get($position->bot_execution_target_id) !== (int) $allocation->exchange_api_key_id)
            ) {
                $unscoped++;
                continue;
            }
            $exactCounts[$allocation->id] = ($exactCounts[$allocation->id] ?? 0) + 1;
        }

        return [
            'execution_enabled' => false,
            'scope_audit_only' => true,
            'bot_id' => (int) $bot->id,
            'open_position_count_examined' => $open->count(),
            'open_position_sample_truncated' => $truncated,
            'unscoped_or_mismatched_open_positions' => $unscoped,
            'scope_review_required' => $truncated || $unscoped > 0,
            'allocations' => $allocations->map(fn (BotManualCoinTarget $allocation) => [
                'id' => (int) $allocation->id,
                'exchange_api_key_id' => (int) $allocation->exchange_api_key_id,
                'symbol' => (string) $allocation->symbol,
                'enabled' => (bool) $allocation->enabled,
                'exactly_scoped_open_positions' => $exactCounts[$allocation->id] ?? 0,
            ])->values()->all(),
            'notice' => 'Read-only database ownership audit. No exchange synchronization or new manual multi-coin execution is enabled.',
        ];
    }
}

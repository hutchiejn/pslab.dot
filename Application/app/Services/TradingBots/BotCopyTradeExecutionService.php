<?php

namespace App\Services\TradingBots;

use App\Jobs\PropagateParentAction;
use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotHistory;
use App\Models\BotPosition;
use App\Services\Exchanges\ExchangeCapabilityService;
use App\Services\Exchanges\ExchangeManager;
use Illuminate\Contracts\Container\Container;

class BotCopyTradeExecutionService
{
    private ExchangeCapabilityService $exchangeCapabilities;

    public function __construct(
        private ExchangeManager $exchangeManager,
        private Container $container,
        ?ExchangeCapabilityService $exchangeCapabilities = null
    ) {
        $this->exchangeCapabilities = $exchangeCapabilities ?? new ExchangeCapabilityService();
    }

    private function executionService(): BotOrderExecutionService
    {
        return $this->container->make(BotOrderExecutionService::class);
    }

    public function propagateToChildren(Bot $parentBot, string $action, array $context = []): void
    {
        if ($parentBot->is_child_bot) {
            return;
        }

        $hasActiveCopiers = BotCopier::query()
            ->where('parent_bot_id', $parentBot->id)
            ->where('status', 'active')
            ->whereNull('parent_paused_at')
            ->exists();

        if (!$hasActiveCopiers) {
            return;
        }

        // Include the authoritative coin for every copy signal, including
        // manual OPEN, scheduled operations and margin changes.
        $context['symbol'] = strtoupper(trim((string) ($context['symbol'] ?? $parentBot->symbol)));
        if (!in_array($context['symbol'], app(BotCoinSelectionService::class)->parentSymbols($parentBot), true)) {
            return;
        }

        PropagateParentAction::dispatch(
            $parentBot->id,
            $action,
            $context
        )->onConnection('database')->onQueue('bot-copy');
    }

    public function executeForChild(Bot $child, string $action, array $parentContext = []): array
    {
        if (!$child->is_child_bot || !$child->exchangeApiKey) {
            return $this->childResult('ignored', 'Child bot is not properly configured.');
        }

        if (!$child->isActive()) {
            return $this->childResult('ignored', 'Child bot is not active.');
        }

        if (!$child->user?->isSubscribed() || !$child->user?->subscription?->isActive()) {
            $this->pauseChildBot($child);
            return $this->childResult('ignored', 'Copier subscription is no longer active.');
        }

        // The copy filter applies to signals that can open or add exposure.
        $copier = BotCopier::query()->where('child_bot_id', $child->id)->first();
        $originSymbol = strtoupper(trim((string) ($parentContext['symbol'] ?? $child->parentBot?->symbol ?? '')));
        if ($copier && in_array($action, ['open', 'reverse', 'scale_in', 'add_margin'], true)
            && !app(BotCoinSelectionService::class)->acceptsCopierEntry($copier, $originSymbol)) {
            return $this->childResult('ignored', 'This symbol is excluded by the copier coin filter.');
        }
        if ($originSymbol !== '' && $originSymbol !== strtoupper(trim((string) $child->symbol))) {
            return $this->childResult('ignored', 'Copied signal symbol differs from the child bot symbol; no order sent.');
        }

        $childIsSpot = $this->exchangeCapabilities->isSpotAccount($child->exchangeApiKey);
        $positionType = strtolower(trim((string) ($parentContext['position_type'] ?? '')));

        if (
            $childIsSpot
            && in_array($action, ['open', 'reverse', 'scale_in'], true)
            && $positionType === 'short'
        ) {
            return $this->childResult(
                'ignored',
                'Spot copy skipped a Futures short entry because Spot children can only mirror long-compatible trades.'
            );
        }
        if ($action === 'add_margin') {
            if (!$child->exchangeApiKey->allowsAccountSymbol($child->symbol)) {
                return $this->childResult('failed', 'Symbol not available on child exchange account.');
            }

            $result = $this->container->make(BotMarginAdjustmentService::class)
                ->addByPercentage($child, (float) ($parentContext['margin_percentage'] ?? 0), true);

            return $this->container->make(CopyTradingExecutionOutcomePolicy::class)
                ->forCopyAction($action, $result);
        }

        $event = (object) [
            'action' => $action,
            'side' => $parentContext['side'] ?? null,
            'position_type' => $parentContext['position_type'] ?? null,
            'source' => BotPosition::CLOSE_SOURCE_COPY_TRADING,
            'activity_source' => BotHistory::SOURCE_COPY_TRADING,
            'propagation' => true,
            'sl_tp_config' => isset($parentContext['sl_tp_config']) && is_array($parentContext['sl_tp_config'])
                ? $parentContext['sl_tp_config']
                : null,
            'scale_in_position_ratio' => $parentContext['scale_in_position_ratio']
                ?? $parentContext['scale_in_margin_ratio']
                ?? null,
            'scale_in_margin_ratio' => $parentContext['scale_in_margin_ratio']
                ?? $parentContext['scale_in_position_ratio']
                ?? null,
            'min_distance_percent' => $parentContext['min_distance_percent'] ?? null,
            'cooldown_minutes' => $parentContext['cooldown_minutes'] ?? null,
            'open_execution_key' => $parentContext['open_execution_key'] ?? null,
            'close_execution_key' => $parentContext['close_execution_key'] ?? null,
            'scale_in_execution_key' => $parentContext['scale_in_execution_key'] ?? null,
        ];

        $result = $this->executionService()->execute($child, $event);

        return $this->container->make(CopyTradingExecutionOutcomePolicy::class)
            ->forCopyAction($action, $result);
    }

    public function pauseChildBot(Bot $child, ?string $description = null): void
    {
        // COPIER_SUBSCRIPTION_SUSPENSION_STATE_V1
        // Automatic subscription/plan enforcement must not use the manual
        // "paused" state; only "inactive" relationships are auto-recoverable.
        $child->update(['status' => 0]);

        BotCopier::query()
            ->where('child_bot_id', $child->id)
            ->where('status', 'active')
            ->update(['status' => 'inactive']);

        BotHistory::create([
            'bot_id' => $child->id,
            'type' => 'status',
            'name' => 'copy_paused',
            'description' => $description
                ?? 'Child bot paused because the copier subscription is no longer active.',
            'pnl' => 0,
        ]);
    }

    public function closeActiveChildPositionsForParent(Bot $parentBot, ?string $executionReference = null): array
    {
        $closedCount = 0;
        $copiers = BotCopier::query()
            ->with(['childBot.exchangeApiKey'])
            ->where('parent_bot_id', $parentBot->id)
            ->where('status', 'active')
            ->whereNull('parent_paused_at')
            ->get();

        foreach ($copiers as $copier) {
            $child = $copier->childBot;

            if (!$child || !$child->activePosition()->exists()) {
                continue;
            }

            $result = $this->executionService()->executeManualClose($child, false, $executionReference);

            if (($result['status'] ?? 'failed') === 'pending') {
                return [
                    'status' => 'pending',
                    'message' => 'Waiting for copied position CLOSE reconciliation.',
                    'child_bot_id' => $child->id,
                    'closed_count' => $closedCount,
                ];
            }

            if (($result['status'] ?? 'failed') === 'failed') {
                return [
                    'status' => 'failed',
                    'message' => 'Unable to close copied position for ' . $child->name . '. '
                        . trim((string) ($result['message'] ?? '')),
                    'child_bot_id' => $child->id,
                    'closed_count' => $closedCount,
                ];
            }

            $closedCount++;
        }

        return ['status' => 'success', 'message' => 'Copied positions are closed.', 'closed_count' => $closedCount];
    }

    public function pauseChildBotsForParent(Bot $parentBot): int
    {
        $count = 0;
        $pausedAt = now();
        $copiers = BotCopier::query()
            ->with('childBot')
            ->where('parent_bot_id', $parentBot->id)
            ->where('status', 'active')
            ->whereNull('parent_paused_at')
            ->get();

        foreach ($copiers as $copier) {
            if ($copier->childBot) {
                $copier->childBot->update(['status' => 0]);
                BotHistory::create([
                    'bot_id' => $copier->childBot->id,
                    'type' => 'status',
                    'name' => 'bot_paused',
                    'description' => 'Parent bot #' . $parentBot->id . ' was paused.',
                    'pnl' => 0,
                ]);
                $count++;
            }
            $copier->update(['parent_paused_at' => $pausedAt]);
        }

        return $count;
    }

    public function stopChildBotsForParent(Bot $parentBot): void
    {
        $copiers = BotCopier::query()
            ->with('childBot')
            ->where('parent_bot_id', $parentBot->id)
            ->whereIn('status', ['active', 'paused', 'inactive'])
            ->get();

        foreach ($copiers as $copier) {
            if ($copier->childBot) {
                $copier->childBot->update(['status' => 0]);
            }
            $copier->update(['status' => 'stopped', 'stopped_at' => now()]);
        }
    }

    protected function childResult(string $status, string $message): array
    {
        return ['status' => $status, 'message' => $message];
    }
}

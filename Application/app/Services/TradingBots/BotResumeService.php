<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotHistory;
use Illuminate\Validation\ValidationException;

class BotResumeService
{
    public function __construct(
        private BotActivationService $activationService,
        private BotStatusHistoryService $statusHistoryService
    ) {
    }

    public function resume(Bot $bot): array
    {
        if ($bot->is_child_bot) {
            return $this->resumeChild($bot);
        }

        $parentWasActive = $bot->isActive();

        if (!$parentWasActive) {
            $bot = $this->activationService->activate($bot);
            $this->statusHistoryService->recordResumed($bot);
        }

        $failedChildren = [];
        $resumedChildCount = 0;
        $copiers = BotCopier::query()
            ->with(['childBot', 'parentBot', 'copier.subscription'])
            ->where('parent_bot_id', $bot->id)
            ->whereNotNull('parent_paused_at')
            ->get();

        foreach ($copiers as $copier) {
            if ($copier->status !== 'active' || !$copier->childBot) {
                $copier->update(['parent_paused_at' => null]);
                continue;
            }

            // COPIER_PARENT_RESUME_SUBSCRIPTION_GUARD_V1
            // Parent resume must not reactivate a copied child whose copier
            // subscription expired while the relationship was parent-paused.
            if (!$this->copierSubscriptionIsActive($copier)) {
                $this->suspendForInactiveSubscription($copier, $copier->childBot);
                $failedChildren[] = $copier->childBot->name;
                continue;
            }

            try {
                $childWasActive = $copier->childBot->isActive();
                $child = $this->activationService->activate($copier->childBot);

                if (!$childWasActive) {
                    $this->statusHistoryService->recordResumed($child);
                    $resumedChildCount++;
                }

                $copier->update(['parent_paused_at' => null]);
            } catch (ValidationException $e) {
                $failedChildren[] = $copier->childBot->name;
            }
        }

        if ($resumedChildCount > 0) {
            BotHistory::create([
                'bot_id' => $bot->id,
                'type' => 'status',
                'name' => 'children_resumed',
                'description' => $resumedChildCount . ' copied bot(s) resumed.',
                'pnl' => 0,
            ]);
        }

        if ($failedChildren) {
            return [
                'status' => 'partial',
                'message' => 'Parent bot enabled, but these copied bots remain disabled: '
                    . implode(', ', $failedChildren) . '.',
            ];
        }

        return [
            'status' => $parentWasActive ? 'ignored' : 'success',
            'message' => $parentWasActive
                ? 'Bot is already enabled. Copied bot states were reconciled.'
                : 'Bot enabled. Eligible copied bots can process trading alerts again.',
        ];
    }

    protected function resumeChild(Bot $child): array
    {
        $copier = BotCopier::query()
            ->with(['parentBot', 'copier.subscription'])
            ->where('child_bot_id', $child->id)
            ->latest('id')
            ->first();

        if (!$copier || $copier->status !== 'active') {
            return [
                'status' => 'failed',
                'message' => 'This copied bot cannot be enabled while its copier relationship is disabled.',
            ];
        }

        if (!$this->copierSubscriptionIsActive($copier)) {
            $this->suspendForInactiveSubscription($copier, $child);

            return [
                'status' => 'failed',
                'message' => 'An active copier subscription is required to enable this copied bot.',
            ];
        }

        if (!$copier->parentBot || !$copier->parentBot->isActive()) {
            return [
                'status' => 'failed',
                'message' => 'Enable the parent bot before enabling this copied bot.',
            ];
        }

        if ($child->isActive()) {
            if ($copier->parent_paused_at) {
                $copier->update(['parent_paused_at' => null]);
            }

            return ['status' => 'ignored', 'message' => 'Bot is already enabled.'];
        }

        $child = $this->activationService->activate($child);
        $this->statusHistoryService->recordResumed($child);
        $copier->update(['parent_paused_at' => null]);

        return [
            'status' => 'success',
            'message' => 'Copied bot enabled. Parent trading alerts can now be processed.',
        ];
    }

    private function copierSubscriptionIsActive(BotCopier $copier): bool
    {
        $user = $copier->copier;

        return (bool) (
            $user
            && $user->isSubscribed()
            && $user->subscription?->isActive()
        );
    }

    private function suspendForInactiveSubscription(BotCopier $copier, Bot $child): void
    {
        $child->update(['status' => 0]);

        $copier->update([
            'status' => 'inactive',
            'parent_paused_at' => null,
        ]);

        BotHistory::create([
            'bot_id' => $child->id,
            'type' => 'status',
            'name' => 'copy_paused',
            'description' => 'Child bot suspended because the copier subscription is no longer active.',
            'pnl' => 0,
        ]);
    }
}
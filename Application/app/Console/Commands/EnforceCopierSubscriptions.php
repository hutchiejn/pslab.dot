<?php

namespace App\Console\Commands;

use App\Models\BotCopier;
use App\Services\TradingBots\BotCopierLifecycleService;
use App\Services\TradingBots\BotCopyTradeExecutionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class EnforceCopierSubscriptions extends Command
{
    protected $signature = 'bots:enforce-copier-subscriptions';
    protected $description = 'Suspend and recover copiers according to subscription and plan eligibility';

    public function handle(
        BotCopyTradeExecutionService $executionService,
        BotCopierLifecycleService $lifecycleService
    ): int {
        // COPIER_SUBSCRIPTION_RECOVERY_V1
        // "inactive" is reserved for automatic subscription/plan suspension.
        // "paused" remains a manual copier state and must never auto-recover.
        $activeCopiers = BotCopier::query()
            ->where('status', 'active')
            ->with(['childBot', 'parentBot', 'copier.subscription.plan'])
            ->get();

        $suspended = 0;

        foreach ($activeCopiers as $copier) {
            try {
                $user = $copier->copier;

                if (!$user || !$user->isSubscribed() || !$user->subscription?->isActive()) {
                    if ($copier->childBot) {
                        $executionService->pauseChildBot(
                            $copier->childBot,
                            'Child bot suspended because the copier subscription is no longer active.'
                        );

                        $suspended++;
                        $this->info("Suspended copier ID {$copier->id}: user subscription expired.");
                    }

                    continue;
                }

                $planMaxBots = (int) ($user->subscription->plan->max_active_bots ?? 0);

                if ($planMaxBots <= 0) {
                    continue;
                }

                $activeBotCount = $user->bots()
                    ->where('status', true)
                    ->count();

                if ($activeBotCount <= $planMaxBots) {
                    continue;
                }

                if ($copier->childBot) {
                    $executionService->pauseChildBot(
                        $copier->childBot,
                        "Child bot suspended because the copier plan allows at most {$planMaxBots} active bots."
                    );

                    $suspended++;
                    $this->info(
                        "Suspended copier ID {$copier->id}: exceeded plan max_active_bots ({$planMaxBots})."
                    );
                }
            } catch (\Throwable $e) {
                Log::error(
                    "EnforceCopierSubscriptions: Failed to suspend copier ID {$copier->id}: {$e->getMessage()}",
                    [
                        'copier_id' => $copier->id,
                        'exception' => $e,
                    ]
                );

                $this->error("Error suspending copier ID {$copier->id}: {$e->getMessage()}");
            }
        }

        $inactiveCopiers = BotCopier::query()
            ->where('status', 'inactive')
            ->with([
                'childBot',
                'parentBot',
                'share',
                'copier.subscription.plan',
            ])
            ->get();

        $recovered = 0;

        foreach ($inactiveCopiers as $copier) {
            try {
                $user = $copier->copier;

                if (
                    !$user
                    || !$user->isSubscribed()
                    || !$user->subscription?->isActive()
                ) {
                    continue;
                }

                if (!$copier->childBot || !$copier->parentBot || !$copier->share) {
                    continue;
                }

                $result = $lifecycleService->recoverSubscriptionSuspended($copier);

                if (($result['status'] ?? 'ignored') === 'success') {
                    $recovered++;
                    $this->info("Recovered copier ID {$copier->id} after subscription/plan eligibility returned.");
                }
            } catch (ValidationException $e) {
                $message = collect($e->errors())->flatten()->first()
                    ?: 'Recovery requirements are not currently satisfied.';

                $this->info("Recovery deferred for copier ID {$copier->id}: {$message}");
            } catch (\Throwable $e) {
                Log::error(
                    "EnforceCopierSubscriptions: Failed to recover copier ID {$copier->id}: {$e->getMessage()}",
                    [
                        'copier_id' => $copier->id,
                        'exception' => $e,
                    ]
                );

                $this->error("Error recovering copier ID {$copier->id}: {$e->getMessage()}");
            }
        }

        $this->info(
            "Processed {$activeCopiers->count()} active copiers. "
            . "Suspended: {$suspended}. "
            . "Reviewed {$inactiveCopiers->count()} inactive copiers. "
            . "Recovered: {$recovered}."
        );

        return self::SUCCESS;
    }
}
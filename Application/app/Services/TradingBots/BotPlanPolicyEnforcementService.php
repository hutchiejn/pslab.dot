<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotHistory;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\Subscriptions\BotPlanEnforcementAppliedNotification;
use App\Notifications\Subscriptions\BotPlanLimitsScheduledNotification;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class BotPlanPolicyEnforcementService
{
    public function scheduleForPlanPolicyChange(Plan $plan, array $oldPolicy, array $newPolicy): void
    {
        $limitsTightened = $this->isMoreRestrictive($oldPolicy, $newPolicy);
        $sharingRemoved = (bool) ($oldPolicy['allow_bot_sharing'] ?? false)
            && !(bool) ($newPolicy['allow_bot_sharing'] ?? false);
        $sharingRestored = !(bool) ($oldPolicy['allow_bot_sharing'] ?? false)
            && (bool) ($newPolicy['allow_bot_sharing'] ?? false);

        if (!$limitsTightened && !$sharingRemoved && !$sharingRestored) {
            return;
        }

        Subscription::query()
            ->where('plan_id', $plan->id)
            ->where('status', Subscription::STATUS_ACTIVE)
            ->with('plan')
            ->chunkById(200, function ($subscriptions) use ($plan, $limitsTightened, $sharingRemoved, $sharingRestored) {
                foreach ($subscriptions as $subscription) {
                    $enforceAfter = $this->resolveCycleBoundary($subscription);
                    $updates = [];

                    if ($limitsTightened) {
                        $updates = [
                            'bot_limits_enforce_after' => $enforceAfter,
                            'bot_limits_enforced_at' => null,
                            'bot_limits_blocked_due_to_open_positions_at' => null,
                        ];
                    }

                    if ($sharingRemoved) {
                        $updates['bot_sharing_grandfathered_until'] = $enforceAfter;
                    } elseif ($sharingRestored) {
                        $updates['bot_sharing_grandfathered_until'] = null;
                    }

                    $subscription->forceFill($updates)->save();

                    if ($limitsTightened || $sharingRemoved) {
                        $this->notifyPlanLimitSchedule($subscription, $plan, $enforceAfter, $sharingRemoved);
                    }
                }
            });
    }

    public function enforceDueSubscriptions(int $chunkSize = 100): void
    {
        Subscription::query()
            ->whereNotNull('bot_limits_enforce_after')
            ->where('bot_limits_enforce_after', '<=', Carbon::now())
            ->whereNull('bot_limits_enforced_at')
            ->where('status', Subscription::STATUS_ACTIVE)
            ->with(['plan', 'user'])
            ->chunkById($chunkSize, function ($subscriptions) {
                foreach ($subscriptions as $subscription) {
                    $this->enforceForSubscription($subscription);
                }
            });
    }

    public function enforceForSubscription(Subscription $subscription): void
    {
        $subscription->loadMissing(['plan', 'user']);

        if (!$subscription->plan || !$subscription->user) {
            return;
        }

        $user = $subscription->user;
        $plan = $subscription->plan;
        $enforcedAt = Carbon::now();

        DB::transaction(function () use ($subscription, $user, $plan, $enforcedAt) {
            $activeBots = $this->activeBotsForUser($user);

            $pausedBots = collect();
            $pausedBots = $pausedBots->merge($this->pauseDisallowedExchangeFlatBots($activeBots, $plan));

            $activeBots = $this->activeBotsForUser($user);
            $pausedBots = $pausedBots->merge($this->pauseExcessFlatBots($activeBots, $plan));

            $activeBots = $this->activeBotsForUser($user);
            $stillBlocked = $this->hasRemainingViolation($activeBots, $plan);

            $subscription->forceFill([
                'bot_limits_enforced_at' => $enforcedAt,
                'bot_limits_blocked_due_to_open_positions_at' => $stillBlocked ? $enforcedAt : null,
            ])->save();

            if ($pausedBots->isNotEmpty() || $stillBlocked) {
                $this->notifyUser($user, $plan, $pausedBots, $stillBlocked, $subscription);
            }
        });
    }

    protected function activeBotsForUser(User $user): Collection
    {
        return Bot::query()
            ->where('user_id', $user->id)
            ->where('status', 1)
            ->with(['exchangeApiKey.exchange', 'activePosition'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    protected function pauseDisallowedExchangeFlatBots(Collection $activeBots, Plan $plan): Collection
    {
        $allowedExchangeIds = $plan->getAllowedExchangeIds();

        if (empty($allowedExchangeIds)) {
            return collect();
        }

        $candidates = $activeBots->filter(function (Bot $bot) use ($allowedExchangeIds) {
            if (!$bot->exchangeApiKey) {
                return false;
            }

            $exchangeId = (int) $bot->exchangeApiKey->exchange_id;
            $isAllowed = in_array($exchangeId, $allowedExchangeIds, true);
            $hasOpenPosition = $bot->activePosition !== null;

            return !$isAllowed && !$hasOpenPosition;
        });

        return $this->pauseBots($candidates, 'Bot auto-paused because this exchange is not included in the updated plan.');
    }

    protected function pauseExcessFlatBots(Collection $activeBots, Plan $plan): Collection
    {
        if ($plan->isUnlimitedBots()) {
            return collect();
        }

        $maxActiveBots = (int) $plan->max_active_bots;
        $activeCount = $activeBots->count();

        if ($activeCount <= $maxActiveBots) {
            return collect();
        }

        $needed = $activeCount - $maxActiveBots;
        $candidates = $activeBots
            ->filter(fn (Bot $bot) => $bot->activePosition === null)
            ->take($needed);

        return $this->pauseBots($candidates, 'Bot auto-paused to match the updated active bot limit for your plan.');
    }

    protected function pauseBots(Collection $bots, string $reason): Collection
    {
        $paused = collect();

        foreach ($bots as $bot) {
            if (!$bot->isActive()) {
                continue;
            }

            $bot->forceFill(['status' => 0])->save();

            BotHistory::query()->create([
                'bot_id' => $bot->id,
                'bot_position_id' => null,
                'bot_webhook_event_id' => null,
                'type' => 'status',
                'name' => 'bot_auto_paused_plan_enforcement',
                'description' => $reason,
                'pnl' => 0,
            ]);

            $paused->push($bot->fresh(['exchangeApiKey.exchange']));
        }

        return $paused;
    }

    protected function hasRemainingViolation(Collection $activeBots, Plan $plan): bool
    {
        $allowedExchangeIds = $plan->getAllowedExchangeIds();

        if (!empty($allowedExchangeIds)) {
            $hasDisallowedActive = $activeBots->contains(function (Bot $bot) use ($allowedExchangeIds) {
                $exchangeId = (int) ($bot->exchangeApiKey->exchange_id ?? 0);

                return $exchangeId > 0 && !in_array($exchangeId, $allowedExchangeIds, true);
            });

            if ($hasDisallowedActive) {
                return true;
            }
        }

        if ($plan->isUnlimitedBots()) {
            return false;
        }

        return $activeBots->count() > (int) $plan->max_active_bots;
    }

    protected function notifyUser(
        User $user,
        Plan $plan,
        Collection $pausedBots,
        bool $stillBlocked,
        Subscription $subscription
    ): void {
        try {
            $user->notify(new BotPlanEnforcementAppliedNotification($plan, $pausedBots->values(), $stillBlocked, $subscription));
        } catch (Throwable $e) {
            \Log::warning('Failed to send bot plan enforcement notification.', [
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function notifyPlanLimitSchedule(
        Subscription $subscription,
        Plan $plan,
        Carbon $enforceAfter,
        bool $botSharingRemoved = false
    ): void
    {
        $subscription->loadMissing('user');

        if (!$subscription->user) {
            return;
        }

        try {
            $subscription->user->notify(new BotPlanLimitsScheduledNotification(
                $plan,
                $enforceAfter->copy(),
                $botSharingRemoved
            ));
        } catch (Throwable $e) {
            \Log::warning('Failed to send scheduled bot plan limit notification.', [
                'user_id' => $subscription->user_id,
                'subscription_id' => $subscription->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function resolveCycleBoundary(Subscription $subscription): Carbon
    {
        $candidate = $subscription->current_period_end_at
            ?? $subscription->expiry_at
            ?? Carbon::now();

        if ($candidate instanceof Carbon) {
            return $candidate->copy()->greaterThan(Carbon::now())
                ? $candidate->copy()
                : Carbon::now();
        }

        return Carbon::parse($candidate)->greaterThan(Carbon::now())
            ? Carbon::parse($candidate)
            : Carbon::now();
    }

    protected function isMoreRestrictive(array $oldPolicy, array $newPolicy): bool
    {
        $oldBotLimit = $this->normalizeLimit($oldPolicy['max_active_bots'] ?? null);
        $newBotLimit = $this->normalizeLimit($newPolicy['max_active_bots'] ?? null);
        $oldMarginLimit = $this->normalizeDecimalLimit($oldPolicy['max_margin_per_bot'] ?? null);
        $newMarginLimit = $this->normalizeDecimalLimit($newPolicy['max_margin_per_bot'] ?? null);
        $oldExchanges = $this->normalizeExchangeIds($oldPolicy['allowed_exchange_ids'] ?? []);
        $newExchanges = $this->normalizeExchangeIds($newPolicy['allowed_exchange_ids'] ?? []);

        $botsTightened = false;
        if ($newBotLimit !== null) {
            $botsTightened = $oldBotLimit === null || $newBotLimit < $oldBotLimit;
        }

        $exchangesTightened = false;
        if (!empty($newExchanges)) {
            if (empty($oldExchanges)) {
                $exchangesTightened = true;
            } else {
                $exchangesTightened = count(array_diff($oldExchanges, $newExchanges)) > 0;
            }
        }

        $marginTightened = false;
        if ($newMarginLimit !== null) {
            $marginTightened = $oldMarginLimit === null || $newMarginLimit < $oldMarginLimit;
        }

        return $botsTightened || $exchangesTightened || $marginTightened;
    }

    protected function normalizeLimit(mixed $value): ?int
    {
        if ($value === null || $value === '' || (int) $value === 0) {
            return null;
        }

        return max(1, (int) $value);
    }

    protected function normalizeExchangeIds(mixed $ids): array
    {
        if (!is_array($ids)) {
            return [];
        }

        return collect($ids)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    protected function normalizeDecimalLimit(mixed $value): ?float
    {
        if ($value === null || $value === '' || (float) $value <= 0) {
            return null;
        }

        return (float) $value;
    }
}

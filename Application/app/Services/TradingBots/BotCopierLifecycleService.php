<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotShare;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BotCopierLifecycleService
{
    public function __construct(private BotActivationService $activationService)
    {
    }

    public function toggle(Bot $parentBot, BotCopier $copier): array
    {
        return match ((string) $copier->status) {
            'active' => $this->pause($parentBot, $copier),
            'paused' => $this->reenable($parentBot, $copier),
            default => [
                'status' => 'error',
                'message' => 'This copier cannot be re-enabled from its current status.',
            ],
        };
    }

    public function recoverSubscriptionSuspended(BotCopier $copier): array
    {
        // COPIER_SUBSCRIPTION_RECOVERY_LOCK_V1
        // Only the automatic "inactive" state is eligible for this path.
        // The shared re-enable flow preserves share -> parent -> copier
        // locking, Max Copiers checks and Phase 5 protected activation.
        $parentBot = $copier->parentBot()->first();

        if (!$parentBot) {
            return [
                'status' => 'error',
                'message' => 'The parent bot no longer exists.',
            ];
        }

        return $this->reenable(
            $parentBot,
            $copier,
            'inactive',
            true
        );
    }

    protected function pause(Bot $parentBot, BotCopier $copier): array
    {
        return DB::transaction(function () use ($parentBot, $copier): array {
            $lockedCopier = BotCopier::query()
                ->whereKey($copier->id)
                ->lockForUpdate()
                ->first();

            if (!$lockedCopier || (int) $lockedCopier->parent_bot_id !== (int) $parentBot->id) {
                abort(404);
            }

            if ($lockedCopier->status !== 'active') {
                return [
                    'status' => 'error',
                    'message' => 'This copier cannot be disabled from its current status.',
                ];
            }

            if ($lockedCopier->child_bot_id) {
                Bot::query()
                    ->whereKey($lockedCopier->child_bot_id)
                    ->update(['status' => 0]);
            }

            $lockedCopier->update([
                'status' => 'paused',
                // A manual disable is distinct from a parent-bot pause.
                'parent_paused_at' => null,
                'stopped_at' => now(),
            ]);

            return [
                'status' => 'success',
                'message' => 'Copier disabled. Trades will no longer be copied until you re-enable.',
            ];
        });
    }

    protected function reenable(
        Bot $parentBot,
        BotCopier $copier,
        string $expectedStatus = 'paused',
        bool $automaticRecovery = false
    ): array {
        return DB::transaction(
            function () use (
                $parentBot,
                $copier,
                $expectedStatus,
                $automaticRecovery
            ): array {
                // COPY_REENABLE_CAPACITY_LOCK_V1
                // Share -> parent -> copier lock order matches acceptance/revocation.
                $share = BotShare::query()
                    ->whereKey($copier->share_id)
                    ->lockForUpdate()
                    ->first();

                if (!$share) {
                    throw ValidationException::withMessages([
                        'copier' => 'This copier can no longer be enabled because its share link no longer exists.',
                    ]);
                }

                $lockedParent = Bot::query()
                    ->whereKey($parentBot->id)
                    ->lockForUpdate()
                    ->first();

                if (!$lockedParent) {
                    abort(404);
                }

                $lockedCopier = BotCopier::query()
                    ->with(['childBot', 'copier.subscription'])
                    ->whereKey($copier->id)
                    ->lockForUpdate()
                    ->first();

                if (
                    !$lockedCopier
                    || (int) $lockedCopier->parent_bot_id !== (int) $lockedParent->id
                    || (int) $lockedCopier->share_id !== (int) $share->id
                ) {
                    abort(404);
                }

                if ($lockedCopier->status !== $expectedStatus) {
                    return [
                        'status' => 'error',
                        'message' => 'This copier cannot be re-enabled from its current status.',
                    ];
                }

                $copierUser = $lockedCopier->copier;

                if (
                    !$copierUser
                    || !$copierUser->isSubscribed()
                    || !$copierUser->subscription?->isActive()
                ) {
                    throw ValidationException::withMessages([
                        'subscription' => 'An active subscription is required to enable this copier.',
                    ]);
                }

                if ($automaticRecovery && !$share->isActive()) {
                    return [
                        'status' => 'ignored',
                        'message' => 'Subscription is active, but the original copy-trading share is no longer available.',
                    ];
                }

                if ($share->max_copiers !== null) {
                    $activeCopiers = BotCopier::query()
                        ->where('share_id', $share->id)
                        ->where('status', 'active')
                        ->whereKeyNot($lockedCopier->id)
                        ->count();

                    if ($activeCopiers >= (int) $share->max_copiers) {
                        throw ValidationException::withMessages([
                            'copier' => 'This share link has reached its Max Copiers limit. Disable another copier before re-enabling this one.',
                        ]);
                    }
                }

                if (!$lockedParent->isActive()) {
                    if ($automaticRecovery) {
                        return [
                            'status' => 'ignored',
                            'message' => 'Subscription is active, but recovery is waiting for the parent bot to be enabled.',
                        ];
                    }

                    $lockedCopier->update([
                        'status' => 'active',
                        'parent_paused_at' => now(),
                        'stopped_at' => null,
                    ]);

                    return [
                        'status' => 'ignored',
                        'message' => 'Copier enabled and will resume when the parent bot is enabled.',
                    ];
                }

                if (!$lockedCopier->childBot) {
                    return [
                        'status' => 'error',
                        'message' => 'The copied bot no longer exists.',
                    ];
                }

                $this->activationService->activate($lockedCopier->childBot);

                $lockedCopier->update([
                    'status' => 'active',
                    'parent_paused_at' => null,
                    'stopped_at' => null,
                ]);

                return [
                    'status' => 'success',
                    'message' => 'Copier enabled. Trades will be copied again.',
                ];
            }
        );
    }
}
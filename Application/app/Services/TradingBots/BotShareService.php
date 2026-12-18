<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotShare;
use App\Models\User;
use App\Notifications\BotShareInvite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BotShareService
{
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_MARKETPLACE = 'marketplace';

    public function __construct(private BotPlanAccessService $planAccessService)
    {
    }

    public function generateShareLink(Bot $bot, User $owner, array $options = []): BotShare
    {
        $source = $options['source'] ?? self::SOURCE_MANUAL;

        if ((int) $bot->user_id !== (int) $owner->id) {
            abort(404);
        }

        if ($bot->is_child_bot) {
            throw ValidationException::withMessages([
                'bot' => 'Child bots cannot be shared.',
            ]);
        }

        if ($source !== self::SOURCE_MARKETPLACE) {
            $this->planAccessService->assertBotSharingAllowed($owner);
        }

        $email = $this->normalizeInviteEmail($options['email'] ?? null);
        $share = DB::transaction(function () use ($bot, $owner, $options, $source, $email) {
            // ponytail: per-bot locking is sufficient; use per-target locks if share creation becomes high-throughput.
            Bot::query()->whereKey($bot->getKey())->lockForUpdate()->firstOrFail(['id']);

            if ($source === self::SOURCE_MARKETPLACE) {
                $share = BotShare::query()
                    ->where('parent_bot_id', $bot->id)
                    ->where('owner_user_id', $owner->id)
                    ->where('source', $source)
                    ->whereNull('email')
                    ->first();

                if ($share) {
                    $share->update([
                        'status' => 'active',
                        'max_copiers' => $options['max_copiers'] ?? null,
                        'expires_at' => $options['expires_at'] ?? null,
                    ]);

                    return $share;
                }
            }

            return BotShare::create([
                'parent_bot_id' => $bot->id,
                'owner_user_id' => $owner->id,
                'email' => $email,
                'share_code' => $this->newShareCode(),
                'source' => $source,
                'status' => 'active',
                'max_copiers' => $options['max_copiers'] ?? null,
                'expires_at' => $options['expires_at'] ?? null,
            ]);
        });

        if (!empty($email) && $share->wasRecentlyCreated) {
            Notification::route('mail', $email)
                ->notify(new BotShareInvite($share, $email));
        }

        return $share;
    }

    public function marketplaceShare(Bot $bot): BotShare
    {
        $share = BotShare::query()
            ->where('parent_bot_id', $bot->id)
            ->where('source', self::SOURCE_MARKETPLACE)
            ->where('status', 'active')
            ->whereNull('email')
            ->whereNull('max_copiers')
            ->whereNull('expires_at')
            ->latest('id')
            ->first();

        if ($share && $share->isActive()) {
            return $share;
        }

        return $this->generateShareLink($bot, $bot->user, [
            'source' => self::SOURCE_MARKETPLACE,
        ]);
    }

    public function revokeShareLink(BotShare $share): void
    {
        DB::transaction(function () use ($share): void {
            // COPY_SHARE_REVOCATION_LIFECYCLE_V1
            // Lock in the same share -> parent -> copier order used by copy
            // acceptance/reactivation so concurrent lifecycle changes serialize.
            $lockedShare = BotShare::query()
                ->whereKey($share->id)
                ->lockForUpdate()
                ->first();

            if (!$lockedShare) {
                return;
            }

            $parentBot = Bot::query()
                ->whereKey($lockedShare->parent_bot_id)
                ->lockForUpdate()
                ->first();

            $copiers = BotCopier::query()
                ->where('share_id', $lockedShare->id)
                ->lockForUpdate()
                ->get(['id', 'child_bot_id']);

            $childBotIds = $copiers
                ->pluck('child_bot_id')
                ->filter()
                ->unique()
                ->values();

            if ($childBotIds->isNotEmpty()) {
                // Revoking a share disables future copied actions. It does not
                // place exchange close orders for positions already open.
                Bot::query()
                    ->whereIn('id', $childBotIds)
                    ->update(['status' => 0]);
            }

            $lockedShare->delete();

            if ($parentBot) {
                // copier_count is denormalized relationship count. Recompute
                // after the cascade so paused/inactive relationships from the
                // revoked share cannot leave the counter inflated.
                $parentBot->update([
                    'copier_count' => BotCopier::query()
                        ->where('parent_bot_id', $parentBot->id)
                        ->count(),
                ]);
            }
        });
    }

    public function validateShareCode(string $code): BotShare
    {
        $share = BotShare::query()
            ->with(['parentBot', 'owner'])
            ->where('share_code', $code)
            ->first();

        if (!$share) {
            throw ValidationException::withMessages([
                'share_code' => 'This copy trading link is invalid.',
            ]);
        }

        $this->assertShareAvailable($share);

        return $share;
    }

    /**
     * Re-resolve and lock the share inside the acceptance transaction.
     *
     * The initial public-page validation is only advisory. Capacity, expiry and
     * owner/parent state must be checked again while holding the share row lock
     * so two concurrent accept requests cannot consume the same final slot.
     */
    public function lockForAcceptance(BotShare $share, User $user): BotShare
    {
        $lockedShare = BotShare::query()
            ->with(['parentBot', 'owner'])
            ->whereKey($share->id)
            ->lockForUpdate()
            ->first();

        if (!$lockedShare) {
            throw ValidationException::withMessages([
                'share_code' => 'This copy trading link is invalid.',
            ]);
        }

        $this->assertShareAvailable($lockedShare);
        $this->assertRecipientCanAccept($lockedShare, $user);

        return $lockedShare;
    }

    public function recipientMatches(BotShare $share, ?User $user): bool
    {
        $inviteEmail = $this->normalizeInviteEmail($share->email);

        if ($inviteEmail === null) {
            return true;
        }

        if (!$user) {
            return false;
        }

        $userEmail = $this->normalizeInviteEmail($user->email);

        return $userEmail !== null && hash_equals($inviteEmail, $userEmail);
    }

    public function assertRecipientCanAccept(BotShare $share, User $user): void
    {
        if ($this->recipientMatches($share, $user)) {
            return;
        }

        throw ValidationException::withMessages([
            'share_code' => 'This copy trading invitation was issued to a different account.',
        ]);
    }

    protected function assertShareAvailable(BotShare $share): void
    {
        if (!$share->isActive()) {
            throw ValidationException::withMessages([
                'share_code' => 'This copy trading link has expired or been disabled.',
            ]);
        }

        if ($share->hasReachedCopierLimit()) {
            throw ValidationException::withMessages([
                'share_code' => 'This copy trading link has reached its maximum number of copiers.',
            ]);
        }

        if (
            !$share->owner
            || ($share->source !== self::SOURCE_MARKETPLACE
                && !$this->planAccessService->allowsBotSharingForUser($share->owner))
        ) {
            throw ValidationException::withMessages([
                'share_code' => 'This copy trading link is not available because the owner plan does not include bot sharing.',
            ]);
        }

        if (!$share->parentBot || !$share->parentBot->isActive()) {
            throw ValidationException::withMessages([
                'share_code' => 'The parent bot is not active. Copy trading is not available.',
            ]);
        }
    }

    protected function normalizeInviteEmail(mixed $email): ?string
    {
        $email = strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }

    public function getCopiers(BotShare $share, int $perPage = 15)
    {
        return $share->copiers()
            ->with(['childBot', 'copier'])
            ->latest()
            ->paginate($perPage);
    }

    protected function newShareCode(): string
    {
        do {
            $code = Str::random(20);
        } while (BotShare::where('share_code', $code)->exists());

        return $code;
    }
}

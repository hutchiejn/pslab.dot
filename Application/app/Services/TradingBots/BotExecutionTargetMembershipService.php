<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotScheduledAction;
use App\Models\BotWebhookEvent;
use App\Models\ExchangeApiKey;
use App\Models\Symbol;
use App\Models\User;
use App\Services\Exchanges\ExchangeSettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Explicit account-membership workflow. Does not alter any existing target,
 * legacy primary account, position, order, or allocation. New targets are OFF.
 * Only a verified paused, flat futures bot can use this workflow.
 */
class BotExecutionTargetMembershipService
{
    private const VERIFIED_FUTURES = [
        'binance_futures', 'bybit_futures', 'bitget_futures', 'okx_futures',
    ];

    public function __construct(
        private BotPlanAccessService $plans,
        private BotExecutionTargetService $targets,
        private BotExecutionTargetAllocationEditService $allocationEdits,
        private BotCreationService $creation,
        private BotSymbolReservationService $reservations,
        private ExchangeSettingsService $exchangeSettings,
    ) {}

    /** Display choices only; saving revalidates everything server-side. */
    public function availableAccounts(User $user, Bot $bot): Collection
    {
        $existing = $bot->executionTargets()->with('exchangeApiKey.exchange')->get();
        if ($bot->is_child_bot || $existing->isEmpty()
            || $existing->count() >= $this->plans->maxExchangeTargetsForUser($user)
            || $existing->contains(fn (BotExecutionTarget $target) => !in_array(
                $target->exchangeApiKey?->exchange?->driverKey(), self::VERIFIED_FUTURES, true
            ))) {
            return collect();
        }

        $used = $existing->pluck('exchange_api_key_id')->all();
        return ExchangeApiKey::query()->with('exchange')
            ->where('user_id', $user->id)->whereNotIn('id', $used)
            ->orderBy('id')->get()
            ->filter(fn (ExchangeApiKey $account) => $this->accountEligible($user, $bot, $account))
            ->values();
    }

    private function accountEligible(User $user, Bot $bot, ExchangeApiKey $account): bool
    {
        $exchange = $account->exchange;
        if ($bot->exchangeApiKey?->exchange?->isSpotMarket()) {
            return false;
        }
        if (!$exchange || (bool) $account->is_live !== (bool) $bot->is_live
            || $exchange->isSpotMarket() || !in_array($exchange->driverKey(), self::VERIFIED_FUTURES, true)
            || !$account->allowsSymbol((string) $bot->symbol)
            || !$this->plans->allowsExchangeForUser($user, (int) $account->exchange_id)
            || !$this->exchangeSettings->isExchangeAccessibleToUser($exchange, $user)) {
            return false;
        }

        $mode = $account->is_live ? ExchangeSettingsService::MODE_LIVE : ExchangeSettingsService::MODE_TESTNET;
        return $this->exchangeSettings->canCreateInMode($account, $mode)
            && $this->exchangeSettings->canExecuteInMode($account, $mode)
            && Symbol::query()->where('exchange_id', $account->exchange_id)
                ->where('is_enabled', true)
                ->where(fn ($query) => $query->where('symbol', strtoupper((string) $bot->symbol))
                    ->orWhere('name', strtoupper((string) $bot->symbol)))->exists();
    }

    /**
     * @param array{investment_type:string,investment_value:mixed,leverage:mixed,compounding_percentage?:mixed} $input
     */
    public function add(User $user, Bot $bot, int $accountId, array $input): BotExecutionTarget
    {
        abort_if((int) $bot->user_id !== (int) $user->id || $bot->is_child_bot, 404);
        $this->creation->ensureSubscribed($user);

        $account = ExchangeApiKey::query()->with('exchange')
            ->where('user_id', $user->id)->findOrFail($accountId);

        $lock = Cache::lock('bot:execution-target-membership:' . $bot->id, 120);
        if (!$lock->get()) {
            $this->reject('Another account change is already being processed. Try again later.');
        }

        try {
            $snapshot = Bot::query()->findOrFail($bot->id);
            $savedTargets = $snapshot->executionTargets()->with('exchangeApiKey.exchange')
                ->orderBy('id')->get();
            $this->assertSafeMembershipState($snapshot, $savedTargets);

            if ($savedTargets->contains('exchange_api_key_id', $account->id)) {
                $this->reject('This exchange account is already linked to the bot.');
            }
            $this->assertDistinctUnderlyingAccount($savedTargets, $account);
            if (!$this->accountEligible($user, $snapshot, $account)) {
                $this->reject('The account does not support this bot symbol, trading mode or verified futures onboarding.');
            }

            $allAccounts = $savedTargets->pluck('exchangeApiKey')->push($account);
            if ($allAccounts->contains(null)) {
                $this->reject('One or more existing exchange accounts are unavailable.');
            }
            $this->plans->assertExecutionTargetAccounts($user, $allAccounts);
            $this->targets->assertCompatibleSet($allAccounts);

            $configurations = $this->targets->resolveInvestmentConfigurations(
                collect([$account]),
                ['execution_target_configs' => [(int) $account->id => $input]]
            );
            $configuration = $configurations[(int) $account->id];
            $this->creation->validateAdditionalExecutionTarget($user, $snapshot, $account, $configuration);

            // Verify *all* current accounts plus the new account using the full,
            // read-only exchange response. Never infer flatness from a summary.
            $candidate = new BotExecutionTarget([
                'exchange_api_key_id' => $account->id,
                'position_sync_state' => Bot::POSITION_SYNC_READY,
                'enabled' => false,
            ]);
            $candidate->setRelation('exchangeApiKey', $account);
            $this->allocationEdits->assertExchangesFlat($snapshot, $savedTargets->concat([$candidate]));

            return DB::transaction(function () use ($user, $bot, $account, $snapshot, $savedTargets, $configuration) {
                $lockedBot = Bot::query()->whereKey($bot->id)->lockForUpdate()->firstOrFail();
                $lockedTargets = $lockedBot->executionTargets()->orderBy('id')->lockForUpdate()->get();

                $this->allocationEdits->assertBotSnapshotUnchanged($snapshot, $lockedBot);
                $this->assertSameTargetSnapshot($savedTargets, $lockedTargets);
                $this->assertSafeMembershipState($lockedBot, $lockedTargets);
                if ($lockedTargets->contains('exchange_api_key_id', $account->id)) {
                    $this->reject('This exchange account was already added. Reload the page.');
                }
                $this->assertDistinctUnderlyingAccount($savedTargets, $account);
                $accounts = ExchangeApiKey::query()->with('exchange')
                    ->whereIn('id', $lockedTargets->pluck('exchange_api_key_id')->push($account->id))
                    ->get();
                $this->plans->assertExecutionTargetAccounts($user, $accounts);
                $this->targets->assertCompatibleSet($accounts);
                if (!$this->accountEligible($user, $lockedBot, $account)) {
                    $this->reject('Exchange eligibility changed while onboarding. Reload and retry.');
                }

                $this->reservations->lockMatchingAccountScope($user, $account);
                $this->reservations->assertSymbolAvailable($user, $account, $lockedBot->symbol, $lockedBot, true);

                // Newly added targets remain disabled until explicitly enabled.
                // Never auto-resume the bot or send exchange orders in this action.
                return $lockedBot->executionTargets()->create([
                    'exchange_api_key_id' => $account->id,
                    'investment_type' => $configuration['investment_type'],
                    'compounding_percentage' => $configuration['compounding_percentage'],
                    'order_size' => $configuration['order_size'],
                    'leverage' => $configuration['leverage'],
                    'enabled' => false,
                    'position_sync_state' => Bot::POSITION_SYNC_READY,
                ]);
            });
        } finally {
            $lock->release();
        }
    }

    /** Prevent using two stored API records for the same actual exchange account. */
    private function assertDistinctUnderlyingAccount(Collection $targets, ExchangeApiKey $candidate): void
    {
        foreach ($targets as $target) {
            $existing = $target->exchangeApiKey;
            if (!$existing || (int) $existing->exchange_id !== (int) $candidate->exchange_id
                || (bool) $existing->is_live !== (bool) $candidate->is_live) {
                continue;
            }
            $scope = trim((string) $candidate->account_scope_hash);
            if ($scope !== '' && hash_equals($scope, trim((string) $existing->account_scope_hash))) {
                $this->reject('This underlying exchange account is already linked to the bot.');
            }
            $key = trim((string) $candidate->key);
            if ($key !== '' && hash_equals($key, trim((string) $existing->key))) {
                $this->reject('This API account is already linked to the bot under another name.');
            }
        }
    }

    private function assertSafeMembershipState(Bot $bot, Collection $targets): void
    {
        if ($bot->is_child_bot || $targets->isEmpty()) {
            $this->reject('Only a parent bot with a saved execution account can add another account.');
        }
        $this->allocationEdits->assertLocalStateSafe($bot, $targets);
        if ($bot->webhookEvents()->whereIn('status', [
            BotWebhookEvent::STATUS_PENDING, BotWebhookEvent::STATUS_PROCESSING,
        ])->exists()) {
            $this->reject('Pending trading signals must finish before adding an account.');
        }
        if ($bot->scheduledActions()->whereIn('status', [
            BotScheduledAction::STATUS_PENDING, BotScheduledAction::STATUS_EXECUTING,
        ])->exists()) {
            $this->reject('Pending scheduled actions must finish before adding an account.');
        }
    }

    private function assertSameTargetSnapshot(Collection $before, Collection $after): void
    {
        if ($before->count() !== $after->count()) {
            $this->reject('Exchange account membership changed during verification. Reload the page.');
        }
        foreach ($after as $target) {
            $old = $before->firstWhere('id', $target->id);
            if (!$old) {
                $this->reject('Exchange account membership changed during verification.');
            }
            foreach ([
                'exchange_api_key_id', 'enabled', 'position_sync_state',
                'order_size', 'leverage', 'investment_type',
                'compounding_percentage', 'updated_at',
            ] as $field) {
                if ((string) $old->getRawOriginal($field) !== (string) $target->getRawOriginal($field)) {
                    $this->reject('Exchange account configuration changed during verification. Reload the page.');
                }
            }
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['exchange_api_key_id' => $message]);
    }
}

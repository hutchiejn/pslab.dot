<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\ExchangeApiKey;
use App\Models\User;
use App\Services\Exchanges\ExchangeLabelService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class BotSymbolReservationService
{
    public function __construct(private ?ExchangeLabelService $exchangeLabels = null)
    {
        $this->exchangeLabels = $this->exchangeLabels ?? new ExchangeLabelService();
    }

    /**
     * Serialize activations targeting the same underlying exchange account.
     *
     * This must execute inside the activation transaction before the final
     * active-symbol availability check.
     *
     * @return array<int, int>
     */
    public function lockMatchingAccountScope(
        User $user,
        ExchangeApiKey $account
    ): array {
        $scopeHash = trim((string) $account->account_scope_hash);

        $query = ExchangeApiKey::query()
            ->where('user_id', $user->id)
            ->where('exchange_id', $account->exchange_id)
            ->where('is_live', (bool) $account->is_live)
            ->orderBy('id');

        if ($scopeHash !== '') {
            return $query
                ->where('account_scope_hash', $scopeHash)
                ->lockForUpdate()
                ->get()
                ->pluck('id')
                ->push($account->id)
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();
        }

        // Legacy accounts may not yet have account_scope_hash. The API key is
        // decrypted by the model, so lock the candidate rows first and only
        // then compare their decrypted keys.
        $lockedAccounts = $query
            ->lockForUpdate()
            ->get();

        $apiKey = trim((string) $account->key);

        return $lockedAccounts
            ->filter(function (
                ExchangeApiKey $candidate
            ) use ($account, $apiKey): bool {
                if ((int) $candidate->id === (int) $account->id) {
                    return true;
                }

                return $apiKey !== ''
                    && hash_equals(
                        $apiKey,
                        trim((string) $candidate->key)
                    );
            })
            ->pluck('id')
            ->push($account->id)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
    public function assertSymbolAvailable(
        User $user,
        ExchangeApiKey $account,
        string $symbol,
        ?Bot $exceptBot = null,
        bool $activeOnly = false
    ): void {
        $symbol = strtoupper($symbol);
        $accountIds = $this->matchingAccountIds($user, $account);

        $conflictingBot = Bot::query()
            ->where('user_id', $user->id)
            ->where(fn (Builder $query) => $query->whereIn('exchange_api_key_id', $accountIds)
                ->when($activeOnly, fn (Builder $query) => $query->orWhereHas('enabledExecutionTargets',
                    fn (Builder $targets) => $targets->whereIn('exchange_api_key_id', $accountIds))))
            ->where('symbol', $symbol)
            ->when($exceptBot, fn (Builder $query) => $query->whereKeyNot($exceptBot->getKey()))
            ->when($activeOnly, fn (Builder $query) => $query->where('status', true))
            ->first();

        if (!$conflictingBot) {
            return;
        }

        $accountDescriptor = $this->exchangeLabels->accountDescriptor($account);

        $message = $activeOnly
            ? "This {$accountDescriptor} already has an enabled bot for {$symbol}. Pause that bot before enabling another one for the same symbol."
            : "This {$accountDescriptor} already has a bot for {$symbol}. Use a different symbol or a different {$accountDescriptor}.";

        throw ValidationException::withMessages([
            'symbol' => $message,
        ]);
    }

    protected function matchingAccountIds(User $user, ExchangeApiKey $account): array
    {
        $accounts = ExchangeApiKey::query()
            ->where('user_id', $user->id)
            ->where('exchange_id', $account->exchange_id)
            ->where('is_live', (bool) $account->is_live)
            ->get();

        $scopeHash = $account->account_scope_hash;

        if ($scopeHash) {
            return $accounts
                ->filter(fn (ExchangeApiKey $candidate) => (string) $candidate->account_scope_hash === (string) $scopeHash)
                ->pluck('id')
                ->push($account->id)
                ->unique()
                ->values()
                ->all();
        }

        $apiKey = trim((string) $account->key);

        return $accounts
            ->filter(function (ExchangeApiKey $candidate) use ($account, $apiKey): bool {
                if ((int) $candidate->id === (int) $account->id) {
                    return true;
                }

                return $apiKey !== '' && hash_equals($apiKey, trim((string) $candidate->key));
            })
            ->pluck('id')
            ->push($account->id)
            ->unique()
            ->values()
            ->all();
    }
}

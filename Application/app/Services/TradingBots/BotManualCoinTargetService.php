<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotManualCoinTarget;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\ExchangeSettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Configuration-only manual allocations: no orders, queues, or webhook changes.
 * A blank account allowed_symbols list remains legacy "all" for existing bots,
 * but is deliberately NOT an opt-in for new manual multi-coin allocations.
 */
class BotManualCoinTargetService
{
    public const MAX_TARGETS_PER_BOT = 50;

    /** @return Collection<int, ExchangeApiKey> */
    public function eligibleAccounts(Bot $bot): Collection
    {
        if ($bot->executionTargets()->exists()) {
            $ids = $bot->enabledExecutionTargets()->pluck('exchange_api_key_id')->all();
        } else {
            $ids = $bot->exchange_api_key_id ? [(int) $bot->exchange_api_key_id] : [];
        }

        $settings = app(ExchangeSettingsService::class);

        return ExchangeApiKey::query()
            ->with('exchange')
            ->where('user_id', $bot->user_id)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get()
            ->filter(function (ExchangeApiKey $account) use ($settings, $bot): bool {
                $exchange = $account->exchange;
                return $exchange !== null
                    && (bool) $exchange->is_visible
                    && $settings->isExchangeAccessibleToUser($exchange, $bot->user)
                    && $settings->canExecuteInMode($exchange, $account->is_live ? 'live' : 'testnet');
            })
            ->values();
    }

    /**
     * One batched symbol-options read, intersected with explicit account choices
     * and exchange-scoped admin-enabled symbols. No exchange API requests.
     * @param Collection<int, ExchangeApiKey> $accounts
     * @return array<int, array<int, string>>
     */
    public function availableSymbolsForAccounts(Collection $accounts): array
    {
        if ($accounts->isEmpty()) {
            return [];
        }

        $options = app(SymbolService::class)->enabledOptions();
        $exchangeSymbols = [];
        foreach ($options as $option) {
            foreach (($option['exchange_ids'] ?? []) as $exchangeId) {
                $exchangeSymbols[(int) $exchangeId][] = (string) $option['value'];
            }
        }

        $result = [];
        foreach ($accounts as $account) {
            $selected = $account->allowedSymbols(); // [] = no explicit manual permission.
            $adminEnabled = $exchangeSymbols[(int) $account->exchange_id] ?? [];
            $result[(int) $account->id] = array_values(array_intersect($selected, $adminEnabled));
        }

        return $result;
    }

    public function create(Bot $bot, array $data): BotManualCoinTarget
    {
        return $this->bulkCreate($bot, $data, [(string) $data['symbol']])->first();
    }

    /**
     * Save several account/coin allocations atomically with one per-bot lock.
     * @return Collection<int, BotManualCoinTarget>
     */
    public function bulkCreate(Bot $bot, array $data, array $symbols): Collection
    {
        $this->assertMaster($bot);
        $account = $this->resolveAccount($bot, (int) $data['exchange_api_key_id']);
        $allowed = $this->availableSymbolsForAccounts(collect([$account]))[(int) $account->id] ?? [];
        $leverage = $this->validateLeverage($account, (int) $data['leverage']);
        $symbols = array_values(array_unique(array_map(fn ($s) => strtoupper(trim((string) $s)), $symbols)));

        if ($symbols === [] || count($symbols) > self::MAX_TARGETS_PER_BOT) {
            throw ValidationException::withMessages(['symbols' => 'Select between 1 and 50 coins.']);
        }
        foreach ($symbols as $symbol) {
            $this->validateSymbol($account, $symbol, $allowed);
        }

        return DB::transaction(function () use ($bot, $account, $symbols, $leverage, $data): Collection {
            Bot::query()->whereKey($bot->id)->lockForUpdate()->firstOrFail();
            $existing = $bot->manualCoinTargets()->get(['exchange_api_key_id', 'symbol']);
            if ($existing->count() + count($symbols) > self::MAX_TARGETS_PER_BOT) {
                throw ValidationException::withMessages(['symbols' => 'This bot supports a maximum of 50 manual coin allocations.']);
            }
            $already = $existing->where('exchange_api_key_id', $account->id)->pluck('symbol')->all();
            $duplicates = array_intersect($symbols, $already);
            if ($duplicates !== []) {
                throw ValidationException::withMessages([
                    'symbols' => 'Already configured for this exchange: ' . implode(', ', $duplicates),
                ]);
            }

            $created = collect();
            foreach ($symbols as $symbol) {
                $created->push($bot->manualCoinTargets()->create([
                    'exchange_api_key_id' => $account->id,
                    'symbol' => $symbol,
                    'margin_amount' => $data['margin_amount'],
                    'leverage' => $leverage,
                    'enabled' => true,
                ]));
            }

            return $created;
        });
    }

    public function update(Bot $bot, BotManualCoinTarget $target, array $data): void
    {
        $this->assertOwnedTarget($bot, $target);
        // Disabling an existing allocation must still work if the exchange was
        // disabled by admin or the symbol was subsequently deselected.
        if ((bool) $data['enabled']) {
            $account = $this->resolveAccount($bot, (int) $target->exchange_api_key_id);
            $allowed = $this->availableSymbolsForAccounts(collect([$account]))[(int) $account->id] ?? [];
            $this->validateSymbol($account, (string) $target->symbol, $allowed);
        } else {
            $account = ExchangeApiKey::query()
                ->with('exchange')
                ->where('user_id', $bot->user_id)
                ->findOrFail($target->exchange_api_key_id);
        }
        $target->update([
            'margin_amount' => $data['margin_amount'],
            'leverage' => $this->validateLeverage($account, (int) $data['leverage']),
            'enabled' => (bool) $data['enabled'],
        ]);
    }

    public function delete(Bot $bot, BotManualCoinTarget $target): void
    {
        $this->assertOwnedTarget($bot, $target);
        $target->delete(); // Config only. Never delete trading positions.
    }

    private function assertOwnedTarget(Bot $bot, BotManualCoinTarget $target): void
    {
        $this->assertMaster($bot);
        abort_unless((int) $target->bot_id === (int) $bot->id, 404);
    }

    private function assertMaster(Bot $bot): void
    {
        abort_if($bot->is_child_bot, 403, 'Copy-trading children cannot change manual coin allocations.');
    }

    private function resolveAccount(Bot $bot, int $accountId): ExchangeApiKey
    {
        $account = $this->eligibleAccounts($bot)->firstWhere('id', $accountId);
        if (!$account) {
            throw ValidationException::withMessages([
                'exchange_api_key_id' => 'Select a bot-linked exchange account enabled by admin.',
            ]);
        }
        return $account;
    }

    private function validateSymbol(ExchangeApiKey $account, string $symbol, array $allowed): string
    {
        $symbol = strtoupper(trim($symbol));
        if (!preg_match('/\A[A-Z0-9]{3,30}\z/D', $symbol)
            || !$account->allowsSymbol($symbol)
            || !in_array($symbol, $allowed, true)) {
            throw ValidationException::withMessages([
                'symbols' => 'Coin ' . $symbol . ' must be explicitly selected on this exchange account and enabled for this exchange by admin.',
            ]);
        }
        return $symbol;
    }

    private function validateLeverage(ExchangeApiKey $account, int $leverage): int
    {
        if ($leverage < 1 || $leverage > 125 || ($account->exchange?->isSpotMarket() && $leverage !== 1)) {
            throw ValidationException::withMessages([
                'leverage' => 'Leverage must be 1–125x for Futures, or exactly 1x for Spot.',
            ]);
        }
        return $leverage;
    }
}

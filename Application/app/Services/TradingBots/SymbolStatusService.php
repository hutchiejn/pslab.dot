<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Models\Symbol;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SymbolStatusService
{
    private const CODE = "UPPER(COALESCE(NULLIF(TRIM(symbol), ''), TRIM(name)))";

    public function entryRestriction(?ExchangeApiKey $account, string $symbol): ?string
    {
        $symbol = strtoupper(trim($symbol));

        if ($account && Symbol::onWriteConnection()->where('exchange_id', $account->exchange_id)
            ->whereRaw(self::CODE . ' = ?', [$symbol])->where('is_enabled', false)->exists()) {
            return "{$symbol} is disabled by the administrator on this exchange. New entries and Scale-In are blocked.";
        }

        return $account?->allowsAccountSymbol($symbol)
            ? null
            : 'This symbol is no longer enabled for the selected Exchange API key. New orders are blocked until the symbol is allowed again.';
    }

    /** @return array<int, list<string>> Exchange labels with a disabled catalog record, keyed by bot ID. */
    public function disabledExchangesForBots(Collection $bots): array
    {
        $exchanges = $bots->mapWithKeys(function (Bot $bot) {
            $accounts = $bot->executionTargets->isEmpty()
                ? collect([$bot->exchangeApiKey])
                : $bot->executionTargets->pluck('exchangeApiKey');

            return [$bot->id => $accounts->pluck('exchange')->filter()->unique('id')];
        });

        $disabled = Symbol::query()->where('is_enabled', false)
            ->whereIn('exchange_id', $exchanges->collapse()->pluck('id')->unique())
            ->whereIn(DB::raw(self::CODE), $bots->map(fn (Bot $bot) => strtoupper(trim($bot->symbol)))->unique())
            ->select('exchange_id')->selectRaw(self::CODE . ' AS code')->get()->groupBy('exchange_id');

        return $bots->mapWithKeys(fn (Bot $bot) => [$bot->id => $exchanges[$bot->id]
            ->filter(fn (Exchange $exchange) => ($disabled[$exchange->id] ?? collect())->contains('code', strtoupper(trim($bot->symbol))))
            ->map(fn (Exchange $exchange) => $exchange->displayLabel())->values()->all()])->all();
    }

    public function change(array $options, int $adminId): array
    {
        $scope = $options['scope'];
        $exchangeScope = $options['exchange_scope'];
        $enabled = (bool) $options['enabled'];

        return DB::transaction(function () use ($options, $scope, $exchangeScope, $enabled, $adminId) {
            $records = $this->scopedRecords($scope, $exchangeScope, $options);
            $changes = (clone $records)->where('is_enabled', !$enabled);

            if ($options['preview'] ?? false) {
                return ['affected_count' => $changes->count()];
            }

            $ids = $scope === 'all' ? [] : (clone $changes)->orderBy('id')->limit(100)->lockForUpdate()->pluck('id')->all();
            $count = $changes->update(['is_enabled' => $enabled]);
            if (isset($options['expected_count']) && $count !== (int) $options['expected_count']) {
                throw ValidationException::withMessages(['expected_count' => 'The number of affected symbols changed. Cancel and review the updated count.']);
            }

            if ($count > 0) {
                DB::table('symbol_status_audits')->insert([
                    'admin_id' => $adminId,
                    'action' => $enabled ? 'enable' : 'disable',
                    'scope' => $scope,
                    'exchange_scope' => $exchangeScope,
                    'exchange_id' => $options['exchange_id'] ?? null,
                    'affected_count' => $count,
                    'symbol_ids' => json_encode($ids, JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            }

            return [
                'affected_count' => $count,
                'states' => Symbol::query()->whereKey($options['visible_ids'] ?? $options['ids'] ?? [])
                    ->pluck('is_enabled', 'id')->all(),
            ];
        }, 3);
    }

    private function scopedRecords(string $scope, string $exchangeScope, array $options): Builder
    {
        $records = Symbol::query();

        if ($scope === 'all') {
            return match ($exchangeScope) {
                'exchange' => $records->where('exchange_id', $options['exchange_id']),
                'spot', 'futures' => $records->whereIn('exchange_id', Exchange::all()->filter(
                    fn (Exchange $exchange) => $exchange->marketType() === $exchangeScope
                )->pluck('id')),
                'all' => $records,
            };
        }

        $ids = array_map('intval', $options['ids']);
        $selected = Symbol::query()->whereKey($ids)->select('id', 'exchange_id')->selectRaw(self::CODE . ' AS code')->get();
        if ($selected->count() !== count($ids)) {
            throw ValidationException::withMessages(['ids' => 'One or more selected symbol records no longer exist.']);
        }

        if ($exchangeScope === 'exchange') {
            return $records->whereKey($ids);
        }

        $exchanges = Exchange::all()->keyBy('id');
        $pairs = $selected->groupBy(fn (Symbol $symbol) => $exchanges->get($symbol->exchange_id)?->marketType() ?? '');
        if ($pairs->has('') || $selected->contains('code', '')) {
            throw ValidationException::withMessages(['exchange_scope' => 'Each selection needs a known market and symbol code to match across exchanges.']);
        }

        return $records->where(function (Builder $query) use ($pairs, $exchanges) {
            foreach ($pairs as $market => $symbols) {
                $marketExchanges = $exchanges->filter(fn (Exchange $exchange) => $exchange->marketType() === $market);
                $query->orWhere(fn (Builder $match) => $match
                    ->whereIn('exchange_id', $marketExchanges->keys())
                    ->whereIn(DB::raw(self::CODE), $symbols->pluck('code')->unique()));
            }
        });
    }
}

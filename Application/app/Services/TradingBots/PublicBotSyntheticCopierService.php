<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotImportedTrade;
use App\Models\Exchange;
use App\Models\PublicBotSyntheticCopier;
use App\Services\Trading\DTOs\AnalysisConfig;
use App\Services\Trading\PerformanceMetricsCalculatorService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PublicBotSyntheticCopierService
{
    private const SAMPLE_FIRST_NAMES = [
        'Alex', 'Ana', 'Bea', 'Carlo', 'Chloe', 'Daniel', 'Ella', 'Ethan',
        'Faye', 'Gabriel', 'Hannah', 'Ivan', 'Jade', 'Kai', 'Liam', 'Maya',
        'Nico', 'Olivia', 'Paolo', 'Quinn', 'Rhea', 'Sam', 'Tina', 'Zoe',
    ];

    private const SAMPLE_INITIAL_MARGINS = [25, 50, 75, 100, 150, 250, 375, 500, 750, 1000];

    private const SAMPLE_FUTURES_LEVERAGES = [1, 2, 3, 5, 10, 15, 20, 25, 50];

    private const SAMPLE_EMAIL_DOMAINS = [
        'gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'icloud.com',
    ];

    public function __construct(
        private PerformanceMetricsCalculatorService $performanceCalculator
    ) {
    }

    public function createFromImportedTrade(Bot $bot, array $data): PublicBotSyntheticCopier
    {
        $trade = $bot->importedTrades()
            ->where('source', BotImportedTrade::SOURCE_TRADINGVIEW)
            ->where('source_trade_number', (string) $data['start_source_trade_number'])
            ->first();

        if (!$trade || !$trade->entry_at) {
            throw ValidationException::withMessages([
                'start_source_trade_number' => 'Select a TradingView trade imported for this bot.',
            ]);
        }

        if ($bot->syntheticCopiers()->whereDate('started_at', $trade->entry_at->toDateString())->exists()) {
            throw ValidationException::withMessages([
                'start_source_trade_number' => 'Choose a different trade. Synthetic copiers cannot share the same copying start date.',
            ]);
        }

        return $bot->syntheticCopiers()->create([
            'exchange_id' => $data['exchange_id'],
            'first_name' => trim((string) $data['first_name']),
            'email' => mb_strtolower(trim((string) $data['email'])),
            'initial_margin' => $data['initial_margin'],
            'leverage' => $data['leverage'],
            'start_source_trade_number' => (string) $trade->source_trade_number,
            'started_at' => $trade->entry_at,
        ]);
    }

    public function createRandomFromImportedTrades(Bot $bot, int $count, ?int $startYear = null): Collection
    {
        if ($count < 1) {
            throw ValidationException::withMessages([
                'copier_count' => 'Enter at least one synthetic copier.',
            ]);
        }

        return DB::transaction(function () use ($bot, $count, $startYear): Collection {
            $availableTrades = $this->availableStartTrades($bot, $startYear);
            $availableCount = $availableTrades->count();

            if ($count > $availableCount) {
                $yearLabel = $startYear === null ? '' : " in {$startYear}";

                throw ValidationException::withMessages([
                    'copier_count' => "Only {$availableCount} unused distinct TradingView start date(s) are available{$yearLabel}.",
                ]);
            }

            $exchanges = Exchange::query()
                ->where('is_visible', true)
                ->get(['id', 'name', 'driver', 'vendor', 'market_type']);

            if ($exchanges->isEmpty()) {
                throw ValidationException::withMessages([
                    'copier_count' => 'No visible exchange is available for random synthetic copiers.',
                ]);
            }

            return $availableTrades
                ->shuffle()
                ->take($count)
                ->values()
                ->map(function (BotImportedTrade $trade) use ($bot, $exchanges): PublicBotSyntheticCopier {
                    $exchange = $exchanges->random();
                    $firstName = self::SAMPLE_FIRST_NAMES[array_rand(self::SAMPLE_FIRST_NAMES)];
                    $leverage = $exchange->isSpotMarket()
                        ? 1
                        : self::SAMPLE_FUTURES_LEVERAGES[array_rand(self::SAMPLE_FUTURES_LEVERAGES)];

                    return $this->createFromImportedTrade($bot, [
                        'first_name' => $firstName,
                        'email' => Str::lower($firstName).'.'.$bot->id.'.'.Str::lower(Str::random(10))
                            .'@'.self::SAMPLE_EMAIL_DOMAINS[array_rand(self::SAMPLE_EMAIL_DOMAINS)],
                        'exchange_id' => $exchange->id,
                        'initial_margin' => self::SAMPLE_INITIAL_MARGINS[array_rand(self::SAMPLE_INITIAL_MARGINS)],
                        'leverage' => $leverage,
                        'start_source_trade_number' => (string) $trade->source_trade_number,
                    ]);
                });
        });
    }

    public function availableStartTradeCount(Bot $bot): int
    {
        return $this->availableStartTrades($bot)->count();
    }

    public function availableStartYearCounts(Bot $bot): Collection
    {
        return $this->availableStartTrades($bot)
            ->groupBy(fn (BotImportedTrade $trade): int => (int) $trade->entry_at->year)
            ->map->count()
            ->sortKeysDesc();
    }

    public function startTradeOptions(Bot $bot): Collection
    {
        return $this->tradesForBot($bot)
            ->unique(fn (BotImportedTrade $trade): string => $trade->entry_at?->toDateString() ?? '')
            ->map(fn (BotImportedTrade $trade): array => [
                'source_trade_number' => (string) $trade->source_trade_number,
                'entry_at' => $trade->entry_at,
            ])
            ->values();
    }

    public function adminRows(Bot $bot): Collection
    {
        $trades = $this->tradesForBot($bot);

        return $bot->syntheticCopiers()
            ->with('exchange:id,name,driver,vendor,market_type,logo_url')
            ->latest('started_at')
            ->latest('id')
            ->get()
            ->map(fn (PublicBotSyntheticCopier $copier): array => [
                'model' => $copier,
                'exchange_label' => $copier->exchange?->displayLabel() ?: 'Unknown',
                'total_copied_pnl' => $this->totalCopiedPnl($copier, $trades),
            ]);
    }

    public function totalCopiedPnl(
        PublicBotSyntheticCopier $copier,
        ?Collection $trades = null
    ): float {
        $eligibleTrades = ($trades ?? $this->tradesForBot($copier->bot))
            ->filter(fn (BotImportedTrade $trade): bool =>
                $trade->entry_at !== null
                && $copier->started_at !== null
                && $trade->entry_at->greaterThanOrEqualTo($copier->started_at)
            )
            ->map(fn (BotImportedTrade $trade): array => [
                'trade_number' => (string) $trade->source_trade_number,
                'entry' => [
                    'date' => $trade->entry_at?->toDateTimeString(),
                    'price' => (float) $trade->entry_price,
                ],
                'exit' => [
                    'date' => $trade->exit_at?->toDateTimeString(),
                    'price' => (float) $trade->exit_price,
                ],
                'position_size_qty' => is_null($trade->position_size_qty)
                    ? null
                    : (float) $trade->position_size_qty,
                'position_size_value' => is_null($trade->position_size_value)
                    ? null
                    : (float) $trade->position_size_value,
                'net_pnl_usdt' => (float) $trade->net_pnl_usdt,
                'net_pnl_percent' => is_null($trade->net_pnl_percent)
                    ? null
                    : (float) $trade->net_pnl_percent,
            ])
            ->values()
            ->all();

        if (empty($eligibleTrades)) {
            return 0.0;
        }

        $recalculated = $this->performanceCalculator->recalculateTradeBreakdown(
            $eligibleTrades,
            new AnalysisConfig(
                (float) $copier->initial_margin,
                (float) $copier->leverage
            )
        );

        return round((float) collect($recalculated)->sum('net_pnl_usdt'), 2);
    }

    public function synchronizeWithImportedTrades(Bot $bot): void
    {
        $trades = $this->tradesForBot($bot)->keyBy(
            fn (BotImportedTrade $trade): string => (string) $trade->source_trade_number
        );
        $usedStartDates = [];

        $bot->syntheticCopiers()->oldest('id')->get()->each(
            function (PublicBotSyntheticCopier $copier) use ($trades, &$usedStartDates): void {
                $trade = $trades->get((string) $copier->start_source_trade_number);
                $startedAt = $trade?->entry_at?->toDateTimeString();
                $startedOn = $trade?->entry_at?->toDateString();

                if (!$startedAt || !$startedOn || isset($usedStartDates[$startedOn])) {
                    $copier->delete();

                    return;
                }

                $usedStartDates[$startedOn] = true;

                if (!$copier->started_at?->equalTo($trade->entry_at)) {
                    $copier->update(['started_at' => $trade->entry_at]);
                }
            }
        );
    }

    public function clearForBot(Bot $bot): int
    {
        return $bot->syntheticCopiers()->delete();
    }

    private function tradesForBot(Bot $bot): Collection
    {
        return $bot->importedTrades()
            ->where('source', BotImportedTrade::SOURCE_TRADINGVIEW)
            ->oldest('entry_at')
            ->oldest('id')
            ->get();
    }

    private function availableStartTrades(Bot $bot, ?int $startYear = null): Collection
    {
        $usedStartDates = $bot->syntheticCopiers()
            ->get(['started_at'])
            ->mapWithKeys(fn (PublicBotSyntheticCopier $copier): array => [
                $copier->started_at?->toDateString() => true,
            ]);

        return $this->tradesForBot($bot)
            ->filter(fn (BotImportedTrade $trade): bool => $trade->entry_at !== null
                && ($startYear === null || (int) $trade->entry_at->year === $startYear))
            ->unique(fn (BotImportedTrade $trade): string => $trade->entry_at->toDateString())
            ->reject(fn (BotImportedTrade $trade): bool => $usedStartDates->has($trade->entry_at->toDateString()))
            ->values();
    }
}

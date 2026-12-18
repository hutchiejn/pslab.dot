<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Models\BotImportedTrade;
use App\Models\PublicBotSyntheticCopier;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class PublicBotCopierService
{
    private const DEFAULT_PER_PAGE = 10;
    private const MAX_PER_PAGE = 25;

    public function __construct(
        private PublicBotSyntheticCopierService $syntheticCopiers
    ) {
    }

    /**
     * Fetch active real copiers and Marketplace-only synthetic copiers for
     * this exact public parent bot.
     *
     * The paginator is transformed before it leaves this service, so the
     * controller and Blade view receive no User or BotCopier model objects.
     */
    public function paginateForParent(Bot $bot, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
    {
        $safePerPage = max(1, min($perPage, self::MAX_PER_PAGE));
        $currentPage = LengthAwarePaginator::resolveCurrentPage('copiers_page');
        $candidateLimit = $currentPage * $safePerPage;

        $realCopierQuery = BotCopier::query()
            ->select([
                'id',
                'copier_user_id',
                'child_bot_id',
                'initial_margin',
                'started_at',
                'created_at',
            ])
            ->with([
                'copier:id,firstname,email',
                'childBot:id,exchange_api_key_id,cumulative_pnl,leverage',
                'childBot.exchangeApiKey:id,exchange_id',
                'childBot.exchangeApiKey.exchange:id,name,driver,vendor,market_type,logo_url',
            ])
            ->where('parent_bot_id', $bot->getKey())
            ->active();
        $realCopierCount = (clone $realCopierQuery)->count();

        $realCopiers = $realCopierQuery
            ->latest('started_at')
            ->latest('id')
            ->limit($candidateLimit)
            ->get()
            ->map(function (BotCopier $copier): array {
                $startedAt = $copier->started_at ?? $copier->created_at;

                return [
                    'started_at_sort' => $startedAt?->getTimestamp() ?? 0,
                    'id_sort' => (int) $copier->id,
                    'public' => $this->present($copier),
                ];
            });

        $syntheticCopierQuery = $bot->syntheticCopiers();
        $syntheticCopierCount = (clone $syntheticCopierQuery)->count();

        $syntheticCopierModels = $syntheticCopierQuery
            ->with('exchange:id,name,driver,vendor,market_type,logo_url')
            ->latest('started_at')
            ->latest('id')
            ->limit($candidateLimit)
            ->get();
        $importedTrades = $syntheticCopierModels->isEmpty()
            ? collect()
            : $bot->importedTrades()
                ->where('source', BotImportedTrade::SOURCE_TRADINGVIEW)
                ->oldest('entry_at')
                ->oldest('id')
                ->get();

        $syntheticCopiers = $syntheticCopierModels
            ->map(fn (PublicBotSyntheticCopier $copier): array => [
                'started_at_sort' => $copier->started_at?->getTimestamp() ?? 0,
                'id_sort' => (int) $copier->id,
                'public' => $this->presentSynthetic($copier, $importedTrades),
            ]);

        $allCopiers = $realCopiers
            ->concat($syntheticCopiers)
            ->sortByDesc(fn (array $row): string => sprintf(
                '%020d-%020d',
                $row['started_at_sort'],
                $row['id_sort']
            ))
            ->values();

        return new LengthAwarePaginator(
            $allCopiers
                ->slice(($currentPage - 1) * $safePerPage, $safePerPage)
                ->pluck('public')
                ->values(),
            $realCopierCount + $syntheticCopierCount,
            $safePerPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'copiers_page',
                'query' => request()->query(),
            ]
        );
    }

    /**
     * Aggregate the same real and synthetic copier PNL represented in the
     * public Copiers tab.
     *
     * @return array{active_count: int, total_copier_pnl: float}
     */
    public function summaryForParent(Bot $bot): array
    {
        $realCopierCount = $bot->activeCopiers()->count();
        $realCopierPnl = (float) BotCopier::query()
            ->where('bot_copiers.parent_bot_id', $bot->getKey())
            ->where('bot_copiers.status', 'active')
            ->join('bots as public_copier_child_bots', 'public_copier_child_bots.id', '=', 'bot_copiers.child_bot_id')
            ->sum('public_copier_child_bots.cumulative_pnl');

        $syntheticCopierModels = $bot->syntheticCopiers()->get();
        $importedTrades = $syntheticCopierModels->isEmpty()
            ? collect()
            : $bot->importedTrades()
                ->where('source', BotImportedTrade::SOURCE_TRADINGVIEW)
                ->oldest('entry_at')
                ->oldest('id')
                ->get();
        $syntheticCopierPnl = $syntheticCopierModels->sum(
            fn (PublicBotSyntheticCopier $copier): float =>
                $this->syntheticCopiers->totalCopiedPnl($copier, $importedTrades)
        );

        return [
            'active_count' => $realCopierCount + $syntheticCopierModels->count(),
            'total_copier_pnl' => round($realCopierPnl + $syntheticCopierPnl, 2),
        ];
    }

    /**
     * Build the complete allow-listed public representation.
     * Never add raw identity or internal identifiers to this array.
     */
    public function present(BotCopier $copier): array
    {
        $user = $copier->copier;
        $exchange = $copier->childBot?->exchangeApiKey?->exchange;
        $startedAt = $copier->started_at ?? $copier->created_at;

        return [
            'masked_username' => $this->maskUsername($user),
            'masked_email' => $this->maskEmail($user?->email),
            'exchange_name' => $this->publicExchangeName($exchange?->vendorKey()),
            'exchange_logo_url' => $exchange?->logo_url ?: null,
            'market_type' => $this->publicMarketType($exchange?->marketType()),
            'initial_margin' => round((float) $copier->initial_margin, 2),
            'leverage' => (int) ($copier->childBot?->leverage ?? 1),
            'total_copied_pnl' => round((float) ($copier->childBot?->cumulative_pnl ?? 0), 2),
            'started_at' => $startedAt?->format('M d, Y') ?? '--',
        ];
    }

    /**
     * Build the same public allow-list for a Marketplace-only synthetic copier.
     */
    public function presentSynthetic(
        PublicBotSyntheticCopier $copier,
        ?Collection $importedTrades = null
    ): array {
        $exchange = $copier->exchange;

        return [
            'masked_username' => $this->maskUsernameValue($copier->first_name, $copier->email),
            'masked_email' => $this->maskEmail($copier->email),
            'exchange_name' => $this->publicExchangeName($exchange?->vendorKey()),
            'exchange_logo_url' => $exchange?->logo_url ?: null,
            'market_type' => $this->publicMarketType($exchange?->marketType()),
            'initial_margin' => round((float) $copier->initial_margin, 2),
            'leverage' => (int) $copier->leverage,
            'total_copied_pnl' => $this->syntheticCopiers->totalCopiedPnl($copier, $importedTrades),
            'started_at' => $copier->started_at?->format('M d, Y') ?? '--',
        ];
    }

    private function publicExchangeName(?string $vendor): string
    {
        return match ($vendor) {
            'binance' => 'Binance',
            'bybit' => 'Bybit',
            'bitget' => 'Bitget',
            'kucoin' => 'KuCoin',
            'okx' => 'OKX',
            default => 'Unknown',
        };
    }

    private function publicMarketType(?string $marketType): string
    {
        return match ($marketType) {
            'futures' => 'Futures',
            'spot' => 'Spot',
            default => '--',
        };
    }

    public function maskUsername(?User $user): string
    {
        return $this->maskUsernameValue($user?->firstname, $user?->email);
    }

    private function maskUsernameValue(?string $name, ?string $email): string
    {
        $candidate = trim((string) $name);

        if ($candidate === '' && !empty($email) && str_contains($email, '@')) {
            $candidate = explode('@', $email, 2)[0];
        }

        if ($candidate === '') {
            return 'Anonymous';
        }

        $visibleLength = min(2, mb_strlen($candidate));

        return mb_substr($candidate, 0, $visibleLength) . '***';
    }

    public function maskEmail(?string $email): string
    {
        $email = trim((string) $email);

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Hidden';
        }

        [$local, $domain] = explode('@', $email, 2);

        if ($local === '' || $domain === '') {
            return 'Hidden';
        }

        $visibleLength = min(2, mb_strlen($local));

        return mb_substr($local, 0, $visibleLength) . '**@' . mb_strtolower($domain);
    }
}

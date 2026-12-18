<?php

namespace App\Services\Trading;

use App\Models\Bot;
use App\Models\Plan;
use App\Models\Script;
use App\Services\TradingBots\PublicBotPerformanceService;
use App\Services\Trading\DTOs\AnalysisConfig;
use App\Services\Trading\DTOs\TradeData;
use App\Services\Trading\DTOs\TradeDataCollection;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

class StrategyPerformanceTableService
{
    private const DEFAULT_NORMALIZED_ORDER_SIZE = 1000.0;

    private const MARGIN_SCENARIO_LEVERAGES = [5, 10, 20];

    public function __construct(
        protected ExcelFileParserService $excelFileParserService,
        protected PerformanceMetricsCalculatorService $performanceMetricsCalculatorService,
        protected ScriptUploadFileResolver $scriptUploadFileResolver,
        protected PublicBotPerformanceService $publicBotPerformanceService
    ) {
    }

    public function buildPortfolioAnalytics(
        array $requestedStrategies,
        Collection $strategies,
        ?CarbonImmutable $from = null,
        ?CarbonImmutable $to = null
    ): array {
        return $this->buildPortfolioAnalyticsFromContexts(
            $this->loadStrategyContexts($requestedStrategies, $strategies, $from, $to)
        );
    }

    public function buildPortfolioAnalyticsFromContexts(array $strategyContexts): array
    {
        $strategyContexts = $this->normalizeStrategyContexts($strategyContexts);

        $actualUploadedMode = $this->buildModeAnalytics($strategyContexts, 'actual_uploaded');
        $selectedMode = $this->buildModeAnalytics($strategyContexts, 'selected');
        $normalizedMode = $this->buildModeAnalytics($strategyContexts, 'normalized_1000');

        return [
            'summary' => $selectedMode['summary'],
            'portfolio' => [
                'default_mode' => 'selected',
                'modes' => [
                    'selected' => $this->extractPortfolioModePayload($selectedMode),
                    'normalized_1000' => $this->extractPortfolioModePayload($normalizedMode),
                ],
                'monthly_views' => [
                    'default_view' => 'actual_uploaded',
                    'views' => [
                        'actual_uploaded' => $this->extractMonthlyViewPayload($actualUploadedMode),
                        'normalized_1000' => $this->extractMonthlyViewPayload($normalizedMode),
                    ],
                ],
            ],
        ];
    }

    public function buildPortfolioSummary(
        array $requestedStrategies,
        Collection $strategies,
        ?CarbonImmutable $from = null,
        ?CarbonImmutable $to = null
    ): array {
        return $this->buildPortfolioAnalytics($requestedStrategies, $strategies, $from, $to)['summary'];
    }

    public function summarizeMergedPortfolio(array $strategyContexts): array
    {
        return $this->buildPortfolioAnalyticsFromContexts($strategyContexts)['summary'];
    }

    public function buildDashboardPayload(
        array $requestedStrategies,
        Collection $strategies,
        array $plans = [],
        ?CarbonImmutable $from = null,
        ?CarbonImmutable $to = null,
        ?int $selectedPlanId = null,
        ?float $normalizedOrderSize = null,
        array $strategyPlanIds = []
    ): array {
        $rows = [];
        $strategyContexts = [];

        foreach ($requestedStrategies as $requestedStrategy) {
            $strategyId = (int) ($requestedStrategy['id'] ?? 0);
            $orderSize = (float) ($requestedStrategy['order_size'] ?? 0.0);
            $script = $strategies->get($strategyId);

            if (!$script instanceof Script && !$script instanceof Bot) {
                $rows[$strategyId] = $this->buildUnavailableStrategyRow($strategyId);
                continue;
            }

            $strategyContext = $script instanceof Bot
                ? $this->buildBotDashboardContext($script, $orderSize, $from, $to, $normalizedOrderSize)
                : $this->buildStrategyDashboardContext($script, $orderSize, $from, $to, $normalizedOrderSize);
            $rows[$strategyId] = $strategyContext['row'];
            $strategyContexts[] = $strategyContext;
        }

        $portfolioAnalytics = $this->buildPortfolioAnalyticsFromContexts($strategyContexts);

        return [
            'rows' => $rows,
            'summary' => $this->buildStrategyPerformanceTableSummary(
                $rows,
                $plans,
                $portfolioAnalytics['summary'],
                $from,
                $to,
                $selectedPlanId,
                $strategyPlanIds
            ),
            'portfolio' => $portfolioAnalytics['portfolio'],
            'filters' => [
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
            ],
        ];
    }

    public function calculatePublicBotMetrics(Bot $bot, float $orderSize, float $leverage): array
    {
        $tradeBreakdown = $this->publicBotPerformanceService->data($bot)['trade_breakdown'] ?? [];
        $trades = $this->buildTradesFromPublicBotPerformance($tradeBreakdown);

        if ($trades->isEmpty()) {
            throw new \RuntimeException('No closed Marketplace trades are available for this bot.');
        }

        $config = new AnalysisConfig(
            orderSize: $orderSize,
            leverage: $leverage,
            onlyClosedTrades: true,
            preserveSourceTradeBreakdown: false
        );
        $metrics = $this->performanceMetricsCalculatorService->calculate($trades, $config)->toArray();
        $metrics['profit_factor'] = $this->calculateProfitFactor($trades, $config);

        return [
            'config' => [
                'order_size' => $config->orderSize,
                'leverage' => $config->leverage,
                'position_size' => $config->getPositionSize(),
            ],
            'metrics' => $metrics,
        ];
    }

    protected function buildUnavailableStrategyRow(int $strategyId): array
    {
        return [
            'id' => $strategyId,
            'status' => 'unavailable',
            'message' => 'This strategy is not available for calculation.',
        ];
    }

    protected function buildBotDashboardContext(
        Bot $bot,
        float $requestedOrderSize,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to,
        ?float $normalizedOrderSize = null
    ): array {
        $sourceOrderSize = (float) $bot->order_size;
        $orderSize = $requestedOrderSize > 0
            ? $requestedOrderSize
            : ($sourceOrderSize > 0 ? $sourceOrderSize : self::DEFAULT_NORMALIZED_ORDER_SIZE);
        $leverage = max((float) $bot->leverage, 1.0);
        $normalizedOrderSize = $normalizedOrderSize !== null && $normalizedOrderSize > 0
            ? $normalizedOrderSize
            : self::DEFAULT_NORMALIZED_ORDER_SIZE;
        $name = trim((string) ($bot->public_title ?: $bot->name));
        $symbol = trim((string) $bot->symbol);
        $botType = ucfirst(trim((string) $bot->bot_type));
        $allTradeBreakdown = $this->publicBotPerformanceService->data($bot)['trade_breakdown'] ?? [];
        $allTrades = $this->buildTradesFromPublicBotPerformance($allTradeBreakdown);

        $context = [
            'strategy_id' => (int) $bot->id,
            'strategy_name' => $name,
            'symbol' => $symbol !== '' ? $symbol : $name,
            'instrument' => $symbol !== '' ? $symbol : null,
            'market_label' => $botType !== '' ? strtoupper($botType) : null,
            'timeframe' => $botType !== '' ? $botType : null,
            'selected_order_size' => $orderSize,
            'source_order_size' => $sourceOrderSize > 0 ? $sourceOrderSize : $orderSize,
            'normalized_order_size' => $normalizedOrderSize,
            'leverage' => $leverage,
            'trades' => new TradeDataCollection(),
            'trade_breakdown' => [],
            'row' => [
                'id' => $bot->id,
                'name' => $name,
                'slug' => $bot->public_slug,
                'symbol' => $symbol,
                'timeframe' => $botType !== '' ? $botType : null,
                'sample_order_size' => $sourceOrderSize,
                'max_leverage' => $leverage,
                'order_size' => $orderSize,
                'capital_needed' => $this->calculateCapitalNeededValue($orderSize, $leverage, 0.0),
                'pnl' => 0.0,
                'last_month_pnl' => 0.0,
                'last_2_months_pnl' => 0.0,
                'last_3_months_pnl' => 0.0,
                'monthly_pnl' => 0.0,
                'daily_pnl' => 0.0,
                'winning_rate' => 0.0,
                'profit_factor' => null,
                'dd' => 0.0,
                'trades' => 0,
                'winning_trades' => 0,
                'losing_trades' => 0,
                'gross_profit' => 0.0,
                'gross_loss' => 0.0,
                'status' => 'empty',
                'message' => 'No closed Marketplace trades found for the selected date range.',
                'has_source_file' => !$allTrades->isEmpty(),
                'backtest_from_date' => null,
                'backtest_to_date' => null,
                'anchor_date' => $to?->toDateString(),
            ],
        ];

        if ($allTrades->isEmpty()) {
            return $context;
        }

        $config = new AnalysisConfig(
            orderSize: $orderSize,
            leverage: $leverage,
            onlyClosedTrades: true,
            preserveSourceTradeBreakdown: false
        );
        $fullHistoryMetrics = $this->performanceMetricsCalculatorService->calculate($allTrades, $config);
        [$availableFrom, $availableTo] = $this->resolveTradeRange($allTrades);
        $anchorDate = $this->resolveAnchorDate($allTrades, $to);
        $filteredTrades = $this->filterTradesByDateRange($allTrades, $from, $to);
        $filteredTradeBreakdown = $this->filterTradeBreakdownByDateRange($allTradeBreakdown, $from, $to);
        $filteredTrades->setTradeBreakdown($filteredTradeBreakdown);

        $context['trades'] = $filteredTrades;
        $context['trade_breakdown'] = $filteredTradeBreakdown;
        $context['row']['backtest_from_date'] = $fullHistoryMetrics->backtestFromDate ?? $availableFrom?->toDateString();
        $context['row']['backtest_to_date'] = $fullHistoryMetrics->backtestToDate ?? $availableTo?->toDateString();
        $context['row']['anchor_date'] = $anchorDate?->toDateString();
        $context['row']['capital_needed'] = $fullHistoryMetrics->capitalNeeded;

        if ($filteredTrades->isEmpty()) {
            return $context;
        }

        $metrics = $this->usesFullTradeRange($from, $to, $availableFrom, $availableTo)
            ? $fullHistoryMetrics
            : $this->performanceMetricsCalculatorService->calculate($filteredTrades, $config);
        $profitBreakdown = $this->calculateProfitBreakdown($filteredTrades, $config);

        $context['row']['status'] = 'ready';
        $context['row']['message'] = null;
        $context['row']['pnl'] = $metrics->totalProfit;
        $context['row']['last_month_pnl'] = $this->calculateRollingProfit($allTrades, $config, $from, $anchorDate, 1);
        $context['row']['last_2_months_pnl'] = $this->calculateRollingProfit($allTrades, $config, $from, $anchorDate, 2);
        $context['row']['last_3_months_pnl'] = $this->calculateRollingProfit($allTrades, $config, $from, $anchorDate, 3);
        $context['row']['monthly_pnl'] = $this->calculateAverageMonthlyPnl($metrics->avgRawPnlPerDay, $metrics->totalDays);
        $context['row']['daily_pnl'] = $metrics->avgRawPnlPerDay;
        $context['row']['winning_rate'] = $metrics->winRate;
        $context['row']['profit_factor'] = $this->calculateProfitFactor($filteredTrades, $config);
        $context['row']['dd'] = -abs($metrics->maxDrawdown);
        $context['row']['trades'] = $metrics->totalTrades;
        $context['row']['winning_trades'] = $metrics->winningTrades;
        $context['row']['losing_trades'] = $metrics->losingTrades;
        $context['row']['gross_profit'] = $profitBreakdown['gross_profit'];
        $context['row']['gross_loss'] = $profitBreakdown['gross_loss'];

        return $context;
    }

    protected function buildTradesFromPublicBotPerformance(array $tradeBreakdown): TradeDataCollection
    {
        $trades = new TradeDataCollection();
        $validBreakdown = [];

        foreach ($tradeBreakdown as $row) {
            if (!is_array($row)) {
                continue;
            }

            $entryAt = $this->parseTradeBreakdownDate($row['entry']['date'] ?? null);
            $exitAt = $this->parseTradeBreakdownDate($row['exit']['date'] ?? null);
            $tradeAt = $exitAt ?? $entryAt;

            if (!$tradeAt) {
                continue;
            }

            $trades->add(new TradeData(
                date: new \DateTime($tradeAt->format('Y-m-d H:i:s')),
                profitLossPercent: $this->resolveTradeBreakdownProfitLossPercent($row),
                profitUsdt: is_numeric($row['net_pnl_usdt'] ?? null) ? (float) $row['net_pnl_usdt'] : null,
                isClosed: true,
                signal: $row['exit']['signal'] ?? $row['direction'] ?? null,
                entryDate: $entryAt ? new \DateTime($entryAt->format('Y-m-d H:i:s')) : null,
                exitDate: $exitAt ? new \DateTime($exitAt->format('Y-m-d H:i:s')) : null
            ));
            $validBreakdown[] = $row;
        }

        $trades->setTradeBreakdown($validBreakdown);

        return $trades;
    }

    protected function buildStrategyDashboardContext(
        Script $script,
        float $requestedOrderSize,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to,
        ?float $normalizedOrderSize = null
    ): array {
        $orderSize = $requestedOrderSize > 0 ? $requestedOrderSize : (float) ($script->order_size ?? self::DEFAULT_NORMALIZED_ORDER_SIZE);
        $sourceOrderSize = (float) ($script->order_size ?? 0.0);
        $leverage = (float) ($script->leverage ?? 1.0);
        $leverage = $leverage > 0 ? $leverage : 1.0;
        $instrument = trim((string) ($script->instrument ?? ''));
        $instrument = $instrument !== '' ? trim((string) preg_split('/\s*,\s*/', $instrument)[0]) : '';
        $marketLabel = $script->relationLoaded('market') && $script->market
            ? strtoupper((string) $script->market->slug)
            : null;
        $normalizedOrderSize = $normalizedOrderSize !== null && $normalizedOrderSize > 0
            ? $normalizedOrderSize
            : self::DEFAULT_NORMALIZED_ORDER_SIZE;
        $capitalNeededFallback = $this->calculateCapitalNeededValue($orderSize, $leverage, 0.0);

        $context = [
            'strategy_id' => (int) $script->id,
            'strategy_name' => (string) $script->name,
            'symbol' => $instrument !== '' ? $instrument : (string) $script->name,
            'instrument' => $instrument !== '' ? $instrument : null,
            'market_label' => $marketLabel,
            'timeframe' => $script->timeframe ? (string) $script->timeframe : null,
            'selected_order_size' => $orderSize,
            'source_order_size' => $sourceOrderSize > 0 ? $sourceOrderSize : $orderSize,
            'normalized_order_size' => $normalizedOrderSize,
            'leverage' => $leverage,
            'trades' => new TradeDataCollection(),
            'trade_breakdown' => [],
            'row' => [
                'id' => $script->id,
                'name' => $script->name,
                'slug' => $script->slug,
                'timeframe' => $script->timeframe,
                'sample_order_size' => $sourceOrderSize,
                'max_leverage' => $leverage,
                'order_size' => $orderSize,
                'capital_needed' => $capitalNeededFallback,
                'pnl' => 0.0,
                'last_month_pnl' => 0.0,
                'last_2_months_pnl' => 0.0,
                'last_3_months_pnl' => 0.0,
                'monthly_pnl' => 0.0,
                'daily_pnl' => 0.0,
                'winning_rate' => 0.0,
                'profit_factor' => null,
                'dd' => 0.0,
                'trades' => 0,
                'winning_trades' => 0,
                'losing_trades' => 0,
                'gross_profit' => 0.0,
                'gross_loss' => 0.0,
                'status' => 'empty',
                'message' => 'No trades found for the selected date range.',
                'has_source_file' => !empty($script->upload_path),
                'backtest_from_date' => $script->backtest_start,
                'backtest_to_date' => $script->backtest_end,
                'anchor_date' => $to?->toDateString(),
            ],
        ];

        if (!$script->upload_path) {
            $context['row'] = $this->buildStrategyPerformanceFallbackRow($script, $orderSize, $from, $to, $context['row']);
            return $context;
        }

        $tempPath = null;

        try {
            $file = $this->createTemporaryScriptUploadFile($script, $tempPath);
            $allTrades = $this->excelFileParserService->parse($file)
                ->filter(fn($trade) => $trade->isClosed);

            if ($allTrades->isEmpty()) {
                $context['row']['message'] = 'No closed trades were found in the uploaded backtest file.';
                return $context;
            }

            $config = new AnalysisConfig(
                orderSize: $orderSize,
                leverage: $leverage,
                onlyClosedTrades: true,
                preserveSourceTradeBreakdown: false
            );
            $fullHistoryMetrics = $this->performanceMetricsCalculatorService->calculate($allTrades, $config);
            [$availableFrom, $availableTo] = $this->resolveTradeRange($allTrades);
            $anchorDate = $this->resolveAnchorDate($allTrades, $to);
            $filteredTrades = $this->filterTradesByDateRange($allTrades, $from, $to);
            $filteredTradeBreakdown = $this->filterTradeBreakdownByDateRange(
                $allTrades->getTradeBreakdown(),
                $from,
                $to
            );
            $filteredTrades->setTradeBreakdown($filteredTradeBreakdown);
            $usesFullHistory = $this->usesFullTradeRange($from, $to, $availableFrom, $availableTo);

            $context['trades'] = $filteredTrades;
            $context['trade_breakdown'] = $filteredTradeBreakdown;
            $context['row']['backtest_from_date'] = $fullHistoryMetrics->backtestFromDate ?? $availableFrom?->toDateString();
            $context['row']['backtest_to_date'] = $fullHistoryMetrics->backtestToDate ?? $availableTo?->toDateString();
            $context['row']['anchor_date'] = $anchorDate?->toDateString();
            $context['row']['capital_needed'] = $fullHistoryMetrics->capitalNeeded;

            if ($filteredTrades->isEmpty()) {
                return $context;
            }

            $metrics = $usesFullHistory
                ? $fullHistoryMetrics
                : $this->performanceMetricsCalculatorService->calculate($filteredTrades, $config);
            $profitBreakdown = $this->calculateProfitBreakdown($filteredTrades, $config);

            $context['row']['status'] = 'ready';
            $context['row']['message'] = null;
            $context['row']['pnl'] = $metrics->totalProfit;
            $context['row']['last_month_pnl'] = $this->calculateRollingProfit($allTrades, $config, $from, $anchorDate, 1);
            $context['row']['last_2_months_pnl'] = $this->calculateRollingProfit($allTrades, $config, $from, $anchorDate, 2);
            $context['row']['last_3_months_pnl'] = $this->calculateRollingProfit($allTrades, $config, $from, $anchorDate, 3);
            $context['row']['monthly_pnl'] = $this->calculateAverageMonthlyPnl($metrics->avgRawPnlPerDay, $metrics->totalDays);
            $context['row']['daily_pnl'] = $metrics->avgRawPnlPerDay;
            $context['row']['winning_rate'] = $metrics->winRate;
            $context['row']['profit_factor'] = $this->resolveStrategyTableProfitFactor(
                $script,
                $usesFullHistory,
                $filteredTrades,
                $config
            );
            $context['row']['dd'] = -abs($metrics->maxDrawdown);
            $context['row']['trades'] = $metrics->totalTrades;
            $context['row']['winning_trades'] = $metrics->winningTrades;
            $context['row']['losing_trades'] = $metrics->losingTrades;
            $context['row']['gross_profit'] = $profitBreakdown['gross_profit'];
            $context['row']['gross_loss'] = $profitBreakdown['gross_loss'];

            return $context;
        } catch (\Throwable $exception) {
            \Log::warning('Unable to calculate strategy performance table row from uploaded trades. Falling back to saved summary data.', [
                'script_id' => $script->id,
                'error' => $exception->getMessage(),
            ]);

            $context['row'] = $this->buildStrategyPerformanceFallbackRow($script, $orderSize, $from, $to, $context['row']);

            return $context;
        } finally {
            if ($tempPath && file_exists($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    protected function loadFilteredClosedTrades(
        Script $script,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to
    ): TradeDataCollection {
        return $this->loadStrategyDataset($script, $from, $to)['trades'];
    }

    protected function loadStrategyContexts(
        array $requestedStrategies,
        Collection $strategies,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to
    ): array {
        $contexts = [];

        foreach ($requestedStrategies as $requestedStrategy) {
            $strategyId = (int) ($requestedStrategy['id'] ?? 0);
            $script = $strategies->get($strategyId);

            if (!$script instanceof Script) {
                continue;
            }

            $selectedOrderSize = (float) ($requestedStrategy['order_size'] ?? 0.0);
            $sourceOrderSize = (float) ($script->order_size ?? 0.0);
            $selectedOrderSize = $selectedOrderSize > 0
                ? $selectedOrderSize
                : ($sourceOrderSize > 0 ? $sourceOrderSize : self::DEFAULT_NORMALIZED_ORDER_SIZE);

            $leverage = (float) ($script->leverage ?? 1.0);
            $leverage = $leverage > 0 ? $leverage : 1.0;
            $instrument = trim((string) ($script->instrument ?? ''));
            $instrument = $instrument !== '' ? trim((string) preg_split('/\s*,\s*/', $instrument)[0]) : '';
            $marketLabel = $script->relationLoaded('market') && $script->market
                ? strtoupper((string) $script->market->slug)
                : null;

            $dataset = $this->loadStrategyDataset($script, $from, $to);

            $contexts[] = [
                'strategy_id' => (int) $script->id,
                'strategy_name' => (string) $script->name,
                'symbol' => $instrument !== '' ? $instrument : (string) $script->name,
                'instrument' => $instrument !== '' ? $instrument : null,
                'market_label' => $marketLabel,
                'timeframe' => $script->timeframe ? (string) $script->timeframe : null,
                'selected_order_size' => $selectedOrderSize,
                'source_order_size' => $sourceOrderSize > 0 ? $sourceOrderSize : $selectedOrderSize,
                'leverage' => $leverage,
                'trades' => $dataset['trades'],
                'trade_breakdown' => $dataset['trade_breakdown'],
            ];
        }

        return $contexts;
    }

    protected function loadStrategyDataset(
        Script $script,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to
    ): array {
        $emptyTrades = new TradeDataCollection();
        $emptyDataset = [
            'trades' => $emptyTrades,
            'trade_breakdown' => [],
        ];

        if (empty($script->upload_path)) {
            return $emptyDataset;
        }

        $tempPath = null;

        try {
            $file = $this->createTemporaryScriptUploadFile($script, $tempPath);
            $parsedTrades = $this->excelFileParserService->parse($file)
                ->filter(fn($trade) => $trade->isClosed);

            if ($parsedTrades->isEmpty()) {
                return $emptyDataset;
            }

            $filteredTrades = $parsedTrades->filter(function (TradeData $trade) use ($from, $to) {
                $tradeDate = CarbonImmutable::instance($trade->date);

                if ($from && $tradeDate->lt($from)) {
                    return false;
                }

                if ($to && $tradeDate->gt($to)) {
                    return false;
                }

                return true;
            });

            $filteredTradeBreakdown = $this->filterTradeBreakdownByDateRange(
                $parsedTrades->getTradeBreakdown(),
                $from,
                $to
            );

            $filteredTrades->setTradeBreakdown($filteredTradeBreakdown);

            return [
                'trades' => $filteredTrades,
                'trade_breakdown' => $filteredTradeBreakdown,
            ];
        } catch (\Throwable $exception) {
            \Log::warning('Unable to load strategy performance trades for portfolio analytics.', [
                'script_id' => $script->id,
                'error' => $exception->getMessage(),
            ]);

            return $emptyDataset;
        } finally {
            if ($tempPath && file_exists($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    protected function filterTradeBreakdownByDateRange(
        array $tradeBreakdown,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to
    ): array {
        if (!$from && !$to) {
            return array_values($tradeBreakdown);
        }

        return array_values(array_filter($tradeBreakdown, function ($row) use ($from, $to) {
            if (!is_array($row)) {
                return false;
            }

            $referenceDate = $this->resolveBreakdownReferenceDate($row);
            if (!$referenceDate) {
                return false;
            }

            if ($from && $referenceDate->lt($from)) {
                return false;
            }

            if ($to && $referenceDate->gt($to)) {
                return false;
            }

            return true;
        }));
    }

    protected function resolveBreakdownReferenceDate(array $tradeBreakdownRow): ?CarbonImmutable
    {
        $exitDate = $this->parseTradeBreakdownDate($tradeBreakdownRow['exit']['date'] ?? null);
        if ($exitDate) {
            return $exitDate;
        }

        return $this->parseTradeBreakdownDate($tradeBreakdownRow['entry']['date'] ?? null);
    }

    protected function normalizeStrategyContexts(array $strategyContexts): array
    {
        $normalized = [];

        foreach ($strategyContexts as $index => $strategyContext) {
            $trades = $strategyContext['trades'] ?? null;
            if (!$trades instanceof TradeDataCollection) {
                $trades = new TradeDataCollection();
            }

            $selectedOrderSize = (float) (
                $strategyContext['selected_order_size']
                ?? $strategyContext['order_size']
                ?? $strategyContext['source_order_size']
                ?? self::DEFAULT_NORMALIZED_ORDER_SIZE
            );
            $selectedOrderSize = $selectedOrderSize > 0 ? $selectedOrderSize : self::DEFAULT_NORMALIZED_ORDER_SIZE;
            $normalizedOrderSize = (float) (
                $strategyContext['normalized_order_size']
                ?? self::DEFAULT_NORMALIZED_ORDER_SIZE
            );
            $normalizedOrderSize = $normalizedOrderSize > 0 ? $normalizedOrderSize : self::DEFAULT_NORMALIZED_ORDER_SIZE;

            $leverage = (float) ($strategyContext['leverage'] ?? 1.0);
            $leverage = $leverage > 0 ? $leverage : 1.0;

            $strategyId = (int) (
                $strategyContext['strategy_id']
                ?? $strategyContext['id']
                ?? ($index + 1)
            );

            $strategyName = trim((string) (
                $strategyContext['strategy_name']
                ?? $strategyContext['name']
                ?? ('Strategy ' . $strategyId)
            ));
            $strategyName = $strategyName !== '' ? $strategyName : ('Strategy ' . $strategyId);
            $instrument = trim((string) ($strategyContext['instrument'] ?? ''));
            $marketLabel = trim((string) ($strategyContext['market_label'] ?? ''));

            $normalized[] = [
                'strategy_id' => $strategyId,
                'strategy_name' => $strategyName,
                'symbol' => trim((string) ($strategyContext['symbol'] ?? $strategyName)) ?: $strategyName,
                'instrument' => $instrument !== '' ? $instrument : null,
                'market_label' => $marketLabel !== '' ? $marketLabel : null,
                'timeframe' => !empty($strategyContext['timeframe']) ? (string) $strategyContext['timeframe'] : null,
                'selected_order_size' => $selectedOrderSize,
                'source_order_size' => (float) ($strategyContext['source_order_size'] ?? $selectedOrderSize),
                'normalized_order_size' => $normalizedOrderSize,
                'leverage' => $leverage,
                'trades' => $trades,
                'trade_breakdown' => is_array($strategyContext['trade_breakdown'] ?? null)
                    ? array_values($strategyContext['trade_breakdown'])
                    : [],
            ];
        }

        return $normalized;
    }

    protected function buildModeAnalytics(array $strategyContexts, string $mode): array
    {
        $strategyColumns = [];
        $combinedCapitalBase = 0.0;
        $grossProfit = 0.0;
        $grossLoss = 0.0;
        $mergedTrades = new TradeDataCollection();
        $timeline = [];
        $normalizedOrderSize = $this->resolveNormalizedModeOrderSize($strategyContexts);

        foreach ($strategyContexts as $strategyContext) {
            $strategyId = (int) ($strategyContext['strategy_id'] ?? 0);
            $effectiveOrderSize = $this->resolveModeOrderSize($strategyContext, $mode);
            $leverage = (float) ($strategyContext['leverage'] ?? 1.0);
            $leverage = $leverage > 0 ? $leverage : 1.0;

            $strategyColumns[] = $this->buildStrategyColumn($strategyContext, $strategyId);

            if ($effectiveOrderSize <= 0) {
                continue;
            }

            $combinedCapitalBase += $this->calculateCapitalBase($effectiveOrderSize, $leverage);

            $trades = $strategyContext['trades'] ?? null;
            if (!$trades instanceof TradeDataCollection || $trades->isEmpty()) {
                continue;
            }

            $config = new AnalysisConfig(
                orderSize: $effectiveOrderSize,
                leverage: $leverage,
                onlyClosedTrades: true,
                preserveSourceTradeBreakdown: false
            );

            $breakdownRows = $this->indexTradeBreakdownRows($strategyContext['trade_breakdown'] ?? []);
            $sequence = 0;

            foreach ($trades as $trade) {
                $sequence++;
                $netProfitLoss = $config->calculateNetProfitLoss($trade->profitLossPercent);

                if ($netProfitLoss > 0) {
                    $grossProfit += $netProfitLoss;
                } elseif ($netProfitLoss < 0) {
                    $grossLoss += abs($netProfitLoss);
                }

                $mergedTrades->add(new TradeData(
                    date: clone $trade->date,
                    profitLossPercent: $netProfitLoss * 100.0,
                    profitUsdt: $netProfitLoss,
                    isClosed: $trade->isClosed,
                    signal: $trade->signal,
                    entryDate: $trade->entryDate ? clone $trade->entryDate : null,
                    exitDate: $trade->exitDate ? clone $trade->exitDate : null
                ));

                $timeline[] = $this->buildTradeTimelineRow(
                    $strategyContext,
                    $trade,
                    $this->dequeueTradeBreakdownRow($trade, $breakdownRows),
                    $config,
                    $netProfitLoss,
                    $sequence
                );
            }
        }

        $timeline = $this->sortTradeTimeline($timeline);
        $closedTradeDrawdown = $this->calculateClosedTradeDrawdown($timeline);
        $mergedMonthlyBreakdown = $this->buildMergedMonthlyBreakdown($timeline);
        $byStrategyMonthlyMatrix = $this->buildByStrategyMonthlyMatrix($strategyColumns, $timeline);
        $portfolioExposure = $this->buildPortfolioExposure(
            $timeline,
            $mode,
            $closedTradeDrawdown['max_drawdown'],
            $normalizedOrderSize
        );
        $marginScenarios = $this->buildMarginScenarios(
            $portfolioExposure['max_simultaneous_notional'],
            $closedTradeDrawdown['max_drawdown']
        );

        return [
            'summary' => $this->buildSummaryFromMergedTrades(
                $mergedTrades,
                $combinedCapitalBase,
                $grossProfit,
                $grossLoss
            ),
            'applied_order_size' => $mode === 'normalized_1000' ? $normalizedOrderSize : null,
            'overview' => $this->buildPortfolioOverview($timeline, $mergedMonthlyBreakdown, $closedTradeDrawdown),
            'merged_monthly_breakdown' => $mergedMonthlyBreakdown,
            'by_strategy_monthly_matrix' => $byStrategyMonthlyMatrix,
            'trade_timeline' => $timeline,
            'portfolio_exposure' => $portfolioExposure,
            'margin_scenarios' => $marginScenarios,
        ];
    }

    protected function extractPortfolioModePayload(array $modeAnalytics): array
    {
        return [
            'applied_order_size' => $modeAnalytics['applied_order_size'] ?? null,
            'overview' => $modeAnalytics['overview'],
            'merged_monthly_breakdown' => $modeAnalytics['merged_monthly_breakdown'],
            'by_strategy_monthly_matrix' => $modeAnalytics['by_strategy_monthly_matrix'],
            'trade_timeline' => $modeAnalytics['trade_timeline'],
            'portfolio_exposure' => $modeAnalytics['portfolio_exposure'],
            'margin_scenarios' => $modeAnalytics['margin_scenarios'],
        ];
    }

    protected function extractMonthlyViewPayload(array $modeAnalytics): array
    {
        return [
            'applied_order_size' => $modeAnalytics['applied_order_size'] ?? null,
            'merged_monthly_breakdown' => $modeAnalytics['merged_monthly_breakdown'],
            'by_strategy_monthly_matrix' => $modeAnalytics['by_strategy_monthly_matrix'],
        ];
    }

    protected function buildSummaryFromMergedTrades(
        TradeDataCollection $mergedTrades,
        float $combinedCapitalBase,
        float $grossProfit,
        float $grossLoss
    ): array {
        if ($mergedTrades->isEmpty()) {
            return $this->emptyPortfolioSummary($combinedCapitalBase);
        }

        $portfolioMetrics = $this->performanceMetricsCalculatorService->calculate(
            $mergedTrades,
            new AnalysisConfig(
                orderSize: 1.0,
                leverage: 1.0,
                onlyClosedTrades: true,
                preserveSourceTradeBreakdown: false
            )
        );

        return [
            'combined_capital_needed' => $combinedCapitalBase + abs($portfolioMetrics->maxDrawdown),
            'daily_pnl' => $portfolioMetrics->avgRawPnlPerDay,
            'monthly_pnl' => $this->calculateAverageMonthlyPnl(
                $portfolioMetrics->avgRawPnlPerDay,
                $portfolioMetrics->totalDays
            ),
            'overall_trades' => $portfolioMetrics->totalTrades,
            'overall_drawdown' => -abs($portfolioMetrics->maxDrawdown),
            'overall_profit_factor' => $grossLoss > 0.0
                ? ($grossProfit / $grossLoss)
                : ($grossProfit > 0.0 ? null : 0.0),
            'overall_winning_rate' => $portfolioMetrics->winRate,
            'overall_pnl' => $portfolioMetrics->totalProfit,
        ];
    }

    protected function buildPortfolioOverview(
        array $timeline,
        array $mergedMonthlyBreakdown,
        array $closedTradeDrawdown
    ): array {
        if (empty($timeline)) {
            return [
                'trading_range_start' => null,
                'trading_range_end' => null,
                'total_trades_merged' => 0,
                'win_rate' => 0.0,
                'profitable_months' => 0,
                'losing_months' => 0,
                'total_pnl' => 0.0,
                'max_winning_trade' => 0.0,
                'max_losing_trade' => 0.0,
                'max_closed_trade_drawdown' => 0.0,
            ];
        }

        $tradeCount = count($timeline);
        $winningTrades = count(array_filter($timeline, fn(array $trade) => (float) ($trade['net_pnl'] ?? 0.0) > 0));
        $monthlyValues = array_column($mergedMonthlyBreakdown, 'pnl');
        $entryTimes = array_values(array_filter(array_column($timeline, 'entry_time')));
        $exitTimes = array_values(array_filter(array_column($timeline, 'exit_time')));

        return [
            'trading_range_start' => !empty($entryTimes) ? min($entryTimes) : ($timeline[0]['exit_time'] ?? null),
            'trading_range_end' => !empty($exitTimes) ? max($exitTimes) : ($timeline[$tradeCount - 1]['entry_time'] ?? null),
            'total_trades_merged' => $tradeCount,
            'win_rate' => $tradeCount > 0 ? ($winningTrades / $tradeCount) * 100.0 : 0.0,
            'profitable_months' => count(array_filter($monthlyValues, fn($value) => (float) $value > 0)),
            'losing_months' => count(array_filter($monthlyValues, fn($value) => (float) $value < 0)),
            'total_pnl' => array_sum(array_column($timeline, 'net_pnl')),
            'max_winning_trade' => max(array_merge([0.0], array_column($timeline, 'net_pnl'))),
            'max_losing_trade' => min(array_merge([0.0], array_column($timeline, 'net_pnl'))),
            'max_closed_trade_drawdown' => $closedTradeDrawdown['max_drawdown'],
        ];
    }

    protected function buildMergedMonthlyBreakdown(array $timeline): array
    {
        if (empty($timeline)) {
            return [];
        }

        $months = [];

        foreach ($timeline as $trade) {
            $monthKey = $trade['month'] ?? null;
            if (!$monthKey) {
                continue;
            }

            if (!isset($months[$monthKey])) {
                $months[$monthKey] = [
                    'month' => $monthKey,
                    'month_label' => $this->formatMonthLabel($monthKey),
                    'pnl' => 0.0,
                    'trades_closed' => 0,
                ];
            }

            $months[$monthKey]['pnl'] += (float) ($trade['net_pnl'] ?? 0.0);
            $months[$monthKey]['trades_closed']++;
        }

        ksort($months);

        $cumulative = 0.0;
        $result = [];

        foreach ($months as $month) {
            $cumulative += $month['pnl'];

            $result[] = [
                'month' => $month['month'],
                'month_label' => $month['month_label'],
                'pnl' => $month['pnl'],
                'trades_closed' => $month['trades_closed'],
                'cumulative_pnl' => $cumulative,
            ];
        }

        return $result;
    }

    protected function buildByStrategyMonthlyMatrix(array $strategyColumns, array $timeline): array
    {
        $matrix = [];

        foreach ($timeline as $trade) {
            $monthKey = $trade['month'] ?? null;
            $strategyId = (int) ($trade['strategy_id'] ?? 0);

            if (!$monthKey || $strategyId <= 0) {
                continue;
            }

            if (!isset($matrix[$monthKey])) {
                $matrix[$monthKey] = [
                    'month' => $monthKey,
                    'month_label' => $this->formatMonthLabel($monthKey),
                    'values' => [],
                ];
            }

            $matrix[$monthKey]['values'][$strategyId] = ($matrix[$monthKey]['values'][$strategyId] ?? 0.0)
                + (float) ($trade['net_pnl'] ?? 0.0);
        }

        ksort($matrix);

        $rows = [];
        foreach ($matrix as $monthRow) {
            $values = [];
            $total = 0.0;

            foreach ($strategyColumns as $column) {
                $strategyId = (int) ($column['strategy_id'] ?? 0);
                $value = (float) ($monthRow['values'][$strategyId] ?? 0.0);
                $values[$strategyId] = $value;
                $total += $value;
            }

            $rows[] = [
                'month' => $monthRow['month'],
                'month_label' => $monthRow['month_label'],
                'values' => $values,
                'total' => $total,
            ];
        }

        return [
            'columns' => $strategyColumns,
            'rows' => $rows,
        ];
    }

    protected function buildPortfolioExposure(
        array $timeline,
        string $mode,
        float $maxClosedTradeDrawdown,
        float $normalizedOrderSize
    ): array
    {
        if (empty($timeline)) {
            return [
                'max_simultaneous_open_strategies' => 0,
                'max_simultaneous_notional' => 0.0,
                'max_closed_trade_drawdown' => $maxClosedTradeDrawdown,
            ];
        }

        $events = [];

        foreach ($timeline as $trade) {
            $tradeId = $this->buildTimelineTradeIdentifier($trade);
            $entryAt = $this->parseTradeBreakdownDate($trade['entry_time'] ?? null);
            $exitAt = $this->parseTradeBreakdownDate($trade['exit_time'] ?? null)
                ?? $this->parseTradeBreakdownDate($trade['entry_time'] ?? null);

            if (!$entryAt || !$exitAt) {
                continue;
            }

            $events[] = [
                'type' => 'exit',
                'at' => $exitAt,
                'trade_id' => $tradeId,
                'strategy_id' => (int) ($trade['strategy_id'] ?? 0),
                'entry_value_actual' => (float) ($trade['entry_value_actual'] ?? 0.0),
            ];
            $events[] = [
                'type' => 'entry',
                'at' => $entryAt,
                'trade_id' => $tradeId,
                'strategy_id' => (int) ($trade['strategy_id'] ?? 0),
                'entry_value_actual' => (float) ($trade['entry_value_actual'] ?? 0.0),
            ];
        }

        usort($events, function (array $left, array $right) {
            $timeComparison = $left['at'] <=> $right['at'];
            if ($timeComparison !== 0) {
                return $timeComparison;
            }

            if ($left['type'] === $right['type']) {
                return strcmp($left['trade_id'], $right['trade_id']);
            }

            return $left['type'] === 'exit' ? -1 : 1;
        });

        $activeTrades = [];
        $maxOpenStrategies = 0;
        $maxSimultaneousNotional = 0.0;

        foreach ($events as $event) {
            if ($event['type'] === 'exit') {
                unset($activeTrades[$event['trade_id']]);
            } else {
                $activeTrades[$event['trade_id']] = [
                    'strategy_id' => $event['strategy_id'],
                    'entry_value_actual' => $event['entry_value_actual'],
                ];
            }

            $activeStrategyIds = collect($activeTrades)
                ->pluck('strategy_id')
                ->filter(fn($strategyId) => $strategyId > 0)
                ->unique()
                ->values();

            $openStrategyCount = $activeStrategyIds->count();
            $maxOpenStrategies = max($maxOpenStrategies, $openStrategyCount);

            if ($mode === 'normalized_1000') {
                $currentNotional = $openStrategyCount * $normalizedOrderSize;
            } else {
                $currentNotional = array_sum(array_map(
                    fn(array $activeTrade) => (float) ($activeTrade['entry_value_actual'] ?? 0.0),
                    $activeTrades
                ));
            }

            $maxSimultaneousNotional = max($maxSimultaneousNotional, $currentNotional);
        }

        return [
            'max_simultaneous_open_strategies' => $maxOpenStrategies,
            'max_simultaneous_notional' => $maxSimultaneousNotional,
            'max_closed_trade_drawdown' => $maxClosedTradeDrawdown,
        ];
    }

    protected function buildMarginScenarios(float $maxSimultaneousNotional, float $maxClosedTradeDrawdown): array
    {
        $closedTradeBuffer = abs($maxClosedTradeDrawdown);

        return array_map(function (int $leverage) use ($maxSimultaneousNotional, $closedTradeBuffer) {
            $openingMarginNeeded = $leverage > 0 ? ($maxSimultaneousNotional / $leverage) : 0.0;

            return [
                'leverage' => $leverage,
                'opening_margin_needed' => $openingMarginNeeded,
                'opening_margin_plus_closed_dd' => $openingMarginNeeded + $closedTradeBuffer,
            ];
        }, self::MARGIN_SCENARIO_LEVERAGES);
    }

    protected function calculateClosedTradeDrawdown(array $timeline): array
    {
        $runningTotal = 0.0;
        $peak = 0.0;
        $maxDrawdown = 0.0;

        foreach ($timeline as $trade) {
            $runningTotal += (float) ($trade['net_pnl'] ?? 0.0);
            $peak = max($peak, $runningTotal);
            $maxDrawdown = min($maxDrawdown, $runningTotal - $peak);
        }

        return [
            'max_drawdown' => $maxDrawdown,
        ];
    }

    protected function sortTradeTimeline(array $timeline): array
    {
        usort($timeline, function (array $left, array $right) {
            $leftExit = $left['exit_time'] ?? '';
            $rightExit = $right['exit_time'] ?? '';

            if ($leftExit !== $rightExit) {
                return strcmp($leftExit, $rightExit);
            }

            $leftTradeNumber = is_numeric($left['trade_number'] ?? null) ? (float) $left['trade_number'] : 0.0;
            $rightTradeNumber = is_numeric($right['trade_number'] ?? null) ? (float) $right['trade_number'] : 0.0;

            if ($leftTradeNumber !== $rightTradeNumber) {
                return $leftTradeNumber <=> $rightTradeNumber;
            }

            return ((int) ($left['strategy_id'] ?? 0)) <=> ((int) ($right['strategy_id'] ?? 0));
        });

        return $timeline;
    }

    protected function buildTradeTimelineRow(
        array $strategyContext,
        TradeData $trade,
        ?array $tradeBreakdownRow,
        AnalysisConfig $config,
        float $netProfitLoss,
        int $sequence
    ): array {
        $entryDate = $trade->entryDate ? CarbonImmutable::instance($trade->entryDate) : null;
        $exitDate = $trade->exitDate
            ? CarbonImmutable::instance($trade->exitDate)
            : CarbonImmutable::instance($trade->date);

        $entryTime = $tradeBreakdownRow['entry']['date'] ?? $entryDate?->format('Y-m-d H:i:s');
        $exitTime = $tradeBreakdownRow['exit']['date'] ?? $exitDate?->format('Y-m-d H:i:s');

        return [
            'strategy_id' => (int) ($strategyContext['strategy_id'] ?? 0),
            'strategy_name' => (string) ($strategyContext['strategy_name'] ?? ''),
            'symbol' => (string) ($strategyContext['symbol'] ?? ''),
            'timeframe' => $strategyContext['timeframe'] ?? null,
            'trade_number' => $tradeBreakdownRow['trade_number'] ?? $sequence,
            'direction' => $tradeBreakdownRow['direction'] ?? $trade->signal,
            'entry_time' => $entryTime,
            'exit_time' => $exitTime,
            'entry_value_actual' => $config->getPositionSize(),
            'net_pnl' => $netProfitLoss,
            'exit_signal' => $tradeBreakdownRow['exit']['signal'] ?? $trade->signal,
            'month' => $exitDate?->format('Y-m'),
        ];
    }

    protected function indexTradeBreakdownRows(array $tradeBreakdown): array
    {
        $indexed = [
            'exact' => [],
            'range' => [],
        ];

        foreach ($tradeBreakdown as $row) {
            if (!is_array($row)) {
                continue;
            }

            $exactKey = $this->buildTradeBreakdownExactKey($row);
            if ($exactKey !== null) {
                $indexed['exact'][$exactKey][] = $row;
            }

            $rangeKey = $this->buildTradeBreakdownRangeKey(
                $row['entry']['date'] ?? null,
                $row['exit']['date'] ?? null
            );
            if ($rangeKey !== null) {
                $indexed['range'][$rangeKey][] = $row;
            }
        }

        return $indexed;
    }

    protected function dequeueTradeBreakdownRow(TradeData $trade, array &$indexedTradeBreakdown): ?array
    {
        $exactKey = $this->buildTradeExactKey($trade);
        if ($exactKey !== null && !empty($indexedTradeBreakdown['exact'][$exactKey])) {
            return array_shift($indexedTradeBreakdown['exact'][$exactKey]);
        }

        $rangeKey = $this->buildTradeBreakdownRangeKey(
            $trade->entryDate?->format('Y-m-d H:i:s'),
            ($trade->exitDate ?? $trade->date)?->format('Y-m-d H:i:s')
        );
        if ($rangeKey !== null && !empty($indexedTradeBreakdown['range'][$rangeKey])) {
            return array_shift($indexedTradeBreakdown['range'][$rangeKey]);
        }

        return null;
    }

    protected function buildTradeBreakdownExactKey(array $tradeBreakdownRow): ?string
    {
        $rangeKey = $this->buildTradeBreakdownRangeKey(
            $tradeBreakdownRow['entry']['date'] ?? null,
            $tradeBreakdownRow['exit']['date'] ?? null
        );
        if ($rangeKey === null) {
            return null;
        }

        $profitLossPercent = $this->resolveTradeBreakdownProfitLossPercent($tradeBreakdownRow);

        return $rangeKey . '|' . $this->normalizeFloatKey($profitLossPercent);
    }

    protected function buildTradeExactKey(TradeData $trade): ?string
    {
        $rangeKey = $this->buildTradeBreakdownRangeKey(
            $trade->entryDate?->format('Y-m-d H:i:s'),
            ($trade->exitDate ?? $trade->date)?->format('Y-m-d H:i:s')
        );
        if ($rangeKey === null) {
            return null;
        }

        return $rangeKey . '|' . $this->normalizeFloatKey($trade->profitLossPercent);
    }

    protected function buildTradeBreakdownRangeKey(?string $entryDate, ?string $exitDate): ?string
    {
        if (!$entryDate && !$exitDate) {
            return null;
        }

        return ($entryDate ?? '') . '|' . ($exitDate ?? '');
    }

    protected function resolveTradeBreakdownProfitLossPercent(array $tradeBreakdownRow): float
    {
        $netPnlUsdt = $tradeBreakdownRow['net_pnl_usdt']
            ?? $tradeBreakdownRow['net_p_l_usdt']
            ?? $tradeBreakdownRow['profit_usdt']
            ?? null;
        $positionSizeValue = $tradeBreakdownRow['position_size_value']
            ?? $tradeBreakdownRow['position_value']
            ?? $tradeBreakdownRow['position_size_usdt']
            ?? null;

        if (is_numeric($netPnlUsdt) && is_numeric($positionSizeValue) && (float) $positionSizeValue !== 0.0) {
            return ((float) $netPnlUsdt / (float) $positionSizeValue) * 100.0;
        }

        $netPnlPercent = $tradeBreakdownRow['net_pnl_percent']
            ?? $tradeBreakdownRow['net_p_l']
            ?? $tradeBreakdownRow['pnl_percent']
            ?? null;

        return is_numeric($netPnlPercent) ? (float) $netPnlPercent : 0.0;
    }

    protected function normalizeFloatKey(float $value): string
    {
        return number_format($value, 8, '.', '');
    }

    protected function buildTimelineTradeIdentifier(array $trade): string
    {
        return implode('|', [
            (string) ($trade['strategy_id'] ?? ''),
            (string) ($trade['trade_number'] ?? ''),
            (string) ($trade['entry_time'] ?? ''),
            (string) ($trade['exit_time'] ?? ''),
        ]);
    }

    protected function buildStrategyColumn(array $strategyContext, int $strategyId): array
    {
        $strategyName = (string) ($strategyContext['strategy_name'] ?? ('Strategy ' . $strategyId));
        $instrument = trim((string) ($strategyContext['instrument'] ?? ''));
        $marketLabel = strtoupper(trim((string) ($strategyContext['market_label'] ?? '')));

        $workbookLabel = $instrument !== ''
            ? ($marketLabel !== '' ? $marketLabel . ':' . $instrument : $instrument)
            : (string) ($strategyContext['symbol'] ?? $strategyName);

        return [
            'strategy_id' => $strategyId,
            'strategy_name' => $strategyName,
            'symbol' => (string) ($strategyContext['symbol'] ?? $strategyName),
            'instrument' => $instrument !== '' ? $instrument : null,
            'market_label' => $marketLabel !== '' ? $marketLabel : null,
            'workbook_label' => $workbookLabel,
            'timeframe' => $strategyContext['timeframe'] ?? null,
        ];
    }

    protected function resolveModeOrderSize(array $strategyContext, string $mode): float
    {
        if ($mode === 'actual_uploaded') {
            return (float) ($strategyContext['source_order_size'] ?? 0.0);
        }

        if ($mode === 'normalized_1000') {
            return (float) ($strategyContext['normalized_order_size'] ?? self::DEFAULT_NORMALIZED_ORDER_SIZE);
        }

        return (float) ($strategyContext['selected_order_size'] ?? 0.0);
    }

    protected function resolveNormalizedModeOrderSize(array $strategyContexts): float
    {
        foreach ($strategyContexts as $strategyContext) {
            $normalizedOrderSize = (float) ($strategyContext['normalized_order_size'] ?? 0.0);
            if ($normalizedOrderSize > 0) {
                return $normalizedOrderSize;
            }
        }

        return self::DEFAULT_NORMALIZED_ORDER_SIZE;
    }

    protected function parseTradeBreakdownDate(mixed $value): ?CarbonImmutable
    {
        if (!$value) {
            return null;
        }

        try {
            if ($value instanceof DateTimeInterface) {
                return CarbonImmutable::instance($value);
            }

            return CarbonImmutable::parse((string) $value);
        } catch (\Throwable $exception) {
            return null;
        }
    }

    protected function formatMonthLabel(string $month): string
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m', $month)->format('M Y');
        } catch (\Throwable $exception) {
            return $month;
        }
    }

    protected function calculateCapitalBase(float $orderSize, float $leverage): float
    {
        $capitalBaseMultiplier = min(5.0, 1.5 + (0.15 * $leverage));

        return $orderSize * $capitalBaseMultiplier;
    }

    protected function calculateAverageMonthlyPnl(float $avgRawPnlPerDay, int $totalDays): float
    {
        if ($totalDays <= 0) {
            return 0.0;
        }

        return $avgRawPnlPerDay * 30.4167;
    }

    protected function filterTradesByDateRange(
        TradeDataCollection $trades,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to
    ): TradeDataCollection {
        return $trades->filter(function ($trade) use ($from, $to) {
            $tradeDate = CarbonImmutable::instance($trade->date);

            if ($from && $tradeDate->lt($from)) {
                return false;
            }

            if ($to && $tradeDate->gt($to)) {
                return false;
            }

            return true;
        });
    }

    protected function resolveTradeRange(TradeDataCollection $trades): array
    {
        $availableFrom = null;
        $availableTo = null;

        foreach ($trades as $trade) {
            $tradeFrom = CarbonImmutable::instance($trade->entryDate ?? $trade->date);
            $tradeTo = CarbonImmutable::instance($trade->exitDate ?? $trade->date);

            if ($availableFrom === null || $tradeFrom->lt($availableFrom)) {
                $availableFrom = $tradeFrom;
            }

            if ($availableTo === null || $tradeTo->gt($availableTo)) {
                $availableTo = $tradeTo;
            }
        }

        return [$availableFrom, $availableTo];
    }

    protected function resolveAnchorDate(TradeDataCollection $trades, ?CarbonImmutable $requestedTo): ?CarbonImmutable
    {
        [, $availableTo] = $this->resolveTradeRange($trades);

        if ($requestedTo === null) {
            return $availableTo;
        }

        if ($availableTo === null) {
            return $requestedTo;
        }

        return $requestedTo->gt($availableTo) ? $availableTo : $requestedTo;
    }

    protected function usesFullTradeRange(
        ?CarbonImmutable $from,
        ?CarbonImmutable $to,
        ?CarbonImmutable $availableFrom,
        ?CarbonImmutable $availableTo
    ): bool {
        if ($availableFrom === null || $availableTo === null) {
            return $from === null && $to === null;
        }

        $effectiveFrom = $from ?? $availableFrom;
        $effectiveTo = $to ?? $availableTo;

        return $effectiveFrom->lte($availableFrom) && $effectiveTo->gte($availableTo);
    }

    protected function calculateRollingProfit(
        TradeDataCollection $allTrades,
        AnalysisConfig $config,
        ?CarbonImmutable $globalFrom,
        ?CarbonImmutable $anchorDate,
        int $months
    ): float {
        if ($anchorDate === null || $months <= 0) {
            return 0.0;
        }

        $windowStart = $anchorDate->subMonthsNoOverflow($months)->startOfDay();

        if ($globalFrom && $globalFrom->gt($windowStart)) {
            $windowStart = $globalFrom;
        }

        $windowTrades = $this->filterTradesByDateRange($allTrades, $windowStart, $anchorDate);

        if ($windowTrades->isEmpty()) {
            return 0.0;
        }

        $profit = 0.0;
        foreach ($windowTrades as $trade) {
            $profit += $config->calculateNetProfitLoss($trade->profitLossPercent);
        }

        return $profit;
    }

    protected function calculateProfitFactor(TradeDataCollection $trades, AnalysisConfig $config): ?float
    {
        $profitBreakdown = $this->calculateProfitBreakdown($trades, $config);
        $grossProfit = $profitBreakdown['gross_profit'];
        $grossLoss = $profitBreakdown['gross_loss'];

        if ($grossLoss <= 0.0) {
            return $grossProfit > 0.0 ? null : 0.0;
        }

        return $grossProfit / $grossLoss;
    }

    protected function calculateProfitBreakdown(TradeDataCollection $trades, AnalysisConfig $config): array
    {
        $grossProfit = 0.0;
        $grossLoss = 0.0;

        foreach ($trades as $trade) {
            $netProfitLoss = $config->calculateNetProfitLoss($trade->profitLossPercent);

            if ($netProfitLoss > 0) {
                $grossProfit += $netProfitLoss;
            } elseif ($netProfitLoss < 0) {
                $grossLoss += abs($netProfitLoss);
            }
        }

        return [
            'gross_profit' => $grossProfit,
            'gross_loss' => $grossLoss,
        ];
    }

    protected function resolveStrategyTableProfitFactor(
        Script $script,
        bool $usesFullHistory,
        TradeDataCollection $trades,
        AnalysisConfig $config
    ): ?float {
        if (!$usesFullHistory) {
            return $this->calculateProfitFactor($trades, $config);
        }

        return $this->resolveDefaultPerformanceMetricFloat($script, 'profit_factor')
            ?? $this->calculateProfitFactor($trades, $config);
    }

    protected function calculateCapitalNeededValue(float $orderSize, float $leverage, float $maxDrawdown): float
    {
        return $this->calculateCapitalBase($orderSize, $leverage) + abs($maxDrawdown);
    }

    protected function buildStrategyPerformanceFallbackRow(
        Script $script,
        float $orderSize,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to,
        array $row
    ): array {
        $sampleOrderSize = (float) ($script->order_size ?? 0);
        $sampleOrderSize = $sampleOrderSize > 0 ? $sampleOrderSize : $orderSize;
        $scaleFactor = $sampleOrderSize > 0 ? ($orderSize / $sampleOrderSize) : 1.0;
        $storedReturnPercent = $this->normalizeNullableFloat($script->return_on_initial_capital);
        $storedTotalProfit = $this->normalizeNullableFloat($script->overall_profit);
        $storedMonthlyProfit = $this->normalizeNullableFloat($script->average_profit);
        $storedWinRate = $this->normalizeNullableFloat($script->win_rate);
        $storedProfitFactor = $this->normalizeNullableFloat($script->profit_factor);
        $storedDrawdownPercent = $this->normalizeNullableFloat($script->max_drawdown_percent)
            ?? $this->normalizeNullableFloat($script->max_equity_dd_pct);
        $storedTrades = (int) ($script->total_trades ?? 0);
        $decodedDefaultPerformance = $this->decodeDefaultPerformanceValue($script->default_performance);
        $availableFrom = $script->backtest_start ? CarbonImmutable::parse($script->backtest_start)->startOfDay() : null;
        $availableTo = $script->backtest_end ? CarbonImmutable::parse($script->backtest_end)->endOfDay() : null;

        if ($storedTotalProfit === null) {
            $storedTotalProfit = $this->normalizeNullableFloat($decodedDefaultPerformance['metrics']['total_profit'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['total_profit'] ?? null);
        }

        if ($storedMonthlyProfit === null) {
            $storedMonthlyProfit = $this->normalizeNullableFloat($decodedDefaultPerformance['metrics']['average_profit'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['monthly_profit'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['average_profit'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['monthly_return'] ?? null);
        }

        if ($storedReturnPercent === null) {
            $storedReturnPercent = $this->normalizeNullableFloat($decodedDefaultPerformance['metrics']['return_on_initial_capital'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['return_on_initial_capital'] ?? null);
        }

        if ($storedWinRate === null) {
            $storedWinRate = $this->normalizeNullableFloat($decodedDefaultPerformance['metrics']['win_rate'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['win_rate'] ?? null);
        }

        if ($storedProfitFactor === null) {
            $storedProfitFactor = $this->normalizeNullableFloat($decodedDefaultPerformance['metrics']['profit_factor'] ?? null)
                ?? $this->normalizeNullableFloat($decodedDefaultPerformance['profit_factor'] ?? null);
        }

        if ($storedTrades <= 0) {
            $storedTrades = (int) ($decodedDefaultPerformance['metrics']['total_trades'] ?? 0);
        }

        if ($storedTotalProfit === null && $storedReturnPercent !== null) {
            $storedTotalProfit = $sampleOrderSize > 0
                ? ($sampleOrderSize * ($storedReturnPercent / 100.0))
                : 0.0;
        }

        if ($storedMonthlyProfit === null && $storedTotalProfit !== null) {
            $storedMonthlyProfit = $storedTotalProfit / 12.0;
        }

        if (
            $storedTotalProfit === null
            && $storedMonthlyProfit === null
            && $storedWinRate === null
            && $storedProfitFactor === null
            && $storedTrades <= 0
        ) {
            $row['status'] = 'unavailable';
            $row['message'] = 'No uploaded backtest file or saved performance summary is available for this strategy.';
            return $row;
        }

        $scaledTotalProfit = $storedTotalProfit !== null ? $storedTotalProfit * $scaleFactor : 0.0;
        $scaledMonthlyProfit = $storedMonthlyProfit !== null ? $storedMonthlyProfit * $scaleFactor : 0.0;
        $absoluteDrawdown = $storedDrawdownPercent !== null
            ? $orderSize * ($storedDrawdownPercent / 100.0)
            : 0.0;
        $estimatedBacktestMonths = $this->estimateFallbackBacktestMonths(
            $availableFrom,
            $availableTo,
            $storedTotalProfit,
            $storedMonthlyProfit
        );
        $selectedRange = $this->resolveFallbackSelectedRange($from, $to, $availableFrom, $availableTo);
        $selectedMonths = $selectedRange['months'];

        if (($from || $to) && $selectedRange['is_empty']) {
            $row['status'] = 'fallback';
            $row['message'] = 'No saved summary data falls inside the selected date range for this strategy.';
            $row['capital_needed'] = $this->calculateCapitalNeededValue($orderSize, (float) ($script->leverage ?? 1), $absoluteDrawdown);
            $row['pnl'] = 0.0;
            $row['last_month_pnl'] = 0.0;
            $row['last_2_months_pnl'] = 0.0;
            $row['last_3_months_pnl'] = 0.0;
            $row['monthly_pnl'] = 0.0;
            $row['winning_rate'] = $storedWinRate ?? 0.0;
            $row['profit_factor'] = $storedProfitFactor;
            $row['dd'] = 0.0;
            $row['trades'] = 0;

            return $row;
        }

        if (($from || $to) && $selectedMonths !== null) {
            $effectiveMonths = max($selectedMonths, 1 / 30.4167);
            $cappedMonths = $estimatedBacktestMonths !== null
                ? min($effectiveMonths, $estimatedBacktestMonths)
                : $effectiveMonths;
            $windowRatio = $estimatedBacktestMonths !== null && $estimatedBacktestMonths > 0
                ? min($cappedMonths / $estimatedBacktestMonths, 1.0)
                : null;
            $filteredTotalProfitBase = $storedMonthlyProfit !== null
                ? $storedMonthlyProfit * $cappedMonths
                : (($storedTotalProfit ?? 0.0) * ($windowRatio ?? 1.0));
            $filteredMonthlyProfitBase = $cappedMonths > 0
                ? ($filteredTotalProfitBase / $cappedMonths)
                : 0.0;
            $filteredTrades = $windowRatio !== null
                ? (int) max(0, round($storedTrades * $windowRatio))
                : $storedTrades;
            $filteredDrawdown = $windowRatio !== null
                ? $absoluteDrawdown * $windowRatio
                : $absoluteDrawdown;

            $row['status'] = 'fallback';
            $row['message'] = 'Showing estimated filtered metrics from saved summary data. Upload a backtest file for exact date-range recalculation.';
            $row['capital_needed'] = $this->calculateCapitalNeededValue($orderSize, (float) ($script->leverage ?? 1), $absoluteDrawdown);
            $row['pnl'] = $filteredTotalProfitBase * $scaleFactor;
            $row['last_month_pnl'] = $filteredMonthlyProfitBase * min(1.0, $cappedMonths) * $scaleFactor;
            $row['last_2_months_pnl'] = $filteredMonthlyProfitBase * min(2.0, $cappedMonths) * $scaleFactor;
            $row['last_3_months_pnl'] = $filteredMonthlyProfitBase * min(3.0, $cappedMonths) * $scaleFactor;
            $row['monthly_pnl'] = $filteredMonthlyProfitBase * $scaleFactor;
            $row['winning_rate'] = $storedWinRate ?? 0.0;
            $row['profit_factor'] = $storedProfitFactor;
            $row['dd'] = -abs($filteredDrawdown);
            $row['trades'] = $filteredTrades;

            return $row;
        }

        $row['status'] = 'fallback';
        $row['message'] = 'Showing saved summary metrics. Upload a backtest file to unlock exact date-range recalculation for this strategy.';
        $row['capital_needed'] = $this->calculateCapitalNeededValue($orderSize, (float) ($script->leverage ?? 1), $absoluteDrawdown);
        $row['pnl'] = $scaledTotalProfit;
        $row['last_month_pnl'] = $scaledMonthlyProfit;
        $row['last_2_months_pnl'] = $scaledMonthlyProfit * 2;
        $row['last_3_months_pnl'] = $scaledMonthlyProfit * 3;
        $row['monthly_pnl'] = $scaledMonthlyProfit;
        $row['daily_pnl'] = $scaledMonthlyProfit / 30.4167;
        $row['winning_rate'] = $storedWinRate ?? 0.0;
        $row['profit_factor'] = $storedProfitFactor;
        $row['dd'] = -abs($absoluteDrawdown);
        $row['trades'] = $storedTrades;
        $row['winning_trades'] = (int) round(($storedWinRate ?? 0.0) * $storedTrades / 100);
        $row['losing_trades'] = max(0, $storedTrades - $row['winning_trades']);

        return $row;
    }

    protected function estimateFallbackBacktestMonths(
        ?CarbonImmutable $availableFrom,
        ?CarbonImmutable $availableTo,
        ?float $storedTotalProfit,
        ?float $storedMonthlyProfit
    ): ?float {
        if ($availableFrom && $availableTo && $availableFrom->lte($availableTo)) {
            return max(((int) $availableFrom->diffInDays($availableTo, true) + 1) / 30.4167, 1 / 30.4167);
        }

        if (
            $storedTotalProfit !== null
            && $storedMonthlyProfit !== null
            && abs($storedMonthlyProfit) > 1e-9
        ) {
            return max(abs($storedTotalProfit / $storedMonthlyProfit), 1 / 30.4167);
        }

        return null;
    }

    protected function resolveFallbackSelectedRange(
        ?CarbonImmutable $from,
        ?CarbonImmutable $to,
        ?CarbonImmutable $availableFrom,
        ?CarbonImmutable $availableTo
    ): array {
        $effectiveFrom = $from;
        $effectiveTo = $to;

        if ($availableFrom && ($effectiveFrom === null || $effectiveFrom->lt($availableFrom))) {
            $effectiveFrom = $availableFrom;
        }

        if ($availableTo && ($effectiveTo === null || $effectiveTo->gt($availableTo))) {
            $effectiveTo = $availableTo;
        }

        if ($effectiveFrom && $effectiveTo) {
            if ($effectiveFrom->gt($effectiveTo)) {
                return [
                    'is_empty' => true,
                    'months' => 0.0,
                ];
            }

            return [
                'is_empty' => false,
                'months' => max(((int) $effectiveFrom->diffInDays($effectiveTo, true) + 1) / 30.4167, 1 / 30.4167),
            ];
        }

        return [
            'is_empty' => false,
            'months' => null,
        ];
    }

    protected function resolveDefaultPerformanceMetricFloat(Script $script, string $metric): ?float
    {
        $decodedDefaultPerformance = $this->decodeDefaultPerformanceValue($script->default_performance);

        return $this->normalizeNullableFloat($decodedDefaultPerformance['metrics'][$metric] ?? null)
            ?? $this->normalizeNullableFloat($decodedDefaultPerformance[$metric] ?? null)
            ?? $this->normalizeNullableFloat($script->{$metric} ?? null);
    }

    protected function buildStrategyPerformanceTableSummary(
        array $rows,
        array $plans,
        array $baseSummary,
        ?CarbonImmutable $from = null,
        ?CarbonImmutable $to = null,
        ?int $selectedPlanId = null,
        array $strategyPlanIds = []
    ): array {
        $timeframe = $this->resolveStrategyPerformanceSummaryTimeframe($rows, $from, $to);
        $planComparison = $this->buildStrategyPerformancePlanComparison(
            $rows,
            $plans,
            $timeframe['total_months'],
            $timeframe['total_days'],
            $strategyPlanIds
        );

        $selectedPlanSummary = null;
        if ($selectedPlanId) {
            foreach ($planComparison as $planSummary) {
                if ((int) ($planSummary['id'] ?? 0) === $selectedPlanId) {
                    $selectedPlanSummary = $planSummary;
                    break;
                }
            }
        }

        if (!$selectedPlanSummary && count($planComparison) === 1) {
            $selectedPlanSummary = $planComparison[0];
        }

        $isComparisonMode = !$selectedPlanSummary && count($planComparison) > 1;

        return array_merge($baseSummary, [
            'total_months' => $timeframe['total_months'],
            'total_subscriptions' => $selectedPlanSummary['total_subscriptions'] ?? null,
            'total_subscription_paid' => $selectedPlanSummary['total_subscription_paid'] ?? null,
            'pnl_after_subscription' => $selectedPlanSummary['pnl_after_subscription'] ?? null,
            'comparison_mode' => $isComparisonMode,
            'comparison_message' => $isComparisonMode
                ? 'Multiple plans are included in the current view. Compare their subscription cost impact below.'
                : null,
            'plan_comparison' => $planComparison,
        ]);
    }

    protected function aggregateStrategyPerformanceSummaryRows(array $rows): array
    {
        $dailyPnl = 0.0;
        $monthlyPnl = 0.0;
        $overallTrades = 0;
        $overallDrawdown = 0.0;
        $overallPnl = 0.0;
        $winningTrades = 0;
        $grossProfit = 0.0;
        $grossLoss = 0.0;

        foreach ($rows as $row) {
            if (!is_array($row) || ($row['status'] ?? null) === 'unavailable') {
                continue;
            }

            $dailyPnl += (float) ($row['daily_pnl'] ?? 0.0);
            $monthlyPnl += (float) ($row['monthly_pnl'] ?? 0.0);
            $overallTrades += (int) ($row['trades'] ?? 0);
            $overallDrawdown += (float) ($row['dd'] ?? 0.0);
            $overallPnl += (float) ($row['pnl'] ?? 0.0);
            $winningTrades += (int) ($row['winning_trades'] ?? 0);
            $grossProfit += (float) ($row['gross_profit'] ?? 0.0);
            $grossLoss += (float) ($row['gross_loss'] ?? 0.0);
        }

        return [
            'daily_pnl' => $dailyPnl,
            'monthly_pnl' => $monthlyPnl,
            'overall_trades' => $overallTrades,
            'overall_drawdown' => $overallDrawdown,
            'overall_profit_factor' => $grossLoss > 0.0
                ? ($grossProfit / $grossLoss)
                : ($grossProfit > 0.0 ? null : 0.0),
            'overall_winning_rate' => $overallTrades > 0
                ? (($winningTrades / $overallTrades) * 100)
                : 0.0,
            'overall_pnl' => $overallPnl,
        ];
    }

    protected function resolveStrategyPerformanceSummaryTimeframe(
        array $rows,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to
    ): array {
        $availableStarts = [];
        $availableEnds = [];

        foreach ($rows as $row) {
            if (!is_array($row) || ($row['status'] ?? null) === 'unavailable') {
                continue;
            }

            if (!empty($row['backtest_from_date'])) {
                try {
                    $availableStarts[] = CarbonImmutable::parse($row['backtest_from_date'])->startOfDay();
                } catch (\Throwable $exception) {
                }
            }

            if (!empty($row['backtest_to_date'])) {
                try {
                    $availableEnds[] = CarbonImmutable::parse($row['backtest_to_date'])->endOfDay();
                } catch (\Throwable $exception) {
                }
            }
        }

        $start = $from;
        if (!$start && !empty($availableStarts)) {
            $start = collect($availableStarts)->sort()->first();
        }

        $end = $to;
        if (!$end && !empty($availableEnds)) {
            $end = collect($availableEnds)->sortDesc()->first();
        }

        if (!$start && $end) {
            $start = $end->startOfDay();
        }

        if ($start && !$end) {
            $end = $start->endOfDay();
        }

        if (!$start || !$end || $start->gt($end)) {
            return [
                'start' => $start,
                'end' => $end,
                'total_months' => 0,
                'total_days' => 0,
            ];
        }

        return [
            'start' => $start,
            'end' => $end,
            'total_months' => max(1, (int) $start->startOfMonth()->diffInMonths($end->startOfMonth(), true) + 1),
            'total_days' => max(1, (int) $start->startOfDay()->diffInDays($end->startOfDay(), true) + 1),
        ];
    }

    protected function buildStrategyPerformancePlanComparison(
        array $rows,
        array $plans,
        int $totalMonths,
        int $totalDays,
        array $strategyPlanIds = []
    ): array {
        if (empty($plans)) {
            return [];
        }

        return collect($plans)
            ->filter(fn($plan) => $plan instanceof Plan)
            ->map(function (Plan $plan) use ($rows, $totalMonths, $totalDays, $strategyPlanIds) {
                $planStrategyIds = empty($strategyPlanIds)
                    ? $this->normalizePlanScriptIds($plan->scripts)
                    : collect($strategyPlanIds)
                        ->filter(fn(array $planIds) => in_array((int) $plan->id, $planIds, true))
                        ->keys()
                        ->map(fn($id) => (int) $id)
                        ->all();
                $planRows = array_filter(
                    $rows,
                    function ($row, $strategyId) use ($planStrategyIds) {
                        return in_array((int) $strategyId, $planStrategyIds, true)
                            && is_array($row)
                            && ($row['status'] ?? null) !== 'unavailable';
                    },
                    ARRAY_FILTER_USE_BOTH
                );

                $planSummary = $this->aggregateStrategyPerformanceSummaryRows($planRows);
                $totalSubscriptions = $this->calculateStrategyPerformanceSubscriptionCycles(
                    $plan,
                    $totalMonths,
                    $totalDays
                );
                $price = (float) ($plan->price ?? 0.0);
                $totalSubscriptionPaid = $totalSubscriptions * $price;

                return [
                    'id' => (int) $plan->id,
                    'name' => (string) $plan->name,
                    'interval' => (int) $plan->interval,
                    'interval_label' => ucfirst($plan->interval_label ?? formatInterval((int) $plan->interval)),
                    'price' => $price,
                    'total_months' => $totalMonths,
                    'total_subscriptions' => $totalSubscriptions,
                    'total_subscription_paid' => $totalSubscriptionPaid,
                    'overall_pnl' => (float) ($planSummary['overall_pnl'] ?? 0.0),
                    'pnl_after_subscription' => (float) ($planSummary['overall_pnl'] ?? 0.0) - $totalSubscriptionPaid,
                ];
            })
            ->values()
            ->all();
    }

    protected function calculateStrategyPerformanceSubscriptionCycles(
        Plan $plan,
        int $totalMonths,
        int $totalDays
    ): int {
        if ($plan->isDaily()) {
            return $totalDays > 0 ? $totalDays : 0;
        }

        if ($plan->isYearly()) {
            return $totalMonths > 0 ? (int) ceil($totalMonths / 12) : 0;
        }

        return $totalMonths > 0 ? $totalMonths : 0;
    }

    protected function decodeDefaultPerformanceValue(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (!is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        $trimmed = trim($value, "\" \t\n\r\0\x0B");
        if ($trimmed === '') {
            return [];
        }

        $decoded = json_decode(stripslashes($trimmed), true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        return [];
    }

    protected function normalizeNullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    protected function normalizePlanScriptIds(mixed $scripts): array
    {
        if (!is_array($scripts)) {
            return [];
        }

        return collect($scripts)
            ->map(function ($scriptId) {
                return is_numeric($scriptId) ? (int) $scriptId : null;
            })
            ->filter(fn($scriptId) => $scriptId !== null && $scriptId > 0)
            ->unique()
            ->values()
            ->all();
    }

    protected function emptyPortfolioSummary(float $combinedCapitalBase): array
    {
        return [
            'combined_capital_needed' => $combinedCapitalBase,
            'daily_pnl' => 0.0,
            'monthly_pnl' => 0.0,
            'overall_trades' => 0,
            'overall_drawdown' => 0.0,
            'overall_profit_factor' => 0.0,
            'overall_winning_rate' => 0.0,
            'overall_pnl' => 0.0,
        ];
    }

    protected function createTemporaryScriptUploadFile(Script $script, ?string &$tempPath): UploadedFile
    {
        return $this->scriptUploadFileResolver->createTemporaryUploadFile(
            $script,
            $tempPath,
            'strategy_perf_summary_'
        );
    }
}

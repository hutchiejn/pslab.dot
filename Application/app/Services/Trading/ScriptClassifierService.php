<?php

declare(strict_types=1);

namespace App\Services\Trading;

use App\Models\Script;

/**
 * Dynamic Script Classification Service
 * Generates marketplace metadata from performance metrics
 */
class ScriptClassifierService
{
    /**
     * Classify a script and return all marketplace metadata
     */
    public function classify(Script $script): array
    {
        $metrics = $this->extractMetrics($script);
        return $this->classifyFromMetrics($metrics);
    }

    /**
     * Classify from raw metrics array
     */
    public function classifyFromMetrics(array $metrics): array
    {
        // Normalize inputs
        $winRate = (float)($metrics['win_rate_pct'] ?? 0);
        $profitFactor = (float)($metrics['profit_factor'] ?? 0);
        $totalReturn = (float)($metrics['total_return_pct'] ?? 0);
        $maxDd = (float)($metrics['max_equity_dd_pct'] ?? 0);
        $totalTrades = (int)($metrics['total_trades'] ?? 0);
        $timeframe = strtoupper(trim((string)($metrics['timeframe'] ?? '')));

        $yearsTested = $this->calculateYearsTested(
            $metrics['backtest_start'] ?? null,
            $metrics['backtest_end'] ?? null
        );

        // Check if we have any meaningful data
        $hasData = $totalTrades > 0 || $profitFactor > 0 || $winRate > 0;

        // If no data, return empty classification
        if (!$hasData) {
            return [
                'input_summary' => [
                    'timeframe' => $timeframe,
                    'win_rate_pct' => 0,
                    'profit_factor' => 0,
                    'total_return_pct' => 0,
                    'max_equity_dd_pct' => 0,
                    'total_trades' => 0,
                    'years_tested' => null,
                ],
                'performance_profile' => ['tag' => 'No Data', 'confidence' => 'none'],
                'drawdown_tier' => ['tier' => 'Unknown', 'confidence' => 'none'],
                'badges' => [],
                'marketplace_status' => 'No Performance Data',
                'marketplace_card' => [],
                'pros_cons' => ['pros' => [], 'cons' => []],
                'who_its_for' => [],
                'not_for' => [],
                'marketplace_cta_copy' => '',
                'preset_warning_level' => 'low',
            ];
        }

        // Core classifications
        $performance = $this->classifyPerformance($winRate, $profitFactor, $totalReturn, $totalTrades, $yearsTested);
        $drawdown = $this->classifyDrawdown($maxDd, $profitFactor);
        $badges = $this->generateBadges($timeframe, $winRate, $profitFactor, $totalTrades, $yearsTested, $performance, $drawdown);

        // Marketplace metadata
        $marketplaceStatus = $this->determineMarketplaceStatus($yearsTested, $totalTrades, $profitFactor, $maxDd);
        $marketplaceCard = $this->buildMarketplaceCard($timeframe, $performance, $drawdown, $profitFactor, $winRate, $maxDd, $totalTrades, $yearsTested);
        $prosCons = $this->buildProsCons($winRate, $profitFactor, $maxDd, $totalTrades, $yearsTested, $drawdown, $performance);
        $audienceFit = $this->buildAudienceFit($timeframe, $winRate, $profitFactor, $maxDd, $totalTrades, $yearsTested, $performance, $drawdown, $marketplaceStatus);
        $warningLevel = $this->determineWarningLevel($yearsTested, $winRate, $profitFactor, $maxDd, $drawdown, $performance);
        $ctaCopy = $this->buildCtaCopy($timeframe, $marketplaceStatus, $warningLevel, $performance, $drawdown, $winRate, $yearsTested);

        return [
            'input_summary' => [
                'timeframe' => $timeframe,
                'win_rate_pct' => round($winRate, 2),
                'profit_factor' => round($profitFactor, 3),
                'total_return_pct' => round($totalReturn, 2),
                'max_equity_dd_pct' => round($maxDd, 2),
                'total_trades' => $totalTrades,
                'years_tested' => $yearsTested !== null ? round($yearsTested, 2) : null,
            ],
            'performance_profile' => $performance,
            'drawdown_tier' => $drawdown,
            'badges' => $badges,
            'marketplace_status' => $marketplaceStatus,
            'marketplace_card' => $marketplaceCard,
            'pros_cons' => $prosCons,
            'who_its_for' => $audienceFit['who_its_for'],
            'not_for' => $audienceFit['not_for'],
            'marketplace_cta_copy' => $ctaCopy,
            'preset_warning_level' => $warningLevel,
        ];
    }

    private function extractMetrics(Script $script): array
    {
        return [
            'win_rate_pct' => $script->win_rate_pct ?? 0,
            'profit_factor' => $script->profit_factor ?? 0,
            'total_return_pct' => $script->total_return_pct ?? 0,
            'max_equity_dd_pct' => $script->max_equity_dd_pct ?? 0,
            'total_trades' => $script->total_trades ?? 0,
            'backtest_start' => $script->backtest_start,
            'backtest_end' => $script->backtest_end,
            'timeframe' => $script->timeframe ?? '',
        ];
    }

    private function calculateYearsTested(?string $start, ?string $end): ?float
    {
        if (empty($start) || empty($end)) {
            return null;
        }

        try {
            $startDate = new \DateTime($start);
            $endDate = new \DateTime($end);
            $days = max(1, (int)$startDate->diff($endDate)->days);
            return $days / 365.25;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function classifyPerformance(float $winRate, float $profitFactor, float $totalReturn, int $totalTrades, ?float $yearsTested): array
    {
        $notes = [];
        $confidence = 'medium';

        $hasEnoughTrades = $totalTrades >= 30;
        $isShortSample = ($yearsTested !== null && $yearsTested < 2.0);
        $isLongRunWindow = ($yearsTested !== null && $yearsTested >= 2.0);

        $isVeryLowWin = $winRate < 35;
        $isLowWin = $winRate < 50;
        $isHighWin = $winRate >= 60;

        $isVeryHighPf = $profitFactor >= 4.0;
        $isStrongPf = $profitFactor >= 2.0;
        $isGoodPf = $profitFactor >= 1.8;
        $isProfitable = $profitFactor > 1.0 && $totalReturn > 0;

        $strongGrowth = $isProfitable && $isStrongPf && ($totalReturn >= 100);

        if ($isLongRunWindow && $strongGrowth) {
            $growthNote = 'Strong long-run equity growth';
        } elseif ($strongGrowth) {
            $growthNote = 'Strong sample-period growth';
        } elseif ($isProfitable && $isLongRunWindow) {
            $growthNote = 'Positive long-run growth';
        } elseif ($isProfitable) {
            $growthNote = 'Positive sample-period growth';
        } else {
            $growthNote = 'Unproven growth profile';
        }

        if ($isVeryLowWin) {
            $notes[] = 'Very low win rate';
        } elseif ($isLowWin) {
            $notes[] = 'Lower win rate';
        } elseif ($isHighWin) {
            $notes[] = 'Higher win rate';
        } else {
            $notes[] = 'Balanced win rate';
        }

        if ($isVeryHighPf) {
            $notes[] = 'Very high profit factor';
        } elseif ($isStrongPf) {
            $notes[] = 'Strong profit factor';
        } elseif ($profitFactor > 1) {
            $notes[] = 'Positive edge (PF > 1)';
        } else {
            $notes[] = 'Weak / negative edge (PF <= 1)';
        }

        $notes[] = $growthNote;

        if ($isShortSample) {
            $notes[] = 'Needs longer regime validation';
        }

        // Main tag logic (IMPORTANT ORDER FIX APPLIED)
        // Check asymmetric profiles first (low win rate with strong PF)
        if ($isVeryLowWin && $isStrongPf && $isProfitable && $hasEnoughTrades) {
            // Win rate < 35% AND PF >= 2.0
            $tag = 'Asymmetric Return Profile';
            $style = 'Trend-capture / runner profile';
            $confidence = 'high';
        } elseif ($isLowWin && $isVeryHighPf && $isProfitable && $hasEnoughTrades) {
            // Win rate < 50% AND PF >= 4.0 (very high PF compensates for low-ish win rate)
            $tag = 'Asymmetric Return Profile';
            $style = 'Trend-capture / runner profile';
            $confidence = 'high';
        } elseif ($isVeryLowWin && $isGoodPf && $isProfitable && $hasEnoughTrades) {
            // Win rate < 35% AND PF >= 1.8 (but < 2.0)
            $tag = 'Asymmetric Positive Expectancy Profile';
            $style = 'Low win-rate / high payoff profile';
            $confidence = 'high';
        } elseif ($isHighWin && $isStrongPf && $isProfitable) {
            $tag = 'High Win-Rate Efficient Profile';
            $style = 'Consistency-oriented';
            $confidence = $hasEnoughTrades ? 'high' : 'medium';
        } elseif ($winRate >= 35 && $winRate < 60 && $isStrongPf && $isProfitable) {
            $tag = 'Balanced Positive Expectancy Profile';
            $style = 'Mixed win-rate / payoff profile';
            $confidence = $hasEnoughTrades ? 'high' : 'medium';
        } elseif ($isProfitable) {
            $tag = 'Emerging Positive Edge Profile';
            $style = 'Needs more validation';
            $confidence = $hasEnoughTrades ? 'medium' : 'low';
        } else {
            $tag = 'Weak / Unstable Performance Profile';
            $style = 'Not marketplace-ready';
            $confidence = $hasEnoughTrades ? 'medium' : 'low';
        }

        // Cap confidence if sample window is short (< 2 years)
        if ($isShortSample) {
            $confidence = $this->capConfidence($confidence, 'medium-high');
        }

        return [
            'tag' => $tag,
            'style' => $style,
            'confidence' => $confidence,
            'notes' => $notes,
            'metrics_used' => [
                'win_rate_pct' => round($winRate, 2),
                'profit_factor' => round($profitFactor, 3),
                'total_return_pct' => round($totalReturn, 2),
                'total_trades' => $totalTrades,
                'years_tested' => $yearsTested !== null ? round($yearsTested, 2) : null,
            ],
        ];
    }

    private function classifyDrawdown(float $maxDd, float $profitFactor): array
    {
        if ($maxDd <= 10) {
            $tag = 'Low Drawdown';
            $riskLabel = 'Conservative';
            $isConservative = true;
        } elseif ($maxDd <= 20) {
            $tag = 'Moderate Drawdown';
            $riskLabel = 'Balanced';
            $isConservative = false;
        } elseif ($maxDd <= 30) {
            $tag = 'Moderate-to-High Drawdown';
            $riskLabel = 'Balanced-Aggressive';
            $isConservative = false;
        } elseif ($maxDd <= 40) {
            $tag = 'High Drawdown';
            $riskLabel = 'Aggressive';
            $isConservative = false;
        } else {
            $tag = 'Very High Drawdown';
            $riskLabel = 'High Aggression / Speculative';
            $isConservative = false;
        }

        $notes = [sprintf('Max equity DD: %.2f%%', $maxDd)];
        if (!$isConservative) {
            $notes[] = 'Not conservative';
        }
        if ($profitFactor >= 4) {
            $notes[] = 'High PF may justify this DD for trend-following users';
        }

        return [
            'tag' => $tag,
            'risk_label' => $riskLabel,
            'is_conservative' => $isConservative,
            'notes' => $notes,
            'metrics_used' => [
                'max_equity_dd_pct' => round($maxDd, 2),
                'profit_factor' => round($profitFactor, 3),
            ],
        ];
    }

    private function generateBadges(string $timeframe, float $winRate, float $profitFactor, int $totalTrades, ?float $yearsTested, array $performance, array $drawdown): array
    {
        $badges = [];

        $badges[] = $performance['tag'] ?? null;
        $badges[] = $drawdown['tag'] ?? null;
        $badges[] = $this->getTimeframeBadge($timeframe);
        $badges[] = $this->getFrequencyBadge($totalTrades, $yearsTested);

        if ($winRate < 35) {
            $badges[] = 'Low Win Rate';
        } elseif ($winRate >= 60) {
            $badges[] = 'High Win Rate';
        }

        if ($profitFactor >= 4) {
            $badges[] = 'PF-Strong';
        } elseif ($profitFactor >= 2) {
            $badges[] = 'PF-Good';
        } elseif ($profitFactor > 1) {
            $badges[] = 'PF-Positive';
        }

        if ($yearsTested !== null && $yearsTested >= 3) {
            $badges[] = 'Long Backtest Window';
        } elseif ($yearsTested !== null && $yearsTested < 2) {
            $badges[] = 'Needs Longer Validation';
        }

        return array_values(array_filter($badges));
    }

    private function getTimeframeBadge(string $timeframe): ?string
    {
        if ($timeframe === '') {
            return null;
        }

        $tf = strtoupper(trim($timeframe));
        $intraday = ['1', '3', '5', '15', '30', '45', '1M', '3M', '5M', '15M', '30M', '45M', '1H', '2H', '3H', '4H', '6H', '8H', '12H'];
        $daily = ['D', '1D'];
        $weekly = ['W', '1W'];
        $monthly = ['MO', '1MO', 'MTH', '1MONTH'];

        if (in_array($tf, $intraday, true)) {
            return "{$tf} Intraday";
        }
        if (in_array($tf, $daily, true)) {
            return 'Daily Swing / Position';
        }
        if (in_array($tf, $weekly, true)) {
            return 'Weekly Position';
        }
        if (in_array($tf, $monthly, true)) {
            return 'Monthly Position';
        }

        return $tf;
    }

    private function getFrequencyBadge(int $totalTrades, ?float $yearsTested): ?string
    {
        if ($totalTrades <= 0 || $yearsTested === null || $yearsTested <= 0) {
            return null;
        }

        $tradesPerYear = $totalTrades / $yearsTested;

        if ($tradesPerYear < 20) {
            return 'Low Frequency';
        } elseif ($tradesPerYear < 80) {
            return 'Medium Frequency';
        }

        return 'High Frequency';
    }

    private function buildMarketplaceCard(string $timeframe, array $performance, array $drawdown, float $profitFactor, float $winRate, float $maxDd, int $totalTrades, ?float $yearsTested): array
    {
        $category = $this->buildCategory($timeframe, $performance['tag']);
        $profile = preg_replace('/\s*Profile$/i', '', trim($performance['tag'])) ?: trim($performance['tag']);
        $validation = $this->formatValidationLabel($yearsTested);

        return [
            'category' => $category,
            'profile' => $profile,
            'pf' => round($profitFactor, 2),
            'win_rate_pct' => round($winRate, 2),
            'max_dd_pct' => round($maxDd, 2),
            'trades' => $totalTrades,
            'validation' => $validation,
            'risk_label' => $drawdown['risk_label'],
            'drawdown_tag' => $drawdown['tag'],
        ];
    }

    private function buildCategory(string $timeframe, string $performanceTag): string
    {
        $tf = strtoupper(trim($timeframe));
        $tfLabel = $this->normalizeTimeframeLabel($tf);

        $isAsymmetric = stripos($performanceTag, 'Asymmetric') !== false;
        $isHighWin = stripos($performanceTag, 'High Win-Rate') !== false;
        $isBalanced = stripos($performanceTag, 'Balanced') !== false;

        if (str_contains($tfLabel, 'Intraday')) {
            if ($isAsymmetric) {
                return $tfLabel . ' Trend-Capture';
            }
            if ($isHighWin) {
                return $tfLabel . ' Signal Efficiency';
            }
            if ($isBalanced) {
                return $tfLabel . ' Momentum Swing';
            }
            return $tfLabel . ' Momentum / Trend';
        }

        if (str_starts_with($tfLabel, 'Daily')) {
            if ($isAsymmetric) {
                return 'Daily Trend Runner';
            }
            return 'Daily Swing / Position';
        }

        if (str_starts_with($tfLabel, 'Weekly')) {
            return 'Weekly Position Trend';
        }

        if (str_starts_with($tfLabel, 'Monthly')) {
            return 'Monthly Position Trend';
        }

        return $tfLabel . ' Trend/Momentum';
    }

    private function normalizeTimeframeLabel(string $timeframe): string
    {
        $tf = strtoupper(trim($timeframe));

        $intraday = ['1', '3', '5', '15', '30', '45', '1M', '3M', '5M', '15M', '30M', '45M', '1H', '2H', '3H', '4H', '6H', '8H', '12H'];
        $daily = ['D', '1D'];
        $weekly = ['W', '1W'];
        $monthly = ['MO', '1MO', 'MTH', '1MONTH'];

        if (in_array($tf, $intraday, true)) {
            return $tf . ' Intraday';
        }
        if (in_array($tf, $daily, true)) {
            return 'Daily';
        }
        if (in_array($tf, $weekly, true)) {
            return 'Weekly';
        }
        if (in_array($tf, $monthly, true)) {
            return 'Monthly';
        }

        return $tf !== '' ? $tf : 'Unknown TF';
    }

    private function formatValidationLabel(?float $yearsTested): string
    {
        if ($yearsTested === null) {
            return 'N/A';
        }

        $years = number_format($yearsTested, 2);

        if ($yearsTested < 2) {
            return "{$years} years (Needs Longer Validation)";
        }

        if ($yearsTested >= 3) {
            return "{$years} years (Long Backtest Window)";
        }

        return "{$years} years (Developing Validation)";
    }

    private function buildProsCons(float $winRate, float $profitFactor, float $maxDd, int $totalTrades, ?float $yearsTested, array $drawdown, array $performance): array
    {
        $pros = [];
        $cons = [];

        // Pros
        if ($profitFactor >= 4) {
            $pros[] = 'Very strong profit factor';
        } elseif ($profitFactor >= 2) {
            $pros[] = 'Strong profit factor';
        } elseif ($profitFactor > 1) {
            $pros[] = 'Positive expectancy (PF > 1)';
        }

        if ($winRate < 35 && $profitFactor >= 1.8) {
            $pros[] = 'Large payoff potential per winning trade';
        }

        if ($totalTrades >= 300) {
            $pros[] = 'High trade sample count (' . number_format($totalTrades) . ')';
        } elseif ($totalTrades >= 100) {
            $pros[] = 'Decent trade sample count (' . number_format($totalTrades) . ')';
        }

        if (stripos($drawdown['risk_label'], 'Aggressive') !== false) {
            $pros[] = 'Clear profile for aggressive traders';
        } elseif (stripos($drawdown['risk_label'], 'Balanced') !== false) {
            $pros[] = 'Balanced risk profile for active traders';
        }

        if ($yearsTested !== null && $yearsTested >= 3) {
            $pros[] = 'Longer validation window';
        }

        // Cons
        if ($winRate < 35) {
            $cons[] = 'Low win rate (can trigger losing streaks)';
        } elseif ($winRate < 50) {
            $cons[] = 'Sub-50% win rate may feel psychologically difficult';
        }

        if ($maxDd > 20 && $maxDd <= 30) {
            $cons[] = 'Moderate-to-high drawdown';
        } elseif ($maxDd > 30) {
            $cons[] = 'High drawdown risk';
        }

        if ($yearsTested !== null && $yearsTested < 2) {
            $cons[] = 'Shorter validation window (' . number_format($yearsTested, 2) . ' years)';
        }

        if ($winRate < 50 || stripos($performance['tag'], 'Asymmetric') !== false || stripos($drawdown['risk_label'], 'Aggressive') !== false) {
            $cons[] = 'Requires discipline and risk control';
        }

        return [
            'pros' => array_slice(array_values(array_unique($pros)), 0, 4),
            'cons' => array_slice(array_values(array_unique($cons)), 0, 4),
        ];
    }

    private function buildAudienceFit(string $timeframe, float $winRate, float $profitFactor, float $maxDd, int $totalTrades, ?float $yearsTested, array $performance, array $drawdown, string $marketplaceStatus): array
    {
        $who = [];
        $not = [];

        $tfLabel = $this->normalizeTimeframeLabel($timeframe);
        $isIntraday = str_contains($tfLabel, 'Intraday');
        $isAsymmetric = stripos($performance['tag'], 'Asymmetric') !== false;
        $isAggressive = stripos($drawdown['risk_label'], 'Aggressive') !== false;
        $isShortValidation = ($yearsTested !== null && $yearsTested < 2);

        $tfDisplay = strtoupper(trim($timeframe));
        if ($tfDisplay === '') {
            $tfDisplay = 'the selected timeframe';
        }

        // Who it's for
        if ($isIntraday) {
            $who[] = "Intraday traders who can follow {$tfDisplay} monitoring/execution workflows";
        } else {
            $who[] = "Swing/position traders who prefer {$tfDisplay} decision cycles";
        }

        if ($isAsymmetric || $winRate < 40) {
            $who[] = 'Traders comfortable with lower win rates and larger payoff winners';
        }

        if ($isAggressive || $maxDd > 20) {
            $who[] = 'Risk-aware traders comfortable with moderate-to-high drawdowns';
        } else {
            $who[] = 'Traders seeking a more balanced risk profile';
        }

        if ($totalTrades >= 100) {
            $who[] = 'Rule-based traders who value a larger trade sample';
        }

        if ($marketplaceStatus === 'Promising' || $isShortValidation) {
            $who[] = 'Users evaluating promising presets while ongoing validation continues';
        } elseif ($marketplaceStatus === 'Verified Core') {
            $who[] = 'Users looking for more mature core presets';
        }

        // Not for
        if ($winRate < 50) {
            $not[] = 'Users who only prefer high win-rate strategies';
        }

        if ($isAggressive || $maxDd > 20) {
            $not[] = 'Conservative capital-preservation traders';
        }

        if ($isShortValidation) {
            $not[] = 'Users who require long multi-year validation before using a preset';
        }

        if ($isIntraday) {
            $not[] = 'Traders who cannot monitor intraday signals or execution windows';
        }

        if ($winRate < 35 || $isAsymmetric) {
            $not[] = 'Users uncomfortable with losing streaks and strict execution discipline';
        }

        return [
            'who_its_for' => array_slice(array_values(array_unique($who)), 0, 5),
            'not_for' => array_slice(array_values(array_unique($not)), 0, 5),
        ];
    }

    private function determineMarketplaceStatus(?float $yearsTested, int $totalTrades, float $profitFactor, float $maxDd): string
    {
        $years = $yearsTested ?? 0.0;

        if ($years >= 3 && $totalTrades >= 100 && $profitFactor >= 1.5 && $maxDd <= 35) {
            return 'Verified Core';
        }

        if ($profitFactor > 1 && $totalTrades >= 50) {
            return 'Promising';
        }

        return 'Experimental';
    }

    private function determineWarningLevel(?float $yearsTested, float $winRate, float $profitFactor, float $maxDd, array $drawdown, array $performance): string
    {
        if ($profitFactor <= 1.0) {
            return 'high';
        }

        if ($maxDd > 35) {
            return 'high';
        }

        if ($yearsTested !== null && $yearsTested < 1.0 && $maxDd > 20) {
            return 'high';
        }

        $score = 0;

        if ($yearsTested === null) {
            $score += 2;
        } elseif ($yearsTested < 2) {
            $score += 2;
        } elseif ($yearsTested < 3) {
            $score += 1;
        }

        if ($maxDd > 30) {
            $score += 2;
        } elseif ($maxDd > 20) {
            $score += 1;
        }

        if ($winRate < 35) {
            $score += 1;
        }

        if (stripos($performance['tag'], 'Asymmetric') !== false) {
            $score += 1;
        }

        if (stripos($drawdown['risk_label'], 'Aggressive') !== false) {
            $score += 1;
        }

        if ($profitFactor >= 2.0) {
            $score -= 1;
        }
        if ($profitFactor >= 4.0) {
            $score -= 1;
        }

        if ($score >= 4) {
            return 'high';
        }

        if ($score >= 2) {
            return 'medium';
        }

        return 'low';
    }

    private function buildCtaCopy(string $timeframe, string $marketplaceStatus, string $warningLevel, array $performance, array $drawdown, float $winRate, ?float $yearsTested): string
    {
        $tfLabel = $this->normalizeTimeframeLabel($timeframe);
        $isIntraday = str_contains($tfLabel, 'Intraday');
        $isAsymmetric = stripos($performance['tag'], 'Asymmetric') !== false;
        $isAggressive = stripos($drawdown['risk_label'], 'Aggressive') !== false;
        $isShortValidation = ($yearsTested !== null && $yearsTested < 2);

        $statusLead = match ($marketplaceStatus) {
            'Verified Core' => 'Verified core preset',
            'Promising' => 'Promising preset',
            default => 'Experimental preset',
        };

        $stylePhrase = 'for rule-based traders';
        if ($isAsymmetric && $isAggressive) {
            $stylePhrase = 'for aggressive traders who accept lower win rates and target larger payoff moves';
        } elseif ($isAsymmetric) {
            $stylePhrase = 'for traders who accept lower win rates in exchange for larger payoff potential';
        } elseif ($isAggressive) {
            $stylePhrase = 'for active traders comfortable with higher volatility and drawdown swings';
        }

        $tfPhrase = $isIntraday
            ? 'Best used with disciplined intraday execution and risk sizing.'
            : 'Best used with patient swing/position execution and consistent risk sizing.';

        $validationPhrase = '';
        if ($isShortValidation) {
            $validationPhrase = ' Use with ongoing validation and conservative sizing while the sample window matures.';
        } elseif ($warningLevel === 'low') {
            $validationPhrase = ' Suitable as a lower-warning preset within a diversified preset mix.';
        }

        $psychPhrase = '';
        if ($winRate < 35) {
            $psychPhrase = ' Expect losing streaks; execution discipline matters.';
        } elseif ($winRate < 50) {
            $psychPhrase = ' Expect uneven win/loss sequences; follow the rules consistently.';
        }

        return trim($statusLead . ' ' . $stylePhrase . '. ' . $tfPhrase . $validationPhrase . $psychPhrase);
    }

    private function capConfidence(string $current, string $ceiling): string
    {
        $rank = [
            'low' => 1,
            'medium' => 2,
            'medium-high' => 3,
            'high' => 4,
        ];

        $currentRank = $rank[$current] ?? 2;
        $ceilingRank = $rank[$ceiling] ?? 3;

        $finalRank = min($currentRank, $ceilingRank);

        $reverse = array_flip($rank);
        return $reverse[$finalRank] ?? 'medium';
    }
}

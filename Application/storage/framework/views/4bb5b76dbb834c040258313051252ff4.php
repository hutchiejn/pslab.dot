<?php
    $subscriptionDisplay = $accountSubscriptionDisplay ?? [];
    $subscriptionState = $subscriptionDisplay['state'] ?? 'no-plan';
    $planName = $subscriptionDisplay['plan_name'] ?? 'No active plan';
    $statusLabel = $subscriptionDisplay['badge_label'] ?? 'Action needed';
    $statusClass = $subscriptionDisplay['badge_class'] ?? 'badge-soft badge-warn';
    $statusCardClass = $subscriptionDisplay['card_class'] ?? 'acx-stat-card-warn';
    $billingDateLabel = $subscriptionDisplay['date_label'] ?? 'Next billing date';
    $billingDate = !empty($subscriptionDisplay['date']) ? dateFormat($subscriptionDisplay['date']) : 'Not available';
    $billingIsReady = ($subscriptionDisplay['date_status'] ?? null) === 'complete';
    $billingBadgeClass = $billingIsReady ? 'badge-soft badge-ok' : 'badge-soft badge-warn';
    $subscriptionReason = $subscriptionDisplay['reason'] ?? null;
    $billingBadgeLabel = match ($subscriptionReason) {
        'trial_cancel_scheduled' => 'Scheduled',
        'trial_ended' => 'Ended',
        default => $billingIsReady ? 'Scheduled' : 'Not scheduled',
    };
    $billingCardClass = $billingIsReady ? 'acx-stat-card-ok' : 'acx-stat-card-warn';
    $hasTrialEndNotice = in_array($subscriptionReason, ['trial_cancel_scheduled', 'trial_ended'], true);
    $subscriptionCopy = $hasTrialEndNotice ? $subscriptionDisplay['description'] : match ($subscriptionState) {
        'active' => 'Your subscription is active and your plan benefits are available.',
        'cancel-scheduled' => 'Your plan remains active until the current billing period ends.',
        'action-required' => 'Complete the required billing step to keep your subscription active.',
        'overdue' => 'Update your billing details before the grace period ends.',
        'expired' => 'Restore billing to reactivate your subscription benefits.',
        default => 'Choose a plan to activate subscription benefits for your account.',
    };
?>

    <?php
        $overallBotPnl = (float) ($botDashboardMetric?->cumulative_pnl ?? 0);
        $overallBotTrades = (int) ($botDashboardMetric?->total_trades ?? 0);
        $overallBotWins = (int) ($botDashboardMetric?->total_wins ?? 0);
        $overallBotLosses = (int) ($botDashboardMetric?->total_losses ?? 0);
        $overallBotWinRate = is_null($botDashboardMetric?->win_rate)
            ? null
            : (float) $botDashboardMetric->win_rate;
        $overallBotCount = (int) ($botDashboardMetric?->total_bots ?? 0);
        $overallActiveBotCount = (int) ($botDashboardMetric?->active_bots ?? 0);
        $overallPausedBotCount = max(0, $overallBotCount - $overallActiveBotCount);
        $overallBotPnlTone = $overallBotPnl > 0
            ? 'acx-stat-card-ok'
            : ($overallBotPnl < 0 ? 'acx-stat-card-danger' : 'acx-stat-card-accent');
        $overallBotPnlValueClass = $overallBotPnl > 0
            ? 'text-success'
            : ($overallBotPnl < 0 ? 'text-danger' : '');
        $overallBotWinRateTone = is_null($overallBotWinRate)
            ? 'acx-stat-card-accent'
            : ($overallBotWinRate < 30
                ? 'acx-stat-card-danger'
                : ($overallBotWinRate < 50 ? 'acx-stat-card-warn' : 'acx-stat-card-ok'));
        $overallBotWinRateValueClass = is_null($overallBotWinRate)
            ? ''
            : ($overallBotWinRate < 30
                ? 'text-danger'
                : ($overallBotWinRate < 50 ? 'text-warning' : 'text-success'));
        $botChartData = $botDashboardMetric?->chart_data ?? [
            'equity_curve' => [],
            'monthly_pnl' => [],
            'bot_contributions' => [],
            'equity_days' => 90,
            'months' => 12,
        ];
        $botChartPayload = base64_encode(json_encode($botChartData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $dashboardHistorySummary = $botChartData['summary'] ?? [];
        $pairAllocation = $tradingWorkspace['allocation'] ?? [];
        $pairAllocationPayload = base64_encode(json_encode($pairAllocation['pair_allocations'] ?? [], JSON_UNESCAPED_UNICODE));
    ?>
<div class="acx-dashboard acx-trading-dashboard mb-4">
    <header class="acx-dashboard-header">
        <div class="acx-trading-toolbar"><span class="acx-panel-kicker">Trading / Overview</span><h3>Your trading overview</h3><span class="acx-header-sync"><?php if($dashboardMetricReadOnly ?? false): ?>Current recorded data <?php elseif($botDashboardMetric?->calculated_at): ?>Cached <?php echo e($botDashboardMetric->calculated_at->diffForHumans()); ?> <?php else: ?> Awaiting first refresh <?php endif; ?></span></div>
        <div class="acx-header-account">
            <div class="acx-trading-toolbar-actions">
                <a href="<?php echo e(route('user.settings.subscription')); ?>" class="btn btn-light btn-md">Manage Subscription</a>
                <?php if($exchangeAccessAllowed ?? true): ?><a href="<?php echo e(route('user.exchange-accounts.index')); ?>" class="btn btn-light btn-md"><i class="fas fa-key me-2" aria-hidden="true"></i>Connect Exchange</a><?php endif; ?>
                <?php if(!app(\App\Services\Impersonation\ImpersonationService::class)->isImpersonating(request())): ?><a href="<?php echo e(route('user.bots.create')); ?>" class="btn btn-primary btn-md"><i class="fas fa-plus me-2" aria-hidden="true"></i>Create Bot</a><?php endif; ?>
            </div>
        </div>
    </header>
    <section id="dashboardSubscriptionDetails" class="acx-subscription-section acx-subscription-panel" aria-label="Subscription overview">
        <div class="acx-subscription-grid">
            <article class="acx-subscription-item <?php echo e($statusCardClass); ?>">
                <div class="acx-stat-head">
                    <span class="acx-panel-kicker">Subscription status</span>
                    <span class="<?php echo e($statusClass); ?>"><?php echo e($statusLabel); ?></span>
                </div>
                <div class="acx-stat-value"><?php echo e($subscriptionDisplay['headline'] ?? $statusLabel); ?></div>
                <p class="acx-stat-copy"><?php echo e($subscriptionCopy); ?></p>
            </article>

            <article class="acx-subscription-item <?php echo e($statusCardClass); ?>">
                <div class="acx-stat-head">
                    <span class="acx-panel-kicker">Current plan</span>
                    <span class="<?php echo e($statusClass); ?>"><?php echo e($statusLabel); ?></span>
                </div>
                <div class="acx-stat-value"><?php echo e($planName); ?></div>
                <p class="acx-stat-copy">Manage plan changes from My Subscription or Billing Center.</p>
            </article>

            <article class="acx-subscription-item <?php echo e($billingCardClass); ?>">
                <div class="acx-stat-head">
                    <span class="acx-panel-kicker"><?php echo e($billingDateLabel); ?></span>
                    <span class="<?php echo e($billingBadgeClass); ?>"><?php echo e($billingBadgeLabel); ?></span>
                </div>
                <div class="acx-stat-value"><?php echo e($billingDate); ?></div>
                <p class="acx-stat-copy"><?php echo e($hasTrialEndNotice ? $subscriptionDisplay['date_description'] : 'Keep your billing details current so the subscription stays uninterrupted.'); ?></p>
            </article>
        </div>
    </section>
    <section class="acx-performance-section" aria-label="Overall bot performance">
        <div class="acx-trading-metrics bot-ui">
            <div class="col">
                <article class="bot-metric <?php echo e($overallBotPnlTone); ?> h-100">
                    <div class="acx-stat-head">
                        <span class="acx-panel-kicker">Overall P&amp;L</span>
                    </div>
                    <div class="acx-stat-value <?php echo e($overallBotPnlValueClass); ?>">
                        <?php echo e($overallBotPnl > 0 ? '+' : ''); ?><?php echo e(number_format($overallBotPnl, 2)); ?> <small>USDT</small>
                    </div>
                    <p class="acx-stat-copy mb-0">Closed-trade net P&amp;L across all bots.</p>
                </article>
            </div>

            <div class="col">
                <article class="bot-metric <?php echo e($overallBotWinRateTone); ?> h-100">
                    <div class="acx-stat-head">
                        <span class="acx-panel-kicker">Win Rate / Closed Trades</span>
                        <span class="acx-metric-meta"><?php echo e(number_format($overallBotTrades)); ?> trades</span>
                    </div>
                    <div class="acx-stat-value <?php echo e($overallBotWinRateValueClass); ?>">
                        <?php echo e(is_null($overallBotWinRate) ? '--' : number_format($overallBotWinRate, 1) . '%'); ?>

                    </div>
                    <?php if($overallBotTrades > 0): ?><meter class="acx-trading-win-meter" min="0" max="100" value="<?php echo e(max(0, min(100, (float) $overallBotWinRate))); ?>" aria-label="Closed-trade win rate"><?php echo e(number_format((float) $overallBotWinRate, 1)); ?>%</meter><?php endif; ?>
                    <p class="acx-stat-copy acx-metric-outcomes mb-0"><span class="text-success"><?php echo e($overallBotWins); ?> wins</span><span class="text-danger"><?php echo e($overallBotLosses); ?> losses</span><span><?php echo e($overallBotTrades); ?> closed</span></p>
                </article>
            </div>

            <div class="col">
                <article class="bot-metric acx-stat-card-accent h-100">
                    <div class="acx-stat-head">
                        <span class="acx-panel-kicker">Bot Deployments</span>
                        <span class="badge-soft <?php echo e($overallActiveBotCount ? 'badge-ok' : 'badge-warn'); ?>"><?php echo e($overallActiveBotCount); ?> running</span>
                    </div>
                    <div class="acx-stat-value"><?php echo e(number_format($overallActiveBotCount)); ?> <small>active / <?php echo e($overallPausedBotCount); ?> paused</small></div>
                    <p class="acx-stat-copy mb-0">Bots: <?php echo e(number_format($overallBotCount)); ?> total</p>
                    <div class="acx-metric-foot"><span>Allocated Capital</span><strong><?php echo e(number_format((float) ($pairAllocation['capital'] ?? 0), 2)); ?> USDT</strong></div>
                    <?php if($pairAllocation['unavailable'] ?? 0): ?><small class="acx-metric-meta"><?php echo e($pairAllocation['unavailable']); ?> target amounts unavailable</small><?php endif; ?>
                </article>
            </div>

            <div class="col">
                <article class="bot-metric <?php echo e(!empty($dashboardHistorySummary['max_drawdown']) ? 'acx-stat-card-danger' : 'acx-stat-card-accent'); ?> h-100">
                    <div class="acx-stat-head">
                        <span class="acx-panel-kicker">Max Drawdown</span>
                        <span class="acx-metric-meta">1 year</span>
                    </div>
                    <div class="acx-stat-value <?php echo e(!empty($dashboardHistorySummary['max_drawdown']) ? 'text-danger' : ''); ?>"><?php echo e(number_format(-1 * (float) ($dashboardHistorySummary['max_drawdown'] ?? 0), 2)); ?> <small>USDT</small></div>
                    <p class="acx-stat-copy mb-0">Daily realized P&amp;L within the cached year.</p>
                </article>
            </div>
        </div>

        <div
            id="botDashboardCharts"
            class="acx-trading-chart-grid"
            data-chart-payload="<?php echo e($botChartPayload); ?>"
            data-pair-allocation="<?php echo e($pairAllocationPayload); ?>"
            data-total-trades="<?php echo e($overallBotTrades); ?>">
            <div class="acx-equity-panel">
                <article class="card-v border p-3 card-no-hover acx-surface acx-dashboard-chart-card">
                    <div class="d-flex align-items-start justify-content-between gap-3 mb-3 flex-wrap">
                        <div>
                            <span class="acx-panel-kicker">Performance trend</span>
                            <h4 class="acx-dashboard-chart-title mb-1">Cumulative P&amp;L</h4>
                            <p class="acx-dashboard-chart-copy mb-0">Recorded equity curve · last <span data-equity-window>90</span> days. Realized P&amp;L only.</p>
                        </div>
                        <div class="acx-equity-ranges" role="group" aria-label="Equity chart period">
                            <?php $__currentLoopData = [7 => '7D', 30 => '30D', 90 => '90D', 365 => '1Y']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $days => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <button type="button" class="acx-equity-range<?php echo e($days === 90 ? ' is-active' : ''); ?>" data-equity-days="<?php echo e($days); ?>" aria-pressed="<?php echo e($days === 90 ? 'true' : 'false'); ?>"><?php echo e($label); ?></button>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>
                    <div class="acx-dashboard-chart-shell acx-dashboard-chart-shell-primary">
                        <canvas
                            id="botDashboardEquityChart"
                            role="img"
                            aria-label="Cumulative profit and loss for all bots over the last 90 days"></canvas>
                        <div class="acx-dashboard-chart-empty d-none" data-chart-empty="equity">
                            <div class="acx-dashboard-chart-empty-icon">
                                <i class="fa-solid fa-chart-line"></i>
                            </div>
                            <strong class="acx-dashboard-chart-empty-title" data-chart-empty-title>No closed trades yet</strong>
                            <p class="acx-dashboard-chart-empty-copy mb-0" data-chart-empty-copy>This chart will appear after one of your bots closes its first trade.</p>
                        </div>
                    </div>
                    <div class="acx-equity-footer">
                        <div><span>Allocated Capital</span><strong><?php echo e(number_format((float) ($pairAllocation['capital'] ?? 0), 2)); ?> USDT</strong></div>
                        <div><span>Peak Gain · 1Y</span><strong><?php echo e(number_format((float) ($dashboardHistorySummary['profit_at_new_peak_total'] ?? 0), 2)); ?> USDT</strong></div>
                        <div><span>Daily Avg. · Recorded Period</span><strong><?php echo e(number_format((float) ($dashboardHistorySummary['avg_raw_pnl_per_day'] ?? 0), 2)); ?> USDT</strong></div>
                        <div><span>Closed Trades · All Time</span><strong><?php echo e(number_format($overallBotTrades)); ?></strong></div>
                    </div>
                </article>
            </div>

            <div class="acx-trading-sidebar">
                <article class="card-v border p-3 card-no-hover acx-surface acx-dashboard-chart-card">
                    <div class="d-flex align-items-start justify-content-between gap-3 mb-3 flex-wrap">
                        <div>
                            <span class="acx-panel-kicker">Bot contribution</span>
                            <h4 class="acx-dashboard-chart-title mb-1">P&amp;L by Bot</h4>
                            <p class="acx-dashboard-chart-copy mb-0">Top contributors · all time.</p>
                        </div>
                    </div>
                    <div class="acx-dashboard-chart-shell acx-dashboard-chart-shell-contribution">
                        <canvas
                            id="botDashboardContributionChart"
                            role="img"
                            aria-label="Profit and loss contribution by bot"></canvas>
                        <div class="acx-dashboard-chart-empty d-none" data-chart-empty="contribution">
                            <div class="acx-dashboard-chart-empty-icon">
                                <i class="fa-solid fa-ranking-star"></i>
                            </div>
                            <strong class="acx-dashboard-chart-empty-title" data-chart-empty-title>No closed trades yet</strong>
                            <p class="acx-dashboard-chart-empty-copy mb-0" data-chart-empty-copy>Bot contribution will appear after one of your bots closes its first trade.</p>
                        </div>
                    </div>
                </article>
                <article class="card-v border p-3 card-no-hover acx-surface acx-dashboard-chart-card acx-allocation-card">
                    <div class="d-flex justify-content-between gap-2 mb-3"><h4 class="acx-dashboard-chart-title mb-0">Pair Capital Allocation</h4><span class="badge-soft"><?php echo e(count($pairAllocation['pair_allocations'] ?? [])); ?> pairs</span></div>
                    <p class="acx-dashboard-chart-copy">Configured margin / quote spend by bot pair.</p>
                    <?php if(!empty($pairAllocation['pair_allocations']) && ($pairAllocation['capital'] ?? 0) > 0): ?>
                        <div class="acx-allocation-layout">
                            <div class="acx-allocation-canvas"><canvas id="botDashboardAllocationChart" role="img" aria-label="Configured capital allocation by bot pair"></canvas></div>
                            <ul class="acx-allocation-legend">
                                <?php $__currentLoopData = $pairAllocation['pair_allocations']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pair): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <li><span><i class="acx-allocation-dot" aria-hidden="true"></i><?php echo e($pair['symbol']); ?></span><strong><?php echo e(number_format($pair['value'], 2)); ?> USDT <small>(<?php echo e(number_format($pair['value'] / $pairAllocation['capital'] * 100, 1)); ?>%)</small></strong></li>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </ul>
                        </div>
                    <?php else: ?>
                        <p class="acx-dashboard-chart-copy mb-0">No configured capital to display yet. Connect an exchange and configure a bot to see allocation.</p>
                    <?php endif; ?>
                </article>
            </div>

    <?php echo $__env->make('user.gallery.partials.trading-workspace', ['workspace' => $tradingWorkspace ?? []], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <div class="acx-trading-monthly">
                <article class="card-v border p-3 card-no-hover acx-surface acx-dashboard-chart-card h-100">
                    <div class="d-flex align-items-start justify-content-between gap-3 mb-3 flex-wrap">
                        <div>
                            <span class="acx-panel-kicker">Consistency</span>
                            <h4 class="acx-dashboard-chart-title mb-1">Monthly P&amp;L</h4>
                            <p class="acx-dashboard-chart-copy mb-0">Net closed-trade P&amp;L by month for the last <?php echo e($botChartData['months'] ?? 12); ?> months.</p>
                        </div>
                    </div>
                    <div class="acx-dashboard-chart-shell acx-dashboard-chart-shell-secondary">
                        <canvas
                            id="botDashboardMonthlyChart"
                            role="img"
                            aria-label="Monthly profit and loss for all bots over the last 12 months"></canvas>
                        <div class="acx-dashboard-chart-empty d-none" data-chart-empty="monthly">
                            <div class="acx-dashboard-chart-empty-icon">
                                <i class="fa-solid fa-chart-column"></i>
                            </div>
                            <strong class="acx-dashboard-chart-empty-title" data-chart-empty-title>No closed trades yet</strong>
                            <p class="acx-dashboard-chart-empty-copy mb-0" data-chart-empty-copy>This chart will appear after one of your bots closes its first trade.</p>
                        </div>
                    </div>
                </article>
            </div>

        </div>
        <details class="acx-performance-notes"><summary>Overall bot performance · data details</summary><p>Recorded closed-position performance across your bots. Cached every 30 minutes, with a read-only fallback when refreshes are delayed. Allocated capital is configured margin / quote spend for enabled targets.</p></details>
    </section>

</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\gallery\partials\activation-dashboard.blade.php ENDPATH**/ ?>
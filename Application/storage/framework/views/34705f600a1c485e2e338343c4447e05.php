
<?php $__env->startSection('title', 'Marketplace Bot Performance Table - Compare Bot Results by Date Range'); ?>
<?php $__env->startSection('description', 'Compare Public Marketplace bots across a shared date range, recalculate performance using custom order sizes, and review combined capital needed, portfolio PNL, drawdown, win rate, and trade count in one place.'); ?>
<?php $__env->startSection('keywords', 'marketplace bot performance table, trading bot comparison, bot pnl table, combined capital needed calculator, bot drawdown table, trading tools'); ?>

<?php $__env->startPush('head'); ?>
<?php if (isset($component)) { $__componentOriginald5870a7abe89714b8eaa34415f1eda89 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginald5870a7abe89714b8eaa34415f1eda89 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.seo.structured-data','data' => ['type' => 'software','data' => [
    'name' => 'Marketplace Bot Performance Table',
    'description' => 'Compare Public Marketplace bots across a shared date range with per-row order size inputs, recalculated metrics, and a synchronized combined capital-needed summary.',
    'features' => [
        'Shared date range filtering',
        'Per-bot order size inputs',
        'Synchronous combined capital-needed calculation',
        'Rolling one, two, and three month PNL views',
        'Win rate, profit factor, drawdown, and trade count comparison'
    ],
    'rating' => ['value' => '4.8', 'count' => '120']
]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('seo.structured-data'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'software','data' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([
    'name' => 'Marketplace Bot Performance Table',
    'description' => 'Compare Public Marketplace bots across a shared date range with per-row order size inputs, recalculated metrics, and a synchronized combined capital-needed summary.',
    'features' => [
        'Shared date range filtering',
        'Per-bot order size inputs',
        'Synchronous combined capital-needed calculation',
        'Rolling one, two, and three month PNL views',
        'Win rate, profit factor, drawdown, and trade count comparison'
    ],
    'rating' => ['value' => '4.8', 'count' => '120']
])]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginald5870a7abe89714b8eaa34415f1eda89)): ?>
<?php $attributes = $__attributesOriginald5870a7abe89714b8eaa34415f1eda89; ?>
<?php unset($__attributesOriginald5870a7abe89714b8eaa34415f1eda89); ?>
<?php endif; ?>
<?php if (isset($__componentOriginald5870a7abe89714b8eaa34415f1eda89)): ?>
<?php $component = $__componentOriginald5870a7abe89714b8eaa34415f1eda89; ?>
<?php unset($__componentOriginald5870a7abe89714b8eaa34415f1eda89); ?>
<?php endif; ?>
<?php if (isset($component)) { $__componentOriginald5870a7abe89714b8eaa34415f1eda89 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginald5870a7abe89714b8eaa34415f1eda89 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.seo.structured-data','data' => ['type' => 'breadcrumb','data' => [
    ['name' => 'Home', 'url' => route('home')],
    ['name' => 'Tools', 'url' => route('tools')],
    ['name' => 'Marketplace Bot Performance Table', 'url' => route('tools.strategy-performance-table')]
]]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('seo.structured-data'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'breadcrumb','data' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute([
    ['name' => 'Home', 'url' => route('home')],
    ['name' => 'Tools', 'url' => route('tools')],
    ['name' => 'Marketplace Bot Performance Table', 'url' => route('tools.strategy-performance-table')]
])]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginald5870a7abe89714b8eaa34415f1eda89)): ?>
<?php $attributes = $__attributesOriginald5870a7abe89714b8eaa34415f1eda89; ?>
<?php unset($__attributesOriginald5870a7abe89714b8eaa34415f1eda89); ?>
<?php endif; ?>
<?php if (isset($__componentOriginald5870a7abe89714b8eaa34415f1eda89)): ?>
<?php $component = $__componentOriginald5870a7abe89714b8eaa34415f1eda89; ?>
<?php unset($__componentOriginald5870a7abe89714b8eaa34415f1eda89); ?>
<?php endif; ?>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('styles'); ?>
<link rel="stylesheet" href="<?php echo e(asset('assets/landing/css/crypto-tools.css')); ?>">
<?php $__env->stopPush(); ?>

<?php $__env->startSection('content'); ?>
<main id="main-content" class="strategy-performance-tool ct-legacy">
    <section class="ldp-section py-5">
        <div class="container">
            <?php echo $__env->make('tools.partials.breadcrumb', ['current' => 'Marketplace Bot Performance Table'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

            <header class="ct-hero ct-detail-hero">
                <span class="ct-eyebrow">Strategy analysis</span>
                <h1 class="ldp-section-title h2 mb-3">Marketplace Bot Performance Dashboard</h1>
                <p class="ldp-section-sub mb-3">
                    Compare Public Marketplace bot history across one shared date range, apply a global order size when needed, and fine-tune each row with its own <strong>order size</strong> input while the summary tracks synchronized portfolio behavior and combined capital needed.
                </p>
            </header>

            <div class="ldp-glass p-3 p-md-4 mb-4 spt-filter-card ct-legacy-workspace">
                <div class="ct-panel-head"><span class="ct-step" aria-hidden="true">01</span><div><h2>Comparison settings</h2><p>Configure the date range and position sizing for the basket.</p></div></div>
                <p class="ldp-section-sub mb-3">
                    This table lists Public Marketplace bots and uses their Marketplace performance history. Filter by bot-access plan when needed, use one shared date window across every visible bot, then adjust each row independently with its own <strong>Order Size</strong> while the summary calculates one combined capital-needed result for the visible basket.
                </p>

                <div class="row g-3 align-items-end spt-toolbar-row">
                    <div class="col-md-4 spt-control-group">
                        <label class="form-label ldp-tiny mb-1" for="strategyPerformancePlan">Plans</label>
                        <select
                            id="strategyPerformancePlan"
                            class="form-select form-control-lg ldp-input spt-input"
                            <?php if($plans->isEmpty()): echo 'disabled'; endif; ?>
                        >
                            <option value="">All Plans</option>
                            <?php $__currentLoopData = $plans; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $plan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($plan->id); ?>">
                                    <?php echo e($plan->name); ?> - <?php echo e(formatInterval($plan->interval)); ?>

                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div class="col-md-4 spt-control-group">
                        <label class="form-label ldp-tiny mb-1" for="strategyPerformanceFrom">From</label>
                        <input
                            type="date"
                            id="strategyPerformanceFrom"
                            class="form-control form-control-lg ldp-input spt-date-input"
                            autocomplete="off"
                        />
                    </div>

                    <div class="col-md-4 spt-control-group">
                        <label class="form-label ldp-tiny mb-1" for="strategyPerformanceTo">To</label>
                        <input
                            type="date"
                            id="strategyPerformanceTo"
                            class="form-control form-control-lg ldp-input spt-date-input"
                            autocomplete="off"
                        />
                    </div>
                </div>

                <div id="strategyPerformanceAlert" class="alert alert-danger mt-3 mb-0 spt-alert" role="alert"></div>

                <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2 mt-3 spt-filter-footer">
                    <div id="strategyPerformanceStatus" class="spt-status">
                        <strong>Status:</strong> Ready to calculate
                    </div>
                    <div class="spt-note">
                        Blank dates use the full available history. Rolling month PNL anchors to the selected To date or the latest available trade date, while the summary uses a merged portfolio timeline to estimate combined capital needed. Plan filters follow each Marketplace bot's access-plan settings.
                    </div>
                </div>

                <div class="row g-3 align-items-end spt-toolbar-row mt-3">
                    <div class="col-md-4 spt-control-group">
                        <label class="form-label ldp-tiny mb-1" for="strategyPerformanceGlobalOrder">Global Order Size</label>
                        <div class="spt-prefixed-field">
                            <span class="spt-prefix">USDT</span>
                            <input
                                type="number"
                                id="strategyPerformanceGlobalOrder"
                                class="form-control form-control-lg ldp-input spt-input"
                                placeholder="1000.00"
                                min="0.01"
                                step="0.01"
                                autocomplete="off"
                            />
                        </div>
                    </div>

                    <div class="col-md-4 spt-control-group">
                        <label class="form-label ldp-tiny mb-1 spt-button-label" aria-hidden="true">&nbsp;</label>
                        <button type="button" id="applyGlobalOrderSize" class="btn ldp-btn-gradient btn-lg spt-apply-btn">Apply to All</button>
                    </div>

                    <div class="col-md-4 spt-control-group">
                        <label class="form-label ldp-tiny mb-1 spt-button-label" aria-hidden="true">&nbsp;</label>
                        <button type="button" id="strategyPerformanceUpdateResults" class="btn ldp-btn-gradient btn-lg spt-apply-btn" disabled>Update Results</button>
                    </div>
                </div>
            </div>

            <?php if($strategies->isEmpty()): ?>
                <div class="ldp-glass p-4 p-md-5 spt-table-card">
                    <div class="spt-empty-state">
                        <div class="fw-semibold mb-2">No Marketplace bots found</div>
                        <div class="spt-note">
                            No Public Marketplace bots are available yet.
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="ldp-glass p-4 spt-tab-shell">
                    <div class="spt-tabs-nav" role="tablist" aria-label="Marketplace bot performance sections">
                        <button type="button" class="spt-tab-button is-active" data-spt-tab="overview" aria-selected="true">Overview</button>
                        <button type="button" class="spt-tab-button" data-spt-tab="strategies" aria-selected="false">Bot Comparison</button>
                        <button type="button" class="spt-tab-button" data-spt-tab="monthly" aria-selected="false">Monthly Results</button>
                        <button type="button" class="spt-tab-button" data-spt-tab="timeline" aria-selected="false">Timeline</button>
                    </div>

                    <div id="strategyPerformancePortfolioControls" class="spt-portfolio-controls">
                        <div class="spt-portfolio-controls-copy">
                            <div class="fw-semibold">Workbook Analytics View</div>
                            <div id="strategyPerformancePortfolioModeNote" class="spt-note mb-0">
                                Selected Order Sizes uses the current row inputs for the workbook-style sections below. Normalized uses the current Global Order Size value, or 1000 when that field is blank, while keeping each bot's leverage.
                            </div>
                        </div>
                        <div class="btn-group spt-mode-toggle" role="group" aria-label="Portfolio analytics mode">
                            <button type="button" class="btn btn-sm btn-outline-light active" data-portfolio-mode-toggle="selected">Selected Order Sizes</button>
                            <button type="button" class="btn btn-sm btn-outline-light" data-portfolio-mode-toggle="normalized_1000" id="strategyPerformanceNormalizedModeButton">Normalized @1000</button>
                        </div>
                    </div>

                    <div class="spt-tab-panels">
                        <section class="spt-tab-panel is-active" data-spt-panel="overview">
                            <div class="spt-section-stack">
                                <div>
                                    <h2 class="spt-panel-title">Overview</h2>
                                    <p class="spt-note mb-0">
                                        Start here for the short answer. These cards summarize the current basket before you drill into the detailed monthly and trade-level views.
                                    </p>
                                </div>

                                <div class="spt-kpi-grid">
                                    <article class="spt-kpi-card">
                                        <div class="spt-kpi-label">Capital Needed for This Basket</div>
                                        <div class="spt-kpi-value" data-summary-field="combined_capital_needed">—</div>
                                        <div class="spt-helper-text mt-2">
                                            Base sizing plus the basket's worst historical closed-trade drawdown buffer.
                                        </div>
                                    </article>
                                    <article class="spt-kpi-card">
                                        <div class="spt-kpi-label">Total Historical P&amp;L</div>
                                        <div class="spt-kpi-value" data-summary-field="overall_pnl">—</div>
                                    </article>
                                    <article class="spt-kpi-card">
                                        <div class="spt-kpi-label">Average Monthly P&amp;L</div>
                                        <div class="spt-kpi-value" data-summary-field="monthly_pnl">—</div>
                                    </article>
                                    <article class="spt-kpi-card">
                                        <div class="spt-kpi-label">Win Rate</div>
                                        <div class="spt-kpi-value" data-summary-field="overall_winning_rate">—</div>
                                        <div class="spt-helper-text mt-2">
                                            The share of closed trades that finished positive.
                                        </div>
                                    </article>
                                    <article class="spt-kpi-card">
                                        <div class="spt-kpi-label">Worst Historical Drop</div>
                                        <div class="spt-kpi-value" data-summary-field="overall_drawdown">—</div>
                                        <div class="spt-helper-text mt-2">
                                            The deepest historical closed-trade decline seen in the combined basket.
                                        </div>
                                    </article>
                                    <article class="spt-kpi-card">
                                        <div class="spt-kpi-label">Bots Included</div>
                                        <div class="spt-kpi-value" data-overview-field="strategies_included">—</div>
                                    </article>
                                </div>

                                <div class="spt-overview-stats">
                                    <article class="spt-overview-stat">
                                        <div class="spt-overview-stat-label">Profit Factor</div>
                                        <div class="spt-overview-stat-value" data-summary-field="overall_profit_factor">—</div>
                                        <div class="spt-helper-text mt-2">
                                            Higher than 1 means total gains outweighed total losses.
                                        </div>
                                    </article>
                                    <article class="spt-overview-stat">
                                        <div class="spt-overview-stat-label">Trades</div>
                                        <div class="spt-overview-stat-value" data-summary-field="overall_trades">—</div>
                                    </article>
                                </div>

                                <div class="spt-overview-detail-layout">
                                    <div class="spt-overview-top-grid">
                                        <div class="spt-panel-card">
                                            <div class="spt-panel-card-head">
                                                <h3 class="spt-panel-card-title">Merged History Snapshot</h3>
                                                <p class="spt-note mb-0">
                                                    These workbook-style totals summarize the visible Marketplace bot basket in the active sizing mode.
                                                </p>
                                            </div>
                                            <div id="strategyPerformancePortfolioOverview" class="spt-summary-list"></div>
                                        </div>
                                    </div>

                                    <div class="spt-panel-card">
                                        <div class="spt-panel-card-head">
                                            <h3 class="spt-panel-card-title">Capital at Risk Snapshot</h3>
                                            <p class="spt-note mb-0">
                                                Use this section to understand simultaneous exposure and how much notional was historically open at the same time.
                                            </p>
                                        </div>
                                        <div id="strategyPerformancePortfolioExposure" class="spt-summary-list"></div>
                                    </div>

                                    <div class="spt-panel-card">
                                        <div class="spt-panel-card-head">
                                            <h3 class="spt-panel-card-title">Margin Scenarios</h3>
                                            <p class="spt-note mb-0">
                                                These scenarios combine the peak opening margin requirement with the closed-trade drawdown buffer from the active workbook view.
                                            </p>
                                        </div>
                                        <div class="spt-comparison-table-wrap">
                                            <table class="spt-comparison-table">
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Leverage</th>
                                                        <th scope="col">Opening Margin Needed</th>
                                                        <th scope="col">Opening Margin + Closed DD</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="strategyPerformancePortfolioMarginBody"></tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <div class="spt-help-accordion">
                                        <details class="spt-help-item">
                                            <summary>Advanced Details</summary>
                                            <div class="spt-help-body">
                                                <p class="spt-note mb-3">
                                                    Open this when you want subscription and plan-cost context without crowding the main comparison flow.
                                                </p>

                                                <div class="spt-section-stack">
                                                    <div class="spt-panel-card">
                                                        <div class="spt-panel-card-head">
                                                            <h3 class="spt-panel-card-title">Subscription Impact</h3>
                                                            <p class="spt-note mb-0">
                                                                Review the cost layer separately from the core performance and risk metrics.
                                                            </p>
                                                        </div>
                                                        <div class="spt-summary-list">
                                                            <div class="spt-summary-row">
                                                                <span class="spt-summary-label">Total Subscription Paid</span>
                                                                <span class="spt-summary-value" data-summary-field="total_subscription_paid">—</span>
                                                            </div>
                                                            <div class="spt-summary-row">
                                                                <span class="spt-summary-label">P&amp;L After Subscription</span>
                                                                <span class="spt-summary-value" data-summary-field="pnl_after_subscription">—</span>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <div id="strategyPerformancePlanComparison" class="spt-panel-card spt-comparison-card d-none">
                                                        <div class="spt-comparison-header">
                                                            <div>
                                                                <div class="fw-semibold">Plan Comparison</div>
                                                                <div class="spt-note mb-0" id="strategyPerformanceComparisonNote">
                                                                    Multiple plans are included in the current view. Compare the subscription impact below.
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="spt-comparison-table-wrap">
                                                            <table class="spt-comparison-table">
                                                                <thead id="strategyPerformancePlanComparisonHead"></thead>
                                                                <tbody id="strategyPerformancePlanComparisonBody"></tbody>
                                                            </table>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </details>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="spt-tab-panel" data-spt-panel="strategies" hidden>
                            <div class="spt-section-stack">
                                <div>
                                    <h2 class="spt-panel-title">Bot Comparison</h2>
                                    <p class="spt-note mb-0">
                                        Compare visible Marketplace bots side by side. This table always reflects the current row order sizes and bot-access plan filter.
                                    </p>
                                </div>

                                <div
                                    id="strategyPerformanceTableTool"
                                    class="spt-panel-card spt-table-card p-0"
                                    data-calculate-url="<?php echo e(route('tools.strategy-performance-table.calculate')); ?>"
                                    data-csrf-token="<?php echo e(csrf_token()); ?>"
                                >
                                    <div class="spt-table-wrap">
                                        <table class="table spt-table align-middle">
                                            <thead>
                                                <tr>
                                                    <th>Marketplace Bot</th>
                                                    <th>Symbol</th>
                                                    <th>Order Size</th>
                                                    <th>Leverage</th>
                                                    <th>Total P&amp;L</th>
                                                    <th>3-Month P&amp;L</th>
                                                    <th>Avg Monthly P&amp;L</th>
                                                    <th>Win Rate</th>
                                                    <th>Profit Factor</th>
                                                    <th>Worst Drop</th>
                                                    <th>Trades</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php $__currentLoopData = $strategies; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $strategy): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                    <?php
                                                        $defaultOrderSize = (float) ($strategy->order_size ?: 1000);
                                                    ?>
                                                    <tr
                                                        data-strategy-row
                                                        data-strategy-id="<?php echo e($strategy->id); ?>"
                                                        data-plan-ids="<?php echo e(implode(',', $strategyPlanIds[$strategy->id] ?? [])); ?>"
                                                    >
                                                        <td class="spt-strategy-name">
                                                            <div><?php echo e($strategy->public_title ?: $strategy->name); ?></div>
                                                            <span class="spt-helper-text" data-field="message">
                                                                <?php echo e($strategy->symbol); ?> · <?php echo e(ucfirst($strategy->bot_type)); ?> · Waiting for calculation...
                                                            </span>
                                                        </td>
                                                        <td><?php echo e($strategy->symbol ?: '—'); ?></td>
                                                        <td>
                                                            <input
                                                                type="number"
                                                                min="0.01"
                                                                step="0.01"
                                                                value="<?php echo e(number_format($defaultOrderSize, 2, '.', '')); ?>"
                                                                class="form-control ldp-input spt-order-input"
                                                                data-order-size
                                                            />
                                                        </td>
                                                        <td><?php echo e($strategy->leverage ? rtrim(rtrim(number_format((float) $strategy->leverage, 2), '0'), '.') . 'x' : '—'); ?></td>
                                                        <td class="spt-value spt-table-number" data-field="pnl">—</td>
                                                        <td class="spt-value spt-table-number" data-field="last_3_months_pnl">—</td>
                                                        <td class="spt-value spt-table-number" data-field="monthly_pnl">—</td>
                                                        <td class="spt-value spt-table-number" data-field="winning_rate">—</td>
                                                        <td class="spt-value spt-table-number" data-field="profit_factor">—</td>
                                                        <td class="spt-value spt-table-number" data-field="dd">—</td>
                                                        <td class="spt-value spt-table-number" data-field="trades">—</td>
                                                    </tr>
                                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                                <tr id="strategyPerformanceNoResultsRow" class="d-none">
                                                    <td colspan="11" class="text-center py-4">
                                                        <span class="spt-note">No Marketplace bots are available for the selected plan.</span>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="spt-tab-panel" data-spt-panel="monthly" hidden>
                            <div class="spt-section-stack">
                                <div>
                                    <h2 class="spt-panel-title">Monthly Results</h2>
                                    <p class="spt-note mb-0">
                                        Review the workbook-style bot matrix first, then use the merged monthly roll-up below to track the portfolio totals month by month.
                                    </p>
                                </div>

                                <div class="spt-portfolio-controls spt-monthly-workbook-controls">
                                    <div class="spt-portfolio-controls-copy">
                                        <div class="fw-semibold">Monthly Workbook View</div>
                                        <div class="spt-note mb-0">
                                            Actual Bot Settings follows each Marketplace bot's configured sizing. The normalized view keeps leverage the same while standardizing every visible bot to one comparison order size.
                                        </div>
                                    </div>
                                    <div class="btn-group spt-mode-toggle" role="group" aria-label="Monthly workbook mode">
                                        <button type="button" class="btn btn-sm btn-outline-light active" data-monthly-mode-toggle="actual_uploaded">Actual Bot Settings</button>
                                        <button type="button" class="btn btn-sm btn-outline-light" data-monthly-mode-toggle="normalized_1000" id="strategyPerformanceMonthlyNormalizedButton">Normalized @1000</button>
                                    </div>
                                </div>

                                <div class="spt-panel-card">
                                    <div class="spt-panel-card-head spt-monthly-workbook-head">
                                        <div>
                                            <h3 class="spt-panel-card-title" id="strategyPerformanceMonthlyWorkbookTitle">Monthly PNL by Bot (Actual Bot Settings)</h3>
                                            <p class="spt-note mb-0" id="strategyPerformanceMonthlyWorkbookNote">
                                                This workbook-style matrix uses each Marketplace bot's configured order size and leverage, independent of any row edits above.
                                            </p>
                                        </div>
                                    </div>
                                    <div class="spt-comparison-table-wrap spt-workbook-matrix-wrap">
                                        <table class="spt-comparison-table spt-workbook-matrix-table">
                                            <thead id="strategyPerformancePortfolioMatrixHead"></thead>
                                            <tbody id="strategyPerformancePortfolioMatrixBody"></tbody>
                                        </table>
                                    </div>
                                </div>

                                <div class="spt-panel-card">
                                    <div class="spt-panel-card-head">
                                        <h3 class="spt-panel-card-title">Merged Monthly PNL</h3>
                                        <p class="spt-note mb-0">
                                            This is the rolled-up total of the workbook matrix above, keeping the same month sequence for a quick portfolio summary.
                                        </p>
                                    </div>
                                    <div class="spt-comparison-table-wrap">
                                        <table class="spt-comparison-table">
                                            <thead>
                                                <tr>
                                                    <th scope="col">Month</th>
                                                    <th scope="col">Trades Closed</th>
                                                    <th scope="col">P&amp;L</th>
                                                    <th scope="col">Cumulative P&amp;L</th>
                                                </tr>
                                            </thead>
                                            <tbody id="strategyPerformancePortfolioMonthlyBody"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="spt-tab-panel" data-spt-panel="timeline" hidden>
                            <div class="spt-section-stack">
                                <div>
                                    <h2 class="spt-panel-title">Timeline</h2>
                                    <p class="spt-note mb-0">
                                        This is the detailed trade log for the current basket. Use the quick search and pagination controls to keep it manageable.
                                    </p>
                                </div>

                                <div class="spt-panel-card">
                                    <div class="spt-timeline-toolbar">
                                        <div class="spt-timeline-search-wrap">
                                            <label class="form-label ldp-tiny mb-1" for="strategyPerformanceTimelineSearch">Search Timeline</label>
                                            <input
                                                type="search"
                                                id="strategyPerformanceTimelineSearch"
                                                class="form-control ldp-input spt-input spt-timeline-search"
                                                placeholder="Search by bot, direction, or exit signal"
                                                autocomplete="off"
                                            />
                                        </div>
                                        <div class="spt-timeline-toolbar-copy">
                                            <div id="strategyPerformanceTimelineCount" class="spt-note">No timeline results yet.</div>
                                            <div id="strategyPerformanceTimelineModeHint" class="spt-note">The timeline updates when you change filters or switch the workbook sizing mode.</div>
                                        </div>
                                        <div class="spt-pagination" aria-label="Timeline pagination">
                                            <button type="button" id="strategyPerformanceTimelinePrev" class="spt-pagination-btn" disabled>Previous</button>
                                            <span id="strategyPerformanceTimelinePageInfo" class="spt-pagination-info">Page 1 of 1</span>
                                            <button type="button" id="strategyPerformanceTimelineNext" class="spt-pagination-btn" disabled>Next</button>
                                        </div>
                                    </div>

                                    <div class="spt-comparison-table-wrap">
                                        <table class="spt-comparison-table spt-timeline-table">
                                            <thead id="strategyPerformancePortfolioTimelineHead"></thead>
                                            <tbody id="strategyPerformancePortfolioTimelineBody"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </section>

                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script src="<?php echo e(asset('assets/extra/js/strategy-performance-table.js')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/js/strategy-performance-table.js'))); ?>"></script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.front', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\tools\strategy-performance-table.blade.php ENDPATH**/ ?>
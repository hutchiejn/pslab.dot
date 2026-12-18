document.addEventListener('DOMContentLoaded', function () {
    const root = document.getElementById('strategyPerformanceTableTool');
    if (!root) {
        return;
    }

    const calculateUrl = root.dataset.calculateUrl;
    const csrfToken = root.dataset.csrfToken;
    const rows = Array.from(root.querySelectorAll('[data-strategy-row]'));
    const planSelect = document.getElementById('strategyPerformancePlan');
    const globalOrderInput = document.getElementById('strategyPerformanceGlobalOrder');
    const applyGlobalOrderButton = document.getElementById('applyGlobalOrderSize');
    const updateResultsButton = document.getElementById('strategyPerformanceUpdateResults');
    const fromInput = document.getElementById('strategyPerformanceFrom');
    const toInput = document.getElementById('strategyPerformanceTo');
    const alertBox = document.getElementById('strategyPerformanceAlert');
    const statusBox = document.getElementById('strategyPerformanceStatus');
    const noResultsRow = document.getElementById('strategyPerformanceNoResultsRow');
    const comparisonCard = document.getElementById('strategyPerformancePlanComparison');
    const comparisonHead = document.getElementById('strategyPerformancePlanComparisonHead');
    const comparisonBody = document.getElementById('strategyPerformancePlanComparisonBody');
    const comparisonNote = document.getElementById('strategyPerformanceComparisonNote');
    const portfolioControls = document.getElementById('strategyPerformancePortfolioControls');
    const portfolioModeButtons = Array.from(document.querySelectorAll('[data-portfolio-mode-toggle]'));
    const portfolioModeNote = document.getElementById('strategyPerformancePortfolioModeNote');
    const normalizedModeButton = document.getElementById('strategyPerformanceNormalizedModeButton');
    const monthlyModeButtons = Array.from(document.querySelectorAll('[data-monthly-mode-toggle]'));
    const monthlyNormalizedButton = document.getElementById('strategyPerformanceMonthlyNormalizedButton');
    const monthlyWorkbookTitle = document.getElementById('strategyPerformanceMonthlyWorkbookTitle');
    const monthlyWorkbookNote = document.getElementById('strategyPerformanceMonthlyWorkbookNote');
    const normalizedHelpSummary = document.getElementById('strategyPerformanceNormalizedHelpSummary');
    const normalizedHelpBody = document.getElementById('strategyPerformanceNormalizedHelpBody');
    const overviewInterpretation = document.getElementById('strategyPerformanceOverviewInterpretation');
    const tabButtons = Array.from(document.querySelectorAll('[data-spt-tab]'));
    const tabPanels = Array.from(document.querySelectorAll('[data-spt-panel]'));
    const timelineSearchInput = document.getElementById('strategyPerformanceTimelineSearch');
    const timelineCount = document.getElementById('strategyPerformanceTimelineCount');
    const timelineModeHint = document.getElementById('strategyPerformanceTimelineModeHint');
    const timelinePrevButton = document.getElementById('strategyPerformanceTimelinePrev');
    const timelineNextButton = document.getElementById('strategyPerformanceTimelineNext');
    const timelinePageInfo = document.getElementById('strategyPerformanceTimelinePageInfo');
    const portfolioOverview = document.getElementById('strategyPerformancePortfolioOverview');
    const portfolioExposure = document.getElementById('strategyPerformancePortfolioExposure');
    const portfolioMarginBody = document.getElementById('strategyPerformancePortfolioMarginBody');
    const portfolioMonthlyBody = document.getElementById('strategyPerformancePortfolioMonthlyBody');
    const portfolioMatrixHead = document.getElementById('strategyPerformancePortfolioMatrixHead');
    const portfolioMatrixBody = document.getElementById('strategyPerformancePortfolioMatrixBody');
    const portfolioTimelineHead = document.getElementById('strategyPerformancePortfolioTimelineHead');
    const portfolioTimelineBody = document.getElementById('strategyPerformancePortfolioTimelineBody');

    const summaryFieldNodes = collectNodesByAttribute('data-summary-field');
    const overviewFieldNodes = collectNodesByAttribute('data-overview-field');
    const validTabs = ['overview', 'strategies', 'monthly', 'timeline'];
    const tabsWithPortfolioControls = new Set(['overview', 'timeline']);
    const timelinePageSize = 25;
    const defaultNormalizedOrderSize = 1000;

    const moneyFormatter = new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
    const workbookNumberFormatter = new Intl.NumberFormat('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
    const integerFormatter = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });
    const percentFormatter = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ratioFormatter = new Intl.NumberFormat('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
    const normalizedOrderSizeFormatter = new Intl.NumberFormat('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
    const displayDateFormatter = new Intl.DateTimeFormat('en-US', { month: 'short', day: '2-digit', year: 'numeric' });
    const displayDateTimeFormatter = new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: '2-digit',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit'
    });

    const state = {
        debounceTimer: null,
        currentRequestController: null,
        currentPortfolio: null,
        currentSummary: null,
        currentPortfolioMode: 'selected',
        currentMonthlyWorkbookMode: 'actual_uploaded',
        activeTab: resolveInitialTab(),
        isDirty: false,
        timelineSearch: '',
        timelinePage: 1,
        dirtyPortfolioTabs: {
            overview: true,
            monthly: true,
            timeline: true
        }
    };

    function collectNodesByAttribute(attribute) {
        const groups = {};

        document.querySelectorAll('[' + attribute + ']').forEach(function (node) {
            const key = node.getAttribute(attribute);
            if (!key) {
                return;
            }

            if (!groups[key]) {
                groups[key] = [];
            }

            groups[key].push(node);
        });

        return groups;
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function setStatus(text) {
        statusBox.innerHTML = '<strong>Status:</strong> ' + escapeHtml(text);
    }

    function syncUpdateResultsButton() {
        if (!updateResultsButton) {
            return;
        }

        updateResultsButton.disabled = Boolean(state.currentRequestController) || !state.isDirty;
    }

    function clearDirtyState() {
        state.isDirty = false;
        syncUpdateResultsButton();
    }

    function markResultsDirty(text) {
        if (state.currentRequestController) {
            state.currentRequestController.abort();
        }

        state.isDirty = true;
        syncUpdateResultsButton();
        setStatus(text || 'Inputs changed. Click Update Results to recalculate.');
    }

    function showAlert(message, type) {
        const alertType = type || 'danger';
        alertBox.classList.remove('spt-alert--danger', 'spt-alert--warning');

        if (!message) {
            alertBox.textContent = '';
            alertBox.classList.remove('is-visible');
            return;
        }

        alertBox.textContent = message;
        alertBox.classList.add(alertType === 'warning' ? 'spt-alert--warning' : 'spt-alert--danger');
        alertBox.classList.add('is-visible');
    }

    function setRowsLoading(isLoading) {
        rows.forEach(function (row) {
            row.classList.toggle('is-loading', isLoading);
        });
    }

    function getVisibleRows() {
        return rows.filter(function (row) {
            return !row.classList.contains('d-none');
        });
    }

    function getVisibleStrategyCount() {
        return getVisibleRows().length;
    }

    function getRowPlanIds(row) {
        const rawPlanIds = row.dataset.planIds || '';
        if (!rawPlanIds) {
            return [];
        }

        return rawPlanIds
            .split(',')
            .map(function (planId) {
                return Number(planId);
            })
            .filter(function (planId) {
                return planId > 0;
            });
    }

    function getSelectedPlanId() {
        if (!planSelect) {
            return null;
        }

        const selectedPlanId = Number(planSelect.value);
        return selectedPlanId > 0 ? selectedPlanId : null;
    }

    function applyPlanFilter() {
        const selectedPlanId = getSelectedPlanId();
        let visibleCount = 0;

        rows.forEach(function (row) {
            const matchesPlan = !selectedPlanId || getRowPlanIds(row).includes(selectedPlanId);
            row.classList.toggle('d-none', !matchesPlan);
            row.classList.remove('is-loading');

            if (matchesPlan) {
                visibleCount += 1;
            }
        });

        if (noResultsRow) {
            noResultsRow.classList.toggle('d-none', visibleCount > 0);
        }

        renderStrategiesIncluded();

        return visibleCount;
    }

    function resolveInitialTab() {
        const hash = String(window.location.hash || '').replace('#', '');
        return validTabs.includes(hash) ? hash : 'overview';
    }

    function formatMoney(value) {
        return value === null || value === undefined || Number.isNaN(Number(value))
            ? '—'
            : moneyFormatter.format(Number(value));
    }

    function formatWorkbookMoney(value) {
        if (value === null || value === undefined || Number.isNaN(Number(value))) {
            return '—';
        }

        const numericValue = Number(value);
        if (Math.abs(numericValue) < 0.005) {
            return '-';
        }

        if (numericValue < 0) {
            return '(' + workbookNumberFormatter.format(Math.abs(numericValue)) + ')';
        }

        return workbookNumberFormatter.format(numericValue);
    }

    function formatPercent(value) {
        return value === null || value === undefined || Number.isNaN(Number(value))
            ? '—'
            : percentFormatter.format(Number(value)) + '%';
    }

    function formatRatio(value) {
        return value === null || value === undefined || Number.isNaN(Number(value))
            ? '—'
            : ratioFormatter.format(Number(value));
    }

    function formatInteger(value) {
        return value === null || value === undefined || Number.isNaN(Number(value))
            ? '—'
            : integerFormatter.format(Number(value));
    }

    function formatDisplayDate(value) {
        if (!value) {
            return null;
        }

        const parsed = new Date(String(value).replace(' ', 'T'));
        if (Number.isNaN(parsed.getTime())) {
            return String(value);
        }

        return displayDateFormatter.format(parsed);
    }

    function formatDateTime(value) {
        if (!value) {
            return '—';
        }

        const parsed = new Date(String(value).replace(' ', 'T'));
        if (Number.isNaN(parsed.getTime())) {
            return String(value);
        }

        return displayDateTimeFormatter.format(parsed);
    }

    function resolveGlobalOrderSizeValue() {
        if (!globalOrderInput) {
            return null;
        }

        const globalOrderSize = Number(globalOrderInput.value);
        return globalOrderSize >= 0.01 ? globalOrderSize : null;
    }

    function resolveNormalizedOrderSizeValue() {
        return resolveGlobalOrderSizeValue() || defaultNormalizedOrderSize;
    }

    function formatNormalizedModeLabel(orderSize) {
        return 'Normalized @' + normalizedOrderSizeFormatter.format(orderSize);
    }

    function getNormalizedModeLabel() {
        return formatNormalizedModeLabel(resolveNormalizedOrderSizeValue());
    }

    function getPortfolioModeNote(mode) {
        const normalizedModeLabel = getNormalizedModeLabel();

        if (mode === 'normalized_1000') {
            return normalizedModeLabel + ' uses the current Global Order Size value, or 1000 when that field is blank, while keeping each bot\'s leverage. The main basket summary still follows the current row inputs above.';
        }

        return 'Selected Order Sizes uses the current row inputs for the workbook-style sections below. '
            + normalizedModeLabel
            + ' uses the current Global Order Size value, or 1000 when that field is blank, while keeping each bot\'s leverage.';
    }

    function getDisplayedMonthlyNormalizedModeLabel() {
        const monthlyViewData = getCurrentMonthlyWorkbookData();
        const appliedOrderSize = monthlyViewData && Number(monthlyViewData.applied_order_size) > 0
            ? Number(monthlyViewData.applied_order_size)
            : resolveNormalizedOrderSizeValue();

        return formatNormalizedModeLabel(appliedOrderSize);
    }

    function getMonthlyWorkbookModeTitle(mode) {
        if (mode === 'normalized_1000') {
            return 'Monthly PNL by Bot (' + getDisplayedMonthlyNormalizedModeLabel() + ')';
        }

        return 'Monthly PNL by Bot (Actual Bot Settings)';
    }

    function getMonthlyWorkbookModeNote(mode) {
        if (mode === 'normalized_1000') {
            return getDisplayedMonthlyNormalizedModeLabel() + ' standardizes every visible bot to the last applied Global Order Size value while keeping each bot\'s leverage the same.';
        }

        return 'This workbook-style matrix uses each Marketplace bot\'s configured order size and leverage, independent of any row edits above.';
    }

    function getTimelineModeHintText() {
        if (state.currentPortfolioMode === 'normalized_1000') {
            return 'You are viewing the ' + getNormalizedModeLabel().toLowerCase() + ' trade timeline.';
        }

        return 'You are viewing the timeline with the current selected order sizes.';
    }

    function updateNormalizedModeCopy() {
        const normalizedModeLabel = getNormalizedModeLabel();

        if (normalizedModeButton) {
            normalizedModeButton.textContent = normalizedModeLabel;
        }

        if (monthlyNormalizedButton) {
            monthlyNormalizedButton.textContent = normalizedModeLabel;
        }

        if (normalizedHelpSummary) {
            normalizedHelpSummary.textContent = 'Current Sizes vs ' + normalizedModeLabel;
        }

        if (normalizedHelpBody) {
            normalizedHelpBody.innerHTML = '<strong>Selected Order Sizes</strong> uses the exact order sizes currently entered in the bot table. <strong>'
                + escapeHtml(normalizedModeLabel)
                + '</strong> uses the current Global Order Size value, or 1000 when that field is blank, so you can compare every visible bot on the same footing while keeping leverage unchanged.';
        }

        if (timelineModeHint) {
            timelineModeHint.textContent = getTimelineModeHintText();
        }

        updatePortfolioModeNote();
        updateMonthlyWorkbookCopy();
    }

    function getToneClass(value, warningNegative) {
        if (value === null || value === undefined || Number.isNaN(Number(value))) {
            return '';
        }

        const numericValue = Number(value);
        if (numericValue > 0) {
            return 'is-positive';
        }
        if (numericValue < 0) {
            return warningNegative ? 'is-warning' : 'is-negative';
        }

        return '';
    }

    function updateNodeGroup(group, value, numericValue, warningNegative) {
        const nodes = group || [];
        const toneClass = getToneClass(numericValue, warningNegative);

        nodes.forEach(function (node) {
            node.textContent = value;
            node.classList.remove('is-positive', 'is-negative', 'is-warning');
            if (toneClass) {
                node.classList.add(toneClass);
            }
        });
    }

    function setSummaryField(field, value, numericValue, warningNegative) {
        updateNodeGroup(summaryFieldNodes[field], value, numericValue, warningNegative);
    }

    function setOverviewField(field, value, numericValue, warningNegative) {
        updateNodeGroup(overviewFieldNodes[field], value, numericValue, warningNegative);
    }

    function buildToneValue(formattedValue, numericValue, warningNegative) {
        return '<span class="spt-comparison-value ' + escapeHtml(getToneClass(numericValue, warningNegative)) + '">'
            + escapeHtml(formattedValue)
            + '</span>';
    }

    function renderSummaryList(container, items) {
        if (!container) {
            return;
        }

        container.innerHTML = items.map(function (item) {
            const toneClass = getToneClass(item.numeric, item.warningNegative);

            return '<div class="spt-summary-row">'
                + '<span class="spt-summary-label">' + escapeHtml(item.label) + '</span>'
                + '<span class="spt-summary-value ' + escapeHtml(toneClass) + '">' + escapeHtml(item.value) + '</span>'
                + '</div>';
        }).join('');
    }

    function renderEmptyTable(container, columnCount, message) {
        if (!container) {
            return;
        }

        container.innerHTML = '<tr><td colspan="' + columnCount + '" class="text-center py-4"><span class="spt-note">'
            + escapeHtml(message)
            + '</span></td></tr>';
    }

    function renderStrategiesIncluded() {
        setOverviewField('strategies_included', formatInteger(getVisibleStrategyCount()), getVisibleStrategyCount());
    }

    function getLatestTradeWarningDate(rowData) {
        if (!toInput.value || !rowData.backtest_to_date || toInput.value <= rowData.backtest_to_date) {
            return null;
        }

        return formatDisplayDate(rowData.backtest_to_date);
    }

    function formatDateRangeMessage(rowData) {
        let message = rowData.message;

        if (!message && rowData.backtest_from_date && rowData.backtest_to_date) {
            message = 'Backtest: ' + formatDisplayDate(rowData.backtest_from_date) + ' to ' + formatDisplayDate(rowData.backtest_to_date);
        }

        if (!message) {
            message = 'Calculated from the available Marketplace bot history.';
        }

        const warningDate = getLatestTradeWarningDate(rowData);
        if (warningDate) {
            message += ' Using latest available trade date: ' + warningDate + '.';
        }

        return message;
    }

    function buildLatestTradeWarning(rowsData) {
        const warningDates = Array.from(new Set(
            rowsData.map(function (rowData) {
                return getLatestTradeWarningDate(rowData);
            }).filter(Boolean)
        ));

        if (!warningDates.length) {
            return '';
        }

        return warningDates.length === 1
            ? 'Using latest available trade date: ' + warningDates[0] + '.'
            : 'Using latest available trade dates: ' + warningDates.join(', ') + '.';
    }

    function resetPlanComparison() {
        if (!comparisonCard) {
            return;
        }

        comparisonCard.classList.add('d-none');
        comparisonHead.innerHTML = '';
        comparisonBody.innerHTML = '';
    }

    function renderPlanComparison(summaryData) {
        const plans = Array.isArray(summaryData && summaryData.plan_comparison) ? summaryData.plan_comparison : [];
        const shouldShow = Boolean(summaryData && summaryData.comparison_mode && plans.length > 1);

        if (!shouldShow) {
            resetPlanComparison();
            return;
        }

        comparisonNote.textContent = summaryData.comparison_message
            || 'Multiple plans are included in the current view. Compare the subscription impact below.';

        comparisonHead.innerHTML = '<tr><th scope="col">Metric</th>' + plans.map(function (plan) {
            return '<th scope="col"><div class="spt-comparison-plan-name">' + escapeHtml(plan.name || 'Plan')
                + '</div><div class="spt-comparison-plan-meta">' + escapeHtml(formatMoney(plan.price))
                + ' / ' + escapeHtml(plan.interval_label || '') + '</div></th>';
        }).join('') + '</tr>';

        const metrics = [
            ['Total Months', 'total_months', formatInteger, false],
            ['Total Historical P&L', 'overall_pnl', formatMoney, false],
            ['Total Subscription Paid', 'total_subscription_paid', formatMoney, false],
            ['P&L After Subscription', 'pnl_after_subscription', formatMoney, false]
        ];

        comparisonBody.innerHTML = metrics.map(function (metric) {
            return '<tr><th scope="row">' + escapeHtml(metric[0]) + '</th>' + plans.map(function (plan) {
                const value = plan[metric[1]];
                return '<td>' + buildToneValue(metric[2](value), value, metric[3]) + '</td>';
            }).join('') + '</tr>';
        }).join('');

        comparisonCard.classList.remove('d-none');
    }

    function renderOverviewInterpretation() {
        if (!overviewInterpretation) {
            return;
        }

        const summary = state.currentSummary;
        if (!summary) {
            overviewInterpretation.textContent = 'With the current basket and order sizes, the deepest historical closed-trade drop was — and the estimated capital needed was —.';
            return;
        }

        const strategiesIncluded = formatInteger(getVisibleStrategyCount());
        overviewInterpretation.textContent = 'With ' + strategiesIncluded
            + ' visible bots in the basket, the deepest historical closed-trade drop was '
            + formatMoney(summary.overall_drawdown)
            + ' and the estimated capital needed was '
            + formatMoney(summary.combined_capital_needed)
            + '.';
    }

    function resetSummary() {
        Object.keys(summaryFieldNodes).forEach(function (field) {
            setSummaryField(field, '—');
        });

        state.currentSummary = null;
        renderStrategiesIncluded();
        renderOverviewInterpretation();
        resetPlanComparison();
    }

    function renderSummary(summaryData) {
        if (!summaryData) {
            resetSummary();
            return;
        }

        state.currentSummary = summaryData;
        setSummaryField('combined_capital_needed', formatMoney(summaryData.combined_capital_needed), summaryData.combined_capital_needed);
        setSummaryField('daily_pnl', formatMoney(summaryData.daily_pnl), summaryData.daily_pnl);
        setSummaryField('monthly_pnl', formatMoney(summaryData.monthly_pnl), summaryData.monthly_pnl);
        setSummaryField('overall_trades', formatInteger(summaryData.overall_trades), summaryData.overall_trades);
        setSummaryField('overall_drawdown', formatMoney(summaryData.overall_drawdown), summaryData.overall_drawdown, true);
        setSummaryField('overall_profit_factor', formatRatio(summaryData.overall_profit_factor), summaryData.overall_profit_factor);
        setSummaryField('overall_winning_rate', formatPercent(summaryData.overall_winning_rate), summaryData.overall_winning_rate);
        setSummaryField('overall_pnl', formatMoney(summaryData.overall_pnl), summaryData.overall_pnl);
        setSummaryField('total_months', formatInteger(summaryData.total_months), summaryData.total_months);
        setSummaryField(
            'total_subscription_paid',
            summaryData.comparison_mode ? 'See comparison table' : formatMoney(summaryData.total_subscription_paid),
            summaryData.comparison_mode ? null : summaryData.total_subscription_paid
        );
        setSummaryField(
            'pnl_after_subscription',
            summaryData.comparison_mode ? 'See comparison table' : formatMoney(summaryData.pnl_after_subscription),
            summaryData.comparison_mode ? null : summaryData.pnl_after_subscription
        );
        renderStrategiesIncluded();
        renderOverviewInterpretation();
        renderPlanComparison(summaryData);
    }

    function updateValueCell(row, field, formattedValue, numericValue, warningNegative) {
        const cell = row.querySelector('[data-field="' + field + '"]');
        if (!cell) {
            return;
        }

        cell.textContent = formattedValue;
        cell.classList.remove('is-positive', 'is-negative', 'is-warning');
        const toneClass = getToneClass(numericValue, warningNegative);
        if (toneClass) {
            cell.classList.add(toneClass);
        }
    }

    function renderRow(row, rowData) {
        const message = row.querySelector('[data-field="message"]');
        if (message) {
            message.textContent = formatDateRangeMessage(rowData);
        }

        row.classList.toggle('is-unavailable', rowData.status === 'unavailable');
        row.classList.remove('is-loading');

        updateValueCell(row, 'pnl', formatMoney(rowData.pnl), rowData.pnl);
        updateValueCell(row, 'last_month_pnl', formatMoney(rowData.last_month_pnl), rowData.last_month_pnl);
        updateValueCell(row, 'last_2_months_pnl', formatMoney(rowData.last_2_months_pnl), rowData.last_2_months_pnl);
        updateValueCell(row, 'last_3_months_pnl', formatMoney(rowData.last_3_months_pnl), rowData.last_3_months_pnl);
        updateValueCell(row, 'monthly_pnl', formatMoney(rowData.monthly_pnl), rowData.monthly_pnl);
        updateValueCell(row, 'winning_rate', formatPercent(rowData.winning_rate), rowData.winning_rate);
        updateValueCell(row, 'profit_factor', formatRatio(rowData.profit_factor), rowData.profit_factor);
        updateValueCell(row, 'dd', formatMoney(rowData.dd), rowData.dd, true);
        updateValueCell(row, 'trades', formatInteger(rowData.trades), rowData.trades);
    }

    function renderModeButtons() {
        portfolioModeButtons.forEach(function (button) {
            const isActive = button.dataset.portfolioModeToggle === state.currentPortfolioMode;
            button.classList.toggle('active', isActive);
            button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });
    }

    function updatePortfolioModeNote() {
        if (!portfolioModeNote) {
            return;
        }

        portfolioModeNote.textContent = getPortfolioModeNote(state.currentPortfolioMode);
    }

    function renderMonthlyModeButtons() {
        monthlyModeButtons.forEach(function (button) {
            const isActive = button.dataset.monthlyModeToggle === state.currentMonthlyWorkbookMode;
            button.classList.toggle('active', isActive);
            button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });
    }

    function updateMonthlyWorkbookCopy() {
        if (monthlyWorkbookTitle) {
            monthlyWorkbookTitle.textContent = getMonthlyWorkbookModeTitle(state.currentMonthlyWorkbookMode);
        }

        if (monthlyWorkbookNote) {
            monthlyWorkbookNote.textContent = getMonthlyWorkbookModeNote(state.currentMonthlyWorkbookMode);
        }
    }

    function getCurrentPortfolioModeData() {
        if (!state.currentPortfolio || !state.currentPortfolio.modes) {
            return null;
        }

        return state.currentPortfolio.modes[state.currentPortfolioMode] || null;
    }

    function getCurrentMonthlyWorkbookData() {
        const monthlyViews = state.currentPortfolio
            && state.currentPortfolio.monthly_views
            && state.currentPortfolio.monthly_views.views
            ? state.currentPortfolio.monthly_views.views
            : null;

        if (monthlyViews) {
            return monthlyViews[state.currentMonthlyWorkbookMode] || null;
        }

        const modeData = getCurrentPortfolioModeData();
        if (!modeData) {
            return null;
        }

        return {
            merged_monthly_breakdown: modeData.merged_monthly_breakdown || [],
            by_strategy_monthly_matrix: modeData.by_strategy_monthly_matrix || {}
        };
    }

    function markPortfolioDirty() {
        state.dirtyPortfolioTabs.overview = true;
        state.dirtyPortfolioTabs.monthly = true;
        state.dirtyPortfolioTabs.timeline = true;
    }

    function markOverviewAndTimelineDirty() {
        state.dirtyPortfolioTabs.overview = true;
        state.dirtyPortfolioTabs.timeline = true;
    }

    function resetPortfolioOverview() {
        renderSummaryList(portfolioOverview, [
            { label: 'Trading Range Start', value: '—' },
            { label: 'Trading Range End', value: '—' },
            { label: 'Total Trades Merged', value: '—' },
            { label: 'Win Rate', value: '—' },
            { label: 'Profitable Months', value: '—' },
            { label: 'Losing Months', value: '—' },
            { label: 'Total P&L', value: '—' },
            { label: 'Max Winning Trade', value: '—' },
            { label: 'Max Losing Trade', value: '—' },
            { label: 'Worst Historical Drop', value: '—' }
        ]);
        renderSummaryList(portfolioExposure, [
            { label: 'Max Simultaneous Open Strategies', value: '—' },
            { label: 'Max Simultaneous Notional', value: '—' },
            { label: 'Worst Historical Drop', value: '—' }
        ]);
        renderEmptyTable(portfolioMarginBody, 3, 'No margin scenarios yet.');
    }

    function resetMonthlySections() {
        renderMonthlyModeButtons();
        updateMonthlyWorkbookCopy();

        if (portfolioMatrixHead) {
            portfolioMatrixHead.innerHTML = '<tr>'
                + '<th scope="col" class="spt-workbook-month-head">Month</th>'
                + '<th scope="col" class="spt-workbook-total-head">Total</th>'
                + '</tr>';
        }

        renderEmptyTable(portfolioMonthlyBody, 4, 'No merged monthly results for the current filters.');
        renderEmptyTable(portfolioMatrixBody, 2, 'No bot monthly results for the current filters.');
    }

    function resetTimelineSection() {
        if (portfolioTimelineHead) {
            portfolioTimelineHead.innerHTML = '<tr>'
                + '<th scope="col">Marketplace Bot</th>'
                + '<th scope="col">Bot Type</th>'
                + '<th scope="col">Trade #</th>'
                + '<th scope="col">Direction</th>'
                + '<th scope="col">Entry Time</th>'
                + '<th scope="col">Exit Time</th>'
                + '<th scope="col">Entry Value</th>'
                + '<th scope="col">Net P&amp;L</th>'
                + '<th scope="col">Exit Signal</th>'
                + '</tr>';
        }

        renderEmptyTable(portfolioTimelineBody, 9, 'No trade timeline rows for the current filters.');
        timelineModeHint.textContent = getTimelineModeHintText();
        timelineCount.textContent = 'No timeline results yet.';
        timelinePageInfo.textContent = 'Page 1 of 1';
        timelinePrevButton.disabled = true;
        timelineNextButton.disabled = true;
    }

    function resetPortfolio() {
        state.currentPortfolio = null;
        markPortfolioDirty();
        renderModeButtons();
        updatePortfolioModeNote();
        resetPortfolioOverview();
        resetMonthlySections();
        resetTimelineSection();
    }

    function renderPortfolioOverview(modeData) {
        const overview = modeData && modeData.overview ? modeData.overview : {};
        const exposure = modeData && modeData.portfolio_exposure ? modeData.portfolio_exposure : {};
        const marginScenarios = Array.isArray(modeData && modeData.margin_scenarios) ? modeData.margin_scenarios : [];

        renderSummaryList(portfolioOverview, [
            { label: 'Trading Range Start', value: formatDateTime(overview.trading_range_start) },
            { label: 'Trading Range End', value: formatDateTime(overview.trading_range_end) },
            { label: 'Total Trades Merged', value: formatInteger(overview.total_trades_merged), numeric: overview.total_trades_merged },
            { label: 'Win Rate', value: formatPercent(overview.win_rate), numeric: overview.win_rate },
            { label: 'Profitable Months', value: formatInteger(overview.profitable_months), numeric: overview.profitable_months },
            { label: 'Losing Months', value: formatInteger(overview.losing_months), numeric: overview.losing_months },
            { label: 'Total P&L', value: formatMoney(overview.total_pnl), numeric: overview.total_pnl },
            { label: 'Max Winning Trade', value: formatMoney(overview.max_winning_trade), numeric: overview.max_winning_trade },
            { label: 'Max Losing Trade', value: formatMoney(overview.max_losing_trade), numeric: overview.max_losing_trade, warningNegative: true },
            { label: 'Worst Historical Drop', value: formatMoney(overview.max_closed_trade_drawdown), numeric: overview.max_closed_trade_drawdown, warningNegative: true }
        ]);

        renderSummaryList(portfolioExposure, [
            {
                label: 'Max Simultaneous Open Strategies',
                value: formatInteger(exposure.max_simultaneous_open_strategies),
                numeric: exposure.max_simultaneous_open_strategies
            },
            {
                label: 'Max Simultaneous Notional',
                value: formatMoney(exposure.max_simultaneous_notional),
                numeric: exposure.max_simultaneous_notional
            },
            {
                label: 'Worst Historical Drop',
                value: formatMoney(exposure.max_closed_trade_drawdown),
                numeric: exposure.max_closed_trade_drawdown,
                warningNegative: true
            }
        ]);

        if (!marginScenarios.length) {
            renderEmptyTable(portfolioMarginBody, 3, 'No margin scenarios yet.');
            return;
        }

        portfolioMarginBody.innerHTML = marginScenarios.map(function (scenario) {
            return '<tr>'
                + '<td>' + escapeHtml(String(scenario.leverage) + 'x') + '</td>'
                + '<td>' + buildToneValue(formatMoney(scenario.opening_margin_needed), scenario.opening_margin_needed) + '</td>'
                + '<td>' + buildToneValue(formatMoney(scenario.opening_margin_plus_closed_dd), scenario.opening_margin_plus_closed_dd) + '</td>'
                + '</tr>';
        }).join('');
    }

    function renderMonthlySections() {
        const monthlyViewData = getCurrentMonthlyWorkbookData();
        const mergedMonthlyBreakdown = Array.isArray(monthlyViewData && monthlyViewData.merged_monthly_breakdown)
            ? monthlyViewData.merged_monthly_breakdown
            : [];
        const matrix = monthlyViewData && monthlyViewData.by_strategy_monthly_matrix
            ? monthlyViewData.by_strategy_monthly_matrix
            : {};
        const matrixColumns = Array.isArray(matrix.columns) ? matrix.columns : [];
        const matrixRows = Array.isArray(matrix.rows) ? matrix.rows : [];

        renderMonthlyModeButtons();
        updateMonthlyWorkbookCopy();

        if (!mergedMonthlyBreakdown.length) {
            renderEmptyTable(portfolioMonthlyBody, 4, 'No merged monthly results for the current filters.');
        } else {
            portfolioMonthlyBody.innerHTML = mergedMonthlyBreakdown.map(function (row) {
                return '<tr>'
                    + '<td>' + escapeHtml(row.month_label || row.month || '—') + '</td>'
                    + '<td>' + buildToneValue(formatInteger(row.trades_closed), row.trades_closed) + '</td>'
                    + '<td>' + buildToneValue(formatWorkbookMoney(row.pnl), row.pnl) + '</td>'
                    + '<td>' + buildToneValue(formatWorkbookMoney(row.cumulative_pnl), row.cumulative_pnl) + '</td>'
                    + '</tr>';
            }).join('');
        }

        if (!matrixColumns.length || !matrixRows.length) {
            if (portfolioMatrixHead) {
                portfolioMatrixHead.innerHTML = '<tr>'
                    + '<th scope="col" class="spt-workbook-month-head">Month</th>'
                    + '<th scope="col" class="spt-workbook-total-head">Total</th>'
                    + '</tr>';
            }
            renderEmptyTable(portfolioMatrixBody, 2, 'No bot monthly results for the current filters.');
            return;
        }

        portfolioMatrixHead.innerHTML = '<tr><th scope="col" class="spt-workbook-month-head">Month</th>' + matrixColumns.map(function (column) {
            const title = column.workbook_label || column.strategy_name || column.symbol || ('Bot ' + column.strategy_id);
            const meta = column.timeframe
                ? '<div class="spt-comparison-plan-meta">' + escapeHtml(column.timeframe) + '</div>'
                : '';

            return '<th scope="col"><div class="spt-comparison-plan-name">' + escapeHtml(title) + '</div>' + meta + '</th>';
        }).join('') + '<th scope="col" class="spt-workbook-total-head">Total</th></tr>';

        portfolioMatrixBody.innerHTML = matrixRows.map(function (row) {
            const valueCells = matrixColumns.map(function (column) {
                const strategyId = String(column.strategy_id);
                const rawValues = row.values || {};
                const value = Object.prototype.hasOwnProperty.call(rawValues, strategyId)
                    ? rawValues[strategyId]
                    : (Object.prototype.hasOwnProperty.call(rawValues, Number(strategyId)) ? rawValues[Number(strategyId)] : 0);

                return '<td class="spt-workbook-value-cell">' + buildToneValue(formatWorkbookMoney(value), value) + '</td>';
            }).join('');

            return '<tr><th scope="row" class="spt-workbook-month-cell">' + escapeHtml(row.month_label || row.month || '—') + '</th>'
                + valueCells
                + '<td class="spt-workbook-total-cell">' + buildToneValue(formatWorkbookMoney(row.total), row.total) + '</td></tr>';
        }).join('');
    }

    function getFilteredTimelineRows(modeData) {
        const tradeTimeline = Array.isArray(modeData && modeData.trade_timeline) ? modeData.trade_timeline : [];
        const search = state.timelineSearch.trim().toLowerCase();

        if (!search) {
            return tradeTimeline;
        }

        return tradeTimeline.filter(function (row) {
            return [
                row.strategy_name,
                row.direction,
                row.exit_signal
            ].some(function (value) {
                return String(value || '').toLowerCase().includes(search);
            });
        });
    }

    function renderTimelineSection(modeData) {
        if (portfolioTimelineHead) {
            portfolioTimelineHead.innerHTML = '<tr>'
                + '<th scope="col">Marketplace Bot</th>'
                + '<th scope="col">Bot Type</th>'
                + '<th scope="col">Trade #</th>'
                + '<th scope="col">Direction</th>'
                + '<th scope="col">Entry Time</th>'
                + '<th scope="col">Exit Time</th>'
                + '<th scope="col">Entry Value</th>'
                + '<th scope="col">Net P&amp;L</th>'
                + '<th scope="col">Exit Signal</th>'
                + '</tr>';
        }

        const filteredRows = getFilteredTimelineRows(modeData);
        const totalRows = filteredRows.length;
        const totalPages = Math.max(1, Math.ceil(totalRows / timelinePageSize));
        state.timelinePage = Math.min(Math.max(state.timelinePage, 1), totalPages);
        const startIndex = (state.timelinePage - 1) * timelinePageSize;
        const pageRows = filteredRows.slice(startIndex, startIndex + timelinePageSize);

        timelineModeHint.textContent = getTimelineModeHintText();

        if (!totalRows) {
            renderEmptyTable(portfolioTimelineBody, 9, state.timelineSearch
                ? 'No trade timeline rows match the current search.'
                : 'No trade timeline rows for the current filters.');
            timelineCount.textContent = state.timelineSearch
                ? 'No matching trades for "' + state.timelineSearch + '".'
                : 'No timeline results for the current filters.';
            timelinePageInfo.textContent = 'Page 1 of 1';
            timelinePrevButton.disabled = true;
            timelineNextButton.disabled = true;
            return;
        }

        timelineCount.textContent = 'Showing ' + (startIndex + 1) + '–' + (startIndex + pageRows.length) + ' of ' + totalRows + ' trades';
        timelinePageInfo.textContent = 'Page ' + state.timelinePage + ' of ' + totalPages;
        timelinePrevButton.disabled = state.timelinePage <= 1;
        timelineNextButton.disabled = state.timelinePage >= totalPages;

        portfolioTimelineBody.innerHTML = pageRows.map(function (row) {
            return '<tr>'
                + '<td>' + escapeHtml(row.strategy_name || row.symbol || '—') + '</td>'
                + '<td>' + escapeHtml(row.timeframe || '—') + '</td>'
                + '<td>' + escapeHtml(row.trade_number === null || row.trade_number === undefined ? '—' : String(row.trade_number)) + '</td>'
                + '<td>' + escapeHtml(row.direction || '—') + '</td>'
                + '<td>' + escapeHtml(formatDateTime(row.entry_time)) + '</td>'
                + '<td>' + escapeHtml(formatDateTime(row.exit_time)) + '</td>'
                + '<td>' + buildToneValue(formatMoney(row.entry_value_actual), row.entry_value_actual) + '</td>'
                + '<td>' + buildToneValue(formatMoney(row.net_pnl), row.net_pnl) + '</td>'
                + '<td>' + escapeHtml(row.exit_signal || '—') + '</td>'
                + '</tr>';
        }).join('');
    }

    function renderPortfolioForActiveTab(force) {
        const shouldForce = Boolean(force);
        const modeData = getCurrentPortfolioModeData();
        const monthlyViewData = getCurrentMonthlyWorkbookData();

        renderModeButtons();
        updatePortfolioModeNote();
        renderMonthlyModeButtons();
        updateMonthlyWorkbookCopy();

        if (!modeData && !monthlyViewData) {
            if (shouldForce || state.activeTab === 'overview') {
                resetPortfolioOverview();
            }
            if (shouldForce || state.activeTab === 'monthly') {
                resetMonthlySections();
            }
            if (shouldForce || state.activeTab === 'timeline') {
                resetTimelineSection();
            }
            return;
        }

        if ((shouldForce || state.dirtyPortfolioTabs.overview) && state.activeTab === 'overview') {
            renderPortfolioOverview(modeData);
            state.dirtyPortfolioTabs.overview = false;
        }

        if ((shouldForce || state.dirtyPortfolioTabs.monthly) && state.activeTab === 'monthly') {
            renderMonthlySections();
            state.dirtyPortfolioTabs.monthly = false;
        }

        if ((shouldForce || state.dirtyPortfolioTabs.timeline) && state.activeTab === 'timeline') {
            renderTimelineSection(modeData);
            state.dirtyPortfolioTabs.timeline = false;
        }
    }

    function setPortfolioData(portfolioData) {
        state.currentPortfolio = portfolioData || null;

        const modes = portfolioData && portfolioData.modes ? portfolioData.modes : {};
        const defaultMode = portfolioData && portfolioData.default_mode && modes[portfolioData.default_mode]
            ? portfolioData.default_mode
            : (modes.selected ? 'selected' : 'normalized_1000');
        const monthlyViews = portfolioData && portfolioData.monthly_views && portfolioData.monthly_views.views
            ? portfolioData.monthly_views.views
            : {};
        const defaultMonthlyMode = portfolioData
            && portfolioData.monthly_views
            && portfolioData.monthly_views.default_view
            && monthlyViews[portfolioData.monthly_views.default_view]
            ? portfolioData.monthly_views.default_view
            : (monthlyViews.actual_uploaded ? 'actual_uploaded' : 'normalized_1000');

        if (!modes[state.currentPortfolioMode]) {
            state.currentPortfolioMode = defaultMode;
        }

        if (Object.keys(monthlyViews).length && !monthlyViews[state.currentMonthlyWorkbookMode]) {
            state.currentMonthlyWorkbookMode = defaultMonthlyMode;
        }

        markPortfolioDirty();
        renderPortfolioForActiveTab(true);
    }

    function setActiveTab(nextTab, fromHash) {
        const tab = validTabs.includes(nextTab) ? nextTab : 'overview';
        state.activeTab = tab;

        tabButtons.forEach(function (button) {
            const isActive = button.dataset.sptTab === tab;
            button.classList.toggle('is-active', isActive);
            button.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });

        tabPanels.forEach(function (panel) {
            const isActive = panel.dataset.sptPanel === tab;
            panel.classList.toggle('is-active', isActive);
            panel.hidden = !isActive;
        });

        portfolioControls.classList.toggle('d-none', !tabsWithPortfolioControls.has(tab));
        renderPortfolioForActiveTab(false);

        if (!fromHash) {
            history.replaceState(null, '', '#' + tab);
        }
    }

    function collectPayload() {
        return {
            from: fromInput.value || null,
            to: toInput.value || null,
            selected_plan_id: getSelectedPlanId(),
            global_order_size: resolveGlobalOrderSizeValue(),
            strategies: getVisibleRows().map(function (row) {
                const orderInput = row.querySelector('[data-order-size]');
                const rawOrderSize = orderInput ? Number(orderInput.value) : 0;
                const fallbackOrderSize = Number(orderInput ? orderInput.defaultValue : 1000);

                return {
                    id: Number(row.dataset.strategyId),
                    order_size: rawOrderSize > 0 ? rawOrderSize : fallbackOrderSize
                };
            })
        };
    }

    function validateFilters() {
        if (!fromInput.value || !toInput.value || fromInput.value <= toInput.value) {
            return true;
        }

        showAlert('The From date must be earlier than or equal to the To date.', 'danger');
        setStatus('Waiting for a valid date range');
        return false;
    }

    async function calculateTable() {
        if (!validateFilters()) {
            syncUpdateResultsButton();
            return;
        }

        showAlert('');

        if (state.currentRequestController) {
            state.currentRequestController.abort();
        }

        const visibleRows = getVisibleRows();
        if (!visibleRows.length) {
            rows.forEach(function (row) {
                row.classList.remove('is-loading');
            });

            resetSummary();
            resetPortfolio();
            state.timelinePage = 1;
            clearDirtyState();
            setStatus('No Marketplace bots found for the selected plan');
            return;
        }

        state.currentRequestController = new AbortController();
        state.timelinePage = 1;
        setRowsLoading(true);
        syncUpdateResultsButton();
        setStatus('Recalculating Marketplace bot rows...');

        try {
            const response = await fetch(calculateUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify(collectPayload()),
                signal: state.currentRequestController.signal
            });

            const payload = await response.json();
            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'Unable to recalculate the table right now.');
            }

            rows.forEach(function (row) {
                const rowData = payload.data.rows[row.dataset.strategyId];
                if (rowData) {
                    renderRow(row, rowData);
                }
            });

            renderSummary(payload.data.summary || null);
            setPortfolioData(payload.data.portfolio || null);
            clearDirtyState();

            const warningMessage = buildLatestTradeWarning(Object.values(payload.data.rows || {}));
            if (warningMessage) {
                showAlert(warningMessage, 'warning');
                setStatus('Metrics updated. Future To dates were clamped to available trade history');
            } else {
                setStatus('Metrics updated for the current filters');
            }
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            showAlert(error.message || 'Unable to recalculate the table right now.', 'danger');
            setStatus('Calculation failed');
        } finally {
            setRowsLoading(false);
            state.currentRequestController = null;
            syncUpdateResultsButton();
        }
    }

    function applyGlobalOrderSize() {
        const numericValue = Number(globalOrderInput.value);
        if (!(numericValue >= 0.01)) {
            showAlert('Enter a valid Global Order Size greater than 0 before applying it to all rows.', 'danger');
            setStatus('Waiting for a valid global order size');
            return;
        }

        showAlert('');

        const normalizedValue = numericValue.toFixed(2);
        const visibleRows = getVisibleRows();
        if (!visibleRows.length) {
            setStatus('No visible Marketplace bots to update');
            return;
        }

        visibleRows.forEach(function (row) {
            const orderInput = row.querySelector('[data-order-size]');
            if (!orderInput) {
                return;
            }

            orderInput.value = normalizedValue;
            orderInput.defaultValue = normalizedValue;
        });

        state.timelinePage = 1;
        markResultsDirty('Global order size applied. Click Update Results to recalculate.');
    }

    function handlePlanChange() {
        showAlert('');

        const visibleCount = applyPlanFilter();
        state.timelinePage = 1;

        if (!visibleCount) {
            markResultsDirty('No Marketplace bots are currently visible. Click Update Results to refresh the dashboard.');
            return;
        }

        markResultsDirty('Plan filter updated. Click Update Results to recalculate visible rows.');
    }

    if (timelineSearchInput) {
        timelineSearchInput.addEventListener('input', function () {
            state.timelineSearch = timelineSearchInput.value || '';
            state.timelinePage = 1;
            state.dirtyPortfolioTabs.timeline = true;

            if (state.activeTab === 'timeline') {
                renderPortfolioForActiveTab(true);
            }
        });
    }

    if (timelinePrevButton) {
        timelinePrevButton.addEventListener('click', function () {
            if (state.timelinePage <= 1) {
                return;
            }

            state.timelinePage -= 1;
            renderPortfolioForActiveTab(true);
        });
    }

    if (timelineNextButton) {
        timelineNextButton.addEventListener('click', function () {
            state.timelinePage += 1;
            renderPortfolioForActiveTab(true);
        });
    }

    tabButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            const nextTab = button.dataset.sptTab;
            if (!nextTab || nextTab === state.activeTab) {
                return;
            }

            setActiveTab(nextTab, false);
        });
    });

    window.addEventListener('hashchange', function () {
        const hashTab = resolveInitialTab();
        if (hashTab !== state.activeTab) {
            setActiveTab(hashTab, true);
        }
    });

    fromInput.addEventListener('change', function () {
        state.timelinePage = 1;
        markResultsDirty('Date range updated. Click Update Results to recalculate.');
    });
    toInput.addEventListener('change', function () {
        state.timelinePage = 1;
        markResultsDirty('Date range updated. Click Update Results to recalculate.');
    });

    if (planSelect) {
        planSelect.addEventListener('change', handlePlanChange);
    }

    applyGlobalOrderButton.addEventListener('click', applyGlobalOrderSize);
    if (updateResultsButton) {
        updateResultsButton.addEventListener('click', function () {
            calculateTable();
        });
    }
    globalOrderInput.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter') {
            return;
        }

        event.preventDefault();
        applyGlobalOrderSize();
    });
    globalOrderInput.addEventListener('input', function () {
        state.timelinePage = 1;
        updateNormalizedModeCopy();
        markResultsDirty('Global order size updated. Click Update Results to recalculate.');
    });
    globalOrderInput.addEventListener('change', function () {
        state.timelinePage = 1;
        updateNormalizedModeCopy();
        markResultsDirty('Global order size updated. Click Update Results to recalculate.');
    });

    portfolioModeButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            const selectedMode = button.dataset.portfolioModeToggle;
            if (!selectedMode || selectedMode === state.currentPortfolioMode) {
                return;
            }

            state.currentPortfolioMode = selectedMode;
            state.timelinePage = 1;
            markOverviewAndTimelineDirty();
            renderPortfolioForActiveTab(true);
        });
    });

    monthlyModeButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            const selectedMode = button.dataset.monthlyModeToggle;
            if (!selectedMode || selectedMode === state.currentMonthlyWorkbookMode) {
                return;
            }

            state.currentMonthlyWorkbookMode = selectedMode;
            state.dirtyPortfolioTabs.monthly = true;
            renderMonthlyModeButtons();
            updateMonthlyWorkbookCopy();

            if (state.activeTab === 'monthly') {
                renderPortfolioForActiveTab(true);
            }
        });
    });

    rows.forEach(function (row) {
        const orderInput = row.querySelector('[data-order-size]');
        if (!orderInput || orderInput.disabled) {
            return;
        }

        orderInput.addEventListener('input', function () {
            state.timelinePage = 1;
            markResultsDirty();
        });
        orderInput.addEventListener('change', function () {
            state.timelinePage = 1;
            markResultsDirty();
        });
    });

    applyPlanFilter();
    resetSummary();
    resetPortfolio();
    updateNormalizedModeCopy();
    syncUpdateResultsButton();
    setActiveTab(state.activeTab, true);
    calculateTable();
});

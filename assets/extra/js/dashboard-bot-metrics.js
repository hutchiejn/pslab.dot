(() => {
    'use strict';

    const ROOT_ID = 'botDashboardCharts';
    const EQUITY_ID = 'botDashboardEquityChart';
    const MONTHLY_ID = 'botDashboardMonthlyChart';
    const CONTRIBUTION_ID = 'botDashboardContributionChart';

    let charts = [];
    let equityDays = 90;

    function decodePayload(value) {
        if (!value) {
            return null;
        }

        try {
            const binary = atob(value);
            const bytes = Uint8Array.from(binary, (character) => character.charCodeAt(0));
            return JSON.parse(new TextDecoder().decode(bytes));
        } catch (error) {
            console.error('Unable to decode cached dashboard bot chart data.', error);
            return null;
        }
    }

    function theme(root) {
        const styles = getComputedStyle(root);
        const isLight = document.documentElement.dataset.theme === 'light';
        const text = styles.getPropertyValue('--acx-text').trim() || (isLight ? '#111827' : '#f0ebfb');
        const muted = styles.getPropertyValue('--acx-muted').trim() || (isLight ? '#293548' : '#b9b1ce');
        const border = styles.getPropertyValue('--acx-border').trim() || 'rgba(104, 79, 169, 0.28)';
        const accent = styles.getPropertyValue('--acx-accent').trim() || '#c8b8ff';
        const positive = styles.getPropertyValue('--acx-positive').trim() || '#22c55e';
        const negative = styles.getPropertyValue('--acx-negative').trim() || '#ef4444';

        return {
            text,
            muted,
            border,
            accent,
            positive,
            negative,
            font: getComputedStyle(document.body).fontFamily,
            tooltip: isLight ? '#ffffff' : (styles.getPropertyValue('--darkModeSecondaryColor').trim() || '#1e1439'),
            reducedMotion: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
            accentFill: 'rgba(139, 92, 246, 0.12)',
        };
    }

    function currency(value, decimals = 0) {
        const number = Number(value || 0);

        return `${number < 0 ? '-' : ''}${Math.abs(number).toLocaleString(undefined, {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals,
        })} USDT`;
    }

    function dateLabel(value) {
        const parts = String(value || '').split('-').map(Number);
        if (parts.length !== 3 || parts.some((part) => !Number.isFinite(part))) {
            return value;
        }

        return new Intl.DateTimeFormat(undefined, {
            month: 'short',
            day: 'numeric',
        }).format(new Date(parts[0], parts[1] - 1, parts[2]));
    }

    function monthLabel(value) {
        const parts = String(value || '').split('-').map(Number);
        if (parts.length !== 2 || parts.some((part) => !Number.isFinite(part))) {
            return value;
        }

        return new Intl.DateTimeFormat(undefined, {
            month: 'short',
            year: '2-digit',
        }).format(new Date(parts[0], parts[1] - 1, 1));
    }

    function baseOptions(colors) {
        return {
            responsive: true,
            maintainAspectRatio: false,
            animation: {
                duration: colors.reducedMotion ? 0 : 260,
            },
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    display: false,
                },
                tooltip: {
                    backgroundColor: colors.tooltip,
                    titleColor: colors.text,
                    bodyColor: colors.text,
                    borderColor: colors.border,
                    borderWidth: 1,
                    padding: 11,
                    displayColors: false,
                },
            },
        };
    }

    function axis(colors, beginAtZero = false) {
        return {
            beginAtZero,
            border: {
                display: false,
            },
            grid: {
                color: colors.border,
                drawTicks: false,
            },
            ticks: {
                color: colors.muted,
                padding: 8,
                font: {
                    size: 11,
                    family: colors.font,
                },
            },
        };
    }

    function setEmptyState(root, key, empty, title = '', copy = '') {
        const target = root.querySelector(`[data-chart-empty="${key}"]`);
        if (!target) {
            return;
        }

        target.classList.toggle('d-none', !empty);

        const titleNode = target.querySelector('[data-chart-empty-title]');
        const copyNode = target.querySelector('[data-chart-empty-copy]');

        if (titleNode && title) {
            titleNode.textContent = title;
        }

        if (copyNode && copy) {
            copyNode.textContent = copy;
        }
    }

    function emptyCopy(hasTrades) {
        if (hasTrades) {
            return {
                title: 'Chart data is updating',
                copy: 'Your closed-trade metrics are ready. This chart will appear after the background chart cache refresh completes.',
            };
        }

        return {
            title: 'No closed trades yet',
            copy: 'This chart will appear after one of your bots closes its first trade.',
        };
    }

    function destroyCharts() {
        charts.forEach((chart) => chart.destroy());
        charts = [];
    }

    function expandEquitySeries(data) {
        const normalized = (Array.isArray(data) ? data : []).map((point, index) => ({
            x: index,
            value: Number(point?.value || 0),
            date: point?.date || '',
            tooltipLabel: point?.date ? dateLabel(point.date) : '',
            synthetic: false,
        }));

        if (normalized.length < 2) {
            return normalized;
        }

        const expanded = [normalized[0]];

        for (let index = 1; index < normalized.length; index += 1) {
            const previous = normalized[index - 1];
            const current = normalized[index];

            const crossesZero =
                (previous.value > 0 && current.value < 0) ||
                (previous.value < 0 && current.value > 0);

            if (crossesZero) {
                const denominator = previous.value - current.value;
                const crossingFraction = denominator === 0
                    ? 0.5
                    : Math.min(Math.max(previous.value / denominator, 0), 1);

                expanded.push({
                    x: (index - 1) + crossingFraction,
                    value: 0,
                    date: current.date,
                    tooltipLabel: `Between ${dateLabel(previous.date)} and ${dateLabel(current.date)}`,
                    synthetic: true,
                });
            }

            expanded.push(current);
        }

        return expanded;
    }

    function equitySegmentBorderColor(context, colors) {
        const start = Number(context.p0?.parsed?.y ?? 0);
        const end = Number(context.p1?.parsed?.y ?? 0);

        if (!Number.isFinite(start) || !Number.isFinite(end)) {
            return colors.positive;
        }

        // Zero belongs to the positive/green zone unless the segment is
        // travelling from zero into an actual negative value.
        if (start < 0 || end < 0) {
            return colors.negative;
        }

        return colors.positive;
    }


    function renderEquity(root, data, colors, hasTrades) {
        const canvas = document.getElementById(EQUITY_ID);
        if (!canvas) {
            return;
        }

        const empty = !hasTrades || !Array.isArray(data) || data.length === 0;
        const message = emptyCopy(hasTrades);

        setEmptyState(root, 'equity', empty, message.title, message.copy);
        canvas.classList.toggle('d-none', empty);

        if (empty) {
            return;
        }

        const series = expandEquitySeries(data);
        const options = baseOptions(colors);
        options.scales = {
            x: {
                ...axis(colors),
                type: 'linear',
                min: 0,
                max: Math.max(data.length - 1, 1),
                grid: {
                    display: false,
                },
                ticks: {
                    ...axis(colors).ticks,
                    maxTicksLimit: 7,
                    maxRotation: 0,
                    callback(value) {
                        const index = Math.min(
                            Math.max(Math.round(Number(value || 0)), 0),
                            Math.max(data.length - 1, 0)
                        );
                        return data[index]?.date ? dateLabel(data[index].date) : '';
                    },
                },
            },
            y: {
                ...axis(colors),
                ticks: {
                    ...axis(colors).ticks,
                    callback: (value) => currency(value, Number.isInteger(Number(value)) ? 0 : 2),
                },
            },
        };
        options.plugins.tooltip.callbacks = {
            title: (items) => items[0]?.raw?.tooltipLabel || '',
            label: (context) => `Cumulative P&L: ${currency(context.parsed.y, 2)}`,
        };

        charts.push(new Chart(canvas, {
            type: 'line',
            data: {
                datasets: [{
                    data: series.map((point) => ({
                        x: point.x,
                        y: point.value,
                        date: point.date,
                        tooltipLabel: point.tooltipLabel,
                        synthetic: point.synthetic,
                    })),
                    borderColor: colors.positive,
                    backgroundColor: colors.accentFill,
                    borderWidth: 2,
                    pointRadius: (context) => context.dataIndex === series.length - 1 ? 3 : 0,
                    pointHoverRadius: 4,
                    pointHitRadius: 12,
                    pointHoverBackgroundColor(context) {
                        return Number(context.raw?.y || 0) >= 0 ? colors.positive : colors.negative;
                    },
                    pointHoverBorderColor: '#ffffff',
                    pointHoverBorderWidth: 2,
                    fill: {
                        target: {
                            value: 0,
                        },
                        above: 'rgba(34, 197, 94, 0.14)',
                        below: 'rgba(239, 68, 68, 0.14)',
                    },
                    tension: 0,
                    segment: {
                        borderColor: (context) => equitySegmentBorderColor(context, colors),
                    },
                }],
            },
            options,
        }));
    }

    function renderMonthly(root, data, colors, hasTrades) {
        const canvas = document.getElementById(MONTHLY_ID);
        if (!canvas) {
            return;
        }

        const empty = !hasTrades || !Array.isArray(data) || data.length === 0;
        const message = emptyCopy(hasTrades);

        setEmptyState(root, 'monthly', empty, message.title, message.copy);
        canvas.classList.toggle('d-none', empty);

        if (empty) {
            return;
        }

        const options = baseOptions(colors);
        options.scales = {
            x: {
                ...axis(colors),
                grid: {
                    display: false,
                },
                ticks: {
                    ...axis(colors).ticks,
                    maxRotation: 0,
                },
            },
            y: {
                ...axis(colors, true),
                ticks: {
                    ...axis(colors).ticks,
                    callback: (value) => currency(value, Number.isInteger(Number(value)) ? 0 : 2),
                },
            },
        };
        options.plugins.tooltip.callbacks = {
            label: (context) => `Monthly P&L: ${currency(context.parsed.y, 2)}`,
        };

        const values = data.map((point) => Number(point.value || 0));

        charts.push(new Chart(canvas, {
            type: 'bar',
            data: {
                labels: data.map((point) => monthLabel(point.month)),
                datasets: [{
                    data: values,
                    backgroundColor: values.map((value) => value >= 0 ? colors.positive : colors.negative),
                    borderWidth: 0,
                    borderRadius: 5,
                    maxBarThickness: 32,
                }],
            },
            options,
        }));
    }

    function renderContribution(root, data, colors) {
        const canvas = document.getElementById(CONTRIBUTION_ID);
        if (!canvas) return;
        const empty = !Array.isArray(data) || data.length === 0;
        const message = emptyCopy(Number(root.dataset.totalTrades || 0) > 0);
        setEmptyState(root, 'contribution', empty, message.title, message.copy);
        canvas.classList.toggle('d-none', empty);
        if (empty) return;
        const values = data.map(row => Number(row.value || 0));
        const maximum = Math.max(...values.map(Math.abs), 1);
        const options = baseOptions(colors);
        options.indexAxis = 'y';
        options.layout = { padding: { top: 12 } };
        options.interaction = { mode: 'index', axis: 'y', intersect: false };
        options.scales = { x: { display: false, min: 0, max: maximum }, y: { display: false } };
        options.plugins.tooltip.filter = context => context.datasetIndex === 1;
        options.plugins.tooltip.callbacks = {
            title: items => items[0]?.label || '',
            label: context => currency(values[context.dataIndex], 2) + ' across ' + Number(data[context.dataIndex]?.trades || 0) + ' closed trades',
        };
        charts.push(new Chart(canvas, {
            type: 'bar',
            data: { labels: data.map(row => row.name || 'Bot'), datasets: [
                { data: values.map(() => maximum), backgroundColor: colors.border, grouped: false, maxBarThickness: 3, borderRadius: 3 },
                { data: values.map(Math.abs), backgroundColor: values.map(value => value >= 0 ? colors.positive : colors.negative), grouped: false, maxBarThickness: 3, borderRadius: 3 },
            ] },
            options,
            plugins: [{ id: 'contributionRowLabels', afterDatasetsDraw(chart) {
                const ctx = chart.ctx, area = chart.chartArea;
                ctx.save(); ctx.font = '600 9px ' + colors.font; ctx.textBaseline = 'bottom';
                chart.getDatasetMeta(1).data.forEach((bar, index) => {
                    const value = currency(values[index], 2);
                    const available = Math.max(25, area.width - ctx.measureText(value).width - 14);
                    let label = String(data[index].name || 'Bot');
                    if (ctx.measureText(label).width > available) {
                        while (label.length > 1 && ctx.measureText(label + '…').width > available) label = label.slice(0, -1);
                        label += '…';
                    }
                    ctx.textAlign = 'left'; ctx.fillStyle = colors.text; ctx.fillText(label, area.left, bar.y - 6);
                    ctx.textAlign = 'right'; ctx.fillStyle = values[index] >= 0 ? colors.positive : colors.negative; ctx.fillText(value, area.right, bar.y - 6);
                });
                ctx.restore();
            } }],
        }));
    }

    function renderAllocation(root, rows, colors) {
        const canvas = document.getElementById('botDashboardAllocationChart');
        const data = (Array.isArray(rows) ? rows : []).filter(row => Number.isFinite(Number(row.value)) && Number(row.value) > 0);
        if (!canvas || !data.length) return;
        const palette = [colors.accent, colors.positive, '#eab308', '#38bdf8', '#e879f9', '#94a3b8'];
        root.querySelectorAll('.acx-allocation-dot').forEach((dot, index) => { dot.style.backgroundColor = palette[index % palette.length]; });
        const options = baseOptions(colors);
        options.cutout = '72%';
        options.plugins.tooltip.callbacks = { label: context => `${context.label}: ${currency(context.parsed, 2)}` };
        charts.push(new Chart(canvas, {
            type: 'doughnut',
            data: { labels: data.map(row => row.symbol), datasets: [{ data: data.map(row => Number(row.value)), backgroundColor: data.map((_, index) => palette[index % palette.length]), borderWidth: 0, hoverOffset: 3 }] },
            options,
            plugins: [{ id: 'allocationCenter', afterDraw(chart) {
                const area = chart.chartArea;
                if (!area) return;
                const ctx = chart.ctx;
                ctx.save(); ctx.textAlign = 'center'; ctx.fillStyle = colors.text;
                ctx.font = `600 11px ${colors.font}`;
                ctx.fillText(String(data[0].symbol), (area.left + area.right) / 2, (area.top + area.bottom) / 2);
                ctx.fillStyle = colors.muted; ctx.font = `9px ${colors.font}`;
                ctx.fillText('Top allocation', (area.left + area.right) / 2, (area.top + area.bottom) / 2 + 15);
                ctx.restore();
            } }],
        }));
    }

    function bindDashboard(dashboard) {
        if (!dashboard || dashboard.dataset.tradingBound === 'true') return;
        dashboard.dataset.tradingBound = 'true';
        dashboard.addEventListener('click', event => {
            const range = event.target.closest('[data-equity-days]');
            if (range) {
                const days = Number(range.dataset.equityDays);
                if (![7, 30, 90, 365].includes(days)) return;
                equityDays = days;
                dashboard.querySelectorAll('[data-equity-days]').forEach(button => {
                    const selected = button === range;
                    button.classList.toggle('is-active', selected);
                    button.setAttribute('aria-pressed', String(selected));
                });
                render();
            }
            const filter = event.target.closest('[data-dashboard-activity-filter]');
            if (filter) {
                let visible = 0;
                dashboard.querySelectorAll('[data-dashboard-activity-source]').forEach(row => {
                    row.hidden = filter.dataset.dashboardActivityFilter !== 'all' && row.dataset.dashboardActivitySource !== filter.dataset.dashboardActivityFilter;
                    if (!row.hidden) visible++;
                });
                dashboard.querySelectorAll('[data-dashboard-activity-filter]').forEach(button => {
                    button.classList.toggle('is-active', button === filter);
                    button.setAttribute('aria-pressed', String(button === filter));
                });
                const empty = dashboard.querySelector('[data-dashboard-activity-empty]');
                if (empty) empty.hidden = visible > 0;
            }
        });
        const modal = document.getElementById('dashboardBotStatusModal');
        if (modal) modal.addEventListener('show.bs.modal', event => {
            const trigger = event.relatedTarget;
            const formId = trigger?.dataset.formId;
            const action = trigger?.dataset.botAction;
            const form = formId ? document.getElementById(formId) : null;
            if (!form || !['pause', 'resume'].includes(action)) { event.preventDefault(); return; }
            modal.querySelector('[data-dashboard-status-title]').textContent = `${action === 'pause' ? 'Pause' : 'Resume'} ${trigger.dataset.botName}?`;
            modal.querySelector('[data-dashboard-status-copy]').textContent = action === 'pause'
                ? 'Any open position will be closed first. Confirm to pause this bot.'
                : 'TradingView alerts can be processed again as soon as activation checks finish. Confirm to resume this bot.';
            modal.querySelector('[data-dashboard-status-confirm]').setAttribute('form', formId);
        });
    }

    function render() {
        const root = document.getElementById(ROOT_ID);
        if (!root) return;
        bindDashboard(root.closest('.acx-dashboard'));
        if (typeof Chart === 'undefined') return;

        const payload = decodePayload(root.dataset.chartPayload) || {};

        destroyCharts();

        const colors = theme(root.closest('.acx-dashboard') || root);
        const totalTrades = Number(root.dataset.totalTrades || 0);
        const hasTrades = totalTrades > 0;

        const equity = Array.isArray(payload.equity_curve) ? payload.equity_curve.slice(-equityDays) : [];
        const windowLabel = root.querySelector('[data-equity-window]');
        if (windowLabel) windowLabel.textContent = String(Math.min(equityDays, equity.length || equityDays));
        const equityCanvas = document.getElementById(EQUITY_ID);
        if (equityCanvas) equityCanvas.setAttribute('aria-label', `Cumulative profit and loss over ${equity.length} recorded daily points`);
        renderEquity(root, equity, colors, hasTrades);
        renderMonthly(root, Array.isArray(payload.monthly_pnl) ? payload.monthly_pnl : [], colors, hasTrades);
        renderContribution(root, Array.isArray(payload.bot_contributions) ? payload.bot_contributions : [], colors);
        renderAllocation(root, decodePayload(root.dataset.pairAllocation), colors);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render);
    else render();
    window.addEventListener('pscriptlab:themechange', () => requestAnimationFrame(render));
})();

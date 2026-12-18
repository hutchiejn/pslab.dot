/* Read-only, per-position unrealized P&L refresh for the Positions table. */
(function () {
    function ready(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback, { once: true });
        } else {
            callback();
        }
    }

    function formatPnl(value) {
        const decimalPlaces = value !== 0 && Math.abs(value) < 0.0001 ? 6 : value !== 0 && Math.abs(value) < 1 ? 4 : 2;
        return (value > 0 ? '+' : '') + value.toLocaleString(undefined, {
            minimumFractionDigits: decimalPlaces,
            maximumFractionDigits: decimalPlaces,
        }) + ' USDT';
    }

    function monitorMoney(value) {
        if (typeof value !== 'number' || !Number.isFinite(value)) return '—';
        return formatPnl(value);
    }

    function monitorNumber(value, places) {
        if (typeof value !== 'number' || !Number.isFinite(value)) return '—';
        return value.toFixed(places).replace(/\.?0+$/, '') || '0';
    }

    function updateMonitor(monitor, data) {
        if (!monitor || typeof monitor.querySelector !== 'function') return;
        const setText = (selector, value) => {
            const element = monitor.querySelector(selector);
            if (element) element.textContent = value;
            return element;
        };
        const valid = data && typeof data === 'object';
        const selector = monitor.querySelector('[data-bot-monitor-scope]');
        const scope = selector && selector.value ? selector.value : 'overall';
        const scopedTarget = valid && Array.isArray(data.targets) && scope !== 'overall'
            ? data.targets.find(target => String(target.id) === scope) : null;
        const scoped = scope !== 'overall';
        const scopeAvailable = scopedTarget && !data.limited && scopedTarget.position_count <= 1 &&
            (scopedTarget.position_count === 0 || typeof scopedTarget.pnl === 'number' && Number.isFinite(scopedTarget.pnl));
        const totalValue = scoped ? (scopeAvailable ? scopedTarget.position_count === 0 ? 0 : scopedTarget.pnl : null)
            : valid && data.complete ? data.combined_pnl : null;
        const roiValue = scoped ? (scopeAvailable ? scopedTarget.roi : null)
            : valid && data.complete ? data.combined_roi : null;
        setText('[data-bot-monitor-total-label]', scoped ? 'Exchange unrealized P&L' : 'Combined unrealized P&L');
        setText('[data-bot-monitor-roi-label]', scoped ? 'Exchange ROI' : 'Combined ROI');
        const money = setText('[data-bot-monitor-total]', monitorMoney(totalValue));
        if (money) {
            money.classList.remove('text-success', 'text-danger', 'bot-muted');
            money.classList.add(typeof totalValue !== 'number' ? 'bot-muted' : totalValue > 0 ? 'text-success' : totalValue < 0 ? 'text-danger' : 'bot-muted');
        }
        const scopeLabel = scoped && scopedTarget ? (scopedTarget.position_count === 0 ? 'No open position' :
            (data.limited ? 'Inventory incomplete' : scopedTarget.status === 'live' ? 'Exchange-reported P&L' :
                scopedTarget.status === 'estimated' ? 'Estimated P&L' : 'Unavailable')) : null;
        setText('[data-bot-monitor-status]', valid ? (scopeLabel || data.label) : 'Data unavailable');
        setText('[data-bot-monitor-completeness]', !valid ? 'Unable to refresh exchange positions; total withheld' :
            scoped ? (data.limited ? 'Open-position inventory is incomplete' :
                scopedTarget ? scopedTarget.message : 'Exchange unavailable') : data.description);
        setText('[data-bot-monitor-roi]', typeof roiValue === 'number' && Number.isFinite(roiValue)
            ? (roiValue > 0 ? '+' : '') + roiValue.toFixed(2) + '%' : '—');
        setText('[data-bot-monitor-roi-note]', !valid ? 'Exchange margin unavailable' :
            scoped ? 'Requires verified current exchange margin' : data.roi_description);
        const openCount = scoped ? (scopedTarget ? scopedTarget.position_count : null) : valid ? data.total_open : null;
        const availableCount = scoped ? (scopeAvailable && scopedTarget.position_count ? 1 : 0) :
            valid ? data.available_count : null;
        setText('[data-bot-monitor-open]', Number.isInteger(openCount) ? String(openCount) : '—');
        setText('[data-bot-monitor-coverage]', Number.isInteger(openCount) && Number.isInteger(availableCount)
            ? availableCount + ' / ' + openCount : '—');
        const checkedAt = valid && data.checked_at ? new Date(data.checked_at) : null;
        setText('[data-bot-monitor-refreshed]', checkedAt && !Number.isNaN(checkedAt.getTime())
            ? 'Last checked ' + checkedAt.toLocaleString() : 'Not currently verified');

        const byTarget = new Map(valid && Array.isArray(data.targets)
            ? data.targets.map(item => [String(item.id), item]) : []);
        monitor.querySelectorAll('[data-bot-monitor-target]').forEach(row => {
            const rowId = row.getAttribute('data-bot-monitor-target');
            row.hidden = scoped && rowId !== scope;
            const result = byTarget.get(rowId);
            const pnl = result && typeof result.pnl === 'number' && Number.isFinite(result.pnl) ? result.pnl : null;
            const output = row.querySelector('[data-bot-monitor-target-pnl]');
            if (output) {
                output.textContent = monitorMoney(pnl);
                output.classList.remove('text-success', 'text-danger', 'bot-muted');
                output.classList.add(pnl === null ? 'bot-muted' : pnl > 0 ? 'text-success' : pnl < 0 ? 'text-danger' : 'bot-muted');
            }
            const message = row.querySelector('[data-bot-monitor-target-message]');
            if (message) message.textContent = result ? result.message : 'Exchange data unavailable';
            const roi = row.querySelector('[data-bot-monitor-target-roi]');
            if (roi) roi.textContent = result && typeof result.roi === 'number' && Number.isFinite(result.roi)
                ? 'ROI ' + (result.roi > 0 ? '+' : '') + result.roi.toFixed(2) + '%' : 'ROI —';
            const position = row.querySelector('[data-bot-monitor-target-position]');
            if (position) {
                if (!result || !Number.isInteger(result.position_count)) {
                    position.textContent = 'Position unavailable';
                } else if (result.position_count === 0) {
                    position.textContent = data.limited ? 'Inventory incomplete' : 'No active position';
                } else if (result.position_count !== 1) {
                    position.textContent = 'Multiple open records · review reconciliation';
                } else if (typeof result.quantity === 'number' && Number.isFinite(result.quantity) &&
                    typeof result.entry === 'number' && Number.isFinite(result.entry)) {
                    const unit = typeof monitor.getAttribute === 'function'
                        ? monitor.getAttribute('data-bot-monitor-quantity-unit') || 'contracts' : 'contracts';
                    position.textContent = String(result.side || '—').toUpperCase() + ' · ' +
                        monitorNumber(result.quantity, 8) + ' ' + unit + ' · Entry ' + monitorNumber(result.entry, 6);
                } else {
                    position.textContent = 'Position details unavailable';
                }
            }
        });
    }

    function updateRow(row, result) {
        const output = row.querySelector('[data-bot-position-pnl]');
        const meta = row.querySelector('[data-bot-position-pnl-meta]');
        if (!output || !meta) return;

        const live = result && (result.status === 'live' || result.status === 'estimated');
        const value = live && typeof result.pnl === 'number' && Number.isFinite(result.pnl)
            ? result.pnl : null;
        output.classList.remove('text-success', 'text-danger', 'bot-muted');
        output.classList.add(value === null ? 'bot-muted' : value > 0 ? 'text-success' : value < 0 ? 'text-danger' : 'bot-muted');
        output.textContent = value === null ? '—' : formatPnl(value);

        // DOM nodes are created using textContent: exchange messages are never HTML.
        meta.replaceChildren();
        const label = document.createElement('span');
        label.textContent = result && result.message ? result.message : 'Exchange P&L unavailable';
        meta.appendChild(label);
        if (value !== null && result.calculated_at) {
            const date = new Date(result.calculated_at);
            if (!Number.isNaN(date.getTime())) {
                const updated = document.createElement('div');
                updated.textContent = 'Updated ' + date.toLocaleString();
                meta.appendChild(updated);
            }
        }
    }

    ready(function () {
        const currentTable = () => document.querySelector('[data-bot-position-snapshot-url]');
        const table = currentTable();
        if (!table || table.dataset.botPositionRefreshReady === '1') return;
        table.dataset.botPositionRefreshReady = '1';
        const url = table.getAttribute('data-bot-position-snapshot-url');
        if (!url) return;
        let pending = false;
        let refreshAgain = false;
        let lastMonitorData = null;
        const monitorCandidate = document.querySelector('[data-bot-live-pnl-monitor]');
        const monitor = monitorCandidate && typeof monitorCandidate.querySelector === 'function' ? monitorCandidate : null;
        const initial = monitor && monitor.querySelector('[data-bot-monitor-initial]');
        if (initial && initial.textContent) {
            try { lastMonitorData = JSON.parse(initial.textContent); } catch (_ignored) { lastMonitorData = null; }
        }
        const pane = typeof table.closest === 'function' ? table.closest('#bot-positions-pane') : null;

        async function refresh() {
            if (pending) { refreshAgain = true; return; }
            const liveTable = currentTable();
            if (document.hidden || !liveTable || !liveTable.isConnected || (pane && !pane.classList.contains('active'))) return;
            const rows = Array.from(liveTable.querySelectorAll('tr[data-bot-position-id]')).filter(
                row => Boolean(row.querySelector('[data-bot-position-pnl]'))
            );
            if (!rows.length && !monitor) return;
            pending = true;
            try {
                const response = await fetch(url, {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) throw new Error('Snapshot request failed');
                const payload = await response.json();
                const snapshots = payload && payload.success && payload.data && payload.data.positions_pnl;
                if (!snapshots || typeof snapshots !== 'object') throw new Error('Position snapshots missing');
                rows.forEach(row => {
                    const id = row.getAttribute('data-bot-position-id');
                    updateRow(row, Object.prototype.hasOwnProperty.call(snapshots, id)
                        ? snapshots[id] : null);
                });
                lastMonitorData = payload.data.live_pnl_monitor || null;
                updateMonitor(monitor, lastMonitorData);
            } catch (error) {
                lastMonitorData = null;
                rows.forEach(row => updateRow(row, null));
                updateMonitor(monitor, null);
            } finally {
                pending = false;
                // A fragment may have changed while the previous read-only snapshot
                // was in flight. Always refresh those new rows once the request ends.
                if (refreshAgain) { refreshAgain = false; refresh(); }
            }
        }

        // Page load is already server-rendered. Poll only after the first interval,
        // and stop activity automatically when this tab is in the background.
        window.setInterval(refresh, 30000);
        // Reloading just the Positions fragment creates new row elements.
        // Reuse this read-only P&L pipeline immediately, without a page reload.
        document.addEventListener('bot:positions-updated', refresh);
        const scopeSelector = monitor && monitor.querySelector('[data-bot-monitor-scope]');
        // Switching exchange scopes only reprojects the last response: no extra API request.
        // Scheduled polling and visibility/tab changes still fetch fresh data.
        if (scopeSelector) scopeSelector.addEventListener('change', function () {
            updateMonitor(monitor, lastMonitorData);
        });
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) refresh();
        });
        document.addEventListener('shown.bs.tab', function (event) {
            if (event.target && event.target.id === 'bot-positions-tab') refresh();
        });
    });
})();

// Read-only Bot Details overview: local tab presentation and saved-history charts.
// No network calls, account mutations or trading actions.
(function () {
    function init() {
        const root = document.querySelector('[data-bot-target-overview]');
        if (!root || root.dataset.overviewInitialized === 'true') return;
        root.dataset.overviewInitialized = 'true';

        const tabs = Array.from(root.querySelectorAll('[data-overview-tab]'));
        const panels = Array.from(root.querySelectorAll('[data-overview-panel]'));
        const dataElement = root.querySelector('[data-bot-overview-series]');
        let series = {};
        try {
            series = JSON.parse(dataElement?.textContent || '{}');
        } catch (_) {
            series = {};
        }

        const rendered = new Map();

        function chartFor(key) {
            if (rendered.has(key)) {
                rendered.get(key)?.resize();
                return;
            }
            const panel = panels.find((node) => node.dataset.overviewPanel === key);
            const canvas = panel?.querySelector('canvas[data-overview-chart]');
            const points = Array.isArray(series[key]) ? series[key] : [];
            if (!canvas || !points.length) return;
            if (typeof window.Chart !== 'function') {
                const message = panel.querySelector('[data-overview-chart-status]');
                if (message) {
                    message.hidden = false;
                    message.textContent = 'Chart library unavailable. Exchange statistics remain accessible above.';
                }
                return;
            }
            const values = points.map((point) => Number(point.value));
            const context = canvas.getContext('2d');
            if (!context) return;
            const last = values[values.length - 1] || 0;
            const color = last < 0 ? '#ed6b75' : '#25c6a7';
            let chart;
            try {
                chart = new window.Chart(context, {
                type: 'line',
                data: {
                    labels: points.map((point) => String(point.label || 'Trade')),
                    datasets: [{
                        label: 'Recorded cumulative closed P&L (USDT)',
                        data: values,
                        borderColor: color,
                        backgroundColor: 'rgba(37, 198, 167, 0.07)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.3,
                        pointRadius: points.length > 16 ? 0 : 2,
                        pointHitRadius: 12
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { ticks: { color: '#9ca3af', maxTicksLimit: 6, maxRotation: 0 }, grid: { display: false } },
                        y: { ticks: { color: '#9ca3af', maxTicksLimit: 5 }, grid: { color: 'rgba(140,149,160,.12)' } }
                    }
                }
            });
            } catch (error) {
                const message = panel.querySelector('[data-overview-chart-status]');
                if (message) {
                    message.hidden = false;
                    message.textContent = 'Chart could not be displayed. Exchange statistics remain accessible above.';
                }
                console.warn('Unable to render Bot Details overview chart', error);
                return;
            }
            rendered.set(key, chart);
            const message = panel.querySelector('[data-overview-chart-status]');
            if (message) message.hidden = true;
        }

        function select(key, focus = false) {
            if (!tabs.some((tab) => tab.dataset.overviewTab === key)) return;
            tabs.forEach((tab) => {
                const active = tab.dataset.overviewTab === key;
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-selected', String(active));
                tab.tabIndex = active ? 0 : -1;
                if (active && focus) tab.focus();
            });
            panels.forEach((panel) => {
                panel.hidden = panel.dataset.overviewPanel !== key;
            });
            chartFor(key);
        }

        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => select(tab.dataset.overviewTab));
            tab.addEventListener('keydown', (event) => {
                if (!['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(event.key)) return;
                event.preventDefault();
                const targetIndex = event.key === 'Home' ? 0
                    : event.key === 'End' ? tabs.length - 1
                    : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                select(tabs[targetIndex].dataset.overviewTab, true);
            });
        });

        // Navigation to the existing webhook panel should reveal its preserved setup fields.
        const webhookDisclosure = document.getElementById('botWebhookTemplatesDisclosure');
        if (webhookDisclosure) {
            document.querySelectorAll('a[href="#webhook-setup"], a[href="#botWebhookTemplatesDisclosure"]').forEach((link) => {
                link.addEventListener('click', () => { webhookDisclosure.open = true; });
            });
            if (window.location.hash === '#webhook-setup' || window.location.hash === '#botWebhookTemplatesDisclosure') {
                webhookDisclosure.open = true;
            }
        }

        select('overall');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();

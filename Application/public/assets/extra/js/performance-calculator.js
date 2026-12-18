/**
 * Performance Calculator - Hybrid Approach
 * Handles ONLY charts and interactive features
 * All HTML is rendered server-side via Blade templates
 */

class PerformanceCalculator {
    constructor() {
        // Centralized chart ownership
        this.charts = {
            raw: null,
            drawdown: null,
            peak: null,
            cumulative: null
        };
        
        // Store metrics data for chart rendering
        this.metricsData = null;
        
        // Chart tab activation counter to invalidate stale activations
        this.chartActivationId = 0;
        
        this.init();
    }
    
    init() {
        // Check if we should open Performance tab (after recalculation)
        if (window.location.hash === '#performance-tab') {
            const perfTabButton = document.querySelector('#performance-tab');
            if (perfTabButton) {
                // Trigger Bootstrap tab
                const tab = new bootstrap.Tab(perfTabButton);
                tab.show();
                
                // Remove hash from URL after opening tab
                history.replaceState(null, null, ' ');
            }
        }
        
        // Load metrics data from hidden input
        const metricsInput = document.getElementById('performanceMetricsData');
        
        if (metricsInput && metricsInput.value) {
            try {
                this.metricsData = JSON.parse(metricsInput.value);
                console.log('Performance metrics loaded for charts');
                
                // Setup interactive features
                this.setupTabListeners();
                this.setupNoTradingDaysToggle();
                this.reinitializeTableLoadMore();
                
                // Render initial chart (Raw P&L) after a short delay
                if (typeof Chart !== 'undefined') {
                    requestAnimationFrame(() => {
                        const chartActivation = ++this.chartActivationId;
                        this.renderTabChart('raw', chartActivation);
                    });
                }
            } catch (error) {
                console.error('Failed to parse performance metrics data:', error);
            }
        }
        
        // Setup calculate button
        this.setupCalculateButton();
        this.setupThemeListener();
    }

    setupThemeListener() {
        window.addEventListener('pscriptlab:themechange', () => {
            const activeTab = document.querySelector('#chartsTabNav button.active');
            const chartType = this.getChartTypeFromTarget(activeTab?.getAttribute('data-bs-target'));
            if (!chartType || !this.metricsData) return;

            const chartActivation = ++this.chartActivationId;
            requestAnimationFrame(() => this.renderTabChart(chartType, chartActivation));
        });
    }
    
    setupCalculateButton() {
        const calculateBtn = document.getElementById('calculatePerformanceBtn');
        if (!calculateBtn) return;
        
        calculateBtn.addEventListener('click', () => {
            // Check if this is a guest user (button has data-guest-action attribute)
            if (calculateBtn.hasAttribute('data-guest-action')) {
                // Don't calculate - let the guest modal handler take over
                return;
            }
            
            this.calculatePerformance();
        });
    }
    
    async calculatePerformance() {
        const orderSizeInput = document.getElementById('userOrderSize');
        const leverageInput = document.getElementById('userLeverage');
        const loadingDiv = document.getElementById('performanceLoading');
        const errorDiv = document.getElementById('performanceError');
        const errorMessage = document.getElementById('performanceErrorMessage');
        const resultsContainer = document.getElementById('performanceResults');
        const calculateBtn = document.getElementById('calculatePerformanceBtn');
        
        // Get values
        const orderSize = parseFloat(orderSizeInput.value);
        const leverage = parseFloat(leverageInput.value);
        
        // Validate
        if (!orderSize || orderSize < 0.01) {
            this.showError('Please enter a valid order size (minimum 0.01 USDT)');
            return;
        }
        
        if (!leverage || leverage < 1 || leverage > 125) {
            this.showError('Please enter a valid leverage (between 1 and 125)');
            return;
        }
        
        // Show loading
        loadingDiv.classList.remove('d-none');
        errorDiv.classList.add('d-none');
        calculateBtn.disabled = true;
        
        try {
            // Get current script slug from URL
            const pathParts = window.location.pathname.split('/');
            const slug = pathParts[pathParts.length - 1];
            
            // Make API request
            const response = await fetch(`/scripts/${slug}/calculate-performance`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    order_size: orderSize,
                    leverage: leverage
                })
            });
            
            // Check if response is JSON
            const contentType = response.headers.get('content-type');
            if (!contentType || !contentType.includes('application/json')) {
                const text = await response.text();
                console.error('Non-JSON response:', text);
                throw new Error('Server returned an invalid response. Please check the console for details.');
            }
            
            const data = await response.json();
            
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Failed to calculate performance');
            }
            
            // Update metrics data
            this.metricsData = data.data.metrics;
            const config = data.data.config;
            
            // Update hidden input for charts
            const metricsInput = document.getElementById('performanceMetricsData');
            if (metricsInput) {
                metricsInput.value = JSON.stringify(this.metricsData);
            }
            
            // Update the results container with new HTML
            if (data.data.html) {
                resultsContainer.innerHTML = data.data.html;
                resultsContainer.classList.remove('d-none');
            }
            
            // Re-setup interactive features
            this.setupTabListeners();
            this.setupNoTradingDaysToggle();
            
            // Re-initialize TableLoadMore if it exists
            this.reinitializeTableLoadMore();
            
            // Destroy existing charts
            Object.keys(this.charts).forEach(key => {
                if (this.charts[key]) {
                    this.charts[key].destroy();
                    this.charts[key] = null;
                }
            });
            
            // Render initial chart (Raw P&L)
            if (typeof Chart !== 'undefined') {
                requestAnimationFrame(() => {
                    const chartActivation = ++this.chartActivationId;
                    this.renderTabChart('raw', chartActivation);
                });
            }
            
            // Hide loading
            loadingDiv.classList.add('d-none');
            calculateBtn.disabled = false;
            
            // Scroll to results
            resultsContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            
        } catch (error) {
            console.error('Calculation error:', error);
            this.showError(error.message || 'Failed to calculate performance. Please try again.');
            loadingDiv.classList.add('d-none');
            calculateBtn.disabled = false;
        }
    }
    
    showError(message) {
        const errorDiv = document.getElementById('performanceError');
        const errorMessage = document.getElementById('performanceErrorMessage');
        
        if (errorDiv && errorMessage) {
            errorMessage.textContent = message;
            errorDiv.classList.remove('d-none');
        }
    }
    
    setupTabListeners() {
        console.log('Setting up chart tab listeners');
        
        // Chart tabs
        const chartTabs = document.querySelectorAll('#chartsTabNav button[data-bs-toggle="tab"]');
        chartTabs.forEach(tab => {
            // When tab is shown, render its chart with activation token
            tab.addEventListener('shown.bs.tab', (e) => {
                const targetId = e.target.getAttribute('data-bs-target');
                const chartType = this.getChartTypeFromTarget(targetId);
                const currentActivation = ++this.chartActivationId;
                
                console.log('Chart tab shown:', targetId, 'chartType:', chartType, 'activation:', currentActivation);
                
                // Defer rendering until after Bootstrap transition completes
                requestAnimationFrame(() => {
                    // Guard: Check if this activation is still valid
                    if (currentActivation !== this.chartActivationId) {
                        console.log('Stale chart activation detected, skipping render:', chartType, currentActivation);
                        return;
                    }
                    
                    // Guard: Verify tab is still active
                    const container = document.querySelector(targetId);
                    if (!container || !container.classList.contains('show', 'active')) {
                        console.log('Chart tab no longer active, skipping render:', targetId);
                        return;
                    }
                    
                    this.renderTabChart(chartType, currentActivation);
                });
            });
            
            // When tab is hidden, destroy its chart
            tab.addEventListener('hidden.bs.tab', (e) => {
                const targetId = e.target.getAttribute('data-bs-target');
                const chartType = this.getChartTypeFromTarget(targetId);
                console.log('Chart tab hidden:', targetId, 'chartType:', chartType);
                this.onTabHidden(chartType);
            });
        });
    }
    
    getChartTypeFromTarget(targetId) {
        if (targetId === '#raw-pnl-content') return 'raw';
        if (targetId === '#drawdown-content') return 'drawdown';
        if (targetId === '#profit-peak-content') return 'peak';
        if (targetId === '#cumulative-pnl-content') return 'cumulative';
        return null;
    }
    
    onTabHidden(chartType) {
        if (!chartType) return;
        
        console.log('Hiding tab and destroying chart:', chartType);
        
        // Destroy the chart
        if (this.charts[chartType]) {
            this.charts[chartType].destroy();
            this.charts[chartType] = null;
        }
    }
    
    renderTabChart(chartType, activationId) {
        // Guard: Check activation is still valid
        if (activationId !== this.chartActivationId) {
            console.log('Chart render cancelled - stale activation:', chartType, activationId);
            return;
        }
        
        if (!chartType || !this.metricsData) {
            console.log('Cannot render chart:', chartType, 'metricsData:', !!this.metricsData);
            return;
        }
        
        // Show the container first
        const targetId = this.getTargetFromChartType(chartType);
        const container = document.querySelector(targetId);
        if (!container) {
            console.log('Container not found:', targetId);
            return;
        }
        
        // Guard: Verify container is still active
        if (!container.classList.contains('show')) {
            console.log('Container no longer active, aborting chart render:', targetId);
            return;
        }
        
        console.log('Rendering chart:', chartType, 'activation:', activationId);
        
        // Guard before destroying existing chart
        if (activationId !== this.chartActivationId) {
            console.log('Activation invalidated before chart destroy');
            return;
        }
        
        // Destroy existing chart if it exists
        if (this.charts[chartType]) {
            console.log('Destroying existing chart before recreating:', chartType);
            this.charts[chartType].destroy();
            this.charts[chartType] = null;
        }
        
        // Final guard before creating chart
        if (activationId !== this.chartActivationId) {
            console.log('Activation invalidated before chart creation');
            return;
        }
        
        // Create the chart
        this.charts[chartType] = this.createChartForType(chartType, this.metricsData);
    }
    
    getTargetFromChartType(chartType) {
        if (chartType === 'raw') return '#raw-pnl-content';
        if (chartType === 'drawdown') return '#drawdown-content';
        if (chartType === 'peak') return '#profit-peak-content';
        if (chartType === 'cumulative') return '#cumulative-pnl-content';
        return null;
    }
    
    createChartForType(chartType, metrics) {
        const chartSeries = this.buildPeakDrawdownChartSeries(metrics);
        
        if (chartType === 'raw') {
            return this.createRawPnlChart(chartSeries.raw);
        } else if (chartType === 'drawdown') {
            return this.createDrawdownChart(chartSeries.drawdown);
        } else if (chartType === 'peak') {
            return this.createProfitAtPeakChart(chartSeries.peak);
        } else if (chartType === 'cumulative') {
            return this.createCumulativePnlChart(chartSeries.cumulative);
        }
        
        return null;
    }
    
    buildPeakDrawdownChartSeries(metrics) {
        const tradeBreakdown = Array.isArray(metrics.trade_breakdown) ? metrics.trade_breakdown : [];

        if (tradeBreakdown.length > 0) {
            return this.buildTradeBreakdownChartSeries(tradeBreakdown);
        }

        return this.buildDailyChartSeries(metrics);
    }

    buildTradeBreakdownChartSeries(tradeBreakdown) {
        const chronologicalTrades = this.sortTradeBreakdownChronologically(tradeBreakdown);
        const raw = [];
        const drawdown = [];
        const peak = [];
        const cumulative = [];

        let previousCumulative = 0;
        let highWaterMark = 0;

        chronologicalTrades.forEach((trade, index) => {
            const tradeNumber = trade.trade_number ?? (index + 1);
            const displayDate = trade.exit?.date || trade.entry?.date || '';
            const cumulativeValue = this.toNumber(trade.cumulative_pnl_usdt, previousCumulative);
            const rawValue = this.toNumber(trade.net_pnl_usdt, cumulativeValue - previousCumulative);
            const profitAtPeakValue = cumulativeValue > highWaterMark ? cumulativeValue - highWaterMark : 0;

            if (cumulativeValue > highWaterMark) {
                highWaterMark = cumulativeValue;
            }

            const drawdownValue = cumulativeValue - highWaterMark;
            const axisLabel = `#${tradeNumber}`;
            const tooltipTitle = `Trade #${tradeNumber} - ${this.formatChartDate(displayDate)}`;
            const signal = trade.direction || trade.exit?.signal || trade.entry?.signal || null;

            raw.push({
                axisLabel,
                tooltipTitle,
                value: rawValue,
                signal
            });

            drawdown.push({
                axisLabel,
                tooltipTitle,
                value: drawdownValue,
                signal
            });

            peak.push({
                axisLabel,
                tooltipTitle,
                value: profitAtPeakValue,
                signal
            });

            cumulative.push({
                axisLabel,
                tooltipTitle,
                value: cumulativeValue,
                signal
            });

            previousCumulative = cumulativeValue;
        });

        return { raw, drawdown, peak, cumulative };
    }

    buildDailyChartSeries(metrics) {
        const cumulativeSeries = Array.isArray(metrics.cumulative_pnl) ? metrics.cumulative_pnl : [];
        const rawSeries = Array.isArray(metrics.raw_pnl) ? metrics.raw_pnl : [];
        const drawdownSeries = Array.isArray(metrics.drawdown_series) ? metrics.drawdown_series : [];
        const profitAtNewPeakSeries = Array.isArray(metrics.profit_at_new_peak) ? metrics.profit_at_new_peak : [];

        const rawMap = new Map(rawSeries.map(point => [point.date, this.toNumber(point.value)]));
        const drawdownMap = new Map(drawdownSeries.map(point => [point.date, this.toNumber(point.value)]));
        const profitAtPeakMap = new Map(profitAtNewPeakSeries.map(point => [point.date, this.toNumber(point.value)]));

        const raw = [];
        const drawdown = [];
        const peak = [];
        const cumulative = [];

        let previousCumulative = 0;

        cumulativeSeries.forEach((point, index) => {
            const date = point.date;
            const cumulativeValue = this.toNumber(point.value, previousCumulative);
            const rawValue = rawMap.has(date)
                ? this.toNumber(rawMap.get(date))
                : (index === 0 ? cumulativeValue : cumulativeValue - previousCumulative);
            const drawdownValue = drawdownMap.has(date) ? this.toNumber(drawdownMap.get(date)) : 0;
            const profitAtPeakValue = profitAtPeakMap.has(date) ? this.toNumber(profitAtPeakMap.get(date)) : 0;
            const tooltipTitle = this.formatChartDate(date);
            const axisLabel = this.formatAxisDate(date);
            const signal = point.signal || null;

            raw.push({
                axisLabel,
                tooltipTitle,
                value: rawValue,
                signal
            });

            drawdown.push({
                axisLabel,
                tooltipTitle,
                value: drawdownValue,
                signal
            });

            peak.push({
                axisLabel,
                tooltipTitle,
                value: profitAtPeakValue,
                signal
            });

            cumulative.push({
                axisLabel,
                tooltipTitle,
                value: cumulativeValue,
                signal
            });

            previousCumulative = cumulativeValue;
        });

        return { raw, drawdown, peak, cumulative };
    }

    sortTradeBreakdownChronologically(tradeBreakdown) {
        return [...tradeBreakdown].sort((left, right) => {
            const leftDate = String(left.exit?.date || left.entry?.date || '');
            const rightDate = String(right.exit?.date || right.entry?.date || '');

            if (leftDate !== rightDate) {
                return leftDate.localeCompare(rightDate);
            }

            const leftTrade = this.toNumber(left.trade_number, 0);
            const rightTrade = this.toNumber(right.trade_number, 0);

            return leftTrade - rightTrade;
        });
    }

    parseChartDate(value) {
        if (!value) {
            return null;
        }

        if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
            const [year, month, day] = value.split('-').map(Number);
            return new Date(year, month - 1, day);
        }

        const normalized = typeof value === 'string' ? value.replace(' ', 'T') : value;
        const parsed = new Date(normalized);

        return Number.isNaN(parsed.getTime()) ? null : parsed;
    }

    formatAxisDate(value) {
        const date = this.parseChartDate(value);
        if (!date) {
            return value || '-';
        }

        return new Intl.DateTimeFormat('en-US', {
            month: 'short',
            day: 'numeric',
            year: '2-digit'
        }).format(date);
    }

    formatChartDate(value) {
        const date = this.parseChartDate(value);
        if (!date) {
            return value || '-';
        }

        const hasTime = typeof value === 'string' && value.includes(':');
        return new Intl.DateTimeFormat('en-US', hasTime ? {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        } : {
            month: 'short',
            day: 'numeric',
            year: 'numeric'
        }).format(date);
    }

    toNumber(value, fallback = 0) {
        const numeric = Number(value);
        return Number.isFinite(numeric) ? numeric : fallback;
    }

    prepareChartStage(canvas, pointCount, pixelsPerPoint = 18) {
        const stage = canvas.closest('.performance-chart-stage');
        if (!stage) {
            return;
        }

        const scrollContainer = canvas.closest('.performance-chart-scroll');
        const shell = canvas.closest('.performance-chart-shell');
        const viewportWidth = Math.max(
            scrollContainer ? scrollContainer.clientWidth : 0,
            shell ? shell.clientWidth : 0,
            720
        );
        const safePointCount = Math.max(pointCount, 1);
        const desiredWidth = Math.max(viewportWidth, Math.min(safePointCount * pixelsPerPoint, 32000));

        stage.style.width = `${desiredWidth}px`;
    }

    createBarChart(canvasId, points, datasetConfig, beginAtZero, showZeroLine = false) {
        const canvas = document.getElementById(canvasId);
        if (!canvas || points.length === 0) {
            console.log('Canvas not found or no data:', canvasId);
            return null;
        }

        this.prepareChartStage(canvas, points.length, datasetConfig.pixelsPerPoint || 24);

        const ctx = canvas.getContext('2d');
        return new Chart(ctx, {
            type: 'bar',
            data: {
                labels: points.map(point => point.axisLabel),
                datasets: [{
                    label: datasetConfig.label,
                    data: points.map(point => point.value),
                    backgroundColor: datasetConfig.backgroundColor,
                    borderColor: datasetConfig.borderColor,
                    borderWidth: datasetConfig.borderWidth ?? 0,
                    borderRadius: datasetConfig.borderRadius ?? 0,
                    barThickness: datasetConfig.barThickness ?? 8
                }]
            },
            options: this.getChartOptions(points, beginAtZero, showZeroLine),
            plugins: showZeroLine ? [this.getZeroLinePlugin()] : []
        });
    }

    createLineChart(canvasId, points, datasetConfig, beginAtZero, showZeroLine = false) {
        const canvas = document.getElementById(canvasId);
        if (!canvas || points.length === 0) {
            console.log('Canvas not found or no data:', canvasId);
            return null;
        }

        this.prepareChartStage(canvas, points.length, datasetConfig.pixelsPerPoint || 18);

        const ctx = canvas.getContext('2d');
        return new Chart(ctx, {
            type: 'line',
            data: {
                labels: points.map(point => point.axisLabel),
                datasets: [{
                    label: datasetConfig.label,
                    data: points.map(point => point.value),
                    borderColor: datasetConfig.borderColor,
                    backgroundColor: datasetConfig.backgroundColor,
                    borderWidth: datasetConfig.borderWidth ?? 2,
                    fill: datasetConfig.fill ?? true,
                    tension: datasetConfig.tension ?? 0,
                    pointRadius: datasetConfig.pointRadius ?? 0,
                    pointHoverRadius: datasetConfig.pointHoverRadius ?? 4,
                    pointHoverBackgroundColor: datasetConfig.pointHoverBackgroundColor ?? datasetConfig.borderColor,
                    pointHoverBorderColor: datasetConfig.pointHoverBorderColor ?? '#fff',
                    pointHoverBorderWidth: datasetConfig.pointHoverBorderWidth ?? 2
                }]
            },
            options: this.getChartOptions(points, beginAtZero, showZeroLine),
            plugins: showZeroLine ? [this.getZeroLinePlugin()] : []
        });
    }

    createRawPnlChart(points) {
        return this.createBarChart('rawPnlChart', points, {
            label: 'Raw P&L (USD)',
            backgroundColor: points.map(point => point.value >= 0 ? 'rgba(34, 197, 94, 0.8)' : 'rgba(239, 68, 68, 0.8)'),
            borderColor: points.map(point => point.value >= 0 ? 'rgb(34, 197, 94)' : 'rgb(239, 68, 68)'),
            borderRadius: 0,
            barThickness: 8,
            pixelsPerPoint: 28
        }, false, true);
    }

    createDrawdownChart(points) {
        return this.createLineChart('drawdownChart', points, {
            label: 'Cumulative Drawdown (USD)',
            borderColor: 'rgb(249, 115, 22)',
            backgroundColor: 'rgba(249, 115, 22, 0.18)',
            borderWidth: 2,
            fill: true,
            tension: 0,
            pointRadius: 0,
            pointHoverRadius: 4,
            pointHoverBackgroundColor: 'rgb(249, 115, 22)',
            pointHoverBorderColor: '#fff',
            pointHoverBorderWidth: 2,
            pixelsPerPoint: 20
        }, false, true);
    }
    
    createProfitAtPeakChart(points) {
        return this.createBarChart('profitAtPeakChart', points, {
            label: 'Profit at New Peak (USD)',
            backgroundColor: 'rgba(34, 197, 94, 0.8)',
            borderColor: 'rgb(34, 197, 94)',
            borderRadius: 0,
            barThickness: 8,
            pixelsPerPoint: 28
        }, true, false);
    }
    
    createCumulativePnlChart(points) {
        const lastValue = points.length > 0 ? points[points.length - 1].value : 0;
        const isPositive = lastValue >= 0;

        return this.createLineChart('cumulativePnlChart', points, {
            label: 'Cumulative P&L (USD)',
            borderColor: isPositive ? 'rgb(34, 197, 94)' : 'rgb(239, 68, 68)',
            backgroundColor: isPositive ? 'rgba(34, 197, 94, 0.2)' : 'rgba(239, 68, 68, 0.18)',
            borderWidth: 2,
            fill: true,
            tension: 0,
            pointRadius: 0,
            pointHoverRadius: 4,
            pointHoverBackgroundColor: isPositive ? 'rgb(34, 197, 94)' : 'rgb(239, 68, 68)',
            pointHoverBorderColor: '#fff',
            pointHoverBorderWidth: 2,
            pixelsPerPoint: 20
        }, false, false);
    }
    
    getZeroLinePlugin() {
        return {
            id: 'zeroLine',
            afterDatasetsDraw: (chart) => {
                if (!chart.options.plugins.zeroLine) return;
                
                const ctx = chart.ctx;
                const yAxis = chart.scales.y;
                const xAxis = chart.scales.x;
                
                if (yAxis.min <= 0 && yAxis.max >= 0) {
                    const yPosition = yAxis.getPixelForValue(0);
                    
                    ctx.save();
                    ctx.beginPath();
                    ctx.setLineDash([5, 5]);
                    ctx.strokeStyle = 'rgba(239, 68, 68, 0.5)';
                    ctx.lineWidth = 2;
                    ctx.moveTo(xAxis.left, yPosition);
                    ctx.lineTo(xAxis.right, yPosition);
                    ctx.stroke();
                    ctx.restore();
                }
            }
        };
    }
    
    setupNoTradingDaysToggle() {
        // Peak & Drawdown table toggle
        const checkbox = document.getElementById('hideNoTradingDays');
        if (checkbox) {
            checkbox.addEventListener('change', (e) => {
                const hideNoActivity = e.target.checked;
                const rows = document.querySelectorAll('.peak-drawdown-row');
                
                rows.forEach(row => {
                    const hasActivity = row.getAttribute('data-has-activity') === 'true';
                    if (hideNoActivity && !hasActivity) {
                        row.style.display = 'none';
                    } else {
                        row.style.display = '';
                    }
                });
            });
            
            // Trigger initial state (checked by default)
            checkbox.dispatchEvent(new Event('change'));
        }
        
        // Monthly toggle
        const monthlyCheckbox = document.getElementById('hideNoTradesMonthly');
        if (monthlyCheckbox) {
            monthlyCheckbox.addEventListener('change', (e) => {
                const hideNoTrades = e.target.checked;
                const rows = document.querySelectorAll('.monthly-row');
                
                rows.forEach(row => {
                    const hasTrades = row.getAttribute('data-has-trades') === 'true';
                    if (hideNoTrades && !hasTrades) {
                        row.style.display = 'none';
                    } else {
                        row.style.display = '';
                    }
                });
            });
            
            // Trigger initial state (checked by default)
            monthlyCheckbox.dispatchEvent(new Event('change'));
        }
        
        // Yearly toggle
        const yearlyCheckbox = document.getElementById('hideNoTradesYearly');
        if (yearlyCheckbox) {
            yearlyCheckbox.addEventListener('change', (e) => {
                const hideNoTrades = e.target.checked;
                const rows = document.querySelectorAll('.yearly-row');
                
                rows.forEach(row => {
                    const hasTrades = row.getAttribute('data-has-trades') === 'true';
                    if (hideNoTrades && !hasTrades) {
                        row.style.display = 'none';
                    } else {
                        row.style.display = '';
                    }
                });
            });
            
            // Trigger initial state (checked by default)
            yearlyCheckbox.dispatchEvent(new Event('change'));
        }
    }
    
    reinitializeTableLoadMore() {
        if (typeof window.initializePerformanceTableLoaders === 'function') {
            window.initializePerformanceTableLoaders();
            return;
        }

        let attempts = 0;
        const maxAttempts = 20;
        const interval = setInterval(() => {
            attempts++;
            if (typeof window.initializePerformanceTableLoaders === 'function') {
                window.initializePerformanceTableLoaders();
                clearInterval(interval);
                return;
            }

            if (attempts >= maxAttempts) {
                clearInterval(interval);
                console.warn('initializePerformanceTableLoaders is not available');
            }
        }, 50);
    }
    
    getChartOptions(points, beginAtZero, showZeroLine) {
        const maxTicksLimit = Math.min(30, Math.max(10, Math.ceil(points.length / 4)));
        const isLight = document.documentElement.dataset.theme === 'light';
        const textColor = isLight ? '#64748b' : 'rgba(203, 213, 225, 0.72)';
        const gridColor = isLight ? 'rgba(148, 163, 184, 0.28)' : 'rgba(107, 114, 128, 0.2)';
        const borderColor = isLight ? 'rgba(148, 163, 184, 0.4)' : 'rgba(107, 114, 128, 0.3)';

        return {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                title: {
                    display: false
                },
                tooltip: {
                    enabled: true,
                    mode: 'index',
                    intersect: false,
                    backgroundColor: isLight ? 'rgba(255, 255, 255, 0.98)' : 'rgba(15, 23, 42, 0.96)',
                    titleColor: isLight ? '#0f172a' : '#fff',
                    bodyColor: isLight ? '#334155' : '#fff',
                    borderColor,
                    borderWidth: 1,
                    padding: 12,
                    displayColors: false,
                    callbacks: {
                        title: function(context) {
                            return points[context[0].dataIndex]?.tooltipTitle || context[0].label;
                        },
                        label: function(context) {
                            const label = context.dataset.label || '';
                            const value = context.parsed.y;
                            return label + ': ' + new Intl.NumberFormat('en-US', {
                                style: 'currency',
                                currency: 'USD',
                                minimumFractionDigits: 2,
                                maximumFractionDigits: 2
                            }).format(value);
                        },
                        footer: function(context) {
                            const signal = points[context[0].dataIndex]?.signal;
                            return signal ? `Signal: ${signal}` : '';
                        }
                    }
                },
                zeroLine: showZeroLine ? {} : undefined
            },
            scales: {
                x: {
                    display: true,
                    grid: {
                        display: false,
                        drawBorder: true,
                        borderColor
                    },
                    ticks: {
                        maxRotation: 45,
                        minRotation: 45,
                        autoSkip: true,
                        maxTicksLimit,
                        color: textColor,
                        font: {
                            size: 11
                        }
                    }
                },
                y: {
                    display: true,
                    beginAtZero: beginAtZero,
                    grid: {
                        display: true,
                        color: gridColor,
                        drawBorder: true,
                        borderColor
                    },
                    ticks: {
                        color: textColor,
                        font: {
                            size: 11
                        },
                        callback: function(value) {
                            return new Intl.NumberFormat('en-US', {
                                style: 'currency',
                                currency: 'USD',
                                minimumFractionDigits: 0,
                                maximumFractionDigits: 0
                            }).format(value);
                        }
                    }
                }
            },
            interaction: {
                mode: 'index',
                intersect: false
            }
        };
    }
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    new PerformanceCalculator();
    
    // Initialize guest modal handler if modal exists
    const guestModal = document.getElementById('guestPerformanceModal');
    if (guestModal) {
        new GuestPerformanceModal();
    }
});

/**
 * Guest Performance Modal Handler
 * Handles modal display for non-registered users trying to recalculate performance
 */
class GuestPerformanceModal {
    constructor() {
        this.modal = document.getElementById('guestPerformanceModal');
        this.button = document.querySelector('[data-guest-action]');
        this.closeButtons = this.modal ? this.modal.querySelectorAll('[data-modal-close]') : [];
        
        if (this.button && this.modal) {
            this.init();
        }
    }
    
    init() {
        // Prevent the performance calculator from running for guests
        // Use capture phase to run before other listeners
        this.button.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopImmediatePropagation(); // Stop other listeners
            this.openModal();
        }, true);
        
        // Close modal handlers
        this.closeButtons.forEach(btn => {
            btn.addEventListener('click', () => {
                this.closeModal();
            });
        });
        
        // Close on escape key
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && this.modal.classList.contains('show')) {
                this.closeModal();
            }
        });
    }
    
    openModal() {
        this.modal.style.display = 'flex';
        setTimeout(() => {
            this.modal.classList.add('show');
        }, 10);
        document.body.style.overflow = 'hidden';
    }
    
    closeModal() {
        this.modal.classList.remove('show');
        setTimeout(() => {
            this.modal.style.display = 'none';
        }, 300);
        document.body.style.overflow = '';
    }
}

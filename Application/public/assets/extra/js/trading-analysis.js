/**
 * Trading Analysis Module
 * Handles file upload, AJAX analysis, and preview display for trading data
 */

class TradingAnalysis {
    constructor() {
        this.fileInput = document.getElementById('tradingFile');
        this.orderSizeInput = document.getElementById('orderSize');
        this.leverageInput = document.getElementById('leverage');
        this.analysisDataInput = document.getElementById('analysisData');
        this.loadingIndicator = document.getElementById('analysisLoading');
        this.errorContainer = document.getElementById('analysisError');
        this.errorMessage = document.getElementById('analysisErrorMessage');
        this.previewContainer = document.getElementById('analysisPreview');
        this.calculateBtn = document.getElementById('calculateBtn');
        this.calculateBtnText = document.getElementById('calculateBtnText');
        this.chart = null;
        this.rawPnlChart = null;
        this.profitAtPeakChart = null;
        this.cumulativePnlChart = null;
        this.hasAnalyzed = false;
        
        this.init();
    }

    init() {
        if (!this.fileInput) return;

        // File upload handler
        if (this.fileInput) {
            this.fileInput.addEventListener('change', () => {
                this.updateCalculateButton();
            });
        }

        // Calculate button handler
        if (this.calculateBtn) {
            this.calculateBtn.addEventListener('click', () => {
                this.triggerAnalysis();
            });
        }

        // Order size and leverage change handlers
        if (this.orderSizeInput) {
            this.orderSizeInput.addEventListener('input', () => {
                this.updateCalculateButton();
            });
            this.orderSizeInput.addEventListener('change', () => {
                this.updateCalculateButton();
            });
        }

        if (this.leverageInput) {
            this.leverageInput.addEventListener('input', () => {
                this.updateCalculateButton();
            });
            this.leverageInput.addEventListener('change', () => {
                this.updateCalculateButton();
            });
        }
        
        // Load existing analysis data on page load (for edit mode)
        this.loadExistingAnalysis();
    }
    
    triggerAnalysis() {
        // Check if there's a saved file first (for edit mode)
        const savedFilePathInput = document.getElementById('savedFilePath');
        if (savedFilePathInput && savedFilePathInput.value) {
            // Use saved file for re-analysis
            this.analyzeExistingFile();
        } else if (this.fileInput.files.length > 0) {
            // Use newly uploaded file
            this.analyzeFile();
        } else {
            this.showError('Please upload a file to analyze.');
        }
    }
    
    updateCalculateButton() {
        if (!this.calculateBtn || !this.calculateBtnText) return;
        
        const hasFile = this.fileInput.files.length > 0 || document.getElementById('savedFilePath');
        
        if (this.hasAnalyzed && hasFile) {
            // Change to Recalculate
            this.calculateBtnText.textContent = this.calculateBtnText.textContent.includes('Recalculate') 
                ? this.calculateBtnText.textContent 
                : 'Recalculate';
            this.calculateBtn.classList.remove('btn-primary');
            this.calculateBtn.classList.add('btn-warning');
        } else if (hasFile) {
            // Keep as Calculate
            this.calculateBtnText.textContent = 'Calculate';
            this.calculateBtn.classList.remove('btn-warning');
            this.calculateBtn.classList.add('btn-primary');
        }
    }
    
    loadExistingAnalysis() {
        if (!this.analysisDataInput || !this.analysisDataInput.value) {
            return;
        }
        
        try {
            const data = JSON.parse(this.analysisDataInput.value);
            if (data && data.metrics) {
                // Display the preview with existing data
                this.hasAnalyzed = true;
                this.displayPreview(data);
            }
        } catch (error) {
            console.error('Failed to load existing analysis data:', error);
        }
    }

    showReAnalyzePrompt() {
        if (this.previewContainer && !this.previewContainer.classList.contains('d-none')) {
            // Show a subtle indicator that re-analysis is available
            if (this.reAnalyzeBtn) {
                this.reAnalyzeBtn.classList.add('btn-warning');
                this.reAnalyzeBtn.classList.remove('btn-light');
            }
        }
    }

    analyzeFile() {
        const file = this.fileInput.files[0];
        const orderSize = parseFloat(this.orderSizeInput?.value || 100);
        const leverage = parseFloat(this.leverageInput?.value || 1);

        // Validate inputs
        if (!file) {
            this.showError('Please select a file to analyze.');
            return;
        }

        if (isNaN(orderSize) || orderSize <= 0) {
            this.showError('Please enter a valid order size.');
            return;
        }

        if (isNaN(leverage) || leverage < 1) {
            this.showError('Please enter a valid leverage (minimum 1).');
            return;
        }

        // Prepare form data
        const formData = new FormData();
        formData.append('file', file);
        formData.append('order_size', orderSize);
        formData.append('leverage', leverage);
        formData.append('only_closed_trades', '1');

        this.performAnalysis(formData);
    }
    
    analyzeExistingFile() {
        const savedFilePathInput = document.getElementById('savedFilePath');
        if (!savedFilePathInput || !savedFilePathInput.value) {
            this.showError('No saved file found.');
            return;
        }

        const orderSize = parseFloat(this.orderSizeInput?.value || 100);
        const leverage = parseFloat(this.leverageInput?.value || 1);

        // Validate inputs
        if (isNaN(orderSize) || orderSize <= 0) {
            this.showError('Please enter a valid order size.');
            return;
        }

        if (isNaN(leverage) || leverage < 1) {
            this.showError('Please enter a valid leverage (minimum 1).');
            return;
        }

        // Prepare form data with saved file path
        const formData = new FormData();
        formData.append('saved_file_path', savedFilePathInput.value);
        formData.append('order_size', orderSize);
        formData.append('leverage', leverage);
        formData.append('only_closed_trades', '1');

        this.performAnalysis(formData);
    }
    
    performAnalysis(formData) {
        // Get CSRF token
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (!csrfToken) {
            this.showError('CSRF token not found. Please refresh the page.');
            return;
        }

        // Show loading
        this.showLoading();

        // Make AJAX request
        fetch('/api/admin/analyze-trades', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: formData
        })
        .then(response => {
            // Check if response is JSON
            const contentType = response.headers.get('content-type');
            if (!contentType || !contentType.includes('application/json')) {
                throw new Error('Server returned non-JSON response. Please ensure you are logged in as an admin.');
            }
            
            // Check for authentication errors
            if (response.status === 401) {
                return response.json().then(data => {
                    throw new Error(data.message || 'Authentication required. Please log in as an admin.');
                });
            }
            
            return response.json();
        })
        .then(data => {
            this.hideLoading();
            
            if (data.success) {
                this.displayPreview(data.data);
                this.storeAnalysisData(data.data);
            } else {
                this.showError(data.message || 'Analysis failed. Please check your file format.');
            }
        })
        .catch(error => {
            this.hideLoading();
            console.error('Analysis error:', error);
            this.showError(error.message || 'An error occurred during analysis. Please try again.');
        });
    }

    showLoading() {
        this.hideError();
        this.hidePreview();
        if (this.loadingIndicator) {
            this.loadingIndicator.classList.remove('d-none');
        }
    }

    hideLoading() {
        if (this.loadingIndicator) {
            this.loadingIndicator.classList.add('d-none');
        }
    }

    showError(message) {
        this.hideLoading();
        this.hidePreview();
        if (this.errorContainer && this.errorMessage) {
            this.errorMessage.textContent = message;
            this.errorContainer.classList.remove('d-none');
        }
    }

    hideError() {
        if (this.errorContainer) {
            this.errorContainer.classList.add('d-none');
        }
    }

    hidePreview() {
        if (this.previewContainer) {
            this.previewContainer.classList.add('d-none');
        }
    }

    displayPreview(data) {
        this.hideError();
        
        if (!this.previewContainer) return;

        const metrics = data.metrics;

        // Update all metric cards with comprehensive data
        this.updateMetricCard('previewStrategy', metrics.strategy_name || 'N/A');
        this.updateMetricCard('previewSheet', metrics.sheet_name || 'N/A');
        this.updateMetricCard('previewRowsProcessed', metrics.rows_processed || 0);
        this.updateMetricCard('previewOrderSize', this.formatCurrency(metrics.order_size || 0));
        
        this.updateMetricCard('previewLeverage', (metrics.leverage || 0) + 'x');
        this.updateMetricCard('previewPositionSize', this.formatCurrency(metrics.position_size || 0));
        this.updateMetricCard('previewUsedNetPnl', metrics.used_net_pnl_percent ? 'Yes' : 'No');
        this.updateMetricCard('previewTotalProfit', this.formatCurrency(metrics.total_profit || 0));
        
        this.updateMetricCard('previewProfitAtNewPeakTotal', this.formatCurrency(metrics.profit_at_new_peak_total || 0));
        this.updateMetricCard('previewHighestProfitAtNewPeak', this.formatCurrency(metrics.highest_profit_at_new_peak || 0));
        this.updateMetricCard('previewHighestProfitAtNewPeakDate', metrics.highest_profit_at_new_peak_date || '');
        this.updateMetricCard('previewMaxDrawdown', this.formatCurrency(metrics.max_drawdown || 0));
        this.updateMetricCard('previewMaxDrawdownDate', metrics.max_drawdown_date || '');
        
        // Capital details
        this.updateMetricCard('previewCapitalNeeded', this.formatCurrency(metrics.capital_needed || 0));
        const capitalDetails = `Buffer multiplier: ${(metrics.capital_base_multiplier || 0).toFixed(2)}\n` +
                              `Order Size × ${(metrics.capital_base_multiplier || 0).toFixed(2)}: ${this.formatCurrency(metrics.capital_base || 0)}\n` +
                              `+ Highest cumulative drawdown (abs): ${this.formatCurrency(metrics.capital_backup || 0)} (${(metrics.capital_backup_percent || 0).toFixed(2)}%)`;
        this.updateMetricCard('previewCapitalDetails', capitalDetails);
        
        this.updateMetricCard('previewLongestNoProfitStreak', (metrics.longest_no_profit_streak || 0) + ' days');
        this.updateMetricCard('previewLongestNoProfitStreakRange', metrics.longest_no_profit_streak_range || '');
        this.updateMetricCard('previewLongestProfitStreak', (metrics.longest_profit_streak || 0) + ' days');
        this.updateMetricCard('previewLongestProfitStreakRange', metrics.longest_profit_streak_range || '');
        
        this.updateMetricCard('previewAvgRawPnlPerDay', this.formatCurrency(metrics.avg_raw_pnl_per_day || 0));
        this.updateMetricCard('previewTotalDays', (metrics.total_days || 0) + ' days');
        
        this.updateMetricCard('previewBestYearTotal', this.formatCurrency(metrics.best_year_total || 0));
        this.updateMetricCard('previewBestYear', metrics.best_year || '');
        this.updateMetricCard('previewWorstYearTotal', this.formatCurrency(metrics.worst_year_total || 0));
        this.updateMetricCard('previewWorstYear', metrics.worst_year || '');
        
        this.updateMetricCard('previewTotalTrades', metrics.total_trades || 0);
        this.updateMetricCard('previewWins', metrics.winning_trades || 0);
        this.updateMetricCard('previewLosses', metrics.losing_trades || 0);
        this.updateMetricCard('previewWinRate', (metrics.win_rate || 0).toFixed(2) + '%');
        
        this.updateMetricCard('previewBestTrade', this.formatCurrency(metrics.best_trade || 0));
        this.updateMetricCard('previewBestTradeDate', metrics.best_trade_date || '');
        this.updateMetricCard('previewWorstTrade', this.formatCurrency(metrics.worst_trade || 0));
        this.updateMetricCard('previewWorstTradeDate', metrics.worst_trade_date || '');

        // Render chart
        this.renderChart(metrics.cumulative_pnl || []);
        
        // Populate detailed tables and charts
        this.populatePeakDrawdownTable(metrics);
        this.populateMonthlyTable(metrics.monthly_breakdown || []);
        this.populateYearlyTable(metrics.yearly_breakdown || []);
        this.renderDetailedCharts(metrics);

        // Mark as analyzed and reset calculate button
        this.hasAnalyzed = true;
        if (this.calculateBtn && this.calculateBtnText) {
            this.calculateBtnText.textContent = 'Calculate';
            this.calculateBtn.classList.remove('btn-warning');
            this.calculateBtn.classList.add('btn-primary');
        }

        // Show preview
        this.previewContainer.classList.remove('d-none');
    }
    
    populatePeakDrawdownTable(metrics) {
        const tbody = document.getElementById('peakDrawdownTableBody');
        if (!tbody) return;
        
        tbody.innerHTML = '';
        
        const cumulativePnl = metrics.cumulative_pnl || [];
        const drawdownSeries = metrics.drawdown_series || [];
        const profitAtNewPeak = metrics.profit_at_new_peak || [];
        
        // Create a map for quick lookup
        const profitMap = {};
        profitAtNewPeak.forEach(p => {
            profitMap[p.date] = p.value;
        });
        
        const drawdownMap = {};
        drawdownSeries.forEach(d => {
            drawdownMap[d.date] = d.value;
        });
        
        // Calculate raw P&L from cumulative
        let previousCumulative = 0;
        cumulativePnl.forEach((point, index) => {
            const rawPnl = index === 0 ? point.value : point.value - previousCumulative;
            const drawdown = drawdownMap[point.date] || 0;
            const profitAtPeak = profitMap[point.date] || 0;
            const isNewPeak = profitAtPeak > 0;
            
            const row = document.createElement('tr');
            row.innerHTML = `
                <td>${point.date}</td>
                <td>${this.formatCurrency(rawPnl)}</td>
                <td>${this.formatCurrency(-drawdown)}</td>
                <td class="${isNewPeak ? 'text-success fw-bold' : ''}">${this.formatCurrency(profitAtPeak)}</td>
                <td>${this.formatCurrency(point.value)}</td>
            `;
            tbody.appendChild(row);
            
            previousCumulative = point.value;
        });
    }
    
    populateMonthlyTable(monthlyBreakdown) {
        const tbody = document.getElementById('monthlyTableBody');
        if (!tbody) return;
        
        tbody.innerHTML = '';
        
        let cumulative = 0;
        monthlyBreakdown.forEach(item => {
            cumulative += item.profit;
            const profitClass = item.profit > 0 ? 'text-success' : (item.profit < 0 ? 'text-danger' : '');
            const cumulativeClass = cumulative > 0 ? 'text-success' : (cumulative < 0 ? 'text-danger' : '');
            
            const row = document.createElement('tr');
            row.innerHTML = `
                <td>${item.month}</td>
                <td class="${profitClass}">${this.formatCurrency(item.profit)}</td>
                <td class="${cumulativeClass}">${this.formatCurrency(cumulative)}</td>
            `;
            tbody.appendChild(row);
        });
    }
    
    populateYearlyTable(yearlyBreakdown) {
        const tbody = document.getElementById('yearlyTableBody');
        if (!tbody) return;
        
        tbody.innerHTML = '';
        
        let cumulative = 0;
        yearlyBreakdown.forEach(item => {
            cumulative += item.profit;
            const profitClass = item.profit > 0 ? 'text-success' : (item.profit < 0 ? 'text-danger' : '');
            const cumulativeClass = cumulative > 0 ? 'text-success' : (cumulative < 0 ? 'text-danger' : '');
            
            const row = document.createElement('tr');
            row.innerHTML = `
                <td>${item.year}</td>
                <td class="${profitClass}">${this.formatCurrency(item.profit)}</td>
                <td class="${cumulativeClass}">${this.formatCurrency(cumulative)}</td>
            `;
            tbody.appendChild(row);
        });
    }
    
    renderDetailedCharts(metrics) {
        // Destroy existing charts
        if (this.rawPnlChart) this.rawPnlChart.destroy();
        if (this.profitAtPeakChart) this.profitAtPeakChart.destroy();
        if (this.cumulativePnlChart) this.cumulativePnlChart.destroy();
        
        const cumulativePnl = metrics.cumulative_pnl || [];
        const profitAtNewPeak = metrics.profit_at_new_peak || [];
        
        // Calculate raw P&L
        const rawPnlData = [];
        let previousCumulative = 0;
        cumulativePnl.forEach((point, index) => {
            const rawPnl = index === 0 ? point.value : point.value - previousCumulative;
            rawPnlData.push({ date: point.date, value: rawPnl });
            previousCumulative = point.value;
        });
        
        // Custom plugin for zero line
        const zeroLinePlugin = {
            id: 'zeroLine',
            afterDatasetsDraw: (chart) => {
                if (!chart.options.plugins.zeroLine) return;
                
                const ctx = chart.ctx;
                const yAxis = chart.scales.y;
                const xAxis = chart.scales.x;
                
                // Only draw if zero is within the visible range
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
        
        // Raw P&L Chart (Bar with zero line)
        const rawCanvas = document.getElementById('rawPnlChart');
        if (rawCanvas) {
            const ctx = rawCanvas.getContext('2d');
            this.rawPnlChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: rawPnlData.map(p => p.date),
                    datasets: [{
                        label: 'Raw P&L (USDT)',
                        data: rawPnlData.map(p => p.value),
                        backgroundColor: rawPnlData.map(p => p.value >= 0 ? 'rgba(34, 197, 94, 0.8)' : 'rgba(239, 68, 68, 0.8)'),
                        borderColor: rawPnlData.map(p => p.value >= 0 ? 'rgb(34, 197, 94)' : 'rgb(239, 68, 68)'),
                        borderWidth: 0,
                        borderRadius: 2
                    }]
                },
                options: this.getDetailedChartOptions('Raw P&L (USDT)', false, true),
                plugins: [zeroLinePlugin]
            });
        }
        
        // Profit at New Peak Chart (Bar)
        const peakCanvas = document.getElementById('profitAtPeakChart');
        if (peakCanvas) {
            const ctx = peakCanvas.getContext('2d');
            this.profitAtPeakChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: profitAtNewPeak.map(p => p.date),
                    datasets: [{
                        label: 'Profit at New Peak (USDT)',
                        data: profitAtNewPeak.map(p => p.value),
                        backgroundColor: 'rgba(34, 197, 94, 0.8)',
                        borderColor: 'rgb(34, 197, 94)',
                        borderWidth: 0,
                        borderRadius: 2
                    }]
                },
                options: this.getDetailedChartOptions('Profit at New Peak (USDT)', true, false)
            });
        }
        
        // Cumulative P&L Chart (Area Line)
        const cumulativeCanvas = document.getElementById('cumulativePnlChart');
        if (cumulativeCanvas) {
            const ctx = cumulativeCanvas.getContext('2d');
            this.cumulativePnlChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: cumulativePnl.map(p => p.date),
                    datasets: [{
                        label: 'Cumulative P&L (USDT)',
                        data: cumulativePnl.map(p => p.value),
                        borderColor: 'rgb(34, 197, 94)',
                        backgroundColor: 'rgba(34, 197, 94, 0.2)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0,
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        pointHoverBackgroundColor: 'rgb(34, 197, 94)',
                        pointHoverBorderColor: '#fff',
                        pointHoverBorderWidth: 2
                    }]
                },
                options: this.getDetailedChartOptions('Cumulative P&L (USDT)', false, false)
            });
        }
    }
    
    getDetailedChartOptions(title, beginAtZero, showZeroLine) {
        return {
            responsive: true,
            maintainAspectRatio: true,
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
                    backgroundColor: 'rgba(0, 0, 0, 0.8)',
                    titleColor: '#fff',
                    bodyColor: '#fff',
                    borderColor: 'rgba(255, 255, 255, 0.2)',
                    borderWidth: 1,
                    padding: 12,
                    displayColors: false,
                    callbacks: {
                        title: function(context) {
                            return context[0].label;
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
                        borderColor: '#e5e7eb'
                    },
                    ticks: {
                        maxRotation: 45,
                        minRotation: 45,
                        autoSkip: true,
                        maxTicksLimit: 15,
                        color: '#6b7280',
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
                        color: '#f3f4f6',
                        drawBorder: true,
                        borderColor: '#e5e7eb'
                    },
                    ticks: {
                        color: '#6b7280',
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

    updateMetricCard(elementId, value) {
        const element = document.getElementById(elementId);
        if (element) {
            element.textContent = value;
        }
    }

    formatCurrency(value) {
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: 'USD',
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }).format(value);
    }

    renderChart(cumulativePnL) {
        const canvas = document.getElementById('previewChart');
        if (!canvas) return;

        // Destroy existing chart
        if (this.chart) {
            this.chart.destroy();
        }

        // Prepare data
        const labels = cumulativePnL.map(point => point.date);
        const values = cumulativePnL.map(point => point.value);

        // Create chart
        const ctx = canvas.getContext('2d');
        this.chart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Cumulative P&L',
                    data: values,
                    borderColor: values[values.length - 1] >= 0 ? 'rgb(40, 167, 69)' : 'rgb(220, 53, 69)',
                    backgroundColor: values[values.length - 1] >= 0 ? 'rgba(40, 167, 69, 0.1)' : 'rgba(220, 53, 69, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4,
                    pointRadius: 0,
                    pointHoverRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                        callbacks: {
                            label: (context) => {
                                return 'P&L: ' + this.formatCurrency(context.parsed.y);
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        display: true,
                        grid: {
                            display: false
                        },
                        ticks: {
                            maxTicksLimit: 8,
                            autoSkip: true
                        }
                    },
                    y: {
                        display: true,
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        },
                        ticks: {
                            callback: (value) => {
                                return '$' + value.toLocaleString();
                            }
                        }
                    }
                },
                interaction: {
                    mode: 'nearest',
                    axis: 'x',
                    intersect: false
                }
            }
        });
    }

    storeAnalysisData(data) {
        if (this.analysisDataInput) {
            this.analysisDataInput.value = JSON.stringify(data);
        }
    }
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    new TradingAnalysis();
});

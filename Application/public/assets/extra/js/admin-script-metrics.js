/**
 * Admin Script Metrics Module
 * Handles file upload and automatic calculation of performance metrics
 */

class AdminScriptMetrics {
    constructor() {
        this.fileInput = document.getElementById('tradingFile');
        this.orderSizeInput = document.querySelector('input[name="order_size"]');
        this.leverageInput = document.querySelector('input[name="leverage"]');
        this.savedFilePathInput = document.getElementById('savedFilePath');
        this.metricsContainer = document.getElementById('calculatedMetrics');
        this.isCalculating = false;
        this.recalculateTimer = null;
        this.lastRequestKey = null;
        
        this.init();
    }

    init() {
        if (!this.fileInput) return;

        // Auto-calculate on file upload
        this.fileInput.addEventListener('change', () => {
            if (this.fileInput.files.length > 0) {
                this.calculateMetrics();
            }
        });

        // Recalculate when order size / leverage changes
        const schedule = () => this.scheduleRecalculation();
        if (this.orderSizeInput) {
            this.orderSizeInput.addEventListener('input', schedule);
            this.orderSizeInput.addEventListener('change', schedule);
        }
        if (this.leverageInput) {
            this.leverageInput.addEventListener('input', schedule);
            this.leverageInput.addEventListener('change', schedule);
        }
        
        // On edit page, if analysis_data exists, populate backtesting_info from it
        this.populateFromExistingData();
    }

    hasAnalysisSource() {
        const hasUploadedFile = this.fileInput && this.fileInput.files && this.fileInput.files.length > 0;
        const hasSavedFile = this.savedFilePathInput && this.savedFilePathInput.value;
        return hasUploadedFile || hasSavedFile;
    }

    scheduleRecalculation() {
        if (!this.hasAnalysisSource()) return;

        const orderSize = parseFloat(this.orderSizeInput?.value || '');
        const leverage = parseFloat(this.leverageInput?.value || '');
        if (isNaN(orderSize) || orderSize <= 0 || isNaN(leverage) || leverage < 1) return;

        if (this.recalculateTimer) {
            clearTimeout(this.recalculateTimer);
        }

        this.recalculateTimer = setTimeout(() => {
            this.calculateMetrics();
        }, 350);
    }
    
    populateFromExistingData() {
        const analysisDataField = document.querySelector('input[name="analysis_data"]');
        const backtestingInfoField = document.querySelector('textarea[name="backtesting_info"]');
        
        if (!analysisDataField || !backtestingInfoField) return;
        
        const analysisDataValue = analysisDataField.value;
        if (!analysisDataValue || analysisDataValue.trim() === '') return;
        
        // If backtesting_info is already filled, don't override it
        if (backtestingInfoField.value && backtestingInfoField.value.trim() !== '') return;
        
        try {
            const metrics = JSON.parse(analysisDataValue);
            
            // Extract date range, win rate, and return on capital
            const fromDate = metrics.backtest_from_date || 'N/A';
            const toDate = metrics.backtest_to_date || 'N/A';
            const winRate = metrics.win_rate ? metrics.win_rate.toFixed(2) : '0.00';
            const returnOnCapital = metrics.return_on_initial_capital ? metrics.return_on_initial_capital.toFixed(2) : '0.00';
            
            // Format the backtesting info text
            const backtestingText = `Based on back tests from ${fromDate} to ${toDate}, this strategy recorded a ${winRate}% win rate and a ${returnOnCapital}% return on initial capital. Risk settings can be adjusted to align with your trading plan and risk tolerance.`;
            
            // Set the value
            backtestingInfoField.value = backtestingText;
        } catch (e) {
            console.error('Failed to parse analysis_data:', e);
        }
    }

    calculateMetrics() {
        const file = this.fileInput.files[0];
        const savedFilePath = this.savedFilePathInput?.value;
        if ((!file && !savedFilePath) || this.isCalculating) return;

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

        // Skip duplicate requests for unchanged params and source
        const sourceKey = file ? `upload:${file.name}:${file.size}` : `saved:${savedFilePath}`;
        const requestKey = `${sourceKey}|${orderSize}|${leverage}`;
        if (requestKey === this.lastRequestKey) return;

        // Prepare form data
        const formData = new FormData();
        if (file) {
            formData.append('file', file);
        } else {
            formData.append('saved_file_path', savedFilePath);
        }
        formData.append('order_size', orderSize);
        formData.append('leverage', leverage);
        formData.append('only_closed_trades', '1');

        this.performCalculation(formData, requestKey);
    }

    performCalculation(formData, requestKey = null) {
        // Get CSRF token
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (!csrfToken) {
            this.showError('CSRF token not found. Please refresh the page.');
            return;
        }

        this.isCalculating = true;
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
            const contentType = response.headers.get('content-type');
            if (!contentType || !contentType.includes('application/json')) {
                throw new Error('Server returned non-JSON response. Please ensure you are logged in as an admin.');
            }
            
            if (response.status === 401) {
                return response.json().then(data => {
                    throw new Error(data.message || 'Authentication required. Please log in as an admin.');
                });
            }
            
            return response.json();
        })
        .then(data => {
            this.isCalculating = false;
            this.hideLoading();
            
            if (data.success) {
                this.lastRequestKey = requestKey;
                this.displayMetrics(data.data.metrics);
            } else {
                this.showError(data.message || 'Analysis failed. Please check your file format.');
            }
        })
        .catch(error => {
            this.isCalculating = false;
            this.hideLoading();
            console.error('Calculation error:', error);
            this.showError(error.message || 'An error occurred during calculation. Please try again.');
        });
    }

    displayMetrics(metrics) {
        // Auto-populate backtesting_info field with formatted text (do this first, before any early returns)
        this.populateBacktestingInfo(metrics);

        if (!this.metricsContainer) {
            console.warn('Metrics container not found, but backtesting info was populated');
            return;
        }

        // Hide existing metrics if they exist
        const existingMetrics = document.getElementById('existingMetrics');
        if (existingMetrics) {
            existingMetrics.classList.add('d-none');
        }

        // Update all metric values
        this.updateMetric('metricTotalTrades', this.formatNumber(metrics.total_trades || 0));
        this.updateMetric('metricWins', this.formatNumber(metrics.winning_trades || 0));
        this.updateMetric('metricLosses', this.formatNumber(metrics.losing_trades || 0));
        this.updateMetric('metricWinRate', (metrics.win_rate || 0).toFixed(2) + '%');
        
        // Average trade duration
        const avgDuration = metrics.avg_trade_duration;
        if (avgDuration !== null && avgDuration !== undefined && avgDuration > 0) {
            this.updateMetric('metricAvgDuration', avgDuration.toFixed(2) + ' days');
        } else {
            this.updateMetric('metricAvgDuration', 'N/A');
        }
        
        // Highest holding position (longest holding duration)
        const highestHolding = metrics.longest_holding_duration;
        if (highestHolding !== null && highestHolding !== undefined && highestHolding > 0) {
            this.updateMetric('metricHighestHolding', highestHolding.toFixed(2) + ' days');
        } else {
            this.updateMetric('metricHighestHolding', 'N/A');
        }
        
        // Use Profit Factor from metrics (extracted from Excel)
        // If not available, calculate it as fallback
        const profitFactor = metrics.profit_factor !== undefined && metrics.profit_factor !== null
            ? metrics.profit_factor
            : this.calculateProfitFactor(metrics);
            
        if (profitFactor !== null && profitFactor > 0) {
            this.updateMetric('metricProfitFactor', profitFactor.toFixed(4));
        } else {
            this.updateMetric('metricProfitFactor', 'N/A');
        }
        
        // Longest no-profit streak
        const longestNoProfit = metrics.longest_no_profit_streak || 0;
        if (longestNoProfit > 0) {
            this.updateMetric('metricLongestNoProfit', longestNoProfit + ' days');
        } else {
            this.updateMetric('metricLongestNoProfit', 'N/A');
        }
        
        // Longest profitable streak
        const longestProfit = metrics.longest_profit_streak || 0;
        if (longestProfit > 0) {
            this.updateMetric('metricLongestProfit', longestProfit + ' days');
        } else {
            this.updateMetric('metricLongestProfit', 'N/A');
        }
        
        // Max Drawdown Percentage
        const maxDrawdownPercent = metrics.max_drawdown_percent;
        if (maxDrawdownPercent !== null && maxDrawdownPercent !== undefined) {
            this.updateMetric('metricMaxDrawdown', maxDrawdownPercent.toFixed(2) + '%');
        } else {
            this.updateMetric('metricMaxDrawdown', 'N/A');
        }

        // Update overall profit and average profit fields
        this.updateProfitFields(metrics);

        // Show the metrics container
        this.metricsContainer.classList.remove('d-none');
        
        // Scroll to metrics
        this.metricsContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    updateProfitFields(metrics) {
        // Update overall profit field
        const overallProfitInput = document.querySelector('input[name="overall_profit"]');
        if (overallProfitInput && metrics.total_profit !== undefined) {
            overallProfitInput.value = metrics.total_profit.toFixed(2);
        }

        // Update return on initial capital field
        const returnOnCapitalInput = document.querySelector('input[name="return_on_initial_capital"]');
        if (returnOnCapitalInput && metrics.return_on_initial_capital !== undefined) {
            returnOnCapitalInput.value = metrics.return_on_initial_capital.toFixed(2);
        }

        const averageProfitInput = document.querySelector('input[name="average_profit"]');
        if (averageProfitInput) {
            let averageProfit = null;
            if (metrics.avg_raw_pnl_per_day !== undefined && (metrics.total_days || 0) > 0) {
                // Use exact average: 365 days / 12 months = 30.4167 days per month
                averageProfit = metrics.avg_raw_pnl_per_day * 30.4167;
            } else if (metrics.monthly_breakdown && metrics.monthly_breakdown.length > 0) {
                let totalProfit = 0;
                metrics.monthly_breakdown.forEach(month => {
                    totalProfit += month.profit || 0;
                });
                averageProfit = totalProfit / metrics.monthly_breakdown.length;
            }
            if (averageProfit !== null) {
                averageProfitInput.value = averageProfit.toFixed(2);
            }
        }
    }

    calculateProfitFactor(metrics) {
        // Profit Factor = Gross Profit / Gross Loss
        // We need to calculate from the raw P&L data
        
        if (!metrics.raw_pnl || metrics.raw_pnl.length === 0) {
            return null;
        }
        
        let grossProfit = 0;
        let grossLoss = 0;
        
        metrics.raw_pnl.forEach(item => {
            const value = item.value || 0;
            if (value > 0) {
                grossProfit += value;
            } else if (value < 0) {
                grossLoss += Math.abs(value);
            }
        });
        
        // Avoid division by zero
        if (grossLoss === 0) {
            return grossProfit > 0 ? 999.9999 : null;
        }
        
        return grossProfit / grossLoss;
    }

    formatNumber(value) {
        return new Intl.NumberFormat('en-US').format(value);
    }

    updateMetric(elementId, value) {
        const element = document.getElementById(elementId);
        if (element) {
            element.textContent = value;
        }
    }

    showLoading() {
        if (this.metricsContainer) {
            this.metricsContainer.classList.add('d-none');
        }
        
        // Show a loading indicator if it exists
        const loadingIndicator = document.getElementById('metricsLoading');
        if (loadingIndicator) {
            loadingIndicator.classList.remove('d-none');
        }
    }

    hideLoading() {
        const loadingIndicator = document.getElementById('metricsLoading');
        if (loadingIndicator) {
            loadingIndicator.classList.add('d-none');
        }
    }

    showError(message) {
        this.hideLoading();
        
        // Use toastr if available, otherwise alert
        if (typeof toastr !== 'undefined') {
            toastr.error(message);
        } else {
            alert(message);
        }
    }

    populateBacktestingInfo(metrics) {
        // Try to find the field by ID first, then by name
        let backtestingInfoField = document.getElementById('backtestingInfoField');
        if (!backtestingInfoField) {
            backtestingInfoField = document.querySelector('textarea[name="backtesting_info"]');
        }

        if (!backtestingInfoField) {
            return;
        }

        // Extract date range, win rate, and return on capital
        const fromDate = metrics.backtest_from_date || 'N/A';
        const toDate = metrics.backtest_to_date || 'N/A';
        const winRate = metrics.win_rate ? this.formatNumber(metrics.win_rate.toFixed(2)) : '0.00';
        const returnOnCapital = metrics.return_on_initial_capital ? this.formatNumber(metrics.return_on_initial_capital.toFixed(2)) : '0.00';

        // Format the backtesting info text
        const backtestingText = `Based on back tests from ${fromDate} to ${toDate}, this strategy recorded a ${winRate}% win rate and a ${returnOnCapital}% return on initial capital. Risk settings can be adjusted to align with your trading plan and risk tolerance.`;

        // Set the value
        backtestingInfoField.value = backtestingText;
        
        // Trigger change event to ensure any listeners are notified
        backtestingInfoField.dispatchEvent(new Event('change', { bubbles: true }));

        // Store the full metrics as JSON in a hidden field or data attribute for later use
        const analysisDataField = document.querySelector('input[name="analysis_data"]');
        if (analysisDataField) {
            analysisDataField.value = JSON.stringify(metrics);
        }
    }
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    new AdminScriptMetrics();
});

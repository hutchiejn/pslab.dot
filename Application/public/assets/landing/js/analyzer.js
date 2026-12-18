/**
 * Strategy Analyzer Module
 * Handles real-time calculation and display of trading performance metrics
 * Fetches real strategy data from backend API
 */
(function() {
  'use strict';

  const StrategyAnalyzer = {
    
    /**
     * Configuration
     */
    config: {
      debounceDelay: 300,
      minOrderSize: 10,
      minLeverage: 1,
      maxLeverage: 50,
      apiEndpoint: '/api/strategy-metrics',
      checkDataEndpoint: '/api/check-strategy-data'
    },

    /**
     * Current metrics cache
     */
    currentMetrics: null,

    /**
     * Current strategy data availability
     */
    strategyDataAvailable: false,

    /**
     * DOM element references
     */
    elements: {},

    /**
     * Initialize the analyzer
     */
    init() {
      // Cache DOM elements
      this.cacheElements();
      
      // Check if analyzer exists on page
      if (!this.elements.strategy) {
        console.log('Strategy Analyzer not found on page');
        return;
      }
      
      // Set up event listeners
      this.setupEventListeners();
      
      // Initial calculation
      this.updatePositionPreview();
      this.updateLeverageProgress();
      
      console.log('Strategy Analyzer initialized');
    },

    /**
     * Cache DOM element references
     */
    cacheElements() {
      this.elements = {
        strategy: document.getElementById('anStrategy'),
        order: document.getElementById('anOrder'),
        leverage: document.getElementById('anLev'),
        leverageBadge: document.getElementById('anLevBadge'),
        positionSize: document.getElementById('anPosSize'),
        analyzeBtn: document.getElementById('anAnalyzeBtn'),
        copyBtn: document.getElementById('anCopyBtn'),
        spinner: document.getElementById('anSpin'),
        status: document.getElementById('anStatus'),
        kpiGrid: document.getElementById('anKpiGrid'),
        additionalMetrics: document.getElementById('anAdditionalMetrics'),
        minusBtn: document.getElementById('anMinus'),
        plusBtn: document.getElementById('anPlus'),
        backtestPeriod: document.getElementById('anBacktestPeriod'),
        backtestStart: document.getElementById('anBacktestStart'),
        backtestEnd: document.getElementById('anBacktestEnd'),
        detailedMetricsInfo: document.getElementById('anDetailedMetricsInfo')
      };
    },

    /**
     * Set up event listeners
     */
    setupEventListeners() {
      // Input change listeners
      if (this.elements.order) {
        this.elements.order.addEventListener('input', () => {
          this.updatePositionPreview();
          this.updateStatus('Edited');
        });
      }

      if (this.elements.leverage) {
        this.elements.leverage.addEventListener('input', () => {
          this.updateLeverageProgress();
          this.updatePositionPreview();
          this.updateStatus('Edited');
        });
      }

      if (this.elements.strategy) {
        this.elements.strategy.addEventListener('change', () => {
          this.updateStatus('Checking data...');
          this.checkStrategyData();
          this.updateDetailedMetricsInfoOnSelect();
        });
      }

      // Button listeners
      if (this.elements.analyzeBtn) {
        this.elements.analyzeBtn.addEventListener('click', () => {
          this.analyzeWithLoading();
        });
      }

      if (this.elements.copyBtn) {
        this.elements.copyBtn.addEventListener('click', () => {
          this.copySummary();
        });
      }

      if (this.elements.minusBtn) {
        this.elements.minusBtn.addEventListener('click', () => {
          this.nudgeOrder(-1);
        });
      }

      if (this.elements.plusBtn) {
        this.elements.plusBtn.addEventListener('click', () => {
          this.nudgeOrder(1);
        });
      }
    },

    /**
     * Update leverage progress fill
     */
    updateLeverageProgress() {
      if (!this.elements.leverage) return;
      
      const value = parseFloat(this.elements.leverage.value);
      const min = parseFloat(this.elements.leverage.min);
      const max = parseFloat(this.elements.leverage.max);
      
      // Calculate progress percentage
      const progress = ((value - min) / (max - min)) * 100;
      
      // Update CSS custom property for progress fill
      this.elements.leverage.style.setProperty('--progress', `${progress}%`);
    },

    /**
     * Update position size preview
     */
    updatePositionPreview() {
      const margin = parseFloat(this.elements.order?.value || 0);
      const lev = parseFloat(this.elements.leverage?.value || 1);
      const displayLeverage = Math.round(lev);
      const position = this.roundUp(margin * lev, 2);

      // Update leverage badge with rounded value
      if (this.elements.leverageBadge) {
        this.elements.leverageBadge.textContent = `${displayLeverage}×`;
      }

      // Update position size display
      if (this.elements.positionSize) {
        this.elements.positionSize.textContent = position > 0 ? 
          `${this.formatMoney(position)} USDT` : 
          '—';
      }
    },

    roundUp(value, decimals = 2) {
      const numeric = parseFloat(value);
      if (!Number.isFinite(numeric) || Number.isNaN(numeric)) {
        return 0;
      }

      const factor = 10 ** decimals;

      if (numeric > 0) {
        return Math.ceil((numeric * factor) - 1e-9) / factor;
      }

      if (numeric < 0) {
        return Math.floor((numeric * factor) + 1e-9) / factor;
      }

      return 0;
    },

    /**
     * Nudge order size up or down
     * @param {number} direction - 1 for up, -1 for down
     */
    nudgeOrder(direction) {
      const step = 100;
      const current = parseFloat(this.elements.order?.value || 0);
      const newValue = Math.max(this.config.minOrderSize, current + (direction * step));
      
      if (this.elements.order) {
        this.elements.order.value = newValue;
        this.updatePositionPreview();
        this.updateStatus('Edited');
      }
    },

    /**
     * Update status display
     * @param {string} status - Status text
     */
    updateStatus(status) {
      if (this.elements.status) {
        this.elements.status.textContent = status;
      }
    },

    /**
     * Check if selected Marketplace bot has data available
     */
    async checkStrategyData() {
      const strategyId = this.elements.strategy?.value;

      console.log('[Strategy Analyzer] Checking strategy data for ID:', strategyId);

      if (!strategyId) {
        this.strategyDataAvailable = false;
        this.updateStatus('Select a Marketplace bot');
        this.disableAnalyzeButton('Please select a Marketplace bot');
        return;
      }

      try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        
        if (!csrfToken) {
          throw new Error('CSRF token not found. Please refresh the page.');
        }
        
        console.log('[Strategy Analyzer] Sending request to check data...');
        
        const response = await fetch(this.config.checkDataEndpoint, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
          },
          body: JSON.stringify({
            strategy_id: strategyId
          })
        });

        console.log('[Strategy Analyzer] Response status:', response.status);

        // Handle CSRF token mismatch
        if (response.status === 419) {
          throw new Error('Your session has expired. Please refresh the page and try again.');
        }

        const data = await response.json();
        console.log('[Strategy Analyzer] Response data:', data);

        if (data.success && data.has_data) {
          this.strategyDataAvailable = true;
          this.enableAnalyzeButton();
          this.updateStatus('Ready to analyze');
          console.log('[Strategy Analyzer] Button enabled - data available');
        } else {
          this.strategyDataAvailable = false;
          this.disableAnalyzeButton(data.message || 'No performance data available');
          this.updateStatus('No data available');
          this.showToast(data.message || 'This Marketplace bot does not have performance data available.', 'warning');
          console.log('[Strategy Analyzer] Button disabled - no data');
        }
      } catch (error) {
        console.error('[Strategy Analyzer] Marketplace bot data check error:', error);
        this.strategyDataAvailable = false;
        this.disableAnalyzeButton('Failed to check Marketplace bot data');
        this.updateStatus('Error checking data');
        
        // Show user-friendly error message
        if (error.message.includes('session has expired') || error.message.includes('CSRF')) {
          this.showToast('Your session has expired. Please refresh the page.', 'error');
        }
      }
    },

    /**
     * Enable analyze button
     */
    enableAnalyzeButton() {
      if (this.elements.analyzeBtn) {
        this.elements.analyzeBtn.disabled = false;
        this.elements.analyzeBtn.title = '';
      }
    },

    /**
     * Disable analyze button with message
     */
    disableAnalyzeButton(message) {
      if (this.elements.analyzeBtn) {
        this.elements.analyzeBtn.disabled = true;
        this.elements.analyzeBtn.title = message;
      }
    },

    /**
     * Analyze with loading animation
     */
    async analyzeWithLoading() {
      // Check if button is already disabled (e.g., due to limit reached or blocked)
      if (this.elements.analyzeBtn && this.elements.analyzeBtn.disabled) {
        console.log('Analyze button is disabled, skipping analysis');
        return;
      }

      // Check if strategy data is available
      if (!this.strategyDataAvailable) {
        this.showToast('Please select a Marketplace bot with available performance data.', 'warning');
        return;
      }

      // Show loading state
      if (this.elements.spinner) {
        this.elements.spinner.classList.remove('d-none');
      }
      if (this.elements.analyzeBtn) {
        this.elements.analyzeBtn.disabled = true;
      }
      this.updateStatus('Analyzing…');
      this.showSkeletonState();

      try {
        await this.fetchAndCalculate();
      } catch (error) {
        // Only log and show errors for actual failures (not usage limits)
        console.error('Analysis error:', error);
        this.updateStatus('Error');
        this.showToast('Failed to analyze Marketplace bot. Please try again.', 'error');
      } finally {
        // Always hide skeleton state and loading spinner
        this.hideSkeletonState();
        
        if (this.elements.spinner) {
          this.elements.spinner.classList.add('d-none');
        }
        // Only re-enable button if it wasn't disabled due to limit/block
        // Check the button's title attribute - if it has a message, keep it disabled
        if (this.elements.analyzeBtn && !this.elements.analyzeBtn.title) {
          this.elements.analyzeBtn.disabled = false;
        }
      }
    },

    /**
     * Fetch metrics from API and calculate
     */
    async fetchAndCalculate() {
      const strategyId = this.elements.strategy?.value;
      const orderSize = parseFloat(this.elements.order?.value || 0);
      const leverage = parseFloat(this.elements.leverage?.value || 1);

      // Validate inputs
      if (!strategyId) {
        this.updateStatus('Select a Marketplace bot');
        return;
      }

      if (!orderSize || orderSize < this.config.minOrderSize) {
        this.updateStatus('Enter valid order size');
        return;
      }

      try {
        // Get CSRF token
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        
        if (!csrfToken) {
          throw new Error('CSRF token not found. Please refresh the page.');
        }
        
        // Get fingerprint
        const fingerprint = await window.fingerprintTracker.getHash();
        
        // Fetch metrics from API with fingerprint tracking
        const response = await fetch(this.config.apiEndpoint, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'X-Fingerprint': fingerprint,
            'Accept': 'application/json'
          },
          body: JSON.stringify({
            strategy_id: strategyId,
            order_size: orderSize,
            leverage: leverage
          })
        });

        // Handle 429 status IMMEDIATELY after fetch
        if (response.status === 429) {
          const data = await response.json().catch(() => ({}));
          
          // Show empty state instead of skeleton
          this.showEmptyState();
          
          if (window.toolUsageHandler) {
            window.toolUsageHandler.showUsageLimitModal(data);
          }
          
          this.disableAnalyzeButton('Usage limit reached');
          this.updateStatus('Limit Reached');
          
          return; // Hard stop without throwing
        }

        const data = await response.json();

        // Handle CSRF token mismatch
        if (response.status === 419) {
          throw new Error('Your session has expired. Please refresh the page and try again.');
        }

        // Handle usage limit errors (backup check)
        if (!response.ok) {
          if (data.error === 'usage_limit_exceeded') {
            // Show empty state instead of skeleton
            this.showEmptyState();
            
            if (window.toolUsageHandler) {
              window.toolUsageHandler.showUsageLimitModal(data);
            }
            this.disableAnalyzeButton('Usage limit reached');
            this.updateStatus('Limit Reached');
            return;
          } else if (data.error === 'access_blocked') {
            // Show empty state instead of skeleton
            this.showEmptyState();
            
            if (window.toolUsageHandler) {
              window.toolUsageHandler.showBlockedModal(data);
            }
            this.disableAnalyzeButton('Access blocked');
            this.updateStatus('Blocked');
            return;
          }
          // For any other error
          throw new Error(data.message || 'Failed to fetch metrics');
        }

        if (!data.success) {
          throw new Error(data.message || 'Failed to fetch metrics');
        }

        // Update usage info if available
        if (data.usage_info) {
          window.toolUsageHandler.usageInfo = data.usage_info;
          window.toolUsageHandler.updateUsageDisplay();
        }

        // Store metrics and display
        this.currentMetrics = data.data;
        this.displayMetrics();
        
      } catch (error) {
        console.error('API error:', error);
        
        // Show user-friendly error message
        if (error.message && (error.message.includes('session has expired') || error.message.includes('CSRF'))) {
          this.showToast('Your session has expired. Please refresh the page.', 'error');
        } else if (error.message) {
          this.showToast(error.message, 'error');
        } else {
          this.showToast('Failed to analyze Marketplace bot. Please try again.', 'error');
        }
        
        return; // DO NOT rethrow
      }
    },

    /**
     * Display fetched metrics
     */
    displayMetrics() {
      if (!this.currentMetrics) {
        this.showSkeletonState();
        return;
      }

      const { metrics, config, strategy } = this.currentMetrics;
      const summary = document.getElementById('anHistorySummary');
      if (summary) {
        summary.hidden = false;
        document.getElementById('anDrawdown').value = metrics.max_drawdown_percent;
        document.getElementById('anDrawdownValue').textContent = metrics.max_drawdown_percent + '%';
        summary.querySelectorAll('[data-metric]').forEach(cell => cell.textContent = metrics[cell.dataset.metric] ?? '—');
      }
      const positionSize = config.position_size;

      // Update backtest period if available
      if (strategy && strategy.backtest_start_date && strategy.backtest_end_date) {
        this.updateBacktestPeriod(strategy.backtest_start_date, strategy.backtest_end_date);
      }

      // Determine color tones
      const pfTone = metrics.profit_factor >= 1.4 ? 'good' : 
                     metrics.profit_factor >= 1.15 ? 'warn' : 'bad';
      const ddTone = metrics.max_drawdown_percent <= 18 ? 'good' : 
                     metrics.max_drawdown_percent <= 30 ? 'warn' : 'bad';
      const npTone = metrics.net_profit >= 0 ? 'good' : 'bad';

      // Update KPI grid
      this.updateKpiGrid([
        {
          label: 'Net Profit',
          value: metrics.net_profit ? this.formatMoney(metrics.net_profit) : '—',
          unit: 'USDT',
          desc: `Based on position size (${this.formatMoney(positionSize)} USDT).`,
          tone: npTone
        },
        {
          label: 'Max Drawdown',
          value: metrics.max_drawdown ? this.formatMoney(Math.abs(metrics.max_drawdown)) : '—',
          unit: 'USDT',
          desc: 'Peak-to-valley drawdown estimate.',
          tone: ddTone
        },
        {
          label: 'Profit Factor',
          value: metrics.profit_factor ? parseFloat(metrics.profit_factor).toFixed(4) : '—',
          unit: null,
          desc: 'Gross profit ÷ gross loss.',
          tone: pfTone
        },
        {
          label: 'Win Rate',
          value: metrics.win_rate ? metrics.win_rate.toFixed(2) : '—',
          unit: '%',
          desc: 'Percent profitable trades.',
          tone: 'warn'
        },
        {
          label: 'Total Trades',
          value: metrics.total_trades ? String(metrics.total_trades) : '—',
          unit: null,
          desc: 'Historical sample count.',
          tone: 'neutral'
        },
        {
          label: 'Highest Profit (1 trade)',
          value: metrics.largest_winning_trade ? this.formatMoney(metrics.largest_winning_trade) : '—',
          unit: 'USDT',
          desc: 'Largest single trade profit.',
          tone: 'good'
        }
      ]);

      // Update additional metrics
      this.updateAdditionalMetrics([
        {
          label: 'Capital Needed',
          value: metrics.capital_needed ? this.formatMoney(metrics.capital_needed) : '—',
          unit: 'USDT',
          desc: 'Survival buffer for drawdown',
          tone: 'neutral'
        },
        {
          label: 'Highest Loss (1 trade)',
          value: metrics.largest_losing_trade ? this.formatMoney(Math.abs(metrics.largest_losing_trade)) : '—',
          unit: 'USDT',
          desc: 'Largest single trade loss',
          tone: 'bad'
        }
      ]);

      // Update detailed metrics info with strategy link
      this.updateDetailedMetricsInfo(strategy);

      // Update status
      this.updateStatus('Updated');
    },

    /**
     * Calculate and display metrics (legacy method for compatibility)
     */
    calculate() {
      // This method is now just a wrapper for the async version
      this.analyzeWithLoading();
    },

    /**
     * Update backtest period display
     * @param {string} startDate - Start date of backtest
     * @param {string} endDate - End date of backtest
     */
    updateBacktestPeriod(startDate, endDate) {
      if (!this.elements.backtestPeriod || !this.elements.backtestStart || !this.elements.backtestEnd) {
        return;
      }

      // Format dates (e.g., "Nov 04, 2024")
      const formatDate = (dateStr) => {
        try {
          const date = new Date(dateStr);
          return date.toLocaleDateString('en-US', { 
            month: 'short', 
            day: '2-digit', 
            year: 'numeric' 
          });
        } catch (error) {
          return dateStr;
        }
      };

      this.elements.backtestStart.textContent = formatDate(startDate);
      this.elements.backtestEnd.textContent = formatDate(endDate);
      this.elements.backtestPeriod.style.display = 'block';
    },

    /**
     * Update KPI grid with data
     * @param {Array} kpis - Array of KPI objects
     */
    updateKpiGrid(kpis) {
      if (!this.elements.kpiGrid) return;

      const html = kpis.map(kpi => {
        const toneColor = kpi.tone === 'good' ? 'var(--ldp-good)' : 
                         kpi.tone === 'warn' ? 'var(--ldp-warn)' : 
                         kpi.tone === 'bad' ? 'var(--ldp-danger)' : 
                         'var(--ldp-text)';

        // Build value with unit badge if unit exists
        let valueHtml = `<span style="color:${toneColor}">${this.escapeHtml(kpi.value)}</span>`;
        if (kpi.unit) {
          valueHtml = `
            <div class="d-flex align-items-center gap-2">
              <span style="color:${toneColor}">${this.escapeHtml(kpi.value)}</span>
              <span class="ldp-metric-unit">${this.escapeHtml(kpi.unit)}</span>
            </div>
          `;
        }

        return `
          <div class="col-md-6">
            <div class="ldp-kpi">
              <div class="ldp-kpi-label">${this.escapeHtml(kpi.label)}</div>
              <div class="ldp-kpi-value">${valueHtml}</div>
              <div class="ldp-kpi-desc">${this.escapeHtml(kpi.desc)}</div>
            </div>
          </div>
        `;
      }).join('');

      this.elements.kpiGrid.innerHTML = html;
    },

    /**
     * Update additional metrics grid with data
     * @param {Array} metrics - Array of metric objects
     */
    updateAdditionalMetrics(metrics) {
      if (!this.elements.additionalMetrics) return;

      const html = metrics.map(metric => {
        // Special handling for Capital Needed - use blue color
        let toneColor;
        if (metric.label === 'Capital Needed') {
          toneColor = '#3b82f6';
        } else {
          toneColor = metric.tone === 'good' ? 'var(--ldp-good)' : 
                      metric.tone === 'warn' ? 'var(--ldp-warn)' : 
                      metric.tone === 'bad' ? 'var(--ldp-danger)' : 
                      'var(--ldp-text)';
        }

        // Build value with unit badge if unit exists
        let valueHtml = `<span style="color:${toneColor}">${this.escapeHtml(metric.value)}</span>`;
        if (metric.unit) {
          valueHtml = `
            <div class="d-flex align-items-center gap-2">
              <span style="color:${toneColor}">${this.escapeHtml(metric.value)}</span>
              <span class="ldp-metric-unit">${this.escapeHtml(metric.unit)}</span>
            </div>
          `;
        }

        return `
          <div class="col-md-6">
            <div class="ldp-kpi">
              <div class="ldp-kpi-label">${this.escapeHtml(metric.label)}</div>
              <div class="ldp-kpi-value">${valueHtml}</div>
              <div class="ldp-kpi-desc">${this.escapeHtml(metric.desc)}</div>
            </div>
          </div>
        `;
      }).join('');

      this.elements.additionalMetrics.innerHTML = html;
    },

    /**
     * Update detailed metrics info with strategy link
     * @param {Object} strategy - Strategy object with id, name, and slug
     */
    updateDetailedMetricsInfo(strategy) {
      if (!this.elements.detailedMetricsInfo || !strategy) return;

      const strategyName = strategy.name || 'this Marketplace bot';
      const strategySlug = strategy.slug || '';
      const strategyUrl = strategy.url || `/marketplace/${strategySlug}`;

      const html = `
        <strong>Want more detailed metrics?</strong> Visit 
        <a href="${this.escapeHtml(strategyUrl)}" 
           target="_blank" 
           rel="noopener noreferrer" 
           style="color: #8b5cf6; text-decoration: underline; font-weight: 600;">
          ${this.escapeHtml(strategyName)}
        </a> 
        and check the Performance tab for comprehensive analysis including monthly/yearly breakdowns, drawdown charts, and trade-by-trade data.
      `;

      this.elements.detailedMetricsInfo.innerHTML = html;
    },

    /**
     * Update detailed metrics info when a Marketplace bot is selected
     */
    updateDetailedMetricsInfoOnSelect() {
      if (!this.elements.detailedMetricsInfo || !this.elements.strategy) return;

      const selectedOption = this.elements.strategy.selectedOptions[0];
      
      if (!selectedOption || !selectedOption.value) {
        // Reset to default message if no strategy selected
        this.elements.detailedMetricsInfo.innerHTML = `
          <strong>Want more detailed metrics?</strong> Select and analyze a Marketplace bot to view its complete performance data.
        `;
        return;
      }

      // Get strategy info from the selected option
      const strategyName = selectedOption.getAttribute('data-name') || selectedOption.text;
      this.updateDetailedMetricsInfo({
        name: strategyName,
        url: selectedOption.getAttribute('data-url') || ''
      });
    },

    /**
     * Update progress meters
     * @param {number} winRate - Win rate percentage (0-100)
     * @param {number} maxDdPct - Max drawdown percentage
     */
    updateMeters(winRate, maxDdPct) {
      // Meters removed - keeping method for compatibility
    },

    /**
     * Show skeleton loading state
     */
    showSkeletonState() {
      const history = document.getElementById('anHistorySummary');
      if (history) history.hidden = true;
      if (!this.elements.kpiGrid) return;

      const html = Array(6).fill(0).map(() => `
        <div class="col-md-6">
          <div class="ldp-kpi ldp-an-skeleton" style="height:96px;"></div>
        </div>
      `).join('');

      this.elements.kpiGrid.innerHTML = html;
      
      // Also show skeleton for additional metrics
      if (this.elements.additionalMetrics) {
        const additionalHtml = Array(2).fill(0).map(() => `
          <div class="col-md-6">
            <div class="ldp-kpi ldp-an-skeleton" style="height:96px;"></div>
          </div>
        `).join('');
        this.elements.additionalMetrics.innerHTML = additionalHtml;
      }
    },

    /**
     * Show empty state (no data available)
     */
    showEmptyState() {
      const history = document.getElementById('anHistorySummary');
      if (history) history.hidden = true;
      if (!this.elements.kpiGrid) return;

      // Show empty cards with dashes
      this.updateKpiGrid([
        {
          label: 'Net Profit',
          value: '—',
          unit: 'USDT',
          desc: 'Based on position size.',
          tone: 'neutral'
        },
        {
          label: 'Max Drawdown',
          value: '—',
          unit: 'USDT',
          desc: 'Peak-to-valley drawdown estimate.',
          tone: 'neutral'
        },
        {
          label: 'Profit Factor',
          value: '—',
          unit: null,
          desc: 'Gross profit ÷ gross loss.',
          tone: 'neutral'
        },
        {
          label: 'Win Rate',
          value: '—',
          unit: '%',
          desc: 'Percent profitable trades.',
          tone: 'neutral'
        },
        {
          label: 'Total Trades',
          value: '—',
          unit: null,
          desc: 'Historical sample count.',
          tone: 'neutral'
        },
        {
          label: 'Highest Profit (1 trade)',
          value: '—',
          unit: 'USDT',
          desc: 'Largest single trade profit.',
          tone: 'neutral'
        }
      ]);

      // Show empty additional metrics
      this.updateAdditionalMetrics([
        {
          label: 'Capital Needed',
          value: '—',
          unit: 'USDT',
          desc: 'Survival buffer for drawdown',
          tone: 'neutral'
        },
        {
          label: 'Highest Loss (1 trade)',
          value: '—',
          unit: 'USDT',
          desc: 'Largest single trade loss',
          tone: 'neutral'
        }
      ]);
    },

    /**
     * Hide skeleton loading state (only removes skeleton elements, preserves real data)
     */
    hideSkeletonState() {
      // Only remove skeleton elements, not real metric cards
      if (this.elements.kpiGrid) {
        const skeletons = this.elements.kpiGrid.querySelectorAll('.ldp-an-skeleton');
        skeletons.forEach(skeleton => skeleton.parentElement?.remove());
      }
      
      if (this.elements.additionalMetrics) {
        const skeletons = this.elements.additionalMetrics.querySelectorAll('.ldp-an-skeleton');
        skeletons.forEach(skeleton => skeleton.parentElement?.remove());
      }
    },

    /**
     * Copy summary to clipboard
     */
    async copySummary() {
      if (!this.currentMetrics) {
        this.showToast('Please analyze a Marketplace bot first', 'warning');
        return;
      }

      const { strategy, config, metrics } = this.currentMetrics;
      const strategyName = this.elements.strategy?.selectedOptions[0]?.text || strategy.name;

      // Helper to safely convert to number
      const toNum = (val) => Number(val) || 0;

      const text = [
        'Tradeless — Strategy Analyzer',
        '',
        `Marketplace bot: ${strategyName}`,
        `Margin (order size): ${this.formatMoney(config.order_size)} USDT`,
        `Leverage: ${config.leverage}x`,
        `Est. position size: ${this.formatMoney(config.position_size)} USDT`,
        '',
        `Net Profit: ${toNum(metrics.net_profit_percent).toFixed(1)}% (≈ ${this.formatMoney(toNum(metrics.net_profit))} USDT)`,
        `  Based on position size (${this.formatMoney(config.position_size)} USDT)`,
        '',
        `Max Drawdown: ${toNum(metrics.max_drawdown_percent).toFixed(1)}% (≈ ${this.formatMoney(Math.abs(toNum(metrics.max_drawdown)))} USDT)`,
        `  Peak-to-valley drawdown estimate`,
        '',
        `Profit Factor: ${toNum(metrics.profit_factor).toFixed(4)}`,
        `  Gross profit ÷ gross loss`,
        '',
        `Win Rate: ${toNum(metrics.win_rate).toFixed(2)}%`,
        `  Percent profitable trades`,
        '',
        `Total Trades: ${toNum(metrics.total_trades)}`,
        `  Historical sample count`,
        '',
        `Highest Profit (1 trade): ${this.formatMoney(toNum(metrics.largest_winning_trade))} USDT`,
        `  Largest single trade profit`,
        '',
        `Capital Needed: ${this.formatMoney(toNum(metrics.capital_needed))} USDT`,
        `  Survival buffer for drawdown`,
        '',
        `Highest Loss (1 trade): ${this.formatMoney(Math.abs(toNum(metrics.largest_losing_trade)))} USDT`,
        `  Largest single trade loss`,
        '',
        'Disclaimer: Educational only. Validate in TradingView Strategy Tester.'
      ].join('\n');

      try {
        // Check if clipboard API is available
        if (navigator.clipboard && navigator.clipboard.writeText) {
          await navigator.clipboard.writeText(text);
          this.showToast('Summary copied to clipboard', 'success');
        } else {
          // Fallback for browsers without clipboard API
          const textarea = document.createElement('textarea');
          textarea.value = text;
          textarea.style.position = 'fixed';
          textarea.style.opacity = '0';
          document.body.appendChild(textarea);
          textarea.select();
          const success = document.execCommand('copy');
          document.body.removeChild(textarea);
          
          if (success) {
            this.showToast('Summary copied to clipboard', 'success');
          } else {
            throw new Error('Copy command failed');
          }
        }
      } catch (error) {
        console.error('Copy failed:', error);
        this.showToast('Copy failed. Please copy manually.', 'error');
      }
    },

    /**
     * Show toast notification
     */
    showToast(message, type = 'info') {
      if (typeof toastr !== 'undefined') {
        toastr[type](message);
      } else if (window.LandingPage && window.LandingPage.showToast) {
        window.LandingPage.showToast(message, type);
      } else {
        console.log(`[${type.toUpperCase()}] ${message}`);
      }
    },

    /**
     * Format number as money
     * @param {number} num - Number to format
     * @returns {string} Formatted number
     */
    formatMoney(num) {
      const parsed = parseFloat(num);
      if (!isFinite(parsed) || isNaN(parsed)) return '0.00';
      return new Intl.NumberFormat('en-US', { 
        minimumFractionDigits: 2,
        maximumFractionDigits: 2 
      }).format(parsed);
    },

    /**
     * Format number as percentage
     * @param {number} num - Number to format
     * @returns {string} Formatted percentage
     */
    formatPct(num) {
      const parsed = parseFloat(num);
      if (!isFinite(parsed) || isNaN(parsed)) return '—';
      return `${parsed.toFixed(2)}%`;
    },

    /**
     * Escape HTML to prevent XSS
     * @param {string} text - Text to escape
     * @returns {string} Escaped text
     */
    escapeHtml(text) {
      const div = document.createElement('div');
      div.textContent = text;
      return div.innerHTML;
    }
  };

  /**
   * Initialize when DOM is ready
   */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => StrategyAnalyzer.init());
  } else {
    StrategyAnalyzer.init();
  }

  /**
   * Expose StrategyAnalyzer to global scope
   */
  window.StrategyAnalyzer = StrategyAnalyzer;

})();

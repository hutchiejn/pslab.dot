/**
 * Landing Page JavaScript Module
 * Handles all interactive functionality for the landing page
 */

(function() {
  'use strict';

  /**
   * Landing Page Module
   * Encapsulates all landing page functionality
   */
  const LandingPage = {
    
    /**
     * Configuration object
     */
    config: {
      debounceDelay: 300,
      scrollOffset: 80,
      toastDuration: 3000
    },

    /**
     * State management
     */
    state: {
      activeFilter: 'all',
      searchQuery: '',
      isScrolling: false,
      modalOpen: false
    },

    /**
     * Initialize the landing page
     */
    init() {
      console.log('Landing page initialized');
      this.setupEventListeners();
      this.handleInitialHash();
      this.initStrategyFilters();
    },

    /**
     * Set up all event listeners
     */
    setupEventListeners() {
      // Smooth scroll for anchor links
      document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', (e) => this.handleSmoothScroll(e));
      });

      // Handle scroll events
      window.addEventListener('scroll', this.debounce(() => {
        this.handleScroll();
      }, 100));

      // Handle keyboard events
      document.addEventListener('keydown', (e) => this.handleKeyboard(e));

      // Copy alert payload button
      const copyAlertBtn = document.getElementById('copyAlertBtn');
      if (copyAlertBtn) {
        copyAlertBtn.addEventListener('click', () => this.copyAlertPayload());
      }
    },

    /**
     * Copy alert payload to clipboard
     */
    copyAlertPayload() {
      const alertPayload = document.getElementById('alertPayload');
      if (!alertPayload) return;

      const textToCopy = alertPayload.textContent;

      // Use modern clipboard API
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(textToCopy)
          .then(() => {
            this.showCopyAlert('Sample alert payload copied to clipboard!');
          })
          .catch(err => {
            console.error('Failed to copy:', err);
            this.fallbackCopy(textToCopy);
          });
      } else {
        this.fallbackCopy(textToCopy);
      }
    },

    /**
     * Fallback copy method for older browsers
     * @param {string} text - Text to copy
     */
    fallbackCopy(text) {
      const textarea = document.createElement('textarea');
      textarea.value = text;
      textarea.style.position = 'fixed';
      textarea.style.opacity = '0';
      document.body.appendChild(textarea);
      textarea.select();
      
      try {
        document.execCommand('copy');
        this.showCopyAlert('Sample alert payload copied to clipboard!');
      } catch (err) {
        console.error('Fallback copy failed:', err);
        this.showCopyAlert('Failed to copy. Please copy manually.', 'error');
      }
      
      document.body.removeChild(textarea);
    },

    /**
     * Show copy success/error alert
     * @param {string} message - Alert message
     * @param {string} type - Alert type (success or error)
     */
    showCopyAlert(message, type = 'success') {
      // Remove existing alert if any
      const existingAlert = document.querySelector('.copy-alert');
      if (existingAlert) {
        existingAlert.remove();
      }

      // Create alert element
      const alert = document.createElement('div');
      alert.className = `copy-alert copy-alert-${type}`;
      alert.textContent = message;
      alert.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 1rem 1.5rem;
        background: ${type === 'success' ? '#22c55e' : '#ef4444'};
        color: white;
        border-radius: 8px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        z-index: 10000;
        font-weight: 500;
        animation: slideInRight 0.3s ease;
      `;

      document.body.appendChild(alert);

      // Remove after 3 seconds
      setTimeout(() => {
        alert.style.animation = 'slideOutRight 0.3s ease';
        setTimeout(() => alert.remove(), 300);
      }, 3000);
    },

    /**
     * Handle smooth scrolling to sections
     * @param {Event} e - Click event
     */
    handleSmoothScroll(e) {
      const href = e.currentTarget.getAttribute('href');
      
      // Only handle internal anchor links
      if (!href || !href.startsWith('#')) return;
      
      const targetId = href.substring(1);
      if (!targetId) return;
      
      const targetElement = document.getElementById(targetId);
      if (!targetElement) return;

      e.preventDefault();

      // Check for reduced motion preference
      const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      
      if (prefersReducedMotion) {
        // Jump directly without animation
        targetElement.scrollIntoView();
      } else {
        // Smooth scroll with offset for fixed navbar
        const targetPosition = targetElement.offsetTop - this.config.scrollOffset;
        window.scrollTo({
          top: targetPosition,
          behavior: 'smooth'
        });
      }

      // Update URL hash
      history.pushState(null, null, href);
    },

    /**
     * Handle initial page load with hash
     */
    handleInitialHash() {
      if (window.location.hash) {
        setTimeout(() => {
          const targetId = window.location.hash.substring(1);
          const targetElement = document.getElementById(targetId);
          if (targetElement) {
            const targetPosition = targetElement.offsetTop - this.config.scrollOffset;
            window.scrollTo({
              top: targetPosition,
              behavior: 'auto'
            });
          }
        }, 100);
      }
    },

    /**
     * Handle scroll events
     * Performance: Adds is-scrolling class to pause animations and reduce paint operations
     */
    handleScroll() {
      // Add is-scrolling class to body for performance optimizations
      if (!this.state.isScrolling) {
        document.body.classList.add('is-scrolling');
        this.state.isScrolling = true;
      }

      // Clear timeout and remove class after scrolling stops
      // Performance: 150ms timeout balances responsiveness with performance
      clearTimeout(this.scrollTimeout);
      this.scrollTimeout = setTimeout(() => {
        document.body.classList.remove('is-scrolling');
        this.state.isScrolling = false;
      }, 150);
    },

    /**
     * Handle keyboard events
     * @param {KeyboardEvent} e - Keyboard event
     */
    handleKeyboard(e) {
      // Close modal on Escape key
      if (e.key === 'Escape' && this.state.modalOpen) {
        this.closeModal();
      }
    },

    /**
     * Debounce utility function
     * @param {Function} func - Function to debounce
     * @param {number} wait - Wait time in milliseconds
     * @returns {Function} Debounced function
     */
    debounce(func, wait) {
      let timeout;
      return function executedFunction(...args) {
        const later = () => {
          clearTimeout(timeout);
          func.apply(this, args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
      };
    },

    /**
     * Show toast notification
     * @param {string} message - Message to display
     * @param {string} type - Toast type (success, error, warning)
     */
    showToast(message, type = 'success') {
      if (typeof toastr !== 'undefined' && typeof toastr[type] === 'function') {
        toastr[type](message);
      } else {
        alert(message);
      }
    },

    /**
     * Close modal
     */
    closeModal() {
      const modal = document.querySelector('.ldp-modal');
      if (modal) {
        modal.classList.remove('show');
        modal.style.display = 'none';
        document.body.style.overflow = '';
        this.state.modalOpen = false;
        
        // Remove focus trap
        this.removeFocusTrap();
      }
    },

    /**
     * Setup focus trap for modal
     */
    setupFocusTrap() {
      const modal = document.querySelector('.ldp-modal');
      if (!modal) return;

      // Get all focusable elements
      const focusableElements = modal.querySelectorAll(
        'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
      );
      
      if (focusableElements.length === 0) return;

      const firstElement = focusableElements[0];
      const lastElement = focusableElements[focusableElements.length - 1];

      // Handle tab key
      this.focusTrapHandler = (e) => {
        if (e.key !== 'Tab') return;

        if (e.shiftKey) {
          // Shift + Tab
          if (document.activeElement === firstElement) {
            e.preventDefault();
            lastElement.focus();
          }
        } else {
          // Tab
          if (document.activeElement === lastElement) {
            e.preventDefault();
            firstElement.focus();
          }
        }
      };

      modal.addEventListener('keydown', this.focusTrapHandler);
      
      // Focus first element
      setTimeout(() => firstElement.focus(), 100);
    },

    /**
     * Remove focus trap
     */
    removeFocusTrap() {
      const modal = document.querySelector('.ldp-modal');
      if (modal && this.focusTrapHandler) {
        modal.removeEventListener('keydown', this.focusTrapHandler);
        this.focusTrapHandler = null;
      }
    },

    /**
     * Fetch data from API
     * @param {string} url - API endpoint
     * @returns {Promise} Fetch promise
     */
    async fetchData(url) {
      try {
        const response = await fetch(url);
        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }
        return await response.json();
      } catch (error) {
        console.error('Fetch error:', error);
        this.showToast('Failed to load data. Please try again.', 'error');
        return null;
      }
    },

    /**
     * Utility: Get element by selector
     * @param {string} selector - CSS selector
     * @returns {Element|null} Element or null
     */
    $(selector) {
      return document.querySelector(selector);
    },

    /**
     * Utility: Get all elements by selector
     * @param {string} selector - CSS selector
     * @returns {NodeList} NodeList of elements
     */
    $$(selector) {
      return document.querySelectorAll(selector);
    },

    /**
     * Initialize strategy filtering functionality
     * Performance: Uses event delegation and debounced search
     */
    initStrategyFilters() {
      const strategyGrid = document.getElementById('strategyGrid');
      if (!strategyGrid) return;

      this.setupFilterChips();
      this.setupSearchInput();
      this.setupClearButton();
      this.updateStrategyResults();
    },

    /**
     * Set up filter chip event listeners
     * Performance: Uses event delegation on parent container
     */
    setupFilterChips() {
      const chipRow = document.getElementById('chipRow');
      if (!chipRow) return;

      // Use event delegation for better performance
      chipRow.addEventListener('click', (e) => {
        const chip = e.target.closest('.ldp-chip[data-filter]');
        if (chip) {
          this.handleFilterClick(chip);
        }
      });

      // Keyboard support
      chipRow.addEventListener('keydown', (e) => {
        const chip = e.target.closest('.ldp-chip[data-filter]');
        if (chip && (e.key === 'Enter' || e.key === ' ')) {
          e.preventDefault();
          this.handleFilterClick(chip);
        }
      });
    },

    /**
     * Handle filter chip click
     * @param {HTMLElement} chip - Clicked chip element
     */
    handleFilterClick(chip) {
      const filter = chip.dataset.filter;
      
      // Update active state
      document.querySelectorAll('.ldp-chip[data-filter]').forEach(c => {
        c.classList.remove('active');
        c.setAttribute('aria-pressed', 'false');
      });
      
      chip.classList.add('active');
      chip.setAttribute('aria-pressed', 'true');
      
      // Update state
      this.state.activeFilter = filter;
      
      // Update visible strategies
      this.updateStrategyResults();
    },

    /**
     * Set up search input with debounce
     */
    setupSearchInput() {
      const searchInput = document.getElementById('searchInput');
      if (!searchInput) return;

      searchInput.addEventListener('input', this.debounce((e) => {
        this.state.searchQuery = e.target.value.toLowerCase().trim();
        this.updateStrategyResults();
      }, this.config.debounceDelay));
    },

    /**
     * Set up clear filters button
     */
    setupClearButton() {
      const clearBtn = document.getElementById('clearFiltersBtn');
      if (clearBtn) {
        clearBtn.addEventListener('click', () => {
          this.clearStrategyFilters();
        });
      }

      // Also set up the inline reset button in the empty state
      const resetInlineBtn = document.getElementById('resetInlineBtn');
      if (resetInlineBtn) {
        resetInlineBtn.addEventListener('click', () => {
          this.clearStrategyFilters();
        });
      }
    },

    /**
     * Clear all filters and reset to default state
     */
    clearStrategyFilters() {
      // Reset state
      this.state.activeFilter = 'all';
      this.state.searchQuery = '';
      
      // Reset search input
      const searchInput = document.getElementById('searchInput');
      if (searchInput) {
        searchInput.value = '';
      }
      
      // Reset filter chips
      document.querySelectorAll('.ldp-chip[data-filter]').forEach(chip => {
        chip.classList.remove('active');
        chip.setAttribute('aria-pressed', 'false');
      });
      
      const allChip = document.querySelector('.ldp-chip[data-filter="all"]');
      if (allChip) {
        allChip.classList.add('active');
        allChip.setAttribute('aria-pressed', 'true');
      }
      
      // Update results
      this.updateStrategyResults();
    },

    /**
     * Update visible strategies based on active filters
     */
    updateStrategyResults() {
      const strategyItems = document.querySelectorAll('.ldp-strategy-item');
      const emptyState = document.getElementById('emptyState');
      const strategyGrid = document.getElementById('strategyGrid');
      let visibleCount = 0;

      strategyItems.forEach(item => {
        const tags = item.dataset.tags ? item.dataset.tags.split(',') : [];
        const itemText = item.textContent.toLowerCase();
        
        // Check filter match
        const matchesFilter = this.state.activeFilter === 'all' || 
                             tags.includes(this.state.activeFilter);
        
        // Check search match
        const matchesSearch = !this.state.searchQuery || 
                             itemText.includes(this.state.searchQuery);
        
        // Show or hide item
        if (matchesFilter && matchesSearch) {
          item.style.display = '';
          visibleCount++;
        } else {
          item.style.display = 'none';
        }
      });

      // Update results count
      this.updateResultsCount(visibleCount);

      // Show/hide empty state, View All Scripts button, and CTA section
      const viewAllScriptsBtn = document.getElementById('viewAllScriptsBtn');
      const ctaSection = document.querySelector('.ldp-cta-border');
      
      if (strategyGrid && emptyState) {
        if (visibleCount === 0 && strategyItems.length > 0) {
          strategyGrid.style.display = 'none';
          emptyState.style.display = 'block';
          if (viewAllScriptsBtn) viewAllScriptsBtn.style.display = 'none';
          if (ctaSection) ctaSection.style.display = 'none';
        } else {
          strategyGrid.style.display = '';
          emptyState.style.display = 'none';
          if (viewAllScriptsBtn) viewAllScriptsBtn.style.display = '';
          if (ctaSection) ctaSection.style.display = '';
        }
      }
    },

    /**
     * Update results count display
     * @param {number} count - Number of visible strategies
     */
    updateResultsCount(count) {
      const resultsCount = document.getElementById('resultsCount');
      if (!resultsCount) return;

      const strategyText = count === 1 ? 'strategy' : 'strategies';
      resultsCount.textContent = `${count} ${strategyText} found`;
    }
  };

  /**
   * Initialize when DOM is ready
   */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => LandingPage.init());
  } else {
    LandingPage.init();
  }

  /**
   * Expose LandingPage to global scope for extensibility
   */
  window.LandingPage = LandingPage;

})();

/**
 * TradingView Strategy Tester Module
 * Handles file upload, analysis, and chart rendering for TradingView backtest data
 */
(function() {
  'use strict';

  /**
   * TradingView Chart Manager
   * Manages chart rendering for Raw P&L, Profit at Peak, and Cumulative P&L
   */
  class TradingViewChartManager {
    constructor() {
      this.charts = {
        raw: null,
        drawdown: null,
        peak: null,
        cumulative: null
      };
      this.metricsData = null;
    }
    
    initializeCharts(metrics) {
      this.metricsData = metrics;
      
      // Setup tab listeners
      this.setupTabListeners();
      
      // Render initial chart (Raw P&L)
      if (typeof Chart !== 'undefined') {
        setTimeout(() => {
          this.renderChart('raw');
        }, 100);
      }
    }
    
    setupTabListeners() {
      const chartTabs = document.querySelectorAll('#chartsTabNav button[data-bs-toggle="tab"]');
      chartTabs.forEach(tab => {
        tab.addEventListener('shown.bs.tab', (e) => {
          const targetId = e.target.getAttribute('data-bs-target');
          const chartType = this.getChartTypeFromTarget(targetId);
          
          setTimeout(() => {
            this.renderChart(chartType);
          }, 50);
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
    
    renderChart(chartType) {
      if (!chartType || !this.metricsData) return;
      
      // Destroy existing chart
      if (this.charts[chartType]) {
        this.charts[chartType].destroy();
        this.charts[chartType] = null;
      }
      
      // Create new chart
      if (chartType === 'raw') {
        this.charts.raw = this.createRawPnlChart();
      } else if (chartType === 'drawdown') {
        this.charts.drawdown = this.createDrawdownChart();
      } else if (chartType === 'peak') {
        this.charts.peak = this.createProfitAtPeakChart();
      } else if (chartType === 'cumulative') {
        this.charts.cumulative = this.createCumulativePnlChart();
      }
    }
    
    buildPeakDrawdownChartSeries() {
      const tradeBreakdown = Array.isArray(this.metricsData.trade_breakdown) ? this.metricsData.trade_breakdown : [];

      if (tradeBreakdown.length > 0) {
        return this.buildTradeBreakdownChartSeries(tradeBreakdown);
      }

      return this.buildDailyChartSeries();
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
        const signal = trade.direction || (trade.exit && trade.exit.signal) || (trade.entry && trade.entry.signal) || null;

        raw.push({ axisLabel, tooltipTitle, value: rawValue, signal });
        drawdown.push({ axisLabel, tooltipTitle, value: drawdownValue, signal });
        peak.push({ axisLabel, tooltipTitle, value: profitAtPeakValue, signal });
        cumulative.push({ axisLabel, tooltipTitle, value: cumulativeValue, signal });

        previousCumulative = cumulativeValue;
      });

      return { raw, drawdown, peak, cumulative };
    }

    buildDailyChartSeries() {
      const cumulativeSeries = Array.isArray(this.metricsData.cumulative_pnl) ? this.metricsData.cumulative_pnl : [];
      const rawSeries = Array.isArray(this.metricsData.raw_pnl) ? this.metricsData.raw_pnl : [];
      const drawdownSeries = Array.isArray(this.metricsData.drawdown_series) ? this.metricsData.drawdown_series : [];
      const profitAtNewPeakSeries = Array.isArray(this.metricsData.profit_at_new_peak) ? this.metricsData.profit_at_new_peak : [];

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

        raw.push({ axisLabel, tooltipTitle, value: rawValue, signal });
        drawdown.push({ axisLabel, tooltipTitle, value: drawdownValue, signal });
        peak.push({ axisLabel, tooltipTitle, value: profitAtPeakValue, signal });
        cumulative.push({ axisLabel, tooltipTitle, value: cumulativeValue, signal });

        previousCumulative = cumulativeValue;
      });

      return { raw, drawdown, peak, cumulative };
    }

    sortTradeBreakdownChronologically(tradeBreakdown) {
      return [...tradeBreakdown].sort((left, right) => {
        const leftDate = String((left.exit && left.exit.date) || (left.entry && left.entry.date) || '');
        const rightDate = String((right.exit && right.exit.date) || (right.entry && right.entry.date) || '');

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
      if (!date) return value || '-';

      return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        year: '2-digit'
      }).format(date);
    }

    formatChartDate(value) {
      const date = this.parseChartDate(value);
      if (!date) return value || '-';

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
      if (!stage) return;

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
      if (!canvas || points.length === 0) return null;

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
      if (!canvas || points.length === 0) return null;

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

    createRawPnlChart() {
      const chartSeries = this.buildPeakDrawdownChartSeries();

      return this.createBarChart('rawPnlChart', chartSeries.raw, {
        label: 'Raw P&L (USD)',
        backgroundColor: chartSeries.raw.map(point => point.value >= 0 ? 'rgba(34, 197, 94, 0.8)' : 'rgba(239, 68, 68, 0.8)'),
        borderColor: chartSeries.raw.map(point => point.value >= 0 ? 'rgb(34, 197, 94)' : 'rgb(239, 68, 68)'),
        borderRadius: 0,
        barThickness: 8,
        pixelsPerPoint: 28
      }, false, true);
    }

    createDrawdownChart() {
      const chartSeries = this.buildPeakDrawdownChartSeries();

      return this.createLineChart('drawdownChart', chartSeries.drawdown, {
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
    
    createProfitAtPeakChart() {
      const chartSeries = this.buildPeakDrawdownChartSeries();

      return this.createBarChart('profitAtPeakChart', chartSeries.peak, {
        label: 'Profit at New Peak (USD)',
        backgroundColor: 'rgba(34, 197, 94, 0.8)',
        borderColor: 'rgb(34, 197, 94)',
        borderRadius: 0,
        barThickness: 8,
        pixelsPerPoint: 28
      }, true, false);
    }
    
    createCumulativePnlChart() {
      const chartSeries = this.buildPeakDrawdownChartSeries();
      const lastValue = chartSeries.cumulative.length > 0 ? chartSeries.cumulative[chartSeries.cumulative.length - 1].value : 0;
      const isPositive = lastValue >= 0;

      return this.createLineChart('cumulativePnlChart', chartSeries.cumulative, {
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
    
    getChartOptions(points, beginAtZero, showZeroLine) {
      const maxTicksLimit = Math.min(30, Math.max(10, Math.ceil(points.length / 4)));

      return {
        responsive: true,
        maintainAspectRatio: false,
        interaction: {
          mode: 'index',
          intersect: false
        },
        plugins: {
          legend: { 
            display: false 
          },
          title: { 
            display: false 
          },
          tooltip: {
            enabled: true,
            backgroundColor: 'rgba(0, 0, 0, 0.8)',
            padding: 12,
            displayColors: false,
            callbacks: {
              title: (context) => points[context[0].dataIndex]?.tooltipTitle || context[0].label,
              label: function(context) {
                return context.dataset.label + ': ' + new Intl.NumberFormat('en-US', {
                  style: 'currency',
                  currency: 'USD',
                  minimumFractionDigits: 2,
                  maximumFractionDigits: 2
                }).format(context.parsed.y);
              },
              footer: (context) => {
                const signal = points[context[0].dataIndex]?.signal;
                return signal ? `Signal: ${signal}` : '';
              }
            }
          },
          zeroLine: showZeroLine ? {} : undefined
        },
        scales: {
          x: {
            grid: { 
              display: false,
              drawBorder: true
            },
            ticks: {
              maxRotation: 45,
              minRotation: 45,
              autoSkip: true,
              maxTicksLimit: maxTicksLimit,
              color: 'rgba(255, 255, 255, 0.7)',
              font: {
                size: 11
              }
            }
          },
          y: {
            beginAtZero: beginAtZero,
            grid: { 
              color: 'rgba(107, 114, 128, 0.2)',
              drawBorder: true
            },
            ticks: {
              color: 'rgba(255, 255, 255, 0.7)',
              font: {
                size: 11
              },
              callback: function(value) {
                return '$' + value.toFixed(0);
              }
            }
          }
        },
        layout: {
          padding: {
            top: 10,
            right: 10,
            bottom: 10,
            left: 10
          }
        }
      };
    }
  }

  /**
   * TradingView Strategy Tester Application
   */
  const TradingViewTester = {
    
    /**
     * State management
     */
    state: {
      hasUploadedData: false,
      chartManager: null
    },

    /**
     * DOM element references
     */
    elements: {},

    /**
     * Initialize the tester
     */
    init() {
      // Cache DOM elements first to check if they exist
      this.cacheElements();
      
      // Check if tester exists on page
      if (!this.elements.fileInput) {
        return;
      }
      
      // Check if this is the dedicated analyzer page (has user.bundle.js loaded)
      // The dedicated page uses tradingview-analyzer-integration.js which is in user.bundle.js
      // We can detect this by checking if the upload button has the data-upload-url attribute
      if (this.elements.uploadBtn && this.elements.uploadBtn.hasAttribute('data-upload-url')) {
        console.log('Dedicated TradingView analyzer page detected, skipping landing.js handler');
        return;
      }
      
      // Initialize chart manager
      this.state.chartManager = new TradingViewChartManager();
      
      // Set up event listeners
      this.setupEventListeners();
      
      console.log('TradingView Strategy Tester initialized');
    },

    /**
     * Cache DOM element references
     */
    cacheElements() {
      this.elements = {
        fileInput: document.getElementById('tvExcelFile'),
        fileSelectBtn: document.getElementById('fileSelectBtn'),
        fileNameDisplay: document.getElementById('fileNameDisplay'),
        orderInput: document.getElementById('userOrderSize'),
        leverageInput: document.getElementById('userLeverage'),
        uploadBtn: document.getElementById('uploadAnalyzeBtn'),
        recalcBtn: document.getElementById('recalculateBtn'),
        loadingDiv: document.getElementById('performanceLoading'),
        loadingMessage: document.getElementById('loadingMessage'),
        errorDiv: document.getElementById('performanceError'),
        errorMessage: document.getElementById('performanceErrorMessage'),
        resultsDiv: document.getElementById('performanceResults')
      };
    },

    /**
     * Set up event listeners
     */
    setupEventListeners() {
      // Custom file chooser button
      if (this.elements.fileSelectBtn) {
        this.elements.fileSelectBtn.addEventListener('click', () => {
          this.elements.fileInput.click();
        });
      }
      
      // Update file name display when file is selected
      if (this.elements.fileInput) {
        this.elements.fileInput.addEventListener('change', () => {
          this.updateFileDisplay();
        });
      }
      
      // Upload and analyze button
      if (this.elements.uploadBtn) {
        this.elements.uploadBtn.addEventListener('click', () => {
          this.uploadAndAnalyze();
        });
      }
      
      // Recalculate button
      if (this.elements.recalcBtn) {
        this.elements.recalcBtn.addEventListener('click', () => {
          this.recalculate();
        });
      }
    },

    /**
     * Update file name display
     */
    updateFileDisplay() {
      if (this.elements.fileInput.files && this.elements.fileInput.files[0]) {
        const fileName = this.elements.fileInput.files[0].name;
        const fileSize = (this.elements.fileInput.files[0].size / 1024).toFixed(2); // KB
        this.elements.fileNameDisplay.innerHTML = `<i class="fa fa-check-circle text-success me-1"></i><strong>${fileName}</strong> <span class="text-muted">(${fileSize} KB)</span>`;
        this.elements.fileNameDisplay.style.color = 'var(--ldp-text)';
        
        // Enable upload button when new file is selected
        if (this.elements.uploadBtn) {
          this.elements.uploadBtn.disabled = false;
        }
      } else {
        this.elements.fileNameDisplay.textContent = 'No file selected';
        this.elements.fileNameDisplay.style.color = 'var(--ldp-muted)';
      }
    },

    /**
     * Show loading state
     * @param {string} message - Loading message
     */
    showLoading(message) {
      this.elements.loadingMessage.textContent = message;
      this.elements.loadingDiv.classList.remove('d-none');
      this.elements.errorDiv.classList.add('d-none');
    },

    /**
     * Hide loading state
     */
    hideLoading() {
      this.elements.loadingDiv.classList.add('d-none');
    },

    /**
     * Show error message
     * @param {string} message - Error message
     */
    showError(message) {
      this.elements.errorMessage.textContent = message;
      this.elements.errorDiv.classList.remove('d-none');
      this.hideLoading();
    },

    /**
     * Upload and analyze file
     */
    async uploadAndAnalyze() {
      if (!this.elements.fileInput.files[0]) {
        this.showError('Please select an Excel file first.');
        return;
      }
      
      const formData = new FormData();
      formData.append('excel_file', this.elements.fileInput.files[0]);
      formData.append('order_size', this.elements.orderInput.value);
      formData.append('leverage', this.elements.leverageInput.value);
      
      // Get CSRF token from meta tag
      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
      if (csrfToken) {
        formData.append('_token', csrfToken);
      }
      
      this.elements.uploadBtn.disabled = true;
      this.showLoading('Uploading and analyzing file...');
      
      try {
        const response = await fetch(this.elements.uploadBtn.dataset.uploadUrl || '/tools/tradingview-strategy-tester/upload', {
          method: 'POST',
          headers: {
            'Accept': 'application/json'
          },
          body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
          this.state.hasUploadedData = true;
          this.elements.recalcBtn.disabled = false;
          this.hideLoading();
          await this.displayResults(result.data.metrics, result.data.config);
          // Keep upload button disabled after successful upload
          // It will be re-enabled when a new file is selected
        } else {
          this.showError(result.message || 'Failed to analyze file');
          this.elements.uploadBtn.disabled = false;
        }
      } catch (error) {
        console.error('Upload error:', error);
        this.showError('An error occurred while uploading the file');
        this.elements.uploadBtn.disabled = false;
      }
    },

    /**
     * Recalculate with new parameters
     */
    async recalculate() {
      if (!this.state.hasUploadedData) {
        this.showError('Please upload a file first.');
        return;
      }
      
      this.elements.recalcBtn.disabled = true;
      this.showLoading('Recalculating performance metrics...');
      
      try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        
        const response = await fetch(this.elements.recalcBtn.dataset.calculateUrl || '/tools/tradingview-strategy-tester/calculate', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
          },
          body: JSON.stringify({
            order_size: this.elements.orderInput.value,
            leverage: this.elements.leverageInput.value
          })
        });
        
        const result = await response.json();
        
        if (result.success) {
          this.hideLoading();
          await this.displayResults(result.data.metrics, result.data.config);
        } else {
          this.showError(result.message || 'Failed to recalculate');
        }
      } catch (error) {
        console.error('Calculation error:', error);
        this.showError('An error occurred while recalculating');
      } finally {
        this.elements.recalcBtn.disabled = false;
      }
    },

    /**
     * Display results
     * @param {Object} metrics - Performance metrics
     * @param {Object} config - Configuration
     */
    async displayResults(metrics, config) {
      try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        
        const response = await fetch(this.elements.resultsDiv.dataset.renderUrl || '/tools/tradingview-strategy-tester/render', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
          },
          body: JSON.stringify({
            metrics: metrics,
            config: config
          })
        });
        
        const result = await response.json();
        
        if (result.success) {
          this.elements.resultsDiv.innerHTML = result.html;
          this.elements.resultsDiv.classList.remove('d-none');
          
          // Execute inline scripts from the inserted HTML
          const scripts = this.elements.resultsDiv.querySelectorAll('script');
          scripts.forEach(script => {
            const newScript = document.createElement('script');
            if (script.src) {
              newScript.src = script.src;
            } else {
              newScript.textContent = script.textContent;
            }
            document.body.appendChild(newScript);
            document.body.removeChild(newScript);
          });
          
          // Initialize charts with metrics data
          this.state.chartManager.initializeCharts(metrics);
          
          // Scroll to results
          setTimeout(() => {
            this.elements.resultsDiv.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }, 200);
        }
      } catch (error) {
        console.error('Render error:', error);
        this.showError('Failed to display results');
      }
    }
  };

  /**
   * Initialize when DOM is ready
   */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => TradingViewTester.init());
  } else {
    TradingViewTester.init();
  }

  /**
   * Expose to global scope
   */
  window.TradingViewTester = TradingViewTester;
  window.TradingViewChartManager = TradingViewChartManager;

})();

/**
 * Strategy Analyzer Module
 * Handles real-time calculation and display of trading performance metrics
 */
(function() {
  'use strict';

  const StrategyAnalyzer = {
    
    /**
     * Configuration
     */
    config: {
      debounceDelay: 300,
      minCapital: 100,
      minWinRate: 0,
      maxWinRate: 100,
      minAvgWin: 1,
      minAvgLoss: 1
    },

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
      if (!this.elements.capital) return;
      
      // Set up event listeners
      this.setupEventListeners();
      
      // Initial calculation
      this.calculate();
      
      console.log('Strategy Analyzer initialized');
    },

    /**
     * Cache DOM element references
     */
    cacheElements() {
      this.elements = {
        capital: document.getElementById('anCapital'),
        winRate: document.getElementById('anWinRate'),
        avgWin: document.getElementById('anAvgWin'),
        avgLoss: document.getElementById('anAvgLoss'),
        profitFactor: document.getElementById('anProfitFactor'),
        expectedReturn: document.getElementById('anExpectedReturn'),
        riskReward: document.getElementById('anRiskReward'),
        meterBar: document.getElementById('anMeterBar'),
        meterLabel: document.getElementById('anMeterLabel'),
        capitalError: document.getElementById('anCapitalError'),
        winRateError: document.getElementById('anWinRateError'),
        avgWinError: document.getElementById('anAvgWinError'),
        avgLossError: document.getElementById('anAvgLossError')
      };
    },

    /**
     * Set up event listeners with debounce
     */
    setupEventListeners() {
      const inputs = [
        this.elements.capital,
        this.elements.winRate,
        this.elements.avgWin,
        this.elements.avgLoss
      ];

      inputs.forEach(input => {
        if (input) {
          input.addEventListener('input', this.debounce(() => {
            this.calculate();
          }, this.config.debounceDelay));
        }
      });
    },

    /**
     * Debounce utility function
     * @param {Function} func - Function to debounce
     * @param {number} wait - Wait time in milliseconds
     * @returns {Function} Debounced function
     */
    debounce(func, wait) {
      let timeout;
      return function executedFunction(...args) {
        const later = () => {
          clearTimeout(timeout);
          func.apply(this, args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
      };
    },

    /**
     * Validate all inputs
     * @returns {Object} Validation result with isValid flag and values
     */
    validateInputs() {
      const capital = parseFloat(this.elements.capital.value);
      const winRate = parseFloat(this.elements.winRate.value);
      const avgWin = parseFloat(this.elements.avgWin.value);
      const avgLoss = parseFloat(this.elements.avgLoss.value);

      let isValid = true;
      const errors = {};

      // Validate capital
      if (isNaN(capital) || capital < this.config.minCapital) {
        errors.capital = `Capital must be at least $${this.config.minCapital}`;
        isValid = false;
      }

      // Validate win rate
      if (isNaN(winRate) || winRate < this.config.minWinRate || winRate > this.config.maxWinRate) {
        errors.winRate = `Win rate must be between ${this.config.minWinRate}% and ${this.config.maxWinRate}%`;
        isValid = false;
      }

      // Validate average win
      if (isNaN(avgWin) || avgWin < this.config.minAvgWin) {
        errors.avgWin = `Average win must be at least $${this.config.minAvgWin}`;
        isValid = false;
      }

      // Validate average loss
      if (isNaN(avgLoss) || avgLoss < this.config.minAvgLoss) {
        errors.avgLoss = `Average loss must be at least $${this.config.minAvgLoss}`;
        isValid = false;
      }

      // Display error messages
      this.displayErrors(errors);

      return {
        isValid,
        values: {
          capital,
          winRate: winRate / 100, // Convert to decimal
          avgWin,
          avgLoss
        }
      };
    },

    /**
     * Display validation error messages
     * @param {Object} errors - Error messages object
     */
    displayErrors(errors) {
      // Clear all errors first
      Object.values(this.elements).forEach(el => {
        if (el && el.id && el.id.includes('Error')) {
          el.textContent = '';
        }
      });

      // Display new errors
      if (errors.capital && this.elements.capitalError) {
        this.elements.capitalError.textContent = errors.capital;
      }
      if (errors.winRate && this.elements.winRateError) {
        this.elements.winRateError.textContent = errors.winRate;
      }
      if (errors.avgWin && this.elements.avgWinError) {
        this.elements.avgWinError.textContent = errors.avgWin;
      }
      if (errors.avgLoss && this.elements.avgLossError) {
        this.elements.avgLossError.textContent = errors.avgLoss;
      }
    },

    /**
     * Calculate trading performance metrics
     */
    calculate() {
      // Validate inputs
      const validation = this.validateInputs();
      
      if (!validation.isValid) {
        this.showSkeletonState();
        return;
      }

      const { winRate, avgWin, avgLoss } = validation.values;
      const lossRate = 1 - winRate;

      // Calculate Profit Factor
      // Formula: (Win Rate × Avg Win) / (Loss Rate × Avg Loss)
      const profitFactor = lossRate === 0 ? 
        Infinity : 
        (winRate * avgWin) / (lossRate * avgLoss);

      // Calculate Expected Return per trade
      // Formula: (Win Rate × Avg Win) - (Loss Rate × Avg Loss)
      const expectedReturn = (winRate * avgWin) - (lossRate * avgLoss);

      // Calculate Expected Return per 100 trades
      const expectedReturn100 = expectedReturn * 100;

      // Calculate Risk/Reward Ratio
      // Formula: Avg Win / Avg Loss
      const riskReward = avgWin / avgLoss;

      // Update displays
      this.updateDisplay(profitFactor, expectedReturn100, riskReward);
      this.updateProgressMeter(profitFactor);
    },

    /**
     * Update result displays
     * @param {number} profitFactor - Calculated profit factor
     * @param {number} expectedReturn - Expected return per 100 trades
     * @param {number} riskReward - Risk/reward ratio
     */
    updateDisplay(profitFactor, expectedReturn, riskReward) {
      // Format and display profit factor
      if (this.elements.profitFactor) {
        const pfDisplay = profitFactor === Infinity ? 
          '∞' : 
          profitFactor.toFixed(2);
        this.elements.profitFactor.innerHTML = pfDisplay;
      }

      // Format and display expected return
      if (this.elements.expectedReturn) {
        const sign = expectedReturn >= 0 ? '+' : '';
        const erDisplay = `${sign}$${expectedReturn.toFixed(2)}`;
        this.elements.expectedReturn.innerHTML = erDisplay;
        
        // Color code based on positive/negative
        if (expectedReturn >= 0) {
          this.elements.expectedReturn.style.color = 'var(--ldp-success)';
        } else {
          this.elements.expectedReturn.style.color = 'var(--ldp-error)';
        }
      }

      // Format and display risk/reward
      if (this.elements.riskReward) {
        const rrDisplay = `${riskReward.toFixed(2)}:1`;
        this.elements.riskReward.innerHTML = rrDisplay;
      }
    },

    /**
     * Update progress meter based on profit factor
     * @param {number} profitFactor - Calculated profit factor
     */
    updateProgressMeter(profitFactor) {
      if (!this.elements.meterBar || !this.elements.meterLabel) return;

      let percentage = 0;
      let label = '';
      let className = '';

      // Determine performance rating and meter width
      if (profitFactor === Infinity) {
        percentage = 100;
        label = 'Perfect';
        className = 'excellent';
      } else if (profitFactor >= 2.5) {
        percentage = 100;
        label = 'Excellent';
        className = 'excellent';
      } else if (profitFactor >= 1.5) {
        percentage = 75;
        label = 'Good';
        className = 'good';
      } else if (profitFactor >= 1.0) {
        percentage = 50;
        label = 'Fair';
        className = 'fair';
      } else {
        percentage = 25;
        label = 'Poor';
        className = 'poor';
      }

      // Update meter bar
      this.elements.meterBar.style.width = `${percentage}%`;
      this.elements.meterBar.className = `ldp-an-meter-bar ${className}`;
      
      // Update meter label
      this.elements.meterLabel.textContent = label;
      
      // Update ARIA attributes
      const meter = this.elements.meterBar.parentElement;
      if (meter) {
        meter.setAttribute('aria-valuenow', percentage);
        meter.setAttribute('aria-valuetext', `${label} - ${percentage}%`);
      }
    },

    /**
     * Show skeleton loading state
     */
    showSkeletonState() {
      if (this.elements.profitFactor) {
        this.elements.profitFactor.innerHTML = '<span class="ldp-skeleton">-</span>';
      }
      if (this.elements.expectedReturn) {
        this.elements.expectedReturn.innerHTML = '<span class="ldp-skeleton">-</span>';
        this.elements.expectedReturn.style.color = '';
      }
      if (this.elements.riskReward) {
        this.elements.riskReward.innerHTML = '<span class="ldp-skeleton">-</span>';
      }
      if (this.elements.meterBar) {
        this.elements.meterBar.style.width = '0%';
        this.elements.meterBar.className = 'ldp-an-meter-bar';
      }
      if (this.elements.meterLabel) {
        this.elements.meterLabel.textContent = 'Enter valid values';
      }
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

/**
 * Pricing Toggle Module
 * Handles monthly/yearly billing toggle and plan container switching
 */
(function() {
  'use strict';

  const PricingToggle = {
    
    /**
     * Configuration
     */
    config: {
      animationDuration: 300
    },

    /**
     * State management
     */
    state: {
      billingPeriod: 'monthly'
    },

    /**
     * DOM element references
     */
    elements: {},

    /**
     * Initialize the pricing toggle
     */
    init() {
      // Cache DOM elements
      this.cacheElements();
      
      // Check if pricing section exists on page
      if (!this.elements.togglePills || this.elements.togglePills.length === 0) {
        return;
      }
      
      // Set up event listeners
      this.setupEventListeners();
      
      console.log('Pricing Toggle initialized');
    },

    /**
     * Cache DOM element references
     */
    cacheElements() {
      this.elements = {
        togglePills: document.querySelectorAll('.ldp-toggle-pill'),
        planContainers: document.querySelectorAll('.plans-container')
      };
    },

    /**
     * Set up event listeners
     * Performance: Uses event delegation for toggle pills
     */
    setupEventListeners() {
      const toggleWrap = document.querySelector('.ldp-toggle-wrap');
      if (!toggleWrap) return;

      // Use event delegation for better performance
      toggleWrap.addEventListener('click', (e) => {
        const pill = e.target.closest('.ldp-toggle-pill');
        if (pill) {
          this.handleToggle(pill);
        }
      });

      // Keyboard event with event delegation
      toggleWrap.addEventListener('keydown', (e) => {
        const pill = e.target.closest('.ldp-toggle-pill');
        if (pill && (e.key === 'Enter' || e.key === ' ')) {
          e.preventDefault();
          this.handleToggle(pill);
        }
      });
    },

    /**
     * Handle toggle pill click
     * @param {HTMLElement} pill - Clicked pill element
     */
    handleToggle(pill) {
      const billing = pill.dataset.billing;
      
      // Don't do anything if already active
      if (this.state.billingPeriod === billing) {
        return;
      }
      
      // Update active state
      this.elements.togglePills.forEach(p => {
        p.classList.remove('active');
        p.setAttribute('aria-pressed', 'false');
      });
      
      pill.classList.add('active');
      pill.setAttribute('aria-pressed', 'true');
      
      // Update state
      this.state.billingPeriod = billing;
      
      // Switch plan containers
      this.switchPlanContainers();
    },

    /**
     * Switch between monthly and yearly plan containers
     */
    switchPlanContainers() {
      this.elements.planContainers.forEach(container => {
        const interval = container.dataset.interval;
        
        if (interval === this.state.billingPeriod) {
          // Show this container
          container.style.display = '';
          container.classList.add('active');
          
          // Trigger animation
          setTimeout(() => {
            container.style.opacity = '1';
            container.style.transform = 'translateY(0)';
          }, 10);
        } else {
          // Hide this container
          container.style.opacity = '0';
          container.style.transform = 'translateY(10px)';
          container.classList.remove('active');
          
          setTimeout(() => {
            container.style.display = 'none';
          }, this.config.animationDuration);
        }
      });
    }
  };

  /**
   * Initialize when DOM is ready
   */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => PricingToggle.init());
  } else {
    PricingToggle.init();
  }

  /**
   * Expose PricingToggle to global scope
   */
  window.PricingToggle = PricingToggle;

})();

/**
 * Strategy Modal Module
 * Handles strategy detail modal display and interactions
 */
(function() {
  'use strict';

  const StrategyModal = {
    
    /**
     * Configuration
     */
    config: {
      apiEndpoint: '/api/strategies',
      loadingDelay: 200
    },

    /**
     * State management
     */
    state: {
      isOpen: false,
      isLoading: false,
      currentStrategyId: null
    },

    /**
     * DOM element references
     */
    elements: {},

    /**
     * Initialize the modal
     */
    init() {
      // Cache DOM elements
      this.cacheElements();
      
      // Check if modal exists on page
      if (!this.elements.modal) {
        console.log('Strategy modal not found on page');
        return;
      }
      
      // Set up event listeners
      this.setupEventListeners();
      
      console.log('Strategy Modal initialized');
    },

    /**
     * Cache DOM element references
     */
    cacheElements() {
      this.elements = {
        modal: document.getElementById('strategyModal'),
        backdrop: document.querySelector('.ldp-modal-backdrop'),
        closeButtons: document.querySelectorAll('[data-modal-close]'),
        strategyCards: document.querySelectorAll('.ldp-strategy-card'),
        // Modal content elements
        modalTitle: document.querySelector('[data-modal-name]'),
        modalTimeframe: document.querySelector('[data-modal-timeframe]'),
        modalTags: document.querySelector('[data-modal-tags]'),
        modalDescription: document.querySelector('[data-modal-description]'),
        modalWinRate: document.querySelector('[data-modal-winrate]'),
        modalTrades: document.querySelector('[data-modal-trades]'),
        modalProfitFactor: document.querySelector('[data-modal-profitfactor]')
      };
    },

    /**
     * Set up event listeners
     * Performance: Uses event delegation for strategy cards
     */
    setupEventListeners() {
      // Strategy card click handlers - use event delegation
      // Support strategyGrid (landing page), scripts-grid (scripts index page), and relatedScriptsGrid (script view page)
      const grids = [
        document.getElementById('strategyGrid'),
        document.getElementById('relatedScriptsGrid'),
        document.querySelector('.scripts-grid')
      ].filter(Boolean);
      
      grids.forEach(strategyGrid => {
        if (!strategyGrid) return;
        
        // Click event with event delegation
        strategyGrid.addEventListener('click', (e) => {
          console.log('Click detected on:', e.target);
          
          // Check if title link with modal trigger was clicked
          const modalTitleLink = e.target.closest('.strategy-title-link[data-open-modal]');
          if (modalTitleLink) {
            e.preventDefault();
            const strategyId = modalTitleLink.dataset.strategyId;
            console.log('Title link clicked, strategy ID:', strategyId);
            const card = modalTitleLink.closest('.ldp-strategy-item, .trading-strategy-card, .ldp-strategy-card');
            if (card && strategyId) {
              this.handleCardClick(card, { dataset: { strategyId } });
            }
            return;
          }
          
          // Check if regular title link was clicked (let it navigate normally)
          const titleLink = e.target.closest('.strategy-title-link');
          if (titleLink) {
            console.log('Regular title link clicked, allowing navigation');
            return;
          }
          
          // Check for button with data-strategy-id (View Details button)
          const button = e.target.closest('button[data-strategy-id]');
          if (button) {
            console.log('Button clicked, strategy ID:', button.dataset.strategyId);
            const card = button.closest('.ldp-strategy-item, .trading-strategy-card, .ldp-strategy-card');
            if (card) {
              e.preventDefault();
              e.stopPropagation();
              this.handleCardClick(card, button);
              return;
            }
          }
          
          // DO NOT handle card container clicks - only title and buttons should trigger navigation
          // This prevents the entire card from being clickable
        });

        // Keyboard event with event delegation
        strategyGrid.addEventListener('keydown', (e) => {
          // Check if title link with modal trigger is focused
          const modalTitleLink = e.target.closest('.strategy-title-link[data-open-modal]');
          if (modalTitleLink && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            const strategyId = modalTitleLink.dataset.strategyId;
            const card = modalTitleLink.closest('.ldp-strategy-item, .trading-strategy-card, .ldp-strategy-card');
            if (card && strategyId) {
              this.handleCardClick(card, { dataset: { strategyId } });
            }
            return;
          }
          
          // Check if regular title link is focused (let it navigate normally)
          const titleLink = e.target.closest('.strategy-title-link');
          if (titleLink) {
            return;
          }
          
          const button = e.target.closest('button[data-strategy-id]');
          
          // Only handle keyboard events on buttons and title links, not the card container
          if (button && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            const card = button.closest('.ldp-strategy-item, .trading-strategy-card, .ldp-strategy-card');
            if (card) {
              this.handleCardClick(card, button);
            }
          }
        });
      });

      // Close button handlers - use event delegation on modal
      if (this.elements.modal) {
        this.elements.modal.addEventListener('click', (e) => {
          const closeBtn = e.target.closest('[data-modal-close]');
          if (closeBtn) {
            this.closeModal();
          }
        });
      }

      // Backdrop click handler
      if (this.elements.backdrop) {
        this.elements.backdrop.addEventListener('click', () => {
          this.closeModal();
        });
      }

      // Escape key handler (handled by main LandingPage module)
      // But we'll add a specific handler here as well
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && this.state.isOpen) {
          this.closeModal();
        }
      });
    },

    /**
     * Handle strategy card click
     * @param {HTMLElement} card - Clicked card element
     */
    async handleCardClick(card, button = null) {
      // Try to get strategy ID from button first, then from card
      let strategyId = button ? button.dataset.strategyId : null;
      if (!strategyId) {
        strategyId = card.dataset.strategyId;
      }
      
      if (!strategyId) {
        console.error('Strategy ID not found on card or button');
        alert('Unable to load strategy details. Please try again.');
        return;
      }

      console.log('Loading strategy:', strategyId);

      // Show loading state on button if available
      if (button) {
        const originalText = button.textContent;
        button.disabled = true;
        button.textContent = 'Loading...';
      }

      // Instead of opening modal, redirect directly to script details page
      // Fetch strategy details to get the URL
      try {
        const data = await this.fetchStrategyDetails(strategyId);
        
        if (data && data.success && data.data.url) {
          console.log('Redirecting to:', data.data.url);
          // Redirect directly to the script details page
          window.location.href = data.data.url;
        } else {
          throw new Error(data?.message || 'Failed to load strategy details');
        }
      } catch (error) {
        console.error('Error loading strategy:', error);
        // If there's an error, try to construct the URL from the strategy ID
        // Fallback: redirect to /scripts/{id}
        console.log('Using fallback redirect to /scripts/' + strategyId);
        window.location.href = `/scripts/${strategyId}`;
      }
    },

    /**
     * Fetch strategy details from API
     * @param {string|number} strategyId - Strategy ID
     * @returns {Promise<Object>} Strategy data
     */
    async fetchStrategyDetails(strategyId) {
      try {
        const url = `${this.config.apiEndpoint}/${strategyId}`;
        console.log('Fetching strategy from:', url);
        
        const response = await fetch(url);
        
        console.log('Response status:', response.status);
        
        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        const data = await response.json();
        console.log('Strategy data received:', data);
        
        return data;
      } catch (error) {
        console.error('Fetch error:', error);
        throw error;
      }
    },

    /**
     * Open modal
     */
    openModal() {
      if (!this.elements.modal) return;

      this.elements.modal.style.display = 'flex';
      
      // Trigger reflow for animation
      this.elements.modal.offsetHeight;
      
      this.elements.modal.classList.add('show');
      
      // Prevent body scrolling
      document.body.style.overflow = 'hidden';
      
      // Update state
      this.state.isOpen = true;
      
      // Setup focus trap
      this.setupFocusTrap();
      
      // Update global state if LandingPage module exists
      if (window.LandingPage) {
        window.LandingPage.state.modalOpen = true;
      }
    },

    /**
     * Close modal
     */
    closeModal() {
      if (!this.elements.modal) return;

      this.elements.modal.classList.remove('show');
      
      // Wait for animation to complete before hiding
      setTimeout(() => {
        this.elements.modal.style.display = 'none';
      }, 300);
      
      // Restore body scrolling
      document.body.style.overflow = '';
      
      // Update state
      this.state.isOpen = false;
      this.state.currentStrategyId = null;
      
      // Remove focus trap
      this.removeFocusTrap();
      
      // Update global state if LandingPage module exists
      if (window.LandingPage) {
        window.LandingPage.state.modalOpen = false;
      }
    },

    /**
     * Setup focus trap for modal
     */
    setupFocusTrap() {
      if (!this.elements.modal) return;

      // Get all focusable elements
      const focusableElements = this.elements.modal.querySelectorAll(
        'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
      );
      
      if (focusableElements.length === 0) return;

      const firstElement = focusableElements[0];
      const lastElement = focusableElements[focusableElements.length - 1];

      // Handle tab key
      this.focusTrapHandler = (e) => {
        if (e.key !== 'Tab') return;

        if (e.shiftKey) {
          // Shift + Tab
          if (document.activeElement === firstElement) {
            e.preventDefault();
            lastElement.focus();
          }
        } else {
          // Tab
          if (document.activeElement === lastElement) {
            e.preventDefault();
            firstElement.focus();
          }
        }
      };

      this.elements.modal.addEventListener('keydown', this.focusTrapHandler);
      
      // Focus first element (close button)
      setTimeout(() => {
        const closeBtn = this.elements.modal.querySelector('[data-modal-close]');
        if (closeBtn) closeBtn.focus();
      }, 100);
    },

    /**
     * Remove focus trap
     */
    removeFocusTrap() {
      if (this.elements.modal && this.focusTrapHandler) {
        this.elements.modal.removeEventListener('keydown', this.focusTrapHandler);
        this.focusTrapHandler = null;
      }
    },

    /**
     * Show loading state in modal
     */
    showLoadingState() {
      this.state.isLoading = true;
      
      // Show skeleton loaders
      if (this.elements.modalTitle) {
        this.elements.modalTitle.innerHTML = '<span class="ldp-skeleton">Loading...</span>';
      }
      if (this.elements.modalDescription) {
        this.elements.modalDescription.innerHTML = '<span class="ldp-skeleton">Loading strategy details...</span>';
      }
      if (this.elements.modalWinRate) {
        this.elements.modalWinRate.innerHTML = '<span class="ldp-skeleton">-</span>';
      }
      if (this.elements.modalTrades) {
        this.elements.modalTrades.innerHTML = '<span class="ldp-skeleton">-</span>';
      }
      if (this.elements.modalProfitFactor) {
        this.elements.modalProfitFactor.innerHTML = '<span class="ldp-skeleton">-</span>';
      }
    },

    /**
     * Show error state in modal
     * @param {string} message - Error message
     */
    showErrorState(message) {
      this.state.isLoading = false;
      
      if (this.elements.modalTitle) {
        this.elements.modalTitle.textContent = 'Error Loading Strategy';
      }
      if (this.elements.modalDescription) {
        this.elements.modalDescription.innerHTML = `
          <div class="alert alert-danger" role="alert">
            <strong>Error:</strong> ${message || 'Failed to load strategy details. Please try again.'}
          </div>
        `;
      }
      
      // Show toast notification
      if (window.LandingPage && window.LandingPage.showToast) {
        window.LandingPage.showToast('Failed to load strategy details. Please try again.', 'error');
      }
    },

    /**
     * Populate modal with strategy data
     * @param {Object} strategy - Strategy data object
     */
    populateModal(strategy) {
      this.state.isLoading = false;
      
      // Update title
      if (this.elements.modalTitle && strategy.name) {
        this.elements.modalTitle.textContent = strategy.name;
      }
      
      // Update tags (including timeframe as first tag)
      if (this.elements.modalTags) {
        const tags = [];
        
        // Add timeframe as first tag if available
        if (strategy.timeframe) {
          tags.push(strategy.timeframe);
        }
        
        // Add other tags
        const otherTags = this.getStrategyTags(strategy);
        tags.push(...otherTags);
        
        if (tags.length > 0) {
          this.elements.modalTags.innerHTML = tags.map(tag => 
            `<span class="ldp-tag">${this.escapeHtml(tag)}</span>`
          ).join('');
        } else {
          this.elements.modalTags.innerHTML = '';
        }
      }
      
      // Update description
      if (this.elements.modalDescription) {
        const description = strategy.description || strategy.short_description || 'No description available.';
        this.elements.modalDescription.innerHTML = description;
      }
      
      // Update win rate
      if (this.elements.modalWinRate && strategy.win_rate !== undefined) {
        this.elements.modalWinRate.textContent = `${parseFloat(strategy.win_rate).toFixed(1)}%`;
      }
      
      // Update total trades
      if (this.elements.modalTrades && strategy.total_trades !== undefined) {
        this.elements.modalTrades.textContent = this.formatNumber(strategy.total_trades);
      }
      
      // Update profit factor
      if (this.elements.modalProfitFactor && strategy.profit_factor !== undefined) {
        this.elements.modalProfitFactor.textContent = parseFloat(strategy.profit_factor).toFixed(2);
      }
      
      // Update CTA button URL and setup auto-redirect
      const ctaButton = this.elements.modal.querySelector('[data-modal-script-url]');
      if (ctaButton && strategy.url) {
        ctaButton.href = strategy.url;
        
        // If button has auto-redirect attribute, redirect immediately on click
        if (ctaButton.hasAttribute('data-auto-redirect')) {
          ctaButton.addEventListener('click', (e) => {
            e.preventDefault();
            window.location.href = strategy.url;
          });
        }
      }
    },

    /**
     * Get strategy tags from various sources
     * @param {Object} strategy - Strategy data
     * @returns {Array<string>} Array of tags
     */
    getStrategyTags(strategy) {
      const tags = [];
      
      // Add category if available
      if (strategy.category) {
        tags.push(strategy.category);
      }
      
      // Add market if available
      if (strategy.market) {
        tags.push(strategy.market);
      }
      
      // Add instrument if available
      if (strategy.instrument) {
        tags.push(strategy.instrument);
      }
      
      return tags;
    },

    /**
     * Format number with commas
     * @param {number} num - Number to format
     * @returns {string} Formatted number
     */
    formatNumber(num) {
      return new Intl.NumberFormat('en-US').format(num);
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
    document.addEventListener('DOMContentLoaded', () => StrategyModal.init());
  } else {
    StrategyModal.init();
  }

  /**
   * Expose StrategyModal to global scope
   */
  window.StrategyModal = StrategyModal;

})();


/**
 * ============================================
 * JavaScript Performance Optimizations Summary
 * ============================================
 * 
 * Performance optimizations applied throughout this module:
 * 
 * 1. Debouncing:
 *    - Search input: 300ms debounce to reduce filter operations
 *    - Analyzer inputs: 300ms debounce to reduce calculations
 *    - Scroll handler: 100ms debounce to reduce scroll event processing
 *    - All expensive operations are debounced appropriately
 * 
 * 2. Event Delegation:
 *    - Filter chips: Single listener on parent container instead of multiple listeners
 *    - Strategy cards: Single listener on grid instead of per-card listeners
 *    - Modal close buttons: Single listener on modal instead of per-button listeners
 *    - Pricing toggle: Single listener on wrapper instead of per-pill listeners
 *    - Reduces memory usage and improves performance with dynamic content
 * 
 * 3. DOM Query Minimization:
 *    - Elements cached in module state where possible
 *    - Repeated queries avoided by storing references
 *    - Batch DOM updates when possible
 * 
 * 4. Scroll Performance:
 *    - is-scrolling class added during scroll
 *    - Timeout removes class 150ms after scroll stops
 *    - CSS uses this class to pause animations and disable pointer-events
 *    - Reduces paint operations during scroll
 * 
 * 5. Animation Optimization:
 *    - Blob animations paused during scroll (via CSS)
 *    - Respects prefers-reduced-motion preference
 *    - GPU-accelerated transforms used in CSS
 * 
 * 6. Memory Management:
 *    - Event listeners properly cleaned up (focus trap removal)
 *    - Timeouts cleared before setting new ones
 *    - Modal state properly reset on close
 * 
 * 7. Async Operations:
 *    - Fetch API used with proper error handling
 *    - Loading states shown during async operations
 *    - Graceful degradation on errors
 * 
 * Production Recommendations:
 * - Minify this JavaScript file for production
 * - Consider code splitting for large applications
 * - Use compression (gzip/brotli) when serving
 * - Monitor performance with browser DevTools
 * - Use Performance API for real-world metrics
 */



/**
 * Guest TradingView Modal Handler
 * Handles modal display for non-registered users trying to use TradingView analyzer
 */
class GuestTradingViewModal {
    constructor() {
        this.modal = document.getElementById('guestTradingViewModal');
        this.buttons = document.querySelectorAll('[data-guest-action]');
        this.closeButtons = this.modal ? this.modal.querySelectorAll('[data-modal-close]') : [];
        
        if (this.buttons.length > 0 && this.modal) {
            this.init();
        }
    }
    
    init() {
        // Prevent the TradingView analyzer from running for guests
        // Use capture phase to run before other listeners
        this.buttons.forEach(button => {
            button.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopImmediatePropagation(); // Stop other listeners
                this.openModal();
            }, true);
        });
        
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

// Initialize guest modal handler when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    const guestTvModal = document.getElementById('guestTradingViewModal');
    if (guestTvModal) {
        new GuestTradingViewModal();
    }
});

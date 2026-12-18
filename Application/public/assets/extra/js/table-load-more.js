/**
 * Table Load More Functionality
 * Handles lazy loading of table rows with "Load More" button
 */

// Make TableLoadMore globally accessible
window.TableLoadMore = class TableLoadMore {
    constructor(config) {
        this.tableId = config.tableId;
        this.loadMoreBtnId = config.loadMoreBtnId;
        this.loadMoreRowId = config.loadMoreRowId;
        this.currentRowCountId = config.currentRowCountId;
        this.totalRowCountId = config.totalRowCountId;
        this.hideCheckboxId = config.hideCheckboxId;
        
        this.remainingData = config.remainingData || [];
        this.profitMap = config.profitMap || {};
        this.drawdownMap = config.drawdownMap || {};
        this.allData = config.allData || [];
        
        this.currentLoadedRows = config.initialRows || 100;
        this.loadIncrement = config.loadIncrement || 100;
        this.totalRows = config.totalRows || 0;
        
        this.init();
    }
    
    init() {
        console.log('[TableLoadMore] Initializing with button ID:', this.loadMoreBtnId);
        const loadMoreBtn = document.getElementById(this.loadMoreBtnId);
        
        // Debug: Count initial rows in table
        const initialRowCount = this.countActualRows();
        const initialVisibleCount = this.countVisibleRows();
        console.log('[TableLoadMore] DEBUG - Initial rows in table:', initialRowCount);
        console.log('[TableLoadMore] DEBUG - Initial visible rows:', initialVisibleCount);
        console.log('[TableLoadMore] DEBUG - Showing', initialVisibleCount, 'out of', this.totalRows);
        
        // Update the display counter with initial visible count
        this.updateRowCountDisplay();
        
        if (loadMoreBtn) {
            console.log('[TableLoadMore] Button found, attaching click listener');
            loadMoreBtn.addEventListener('click', () => {
                console.log('[TableLoadMore] Button clicked!');
                this.loadMoreRows();
            });
            
            // Add visual indicator that listener is attached
            loadMoreBtn.setAttribute('data-listener-attached', 'true');
            console.log('[TableLoadMore] Listener attached successfully');
        } else {
            console.error('[TableLoadMore] Button not found with ID:', this.loadMoreBtnId);
        }
    }
    
    loadMoreRows() {
        console.log('[TableLoadMore] loadMoreRows() called');
        console.log('[TableLoadMore] Current state:', {
            currentLoadedRows: this.currentLoadedRows,
            totalRows: this.totalRows,
            remainingDataLength: this.remainingData.length
        });
        
        const tbody = document.querySelector(`#${this.tableId} tbody`);
        const loadMoreRow = document.getElementById(this.loadMoreRowId);
        const hideCheckbox = document.getElementById(this.hideCheckboxId);
        const isHideFilterActive = hideCheckbox && hideCheckbox.checked;
        
        // Debug: Count actual rows in table before loading more
        const actualRowCount = this.countActualRows();
        const visibleRowCount = this.countVisibleRows();
        console.log('[TableLoadMore] DEBUG - Actual rows in table BEFORE loading:', actualRowCount);
        console.log('[TableLoadMore] DEBUG - Visible rows BEFORE loading:', visibleRowCount);
        console.log('[TableLoadMore] Hide filter active:', isHideFilterActive);
        
        console.log('[TableLoadMore] Elements found:', {
            tbody: !!tbody,
            loadMoreRow: !!loadMoreRow
        });
        
        if (!tbody || !loadMoreRow) {
            console.error('[TableLoadMore] Required elements not found');
            return;
        }
        
        // Calculate how many rows to load
        const startIndex = this.currentLoadedRows - (this.totalRows - this.remainingData.length);
        const remainingCount = this.remainingData.length - startIndex;
        
        console.log('[TableLoadMore] Loading calculation:', {
            startIndex,
            remainingCount,
            loadIncrement: this.loadIncrement
        });
        
        if (remainingCount <= 0) {
            loadMoreRow.style.display = 'none';
            console.log('[TableLoadMore] No more rows to load');
            return;
        }
        
        // Load rows until we have the desired increment of visible rows
        let rowsAdded = 0;
        let visibleRowsAdded = 0;
        let currentIndex = startIndex;
        const targetVisibleRows = this.loadIncrement;
        
        while (currentIndex < this.remainingData.length) {
            const point = this.remainingData[currentIndex];
            const actualIndex = currentIndex + (this.totalRows - this.remainingData.length);
            const row = this.createTableRow(point, actualIndex);
            tbody.insertBefore(row, loadMoreRow);
            
            rowsAdded++;
            currentIndex++;
            
            // Check if this row has activity
            const prevPoint = actualIndex > 0 ? this.allData[actualIndex - 1] : null;
            const rawPnl = prevPoint ? point.value - prevPoint.value : point.value;
            const hasActivity = Math.abs(rawPnl) > 0.001;
            
            if (hasActivity) {
                visibleRowsAdded++;
            }
            
            // If hide filter is not active, just load the standard increment
            if (!isHideFilterActive && rowsAdded >= this.loadIncrement) {
                console.log('[TableLoadMore] Filter INACTIVE - loaded', rowsAdded, 'rows');
                break;
            }
            
            // If hide filter is active, keep loading until we have enough visible rows
            // OR we've exhausted all remaining data
            if (isHideFilterActive && visibleRowsAdded >= targetVisibleRows) {
                console.log('[TableLoadMore] Filter ACTIVE - loaded', rowsAdded, 'total rows to get', visibleRowsAdded, 'visible rows');
                break;
            }
        }
        
        // If filter is active but we didn't get enough visible rows, log a warning
        if (isHideFilterActive && visibleRowsAdded < targetVisibleRows && currentIndex >= this.remainingData.length) {
            console.log('[TableLoadMore] WARNING - Only found', visibleRowsAdded, 'rows with activity in remaining data (target was', targetVisibleRows, ')');
        }
        
        console.log('[TableLoadMore] Loaded:', {
            rowsAdded,
            visibleRowsAdded,
            isHideFilterActive
        });
        
        // Update counter
        this.currentLoadedRows += rowsAdded;
        
        // Debug: Count actual rows in table after loading more
        const actualRowCountAfter = this.countActualRows();
        const visibleRowCountAfter = this.countVisibleRows();
        console.log('[TableLoadMore] DEBUG - Actual rows in table AFTER loading:', actualRowCountAfter);
        console.log('[TableLoadMore] DEBUG - Visible rows AFTER loading:', visibleRowCountAfter);
        console.log('[TableLoadMore] DEBUG - Showing', visibleRowCountAfter, 'out of', this.totalRows);
        
        // Hide button if all rows are loaded
        if (this.currentLoadedRows >= this.totalRows) {
            loadMoreRow.style.display = 'none';
            console.log('[TableLoadMore] All rows loaded, hiding button');
        }
        
        // Apply the hide filter if it's checked
        this.applyHideFilter();
        
        // Update the display counter
        this.updateRowCountDisplay();
        
        // Scroll after DOM updates
        setTimeout(() => {
            this.scrollToBottom();
        }, 100);
        
        console.log('[TableLoadMore] loadMoreRows() completed');
    }
    
    scrollToBottom() {
        // Find the scrollable container (the div with overflow-y: auto)
        const table = document.getElementById(this.tableId);
        if (!table) {
            console.log('[TableLoadMore] Table not found for scrolling');
            return;
        }
        
        const scrollContainer = table.closest('.table-responsive');
        if (!scrollContainer) {
            console.log('[TableLoadMore] Scroll container not found');
            return;
        }
        
        // Scroll the container to the bottom
        scrollContainer.scrollTo({
            top: scrollContainer.scrollHeight,
            behavior: 'smooth'
        });
        
        console.log('[TableLoadMore] Scrolled container to bottom');
    }
    
    createTableRow(point, actualIndex) {
        const prevPoint = actualIndex > 0 ? this.allData[actualIndex - 1] : null;
        const rawPnl = prevPoint ? point.value - prevPoint.value : point.value;
        const drawdown = this.drawdownMap[point.date] || 0;
        const profitAtPeak = this.profitMap[point.date] || 0;
        const signal = point.signal || '-';
        const hasActivity = Math.abs(rawPnl) > 0.001;
        
        const rawPnlClass = rawPnl > 0 ? 'text-success' : (rawPnl < 0 ? 'text-danger' : 'text-neutral');
        const cumulativeClass = point.value > 0 ? 'text-success' : (point.value < 0 ? 'text-danger' : 'text-neutral');
        const profitClass = profitAtPeak > 0 ? 'text-success fw-bold' : 'text-neutral';
        const drawdownClass = drawdown === 0 ? 'text-success' : 'text-warning';
        
        const date = new Date(point.date);
        const formattedDate = date.toLocaleDateString('en-US', { 
            month: 'short', 
            day: '2-digit', 
            year: 'numeric' 
        });
        
        let signalBadge = '-';
        if (signal !== '-') {
            const badgeClass = signal === 'Long' ? 'bg-success' : (signal === 'Short' ? 'bg-danger' : 'bg-secondary');
            signalBadge = `<span class="badge ${badgeClass}">${signal}</span>`;
        }
        
        const row = document.createElement('tr');
        row.className = 'peak-drawdown-row';
        row.setAttribute('data-has-activity', hasActivity ? 'true' : 'false');
        row.innerHTML = `
            <td class="px-3 py-2">${formattedDate}</td>
            <td class="px-3 py-2">${signalBadge}</td>
            <td class="text-end px-3 py-2 ${rawPnlClass}">
                            ${Math.abs(rawPnl) < 0.01 ? '<span class="performance-placeholder text-white">-</span>' : this.formatNumber(rawPnl)}
            </td>
            <td class="text-end px-3 py-2 ${drawdownClass}">
                            ${Math.abs(drawdown) < 0.01 ? '<span class="performance-placeholder text-white">-</span>' : this.formatNumber(drawdown)}
            </td>
            <td class="text-end px-3 py-2 ${profitClass}">
                ${profitAtPeak === 0 ? '-' : this.formatNumber(profitAtPeak)}
            </td>
            <td class="text-end px-3 py-2 ${cumulativeClass}">
                            ${Math.abs(point.value) < 0.01 ? '<span class="performance-placeholder text-white">-</span>' : this.formatNumber(point.value)}
            </td>
        `;
        
        return row;
    }
    
    formatNumber(num) {
        return num.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
    }
    
    countActualRows() {
        const tbody = document.querySelector(`#${this.tableId} tbody`);
        if (!tbody) return 0;
        
        // Count all rows with class 'peak-drawdown-row' (excludes load more row)
        const dataRows = tbody.querySelectorAll('.peak-drawdown-row');
        return dataRows.length;
    }
    
    countVisibleRows() {
        const tbody = document.querySelector(`#${this.tableId} tbody`);
        if (!tbody) return 0;
        
        // Count only visible rows (not hidden by filter)
        const dataRows = tbody.querySelectorAll('.peak-drawdown-row');
        let visibleCount = 0;
        dataRows.forEach(row => {
            if (row.style.display !== 'none') {
                visibleCount++;
            }
        });
        return visibleCount;
    }
    
    updateRowCountDisplay() {
        const currentRowCountSpan = document.getElementById(this.currentRowCountId);
        if (!currentRowCountSpan) return;
        
        const visibleCount = this.countVisibleRows();
        currentRowCountSpan.textContent = visibleCount;
        
        console.log('[TableLoadMore] Updated display counter to show', visibleCount, 'visible rows');
    }
    
    applyHideFilter() {
        const hideCheckbox = document.getElementById(this.hideCheckboxId);
        if (hideCheckbox && hideCheckbox.checked) {
            const rows = document.querySelectorAll('.peak-drawdown-row');
            rows.forEach(row => {
                if (row.getAttribute('data-has-activity') === 'false') {
                    row.style.display = 'none';
                }
            });
            
            // Debug: Count visible rows after filter
            const visibleCount = this.countVisibleRows();
            const totalCount = this.countActualRows();
            console.log('[TableLoadMore] DEBUG - Filter applied: Showing', visibleCount, 'visible rows out of', totalCount, 'total rows');
        }
    }
};

// Store active instance globally for re-initialization
window.activeTableLoadMoreInstance = null;

// Global initialization function
window.initializeTableLoadMore = function(config) {
    console.log('[TableLoadMore] Global initialization called with config:', config);
    
    // Clean up old instance if exists
    if (window.activeTableLoadMoreInstance) {
        console.log('[TableLoadMore] Cleaning up old instance');
        window.activeTableLoadMoreInstance = null;
    }
    
    // Create new instance
    window.activeTableLoadMoreInstance = new window.TableLoadMore(config);
    console.log('[TableLoadMore] New instance created and stored globally');
    return window.activeTableLoadMoreInstance;
};

// Simple table filter for monthly/yearly tables
window.initializeSimpleTableFilter = function(config) {
    const {
        checkboxId,
        rowSelector,
        rowCountId,
        totalCountId,
        dataAttribute = 'data-has-trades',
        tableName = 'Table'
    } = config;
    
    console.log(`[${tableName}] Initializing filter with checkbox ID:`, checkboxId);
    
    const hideCheckbox = document.getElementById(checkboxId);
    if (!hideCheckbox) {
        console.error(`[${tableName}] Checkbox not found with ID:`, checkboxId);
        return;
    }
    
    function updateRowCount() {
        const rows = document.querySelectorAll(rowSelector);
        let visibleCount = 0;
        let totalCount = 0;
        
        rows.forEach(row => {
            totalCount++;
            if (row.style.display !== 'none') {
                visibleCount++;
            }
        });
        
        const rowCountSpan = document.getElementById(rowCountId);
        if (rowCountSpan) {
            rowCountSpan.textContent = visibleCount;
        }
        
        console.log(`[${tableName}] DEBUG - Showing`, visibleCount, 'out of', totalCount, 'rows');
    }
    
    hideCheckbox.addEventListener('change', function() {
        const rows = document.querySelectorAll(rowSelector);
        
        if (this.checked) {
            rows.forEach(row => {
                if (row.getAttribute(dataAttribute) === 'false') {
                    row.style.display = 'none';
                }
            });
        } else {
            rows.forEach(row => {
                row.style.display = '';
            });
        }
        
        updateRowCount();
        console.log(`[${tableName}] DEBUG - Checkbox toggled:`, this.checked ? 'CHECKED' : 'UNCHECKED');
    });
    
    // Trigger initial filter if checked by default
    if (hideCheckbox.checked) {
        setTimeout(() => {
            hideCheckbox.dispatchEvent(new Event('change'));
        }, 100);
    }
    
    console.log(`[${tableName}] Filter initialized successfully`);
};

// Initialize checkbox filter for peak drawdown table (works with TableLoadMore)
window.initializePeakDrawdownFilter = function(checkboxId) {
    const hideCheckbox = document.getElementById(checkboxId);
    if (!hideCheckbox) {
        console.error('[Peak Drawdown Table] Checkbox not found with ID:', checkboxId);
        return;
    }
    
    hideCheckbox.addEventListener('change', function() {
        const rows = document.querySelectorAll('.peak-drawdown-row');
        
        if (this.checked) {
            // Hide rows with no activity
            rows.forEach(row => {
                if (row.getAttribute('data-has-activity') === 'false') {
                    row.style.display = 'none';
                }
            });
        } else {
            // Show all rows
            rows.forEach(row => {
                row.style.display = '';
            });
        }
        
        // Update the display counter
        if (window.activeTableLoadMoreInstance) {
            window.activeTableLoadMoreInstance.updateRowCountDisplay();
            
            // Debug: Count visible rows after toggle
            const visibleCount = window.activeTableLoadMoreInstance.countVisibleRows();
            const totalCount = window.activeTableLoadMoreInstance.countActualRows();
            const totalRows = window.activeTableLoadMoreInstance.totalRows;
            console.log('[Peak Drawdown Table] DEBUG - Checkbox toggled:', this.checked ? 'CHECKED' : 'UNCHECKED');
            console.log('[Peak Drawdown Table] DEBUG - Visible rows:', visibleCount, 'out of', totalCount, 'loaded rows');
            console.log('[Peak Drawdown Table] DEBUG - Showing', visibleCount, 'out of', totalRows, 'total rows');
        }
    });
    
    // Trigger initial filter if checkbox is checked by default - wait for instance to be ready
    if (hideCheckbox.checked) {
        setTimeout(() => {
            if (window.activeTableLoadMoreInstance) {
                hideCheckbox.dispatchEvent(new Event('change'));
            }
        }, 200);
    }
    
    console.log('[Peak Drawdown Table] Filter initialized successfully');
};


// Monthly/Yearly Table Load More Handler
window.initializeMonthlyYearlyLoadMore = function(config) {
    console.log('[MonthlyYearly LoadMore] Initializing with config:', config);
    
    const tableId = config.tableId;
    const loadMoreBtnId = config.loadMoreBtnId;
    const loadMoreRowId = config.loadMoreRowId;
    const hideCheckboxId = config.hideCheckboxId;
    const remainingData = config.remainingData || [];
    const allData = config.allData || [];
    const tableType = config.tableType; // 'monthly' or 'yearly'
    
    let currentLoadedRows = config.initialRows || 50;
    const loadIncrement = config.loadIncrement || 50;
    const totalRows = config.totalRows || 0;
    
    const loadMoreBtn = document.getElementById(loadMoreBtnId);
    if (!loadMoreBtn) {
        console.error('[MonthlyYearly LoadMore] Button not found:', loadMoreBtnId);
        return;
    }

    if (loadMoreBtn.getAttribute('data-loadmore-initialized') === 'true') {
        console.log('[MonthlyYearly LoadMore] Already initialized for button:', loadMoreBtnId);
        return;
    }

    loadMoreBtn.setAttribute('data-loadmore-initialized', 'true');
    
    // Helper function to count visible rows
    function countVisibleRows() {
        const rowClass = tableType === 'monthly' ? '.monthly-row' : '.yearly-row';
        const rows = document.querySelectorAll(rowClass);
        let visibleCount = 0;
        rows.forEach(row => {
            if (row.style.display !== 'none') {
                visibleCount++;
            }
        });
        return visibleCount;
    }
    
    loadMoreBtn.addEventListener('click', function() {
        console.log('[MonthlyYearly LoadMore] ========== Button clicked ==========');
        
        const tbody = document.querySelector(`#${tableId} tbody`);
        const loadMoreRow = document.getElementById(loadMoreRowId);
        const hideCheckbox = document.getElementById(hideCheckboxId);
        const isHideFilterActive = hideCheckbox && hideCheckbox.checked;
        
        if (!tbody || !loadMoreRow) {
            console.error('[MonthlyYearly LoadMore] Required elements not found');
            return;
        }
        
        // Count visible rows before loading
        const visibleRowsBefore = countVisibleRows();
        console.log('[MonthlyYearly LoadMore] Visible rows BEFORE loading:', visibleRowsBefore);
        console.log('[MonthlyYearly LoadMore] Hide filter active:', isHideFilterActive);
        
        // Calculate starting index
        const startIndex = currentLoadedRows - (totalRows - remainingData.length);
        const remainingCount = remainingData.length - startIndex;
        
        console.log('[MonthlyYearly LoadMore] Index calculation:', {
            currentLoadedRows,
            totalRows,
            remainingDataLength: remainingData.length,
            startIndex,
            remainingCount
        });
        
        if (remainingCount <= 0) {
            loadMoreRow.style.display = 'none';
            console.log('[MonthlyYearly LoadMore] No more rows to load');
            return;
        }
        
        // Calculate cumulative values up to this point for legacy callers
        // that still provide chronological rows without precomputed totals.
        let cumulativePnl = 0;
        let highWaterMark = 0;
        
        // Recalculate from beginning to maintain accuracy
        for (let i = 0; i < startIndex + (totalRows - remainingData.length); i++) {
            const item = allData[i];
            const profit = item.profit || 0;
            cumulativePnl += profit;
            
            if (cumulativePnl > highWaterMark) {
                highWaterMark = cumulativePnl;
            }
        }
        
        // Load rows until we have the desired increment of visible rows
        let rowsAdded = 0;
        let visibleRowsAdded = 0;
        let currentIndex = startIndex;
        const targetVisibleRows = loadIncrement;
        
        console.log('[MonthlyYearly LoadMore] Target:', {
            targetVisibleRows,
            loadIncrement,
            isHideFilterActive
        });
        
        // First pass: analyze what we're about to load
        let previewVisibleCount = 0;
        for (let i = startIndex; i < Math.min(startIndex + 100, remainingData.length); i++) {
            if (remainingData[i].trades > 0) {
                previewVisibleCount++;
            }
        }
        console.log('[MonthlyYearly LoadMore] Preview: Next 100 rows contain', previewVisibleCount, 'rows with trades');
        
        while (currentIndex < remainingData.length) {
            const item = remainingData[currentIndex];
            const profit = item.profit || 0;
            cumulativePnl += profit;
            
            // Calculate profit at new peak
            let profitAtNewPeakForPeriod = 0;
            if (cumulativePnl > highWaterMark) {
                profitAtNewPeakForPeriod = cumulativePnl - highWaterMark;
                highWaterMark = cumulativePnl;
            }
            const cumulativeDrawdownForPeriod = cumulativePnl - highWaterMark;
            
            const row = createMonthlyYearlyRow(item, tableType, {
                cumulativePnl,
                cumulativeDrawdownForPeriod,
                profitAtNewPeakForPeriod
            });
            tbody.insertBefore(row, loadMoreRow);
            
            rowsAdded++;
            currentIndex++;
            
            // Check if this row would be visible
            const hasTrades = item.trades > 0;
            if (hasTrades) {
                visibleRowsAdded++;
            }
            
            // If hide filter is not active, just load the standard increment
            if (!isHideFilterActive && rowsAdded >= loadIncrement) {
                console.log('[MonthlyYearly LoadMore] Filter INACTIVE - loaded', rowsAdded, 'rows');
                break;
            }
            
            // If hide filter is active, keep loading until we have enough visible rows
            // OR we've exhausted all remaining data
            if (isHideFilterActive && visibleRowsAdded >= targetVisibleRows) {
                console.log('[MonthlyYearly LoadMore] Filter ACTIVE - loaded', rowsAdded, 'total rows to get', visibleRowsAdded, 'visible rows');
                break;
            }
        }
        
        // If filter is active but we didn't get enough visible rows, log a warning
        if (isHideFilterActive && visibleRowsAdded < targetVisibleRows && currentIndex >= remainingData.length) {
            console.log('[MonthlyYearly LoadMore] WARNING - Only found', visibleRowsAdded, 'rows with trades in remaining data (target was', targetVisibleRows, ')');
        }
        
        console.log('[MonthlyYearly LoadMore] Load complete:', {
            rowsAdded,
            visibleRowsAdded,
            isHideFilterActive
        });
        
        // Update counter
        currentLoadedRows += rowsAdded;
        
        // Apply filter if checked
        if (isHideFilterActive) {
            const rowClass = tableType === 'monthly' ? '.monthly-row' : '.yearly-row';
            const rows = document.querySelectorAll(rowClass);
            let hiddenCount = 0;
            rows.forEach(row => {
                if (row.getAttribute('data-has-trades') === 'false') {
                    row.style.display = 'none';
                    hiddenCount++;
                }
            });
            console.log('[MonthlyYearly LoadMore] Filter applied: Hidden', hiddenCount, 'rows without trades');
        }
        
        // Count visible rows after loading
        const visibleRowsAfter = countVisibleRows();
        console.log('[MonthlyYearly LoadMore] Visible rows AFTER loading:', visibleRowsAfter);
        console.log('[MonthlyYearly LoadMore] Net visible rows added:', visibleRowsAfter - visibleRowsBefore);
        console.log('[MonthlyYearly LoadMore] ========== Load complete ==========');
        
        // Hide button if all loaded
        if (currentLoadedRows >= totalRows) {
            loadMoreRow.style.display = 'none';
            console.log('[MonthlyYearly LoadMore] All rows loaded, hiding button');
        }
        
        // Scroll to bottom
        setTimeout(() => {
            const table = document.getElementById(tableId);
            if (table) {
                const scrollContainer = table.closest('.table-responsive');
                if (scrollContainer) {
                    scrollContainer.scrollTo({
                        top: scrollContainer.scrollHeight,
                        behavior: 'smooth'
                    });
                    console.log('[MonthlyYearly LoadMore] Scrolled to bottom');
                }
            }
        }, 100);
    });
    
    console.log('[MonthlyYearly LoadMore] Initialized successfully');
};

// Trade Breakdown Table Load More Handler
window.initializeTradeBreakdownLoadMore = function(config) {
    console.log('[Trade Breakdown LoadMore] Initializing with config:', config);

    const tableId = config.tableId;
    const loadMoreBtnId = config.loadMoreBtnId;
    const loadMoreRowId = config.loadMoreRowId;

    let visibleRows = config.initialRows || 50;
    const loadIncrement = config.loadIncrement || 50;
    const totalRows = config.totalRows || 0;

    const table = document.getElementById(tableId);
    const loadMoreBtn = document.getElementById(loadMoreBtnId);
    const loadMoreRow = document.getElementById(loadMoreRowId);

    if (!table || !loadMoreBtn || !loadMoreRow) {
        console.log('[Trade Breakdown LoadMore] Required elements not found, skipping');
        return;
    }

    if (loadMoreBtn.getAttribute('data-loadmore-initialized') === 'true') {
        console.log('[Trade Breakdown LoadMore] Already initialized for button:', loadMoreBtnId);
        return;
    }

    loadMoreBtn.setAttribute('data-loadmore-initialized', 'true');

    function updateButtonState() {
        if (visibleRows >= totalRows) {
            loadMoreRow.style.display = 'none';
        }
    }

    loadMoreBtn.addEventListener('click', function() {
        const targetVisibleRows = Math.min(visibleRows + loadIncrement, totalRows);
        const hiddenRows = table.querySelectorAll('tbody tr.trade-lazy-row.d-none');

        hiddenRows.forEach(row => {
            const rowTradeIndex = parseInt(row.getAttribute('data-trade-index') || '0', 10);
            if (rowTradeIndex < targetVisibleRows) {
                row.classList.remove('d-none');
            }
        });

        visibleRows = targetVisibleRows;
        updateButtonState();

        const scrollContainer = table.closest('.table-responsive');
        if (scrollContainer) {
            scrollContainer.scrollTo({
                top: scrollContainer.scrollHeight,
                behavior: 'smooth'
            });
        }
    });

    updateButtonState();
    console.log('[Trade Breakdown LoadMore] Initialized successfully');
};

function initializeFromRowConfig(rowId, initializer) {
    const row = document.getElementById(rowId);
    if (!row) return;

    if (row.getAttribute('data-loadmore-config-initialized') === 'true') {
        return;
    }

    const configData = row.getAttribute('data-table-config');
    if (!configData) return;

    try {
        const config = JSON.parse(configData);
        initializer(config);
        row.setAttribute('data-loadmore-config-initialized', 'true');
    } catch (error) {
        console.error('[TableLoadMore] Failed to parse config for row:', rowId, error);
    }
}

window.initializePerformanceTableLoaders = function() {
    initializeFromRowConfig('loadMoreRow', config => window.initializeTableLoadMore(config));
    initializeFromRowConfig('loadMoreRowMonthly', config => window.initializeMonthlyYearlyLoadMore(config));
    initializeFromRowConfig('loadMoreRowYearly', config => window.initializeMonthlyYearlyLoadMore(config));
    initializeFromRowConfig('tradeLoadMoreRow', config => window.initializeTradeBreakdownLoadMore(config));
};

document.addEventListener('DOMContentLoaded', function() {
    if (typeof window.initializePerformanceTableLoaders === 'function') {
        window.initializePerformanceTableLoaders();
    }
});

function createMonthlyYearlyRow(item, tableType, fallbackMetrics = {}) {
    const hasTrades = item.trades > 0;
    const profit = item.profit || 0;
    const cumulativePnl = Object.prototype.hasOwnProperty.call(item, 'cumulative_pnl')
        ? (item.cumulative_pnl || 0)
        : (fallbackMetrics.cumulativePnl || 0);
    const cumulativeDrawdown = Object.prototype.hasOwnProperty.call(item, 'cumulative_drawdown')
        ? (item.cumulative_drawdown || 0)
        : (fallbackMetrics.cumulativeDrawdownForPeriod || 0);
    const profitAtNewPeakForPeriod = Object.prototype.hasOwnProperty.call(item, 'profit_at_new_peak')
        ? (item.profit_at_new_peak || 0)
        : (fallbackMetrics.profitAtNewPeakForPeriod || 0);
    
    const profitClass = item.trades === 0 ? 'text-white' : (profit >= 0 ? 'text-success' : 'text-danger');
    const cumulativeClass = cumulativePnl >= 0 ? 'text-success' : 'text-danger';
    const drawdownClass = Math.abs(cumulativeDrawdown) < 0.01 ? 'text-white' : 'text-warning';
    const profitAtNewPeakClass = profitAtNewPeakForPeriod > 0 ? 'text-success' : 'text-white';
    
    const winRate = item.win_rate || 0;
    const winRateClass = winRate === 0 ? 'text-danger' : (winRate >= 50 ? 'text-success' : 'text-warning');
    
    const wins = item.wins || 0;
    const winsClass = wins === 0 ? 'text-white' : 'text-success';
    
    const losses = item.losses || 0;
    const lossesClass = losses === 0 ? 'text-white' : 'text-danger';
    
    const periodLabel = tableType === 'monthly' ? item.month : item.year;
    const rowClass = tableType === 'monthly' ? 'monthly-row' : 'yearly-row';
    
    const row = document.createElement('tr');
    row.className = rowClass;
    row.setAttribute('data-has-trades', hasTrades ? 'true' : 'false');
    
    row.innerHTML = `
        <td>${periodLabel}</td>
        <td class="text-end">${formatNumber(item.trades, 0)}</td>
        <td class="text-end ${winsClass}">${formatNumber(wins, 0)}</td>
        <td class="text-end ${lossesClass}">${formatNumber(losses, 0)}</td>
        <td class="text-end ${winRateClass}">${formatNumber(winRate, 2)}%</td>
        <td class="text-end ${profitClass}">
                    ${Math.abs(profit) < 0.01 ? '<span class="performance-placeholder text-white">-</span>' : formatNumber(profit, 2)}
        </td>
        <td class="text-end ${drawdownClass}">
                    ${Math.abs(cumulativeDrawdown) < 0.01 ? '<span class="performance-placeholder text-white">-</span>' : formatNumber(cumulativeDrawdown, 2)}
        </td>
        <td class="text-end ${profitAtNewPeakClass}">
                    ${profitAtNewPeakForPeriod > 0 ? formatNumber(profitAtNewPeakForPeriod, 2) : '<span class="performance-placeholder text-white">-</span>'}
        </td>
        <td class="text-end ${cumulativeClass}">
                    ${Math.abs(cumulativePnl) < 0.01 ? '<span class="performance-placeholder text-white">-</span>' : formatNumber(cumulativePnl, 2)}
        </td>
    `;
    
    return row;
}

function formatNumber(num, decimals) {
    return num.toFixed(decimals).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

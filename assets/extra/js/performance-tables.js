import DataTable from 'datatables.net'
import '../css/performance-tables.css'

// Stashed cells removed when merging an Entry/Exit pair into a rowspan=2 layout.
// Keyed on the <tr> so DataTables 2 can restore them on the next draw.
const MERGE_STASH = new WeakMap()
const MERGED_COLUMNS = [0, 5, 6, 7, 8, 9]
const LOAD_MORE_ROWS = 50

function fmtNumber(value, min = 2, max = 2) {
    return value.toLocaleString('en-US', { minimumFractionDigits: min, maximumFractionDigits: max })
}

function profitHtml(value, raw) {
    if (value === null || value === undefined) return '-'
    if (Math.abs(value) < 0.01) return '<span class="performance-placeholder">-</span>'
    const cls = raw
        ? (value > 0 ? 'text-success' : (value < 0 ? 'text-danger' : ''))
        : (value > 0 ? 'text-success' : 'text-danger')
    return `<span class="${cls}">${fmtNumber(value)}</span>`
}

function signalBadge(value) {
    if (!value || value === '-') return '-'
    const v = String(value).trim()
    const cls = (v === 'Long' || v === 'Long Entry') ? 'bg-success'
        : ((v === 'Short' || v === 'Short Entry') ? 'bg-danger' : 'bg-secondary')
    return `<span class="badge ${cls}">${value}</span>`
}

function escapeCellText(value) {
    return String(value).replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[character])
}

function signalWithExchange(row) {
    const signal = signalBadge(row.signal)
    return row.exchange
        ? `${signal}<span class="performance-exchange-label">${escapeCellText(row.exchange)}</span>`
        : signal
}

function typeBadge(value) {
    if (value === 'Exit') return '<span class="badge bg-secondary">Exit</span>'
    if (value === 'Entry' || value === 'Open') return '<span class="badge bg-primary">Entry</span>'
    return value || '-'
}

function priceHtml(value) {
    if (value === null || value === undefined) return '-'
    return fmtNumber(value, 2, 6)
}

function winRateHtml(value) {
    if (value === null || value === undefined) return '-'
    const cls = value === 0 ? 'text-danger' : (value >= 50 ? 'text-success' : 'text-warning')
    return `<span class="${cls}">${value.toFixed(2)}%</span>`
}

function tradesHtml(value) {
    if (value === null || value === undefined) return '-'
    return value.toLocaleString()
}

function zeroHtml(value) {
    if (value === null || value === undefined) return '-'
    if (value === 0) return '<span class="performance-placeholder">-</span>'
    const cls = value > 0 ? 'text-success' : 'text-danger'
    return `<span class="${cls}">${value.toLocaleString()}</span>`
}

function drawdownHtml(value) {
    if (value === null || value === undefined) return '-'
    if (Math.abs(value) < 0.01) return '<span class="text-success">-</span>'
    return `<span class="text-warning">${fmtNumber(value)}</span>`
}

function peakHtml(value) {
    if (value === null || value === undefined) return '-'
    if (value <= 0) return '<span class="performance-placeholder">-</span>'
    return `<span class="text-success fw-bold">${fmtNumber(value)}</span>`
}

const peakDrawdownColumns = [
    { title: 'Trade #', data: 'trade_number', className: 'text-center' },
    { title: 'Type', data: 'type', className: 'text-center', render: { display: (d, t, r) => typeBadge(r.type), sort: (d, t, r) => r._sort_date ?? '' } },
    { title: 'Date and time', data: 'date_time', className: 'text-nowrap', render: { display: (d, t, r) => r.date_time ?? '-', sort: (d, t, r) => r._sort_date ?? '' } },
    { title: 'Signal', data: 'signal', render: { display: (d, t, r) => signalWithExchange(r), sort: (d, t, r) => r._sort_signal ?? '' } },
    { title: 'Price', data: 'price', className: 'text-end', render: { display: (d, t, r) => priceHtml(r.price), sort: (d, t, r) => r._sort_price ?? '' } },
    { title: 'Position Size', data: 'position_size', className: 'text-end' },
    { title: 'Net P&L', data: 'net_pnl_usdt', className: 'text-end', render: { display: (d, t, r) => profitHtml(r.net_pnl_usdt, true) } },
    { title: 'Cumulative Drawdown', data: 'cumulative_drawdown_usdt', className: 'text-end', render: { display: (d, t, r) => drawdownHtml(r.cumulative_drawdown_usdt) } },
    { title: 'Profit at New Peak', data: 'profit_at_new_peak_usdt', className: 'text-end', render: { display: (d, t, r) => peakHtml(r.profit_at_new_peak_usdt) } },
    { title: 'Cumulative P&L', data: 'cumulative_pnl_usdt', className: 'text-end', render: { display: (d, t, r) => profitHtml(r.cumulative_pnl_usdt) } },
]

const monthlyColumns = [
    { title: 'Month', data: 'month', render: { display: (d, t, r) => r.month ?? '', sort: (d, t, r) => r.month_sort ?? '' } },
    { title: 'Trades', data: 'trades', className: 'text-end', render: { display: (d, t, r) => tradesHtml(r.trades) } },
    { title: 'Wins', data: 'wins', className: 'text-end', render: { display: (d, t, r) => zeroHtml(r.wins) } },
    { title: 'Losses', data: 'losses', className: 'text-end', render: { display: (d, t, r) => zeroHtml(r.losses) } },
    { title: 'Win Rate', data: 'win_rate', className: 'text-end', render: { display: (d, t, r) => winRateHtml(r.win_rate) } },
    { title: 'Profit', data: 'profit', className: 'text-end', render: { display: (d, t, r) => profitHtml(r.profit, true) } },
    { title: 'Cumulative Drawdown', data: 'cumulative_drawdown', className: 'text-end', render: { display: (d, t, r) => drawdownHtml(r.cumulative_drawdown) } },
    { title: 'Profit at New Peak', data: 'profit_at_new_peak', className: 'text-end', render: { display: (d, t, r) => peakHtml(r.profit_at_new_peak) } },
    { title: 'Cumulative P&L', data: 'cumulative_pnl', className: 'text-end', render: { display: (d, t, r) => profitHtml(r.cumulative_pnl) } },
]

const yearlyColumns = [
    { title: 'Year', data: 'year', className: 'text-end' },
    { title: 'Trades', data: 'trades', className: 'text-end', render: { display: (d, t, r) => tradesHtml(r.trades) } },
    { title: 'Wins', data: 'wins', className: 'text-end', render: { display: (d, t, r) => zeroHtml(r.wins) } },
    { title: 'Losses', data: 'losses', className: 'text-end', render: { display: (d, t, r) => zeroHtml(r.losses) } },
    { title: 'Win Rate', data: 'win_rate', className: 'text-end', render: { display: (d, t, r) => winRateHtml(r.win_rate) } },
    { title: 'Profit', data: 'profit', className: 'text-end', render: { display: (d, t, r) => profitHtml(r.profit, true) } },
    { title: 'Cumulative Drawdown', data: 'cumulative_drawdown', className: 'text-end', render: { display: (d, t, r) => drawdownHtml(r.cumulative_drawdown) } },
    { title: 'Profit at New Peak', data: 'profit_at_new_peak', className: 'text-end', render: { display: (d, t, r) => peakHtml(r.profit_at_new_peak) } },
    { title: 'Cumulative P&L', data: 'cumulative_pnl', className: 'text-end', render: { display: (d, t, r) => profitHtml(r.cumulative_pnl) } },
]

function withHasTradesColumn(columns) {
    return [...columns, { title: 'has_trades', data: 'has_trades', name: 'has_trades', visible: false, searchable: true, orderable: false }]
}

function unmergeRows(container) {
    const tbody = container.querySelector('tbody')
    if (!tbody) return
    for (const tr of tbody.querySelectorAll('tr')) {
        tr.classList.remove('pair-first', 'pair-second')
        for (const cell of tr.cells) cell.removeAttribute('rowspan')
        const stash = MERGE_STASH.get(tr)
        if (!stash || stash.length === 0) continue
        const cells = [...tr.cells, ...stash.map(s => s.cell)]
        cells.sort((a, b) => a._DT_CellIndex.column - b._DT_CellIndex.column)
        cells.forEach(cell => tr.appendChild(cell))
        MERGE_STASH.delete(tr)
    }
}

function mergeRows(container, api) {
    const tbody = container.querySelector('tbody')
    if (!tbody) return
    const trs = tbody.querySelectorAll('tr')
    for (let i = 0; i < trs.length; i++) {
        const first = trs[i]
        const second = trs[i + 1]
        const firstData = api.row(first).data()
        const secondData = second ? api.row(second).data() : null
        if (!firstData || !secondData) continue
        const tradeNumber = firstData.trade_number
        if (tradeNumber === undefined || tradeNumber === null || tradeNumber === '') continue
        if (String(tradeNumber) !== String(secondData.trade_number)) continue

        first.classList.add('pair-first')
        second.classList.add('pair-second')
        const secondCells = Array.from(second.cells)
        for (const index of MERGED_COLUMNS) {
            first.cells[index].setAttribute('rowspan', '2')
            const cell = secondCells[index]
            if (!cell) continue
            const stash = MERGE_STASH.get(second) || []
            stash.push({ index, cell })
            MERGE_STASH.set(second, stash)
            cell.remove()
        }
        i++
    }
}

// Exclusive end indexes of each consecutive trade_number run (Entry/Exit pairs).
function groupEnds(data) {
    const ends = []
    for (let i = 0; i < data.length - 1; i++) {
        if (String(data[i].trade_number ?? '') !== String(data[i + 1].trade_number ?? '')) {
            ends.push(i + 1)
        }
    }
    ends.push(data.length)
    return ends
}

// First `count` rows, extended to a whole pair group when `pairAware` is set so
// a Load-more click never splits an Entry/Exit pair.
function sliceForLoad(data, count, pairAware) {
    let end = Math.min(count, data.length)
    if (pairAware && end < data.length) {
        const boundary = groupEnds(data).find(e => e >= end)
        if (boundary !== undefined) end = boundary
    }
    return data.slice(0, end)
}

// Injects a "Load more" button below the table (after its scroll wrapper, so it
// never scrolls horizontally with a wide table) and grows the rendered slice.
function attachLoadMore(containerId, table, fullData, { pairAware = false } = {}) {
    const tableEl = document.getElementById(containerId)
    const wrapper = tableEl && tableEl.closest('.performance-table-scroll')
    if (!wrapper) return
    if (fullData.length <= LOAD_MORE_ROWS) return

    let loaded = LOAD_MORE_ROWS
    const label = tableEl.getAttribute('data-load-more-label') || 'Load more'
    const button = document.createElement('button')
    button.type = 'button'
    button.className = 'btn btn-outline-purple btn-sm d-block mx-auto mt-3 mb-3 performance-load-more'
    button.textContent = label
    button.addEventListener('click', () => {
        loaded = Math.min(loaded + LOAD_MORE_ROWS, fullData.length)
        button.disabled = true
        button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>' + label
        requestAnimationFrame(() => {
            table.clear().rows.add(sliceForLoad(fullData, loaded, pairAware)).draw()
            if (loaded >= fullData.length) {
                button.remove()
                return
            }
            button.disabled = false
            button.textContent = label
        })
    })
    wrapper.appendChild(button)
}

function initTable(containerId, data, columns, order, options = {}) {
    const container = document.getElementById(containerId)
    if (!container) return null

    let table = null
    table = new DataTable(container, {
        data,
        columns,
        order,
        paging: false,
        searching: false,
        info: false,
        lengthChange: false,
        layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
        fnPreDrawCallback: () => unmergeRows(container),
        fnDrawCallback: () => {
            if (table) mergeRows(container, table)
        },
        ...options,
    })

    // The first draw happens inside the constructor, before `table` is set,
    // so merge the rowspans here once the table exists.
    if (options.rowspanPairs) {
        mergeRows(container, table)
    }

    return table
}

function wireNoTradesToggle(containerId, table, checkboxId) {
    const checkbox = document.getElementById(checkboxId)
    if (!checkbox) return
    const apply = () => {
        table.column('has_trades:name').search(checkbox.checked ? 'true' : '', true, false).draw()
    }
    checkbox.addEventListener('change', apply)
    apply()
}

const PerformanceTables = {
    initPeakDrawdown(containerId, data) {
        // The blade emits each trade pair as Exit then Entry (_pair_order 0, 1).
        // Re-sort so Entry sits above Exit, newest trade first. All sortable
        // columns in a pair share identical sort keys, so DataTables' stable
        // sort keeps every Entry above its Exit regardless of the column used.
        const reordered = (data || []).sort((a, b) => {
            const ta = parseInt(a.trade_number, 10) || 0
            const tb = parseInt(b.trade_number, 10) || 0
            if (ta !== tb) return tb - ta
            return (b._pair_order ?? 0) - (a._pair_order ?? 0)
        })
        const table = initTable(containerId, sliceForLoad(reordered, LOAD_MORE_ROWS, true), peakDrawdownColumns, [[0, 'desc']], {
            rowspanPairs: true,
        })
        attachLoadMore(containerId, table, reordered, { pairAware: true })
        this._instances = this._instances || {}
        this._instances[containerId] = table
        return table
    },

    initMonthly(containerId, data) {
        const rows = data || []
        const table = initTable(containerId, sliceForLoad(rows, LOAD_MORE_ROWS, false), withHasTradesColumn(monthlyColumns), [])
        wireNoTradesToggle(containerId, table, containerId.replace('monthlyTable', 'hideNoTradesMonthly'))
        attachLoadMore(containerId, table, rows, { pairAware: false })
        this._instances = this._instances || {}
        this._instances[containerId] = table
        return table
    },

    initYearly(containerId, data) {
        const rows = data || []
        const table = initTable(containerId, sliceForLoad(rows, LOAD_MORE_ROWS, false), withHasTradesColumn(yearlyColumns), [])
        wireNoTradesToggle(containerId, table, containerId.replace('yearlyTable', 'hideNoTradesYearly'))
        attachLoadMore(containerId, table, rows, { pairAware: false })
        this._instances = this._instances || {}
        this._instances[containerId] = table
        return table
    },

    initMarketplacePositions(containerId) {
        this._instances = this._instances || {}

        if (this._instances[containerId]) {
            return this._instances[containerId]
        }

        const tableElement = document.getElementById(containerId)

        if (!tableElement) {
            return null
        }

        const loadMoreButton = document.getElementById('marketplacePositionsLoadMore')
        const defaultChunkSize = 10
        const requestedChunkSize = Number.parseInt(
            loadMoreButton?.dataset.chunkSize || String(defaultChunkSize),
            10
        )
        const chunkSize = Number.isFinite(requestedChunkSize) && requestedChunkSize > 0
            ? requestedChunkSize
            : defaultChunkSize

        const table = new DataTable(tableElement, {
            order: [[0, 'desc']],
            pageLength: chunkSize,

            /*
             * Keep DataTables internal paging so Load More can progressively
             * reveal rows, but remove the standard DataTables chrome.
             */
            paging: true,
            searching: false,
            info: false,
            lengthChange: false,
            autoWidth: false,
            orderMulti: true,
            layout: {
                topStart: null,
                topEnd: null,
                bottomStart: null,
                bottomEnd: null,
            },
        })

        const syncLoadMore = function () {
            if (!loadMoreButton) {
                return
            }

            const totalRows = table.rows().count()
            const visibleRows = Math.min(table.page.len(), totalRows)
            const remainingRows = Math.max(0, totalRows - visibleRows)

            loadMoreButton.hidden = remainingRows === 0
            loadMoreButton.disabled = remainingRows === 0
            loadMoreButton.setAttribute(
                'aria-label',
                remainingRows > 0
                    ? `Load ${Math.min(chunkSize, remainingRows)} more positions`
                    : 'All positions loaded'
            )
        }

        if (loadMoreButton) {
            loadMoreButton.addEventListener('click', function () {
                const totalRows = table.rows().count()
                const currentLength = Math.max(0, table.page.len())
                const nextLength = Math.min(
                    totalRows,
                    currentLength + chunkSize
                )

                table.page.len(nextLength).draw(false)
                table.page('first').draw('page')
                table.columns.adjust()

                syncLoadMore()
            })
        }

        table.on('draw', syncLoadMore)

        this._instances[containerId] = table

        syncLoadMore()

        return table
    },
    redraw(containerId) {
        if (this._instances && this._instances[containerId]) {
            this._instances[containerId].draw(false)
        }
    },

    redrawAll() {
        if (this._instances) {
            Object.values(this._instances).forEach(t => t.draw(false))
        }
    },

    destroy(containerId) {
        if (this._instances && this._instances[containerId]) {
            this._instances[containerId].destroy()
            delete this._instances[containerId]
        }
    },
}

function initFromDataAttributes(root = document) {
    root.querySelectorAll('.performance-datatable').forEach(el => {
        // Initialize scoped bot tables only when their exchange is selected.
        if (el.closest('.bot-exchange-scope[hidden]')) return
        if (el.dataset.datatableInited) return
        el.dataset.datatableInited = '1'
        const type = el.getAttribute('data-table-type')
        if (!type) return
        let data
        try {
            data = JSON.parse(el.getAttribute('data-table-data') || '[]')
        } catch (e) {
            return
        }

        switch (type) {
            case 'peak-drawdown':
                PerformanceTables.initPeakDrawdown(el.id, data)
                break
            case 'monthly':
                PerformanceTables.initMonthly(el.id, data)
                break
            case 'yearly':
                PerformanceTables.initYearly(el.id, data)
                break
        }
    })
}

PerformanceTables.initFromDataAttributes = initFromDataAttributes
window.PerformanceTables = PerformanceTables

function initFromDataAttributesSafe() {
    try {
        initFromDataAttributes()
        PerformanceTables.redrawAll()
    } catch (e) {
        console.warn('PerformanceTables init error:', e)
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        const tabTrigger = document.querySelector('#performance-tab')
        if (tabTrigger) {
            tabTrigger.addEventListener('shown.bs.tab', () => {
                setTimeout(initFromDataAttributesSafe, 50)
            })
            if (tabTrigger.classList.contains('active')) {
                initFromDataAttributesSafe()
            }
        }
    })
} else {
    const tabTrigger = document.querySelector('#performance-tab')
    if (tabTrigger && tabTrigger.classList.contains('active')) {
        initFromDataAttributesSafe()
    }
}

export default PerformanceTables

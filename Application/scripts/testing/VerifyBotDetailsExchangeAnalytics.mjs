// Browser-free regression for the live, root-level Bot Details Vite source.
// Run: node scripts/testing/VerifyBotDetailsExchangeAnalytics.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../../assets/extra/js/bot-show.js', import.meta.url), 'utf8');
const start = source.indexOf('function initBotExchangeScopes() {');
const end = source.indexOf('// One coordinated navigation owner', start);
assert.ok(start > 0 && end > start, 'Exchange-scope controller must exist in the Vite-imported source');
assert.match(source, /initBotExchangeScopes\(\);/, 'Scope initializer must run on document ready');
const controller = source.slice(start, end);

const fixtures = {
    overall: {
        label: 'All recorded executions', labels: ['First', 'Second'],
        closed: [2, -1], cumulative: [2, 1],
        current_margin: null, current_leverage: null,
        entries: [ { display_time: '19 Oct 2026', label: 'Close', exchange: 'Binance · Target #9', pnl: 2 } ],
        comparison: { labels: ['First', 'Second'], series: [
            { label: 'Binance · Target #9', closed: [2, null], cumulative: [2, 2] },
            { label: 'Bitget · Target #10', closed: [null, -1], cumulative: [0, -1] },
        ] },
    },
    'target-9': {
        label: 'Binance · Target #9 · Main · TESTNET', labels: ['First'],
        closed: [2], cumulative: [2], current_margin: 100, current_leverage: 5,
        entries: [ { display_time: '19 Oct 2026', label: 'Close', exchange: 'Binance · Target #9', pnl: 2 } ],
    },
    'target-10': {
        label: 'Bitget · Target #10 · DEMO', labels: [],
        closed: [], cumulative: [], current_margin: 150, current_leverage: 3,
        entries: [],
    },
};

function element() {
    return {
        hidden: false, textContent: '', children: [], handlers: {}, attrs: {},
        className: '',
        getAttribute(n) { return this.attrs[n] ?? null; },
        setAttribute(n,v) { this.attrs[n] = v; },
        addEventListener(n,callback) { assert.equal(this.handlers[n], undefined, 'Only one scope handler per event'); this.handlers[n] = callback; },
        append(...children) { this.children.push(...children); },
        appendChild(child) { this.children.push(child); },
        replaceChildren(...children) { this.children = children; },
        querySelector(selector) { return selector === '[data-bot-current-amount]' ? this.amount : null; },
    };
}

const breakdown = element();
const charts = element();
const payload = element();
payload.attrs['data-scopes'] = JSON.stringify(fixtures);
const heading = element();
const tbody = element();
const breakdownPanels = ['overall', 'target-9', 'target-10'].map(key => {
    const panel = element(); panel.attrs['data-bot-breakdown-scope'] = key; return panel;
});
const shellClosed = element();
const shellCumulative = element();
const emptyClosed = element();
const emptyCumulative = element();
const statusClosed = element();
const statusCumulative = element();
const canvasClosed = element();
canvasClosed.id = 'botClosedPnlChart';
canvasClosed.closest = () => shellClosed;
const canvasCumulative = element();
canvasCumulative.id = 'botCumulativePnlChart';
canvasCumulative.closest = () => shellCumulative;
const legacy = [element(), element()];
const configs = ['margin','leverage'].map(type => {
    const el = element(); el.attrs['data-bot-target-config'] = type; el.amount = element(); return el;
});
const tab = element();
const breakdownParent = element();
const selectors = {
    '#botBreakdownExchangeSelect':breakdown,
    '#botChartsExchangeSelect':charts,
    '#botExchangeChartPayload':payload,
    '#botChartExchangeContext':heading,
    '#bot-performance-breakdown-tab':breakdownParent,
};
const single = {
    '[data-bot-closed-pnl-entries] tbody':tbody,
    '[data-bot-scoped-chart="closed"]':canvasClosed,
    '[data-bot-scoped-chart="cumulative"]':canvasCumulative,
    '[data-bot-chart-empty="closed"]':emptyClosed,
    '[data-bot-chart-empty="cumulative"]':emptyCumulative,
    '[data-bot-chart-status="closed"]':statusClosed,
    '[data-bot-chart-status="cumulative"]':statusCumulative,
};
const document = {
    getElementById(id) { return selectors['#' + id] || null; },
    querySelector(q) { return single[q] || null; },
    querySelectorAll(q) {
        if(q === '[data-bot-breakdown-scope]') return breakdownPanels;
        if(q === '[data-bot-legacy-history]') return legacy;
        if(q === '[data-bot-target-config]') return configs;
        if(q === '.bot-breakdown-nav [data-bs-toggle="tab"]') return [tab];
        return [];
    },
    createElement() { return element(); },
};
const instances = {};
let redraws = 0;
let resizes = 0;
const window = {
    pslBotExchangeScopesReady: false,
    requestAnimationFrame(callback) { callback(); },
    PerformanceTables: {
        initFromDataAttributes() { redraws++; },
        redrawAll() { redraws++; },
    },
};
const vmContext = {
    document, window, JSON, Number, String, Array, Object, console,
    botHistoryCharts: instances,
    buildZeroSegmentedDatasets(values,label) { return [{label,data:values}]; },
    initHistoryChart(id) {
        const chart = {data:{datasets:[]}, options:{plugins:{legend:{},tooltip:{callbacks:{}}},scales:{x:{ticks:{}}}},
            updates:0, update() {this.updates++;} };
        instances[id] = chart;
        return chart;
    },
    resizeBotHistoryCharts() { resizes++; },
};
runInNewContext(controller + '\ninitBotExchangeScopes();', vmContext);
assert.equal(window.pslBotExchangeScopesReady,true);
assert.equal(breakdown.value, 'overall');
assert.equal(charts.value, 'overall');
assert.equal(instances.botClosedPnlChart.data.datasets.length, 2, 'Overall must distinguish independent target series');
assert.equal(instances.botCumulativePnlChart.data.datasets.length, 2);
assert.equal(instances.botClosedPnlChart.options.plugins.legend.display, true);
assert.equal(tbody.children[0].children[0].textContent,'19 Oct 2026');

charts.value = 'target-9';
charts.handlers.change();
assert.equal(breakdown.value, 'target-9', 'Charts and breakdown selectors must stay synchronized');
assert.equal(heading.textContent, fixtures['target-9'].label);
assert.deepEqual(breakdownPanels.map(p=>p.hidden), [true, false, true]);
assert.equal(instances.botClosedPnlChart.data.datasets.length, 1);
assert.equal(instances.botClosedPnlChart.options.plugins.legend.display, false);
assert.equal(configs[0].amount.textContent, '100 USDT');
assert.equal(configs[1].amount.textContent, '5×');
assert.equal(legacy[0].hidden, true);

breakdown.value = 'target-10';
breakdown.handlers.change();
assert.equal(charts.value, 'target-10');
assert.equal(emptyClosed.hidden, false, 'An exchange with zero closes must show an empty state');
assert.equal(emptyCumulative.hidden, false);
assert.equal(shellClosed.hidden, true);
assert.equal(tbody.children.length, 0, 'Never show another exchange’s trade history');
assert.equal(configs[0].amount.textContent, '150 USDT');
assert.ok(resizes >= 3);

breakdown.value = 'overall';
breakdown.handlers.change();
assert.equal(instances.botClosedPnlChart.data.datasets.length, 2);
assert.equal(legacy[0].hidden, false);
assert.equal(configs[0].hidden, true);
const events = breakdown.handlers.change;
runInNewContext(controller + '\ninitBotExchangeScopes();', vmContext);
assert.equal(breakdown.handlers.change, events, 'Repeated init must not double-bind controls');
assert.ok(redraws > 0);
console.log('PASS: synchronized scopes, isolated tables, named Overall series, empty states, margin/leverage scope and duplicate guard');

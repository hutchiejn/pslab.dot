// Browser-free UI contract: tabs switch independently of Chart.js and bind only once.
// Usage: node scripts/testing/VerifyBotDetailsExchangeSelector.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../public/assets/extra/js/bot-details-overview.js', import.meta.url), 'utf8');

function exercise(chartAvailable) {
    const listeners = new Map();
    const tabs = ['overall', 'target-9', 'target-10'].map((key) => ({
        dataset: { overviewTab: key },
        attrs: {},
        handlers: {},
        classList: { toggle() {} },
        setAttribute(name, value) { this.attrs[name] = value; },
        addEventListener(name, cb) {
            assert.equal(this.handlers[name], undefined, 'No duplicate tab event handlers');
            this.handlers[name] = cb;
        },
        focus() {},
    }));
    const panels = ['overall', 'target-9', 'target-10'].map((key) => ({
        dataset: { overviewPanel: key },
        hidden: key !== 'overall',
        message: { hidden: true, textContent: '' },
        canvas: { getContext() { return {}; } },
        querySelector(selector) {
            return selector === 'canvas[data-overview-chart]' ? this.canvas
                : selector === '[data-overview-chart-status]' ? this.message : null;
        },
    }));
    let rendered = 0;
    class FakeChart {
        constructor() { rendered++; }
        resize() {}
    }
    const root = {
        dataset: {},
        querySelectorAll(query) {
            if (query === '[data-overview-tab]') return tabs;
            if (query === '[data-overview-panel]') return panels;
            return [];
        },
        querySelector(query) {
            if (query !== '[data-bot-overview-series]') return null;
            return { textContent: JSON.stringify({
                overall: [{ label: 'One', value: 1 }],
                'target-9': [{ label: 'Two', value: 2 }],
                'target-10': [{ label: 'Three', value: 3 }],
            }) };
        },
    };
    const document = {
        readyState: 'complete',
        querySelector(selector) { return selector === '[data-bot-target-overview]' ? root : null; },
        getElementById() { return null; },
        querySelectorAll() { return []; },
    };
    const window = { Chart: chartAvailable ? FakeChart : undefined, location: { hash: '' } };
    runInNewContext(source, { document, window, Map, JSON, Number, String, Array });
    assert.equal(tabs[0].attrs['aria-selected'], 'true');
    tabs[1].handlers.click();
    assert.equal(panels[0].hidden, true);
    assert.equal(panels[1].hidden, false);
    assert.equal(tabs[1].attrs['aria-selected'], 'true');
    tabs[2].handlers.click();
    assert.equal(panels[2].hidden, false);
    assert.equal(panels[1].hidden, true);
    assert.equal(rendered, chartAvailable ? 3 : 0);
    assert.equal(root.dataset.overviewInitialized, 'true');
    // Duplicate module execution should not bind twice or create new charts.
    runInNewContext(source, { document, window, Map, JSON, Number, String, Array });
    assert.equal(rendered, chartAvailable ? 3 : 0);
    if (!chartAvailable) assert.match(panels[2].message.textContent, /Chart library unavailable/);
}

exercise(true);
exercise(false);
console.log('PASS: Bot Details overview tabs, independent charts, Chart.js fallback and duplicate-init guard');

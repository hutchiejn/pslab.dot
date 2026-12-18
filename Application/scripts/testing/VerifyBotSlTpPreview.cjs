'use strict';
// Read-only browser-script smoke verification. No database, network, scheduler or exchange calls.
// Usage: node scripts/testing/VerifyBotSlTpPreview.cjs
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');

const blade = fs.readFileSync(path.join(__dirname, '../../resources/views/user/bots/show.blade.php'), 'utf8');
const startMarker = "        (function () {\n            var form = document.getElementById('botSlTpForm');";
const endMarker = '            updateEstimates();\n        })();';
const start = blade.indexOf(startMarker);
const end = start < 0 ? -1 : blade.indexOf(endMarker, start);
assert.ok(start >= 0 && end > start, 'Unable to locate SL/TP form preview script');
const js = blade.slice(start, end + endMarker.length);
new vm.Script(js, { filename: 'bot-show SL/TP preview' });

for (const phrase of ['Reference Entry Price', 'Reference Position Side', 'slTpEstimateEntry', 'slTpEstimateSide']) {
    assert.ok(!blade.includes(phrase), `Legacy reference input still present: ${phrase}`);
}
for (const phrase of ['data-sltp-position', 'data-entry="{{ (float) $slTpPosition->price_entry }}"',
  'data-contracts="{{ (float) $slTpPosition->contracts }}"', 'KuCoin Futures']) {
    assert.ok(blade.includes(phrase), `Per-exchange preview markup missing: ${phrase}`);
}

function makeInput(value) { return { value: String(value), placeholder: '', addEventListener() {} }; }
function makeText() { return { textContent: '', classList: { toggle() {} } }; }
function scenario(positions, type, value) {
    const inputs = {
        'stop_loss_type': makeInput(''), 'stop_loss_value': makeInput(''),
        'take_profit_type': makeInput(type), 'take_profit_value': makeInput(value),
    };
    const outputs = Object.fromEntries(['stop-price', 'stop-pnl', 'take-profit-price', 'take-profit-pnl']
        .map(name => [name, makeText()]));
    const valueLabels = { stop_loss: makeText(), take_profit: makeText() };
    const rows = positions.map(item => {
        const cells = Object.fromEntries(['stop-price', 'stop-pnl', 'take-profit-price', 'take-profit-pnl']
            .map(name => [name, makeText()]));
        return { dataset: item, cells,
            querySelector(selector) {
                return cells[selector.replace('[data-sltp-cell="', '').replace('"]', '')] || null;
            } };
    });
    const form = {
        querySelector(selector) {
            const nameMatch = selector.match(/^\[name="([^"]+)"\]$/);
            if (nameMatch) return inputs[nameMatch[1]] || null;
            const outputMatch = selector.match(/^\[data-sltp-output="([^"]+)"\]$/);
            if (outputMatch) return outputs[outputMatch[1]] || null;
            const labelMatch = selector.match(/^\[data-sltp-value-label="([^"]+)"\]$/);
            if (labelMatch) return valueLabels[labelMatch[1]] || null;
            return null;
        },
        querySelectorAll(selector) {
            if (selector === '[data-sltp-position]') return rows;
            if (selector.includes('[name="stop_loss_type"]')) return Object.values(inputs);
            return [];
        }
    };
    const document = { getElementById: id => id === 'botSlTpForm' ? form : null };
    vm.runInNewContext(js, { document, window: {}, Number, Array });
    return { rows, outputs, valueLabels };
}

// Future bot: absolute target is visible without a manually supplied entry price.
{
    const s = scenario([], 'target_price', '2450');
    assert.match(s.outputs['take-profit-price'].textContent, /^2,?450 USDT$/);
    assert.match(s.outputs['take-profit-pnl'].textContent, /after a position opens/);
    assert.equal(s.valueLabels.take_profit.textContent, 'Target exit price (USDT)');
}
// Multi-exchange: each exchange's distinct entry and quantity produce distinct projections.
{
    const values = [
        ['Binance',2393.27,0.5], ['Bybit',2394.10,0.6],
        ['Bitget',2392.80,0.7], ['OKX',2395.00,0.8], ['KuCoin',2391.50,0.9],
    ];
    const s = scenario(values.map(([exchange,entry,contracts]) => ({ exchange, entry, contracts, side:'long' })), 'target_price', '2450');
    assert.equal(s.rows.length, 5);
    assert.equal(s.outputs['take-profit-pnl'].textContent, 'See per-exchange estimates below');
    assert.equal(s.rows[0].cells['take-profit-price'].textContent, '2,450 USDT');
    assert.equal(s.rows[4].cells['take-profit-price'].textContent, '2,450 USDT');
    assert.notEqual(s.rows[0].cells['take-profit-pnl'].textContent, s.rows[4].cells['take-profit-pnl'].textContent);
}
// Short position cannot use a TP target above its entry.
{
    const s = scenario([{entry:2395,contracts:1,side:'short'}], 'target_price', '2450');
    assert.match(s.rows[0].cells['take-profit-pnl'].textContent, /Invalid target/);
}
// A position-specific scheduled override must not imply that bot-level settings apply.
{
    const s = scenario([{entry:2395, contracts:1, side:'long', inheritsSltp:'0'}], 'target_price', '2450');
    assert.equal(s.rows[0].cells['take-profit-price'].textContent, 'Position-specific protection');
    assert.match(s.rows[0].cells['take-profit-pnl'].textContent, /do not override/);
}
// Missing exchange attribution on a multi-target bot cannot be labeled as a reliable preview.
{
    const s = scenario([{entry:2395, contracts:1, side:'long', attributed:'0'}], 'target_price', '2450');
    assert.match(s.rows[0].cells['take-profit-pnl'].textContent, /Exchange mapping unavailable/);
}
// Future percentage preview does not fabricate an entry estimate.
{
    const s = scenario([], 'percentage', '5');
    assert.match(s.outputs['take-profit-price'].textContent, /after a position opens/);
}
console.log('PASS: SL/TP preview script syntax, no manual reference inputs, five exchange rows, target price without open position, directional safety, position-specific protection, unattributed positions and percentage fallback');

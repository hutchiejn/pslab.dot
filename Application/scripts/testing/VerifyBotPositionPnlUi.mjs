import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

const root = process.cwd();
const source = fs.readFileSync(path.resolve(root, '../assets/extra/js/bot-position-pnl.js'), 'utf8');
const added = new Set();
const output = () => ({ classList: { add: x => added.add(x), remove: x => added.delete(x) }, textContent: '' });
function createRow(id, open = true) {
    const pnl = open ? output() : null;
    const meta = open ? { nodes: [], replaceChildren() { this.nodes = []; }, appendChild(n) { this.nodes.push(n); } } : null;
    return { id, pnl, meta,
        getAttribute(name) { return name === 'data-bot-position-id' ? String(id) : null; },
        querySelector(name) { return name === '[data-bot-position-pnl]' ? pnl : name === '[data-bot-position-pnl-meta]' ? meta : null; }
    };
}
const rows = [createRow(103), createRow(104), createRow(105), createRow(106), createRow(99, false)];
const pane = { classList: { contains: () => true } };
const table = {
    closest: () => pane,
    isConnected: true,
    dataset: {},
    getAttribute: () => '/user/bots/11/snapshot',
    querySelectorAll: () => rows,
};
const listeners = {};
let interval;
let requests = 0;
const context = {
    document: {
        readyState: 'complete', hidden: false,
        querySelector: () => table,
        createElement: () => ({ textContent: '' }),
        addEventListener: (name, cb) => { listeners[name] = cb; },
    },
    window: { setInterval: (cb, ms) => { assert.equal(ms, 30000); interval = cb; } },
    fetch: async (url, options) => {
        requests++;
        assert.equal(url, '/user/bots/11/snapshot');
        assert.equal(options.credentials, 'same-origin');
        assert.equal(options.method, 'GET');
        return { ok: true, json: async () => ({ success: true, data: { positions_pnl: {
            103: { status: 'live', pnl: -0.1162, message: 'Exchange-reported unrealized P&L', calculated_at: '2026-10-20T09:00:00Z' },
            104: { status: 'live', pnl: 0.1234, message: 'Exchange-reported unrealized P&L', calculated_at: '2026-10-20T09:00:00Z' },
            105: { status: 'unavailable', pnl: null, message: 'Exchange temporarily unavailable' },
            106: { status: 'estimated', pnl: 0.01, message: 'Estimated using exchange price', calculated_at: '2026-10-20T09:00:00Z' },
        } } }) };
    },
};
vm.runInNewContext(source, context);
assert.equal(typeof interval, 'function');
interval();
await new Promise(resolve => setTimeout(resolve, 0));
assert.match(rows[0].pnl.textContent, /-0[.,]1162/);
assert.match(rows[1].pnl.textContent, /\+0[.,]1234/);
assert.equal(rows[2].pnl.textContent, '—');
assert.equal(rows[2].meta.nodes[0].textContent, 'Exchange temporarily unavailable');
assert.match(rows[3].pnl.textContent, /\+0[.,]01/);
assert.equal(rows[4].pnl, null);
assert.equal(requests, 1);
context.document.hidden = true;
interval();
await new Promise(resolve => setTimeout(resolve, 0));
assert.equal(requests, 1);
console.log('PASS: all four positions refresh independently; unavailable is not zero; closed rows untouched; background polling paused');

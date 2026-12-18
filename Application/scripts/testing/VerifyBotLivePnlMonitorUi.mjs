import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

const source = fs.readFileSync(path.resolve(process.cwd(), '../assets/extra/js/bot-position-pnl.js'), 'utf8');
const el = () => ({ textContent: '', classList: { add() {}, remove() {} } });
const fields = Object.fromEntries([
    'status','total','completeness','roi','roi-note','open','coverage','refreshed'
].map(name => [name, el()]));
const targets = ['18', '19', '20', '21', '22', '23', '24'].map(id => {
    const own = Object.fromEntries(['pnl','message','roi','position'].map(k => [k, el()]));
    return {
        id, own,
        getAttribute: () => id,
        querySelector: selector => own[selector.replace('[data-bot-monitor-target-', '').replace(']', '')] ?? null,
    };
});
const scope = { value: 'overall', handler: null, addEventListener(_name, callback) { this.handler = callback; } };
const monitor = {
    querySelector: sel => sel === '[data-bot-monitor-scope]' ? scope : sel === '[data-bot-monitor-initial]' ? { textContent: JSON.stringify(data()) } : fields[sel.replace('[data-bot-monitor-', '').replace(']', '')] ?? null,
    querySelectorAll: () => targets,
};
const pos = {
    id: '103', output: el(), meta: { replaceChildren() {}, appendChild() {} },
    getAttribute: () => '103',
    querySelector: sel => sel === '[data-bot-position-pnl]' ? pos.output : sel === '[data-bot-position-pnl-meta]' ? pos.meta : null,
};
const table = {
    dataset: {}, isConnected: true,
    closest: () => ({ classList: { contains: () => true } }),
    getAttribute: () => '/snapshot',
    querySelectorAll: () => [pos],
};
let interval; let requests = 0; let fail = false; let partial = false;
const data = () => ({
    total_open: 7, available_count: partial ? 6 : 7, complete: !partial,
    combined_pnl: partial ? null : 0.35, combined_roi: partial ? null : 0.5,
    label: partial ? 'Partial P&L' : 'All positions verified',
    description: partial ? '6 of 7 positions available; total withheld' : 'All open positions have P&L data',
    roi_description: 'Based on verified current exchange margin',
    checked_at: '2026-10-20T09:00:00Z',
    targets: targets.map((t, i) => ({ id: t.id, position_count: 1, status: partial && i === 1 ? 'unavailable' : 'live', quantity: 0.02, entry: 2380.123456, side: 'long', pnl: partial && i === 1 ? null : 0.05,
        message: partial && i === 1 ? 'Exchange unavailable' : 'Exchange-reported P&L', roi: 0.25 })),
});
const context = {
    document: {
        hidden: false, readyState: 'complete',
        querySelector: sel => sel === '[data-bot-live-pnl-monitor]' ? monitor : table,
        createElement: () => el(),
        addEventListener() {},
    },
    window: { setInterval: (cb, ms) => { assert.equal(ms, 30000); interval = cb; } },
    fetch: async (_url, opts) => {
        requests++; assert.equal(opts.credentials, 'same-origin');
        if (fail) throw new Error('network');
        return { ok: true, json: async () => ({ success: true, data: {
            positions_pnl: { '103': { status: 'live', pnl: 0.05, message: 'Exchange-reported unrealized P&L' } },
            live_pnl_monitor: data(),
        } }) };
    },
};
vm.runInNewContext(source, context);
scope.value = '24';
scope.handler();
assert.match(fields.total.textContent, /\+0[.,]05/);
assert.equal(requests, 0, 'initial exchange selector must use the server-rendered snapshot without network');
scope.value = 'overall';
async function run() { interval(); await new Promise(resolve => setTimeout(resolve, 0)); }
await run();
assert.match(fields.total.textContent, /\+0[.,]35/);
assert.equal(fields.coverage.textContent, '7 / 7');
assert.match(fields.roi.textContent, /\+0\.50%/);
assert.match(targets[0].own.pnl.textContent, /\+0[.,]05/);
assert.match(targets[6].own.position.textContent, /LONG.*0\.02 contracts.*2380\.123456/);
assert.equal(typeof scope.handler, 'function');
scope.value = '19';
scope.handler();
await new Promise(resolve => setTimeout(resolve, 0));
assert.match(fields.total.textContent, /\+0[.,]05/);
assert.equal(fields.open.textContent, '1');
assert.equal(fields.coverage.textContent, '1 / 1');
assert.equal(targets[0].hidden, true);
assert.equal(targets[1].hidden, false);
scope.value = 'overall';
partial = true;
await run();
assert.equal(fields.total.textContent, '—');
assert.equal(fields.coverage.textContent, '6 / 7');
assert.equal(fields.status.textContent, 'Partial P&L');
assert.equal(targets[1].own.pnl.textContent, '—');
fail = true;
await run();
assert.equal(fields.total.textContent, '—');
assert.equal(fields.status.textContent, 'Data unavailable');
assert.equal(targets[0].own.pnl.textContent, '—');
assert.equal(requests, 3, 'filter changes must reproject cached results, not refetch all exchanges');
console.log('PASS: seven dynamic targets, single unified refresh, cached scope changes, safe P&L/ROI totals and failure state');

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const blade = fs.readFileSync(path.join(__dirname, '../../resources/views/user/bots/partials/manual-coin-open-position.blade.php'), 'utf8');
const script = blade.match(/<script>([\s\S]*?)<\/script>/)[1];

function fixture(replies, options = {}) {
    const events = {};
    const output = { textContent: '' };
    const selection = { textContent: '' };
    const buttons = {};
    for (const name of ['submit', 'reconcile', 'cancel', 'stop']) {
        buttons[name] = { disabled: false, hidden: name !== 'submit',
            addEventListener: (event, handler) => { events[name] = handler; } };
    }
    const exchange = { value: options.existing ? '6' : '', disabled: false,
        addEventListener: (event, handler) => { events.exchange = handler; } };
    const selectAll = { checked: false, disabled: false,
        addEventListener: (event, handler) => { events.selectAll = handler; } };
    const rows = [];
    const coins = [];
    for (const account of ['6', '9', '10', '11']) {
        for (const symbol of ['BTCUSDT', 'ETHUSDT', 'SOLUSDT']) {
            const id = String(100 + coins.length);
            const row = { hidden: true, dataset: { accountId: account }, querySelector: () => coin };
            const coin = { value: id, checked: Boolean(options.existing && coins.length === 0), disabled: Boolean(options.existing),
                dataset: { accountId: account, label: symbol + ' / ' + account, stageUrl: '/allocations/' + id + '/trade-intents',
                    requestId: 'stable-request-' + id, executable: options.unauthorized === account ? '0' : '1' },
                closest: () => row, addEventListener: (event, handler) => { coin.change = handler; } };
            rows.push(row);
            coins.push(coin);
        }
    }
    const form = {
        dataset: { intentId: options.existing ? '77' : '', canSubmit: options.gateOff || options.existing ? '0' : '1',
            executeUrl: '/intents/__INTENT__/demo-execute', reconcileUrl: '/intents/__INTENT__/demo-reconcile', cancelUrl: '/intents/__INTENT__' },
        elements: { exchange_account_id: exchange, position_type: { value: 'short', disabled: false },
            _token: { value: 'mock-csrf' }, authorize_demo_post: { checked: true } },
        reportValidity: () => form.elements.authorize_demo_post.checked,
        closest: () => ({ addEventListener: (event, handler) => { events.close = handler; } }),
        addEventListener: (event, handler) => { events.submit = handler; },
        querySelectorAll: selector => selector === '[data-open-coin-row]' ? rows : coins,
        querySelector: selector => selector === '[type="submit"]' ? buttons.submit
            : selector === '[data-open-select-all]' ? selectAll : selector === '[data-open-selection]' ? selection
            : selector === '[data-open-result]' ? output : buttons[selector.match(/data-open-(\w+)/)[1]],
    };
    const calls = [];
    let reloads = 0;
    const context = { form, events, calls };
    vm.runInNewContext(script, { URL, document: { getElementById: () => form },
        location: { href: 'https://pslab.test/user/bots/test', origin: 'https://pslab.test', reload: () => { reloads++; } },
        fetch: async (url, settings) => {
            calls.push({ url, settings, payload: JSON.parse(settings.body) });
            assert.equal(settings.credentials, 'same-origin');
            assert.equal(settings.headers['X-CSRF-TOKEN'], 'mock-csrf');
            let reply = replies.shift();
            if (typeof reply === 'function') reply = reply(context);
            if (reply instanceof Error) throw reply;
            assert.ok(reply, 'Unexpected extra request');
            return { ok: reply.ok !== false, json: async () => reply.body };
        } });
    return { form, coins, rows, buttons, output, selection, calls, reloads: () => reloads,
        scope: value => { exchange.value = value; events.exchange(); },
        all: () => { selectAll.checked = true; events.selectAll(); },
        one: () => { coins.find(c => !c.closest().hidden).checked = true; coins.find(c => !c.closest().hidden).change(); },
        submit: () => events.submit({ preventDefault() {} }), reconcile: () => events.reconcile(),
        cancel: () => events.cancel(), stop: () => events.stop() };
}
const staged = id => ({ body: { intent_id: id } });
const ack = { body: { status: 'send_uncertain', position_accounted: false } };
const settled = { body: { status: 'settled', accounted_quantity: '0.1' } };
const pending = { body: { status: 'pending', accounted_quantity: '0' } };
const batch = (count, first = 77) => Array.from({ length: count }, (_, i) => [staged(first + i), ack, settled]).flat();

(async () => {
    const selection = fixture([]);
    assert.equal(selection.buttons.submit.disabled, true);
    selection.scope('6');
    assert.equal(selection.rows.filter(row => !row.hidden).length, 3);
    selection.all();
    assert.equal(selection.coins.filter(coin => coin.checked).length, 3);
    assert.equal(selection.buttons.submit.disabled, false);
    selection.scope('9');
    assert.equal(selection.coins.filter(coin => coin.checked).length, 0, 'Changing account clears hidden selections');
    selection.scope('all');
    selection.all();
    assert.equal(selection.coins.filter(coin => coin.checked).length, 12);

    const normal = fixture([staged(77), ack, pending, { body: { status: 'partially_filled', accounted_quantity: '0.05' } }, settled]);
    normal.scope('6'); normal.one();
    const first = normal.submit();
    await normal.submit();
    await first;
    assert.equal(normal.calls.length, 3);
    assert.equal(normal.calls[0].payload.action, 'open_short');
    assert.equal(normal.calls[0].payload.idempotency_key, 'stable-request-100');
    assert.equal(normal.calls[1].url, '/intents/77/demo-execute');
    assert.equal(normal.reloads(), 0, 'Acknowledgement is not settlement');
    await normal.submit();
    assert.equal(normal.calls.length, 3, 'No repeat submission');
    await normal.reconcile();
    assert.match(normal.output.textContent, /partially_filled/);
    assert.equal(normal.reloads(), 0);
    await normal.reconcile();
    assert.equal(normal.reloads(), 1);

    for (const [scope, count] of [['6', 3], ['all', 12]]) {
        const bulk = fixture(batch(count));
        bulk.scope(scope); bulk.all();
        await bulk.submit();
        assert.equal(bulk.calls.length, count * 3);
        assert.equal(bulk.reloads(), 1);
        const keys = new Set();
        for (let i = 0; i < count; i++) {
            const triplet = bulk.calls.slice(i * 3, i * 3 + 3);
            assert.match(triplet[0].url, /\/trade-intents$/);
            assert.match(triplet[1].url, /\/demo-execute$/);
            assert.match(triplet[2].url, /\/demo-reconcile$/);
            keys.add(triplet[0].payload.idempotency_key);
        }
        assert.equal(keys.size, count, 'Every allocation has its own stable request identity');
    }

    const paused = fixture([staged(77), ack, pending, settled, ...batch(2, 78)]);
    paused.scope('6'); paused.all();
    await paused.submit();
    assert.equal(paused.calls.length, 3, 'Pending first trade blocks the next coin');
    await paused.reconcile();
    assert.equal(paused.calls.length, 4, 'Read-only reconciliation does not silently start more trades');
    assert.equal(paused.buttons.submit.textContent, 'Continue selected trades');
    await paused.submit();
    assert.equal(paused.calls.length, 10);
    assert.equal(paused.calls.filter(call => call.url === '/intents/77/demo-execute').length, 1);

    const timeout = fixture([staged(77), new Error('Timeout'), settled]);
    timeout.scope('6'); timeout.one();
    await timeout.submit(); await timeout.submit();
    assert.equal(timeout.calls.length, 2);
    assert.equal(timeout.buttons.reconcile.hidden, false);
    await timeout.reconcile();
    assert.equal(timeout.calls[2].url, '/intents/77/demo-reconcile');

    const lostStage = fixture([new Error('Stage response lost')]);
    lostStage.scope('6'); lostStage.all();
    await lostStage.submit(); await lostStage.submit();
    assert.equal(lostStage.calls.length, 1);
    assert.match(lostStage.output.textContent, /Reload to recover/);

    const resumed = fixture([settled], { existing: true, gateOff: true });
    await resumed.submit(); await resumed.reconcile();
    assert.equal(resumed.calls.length, 1);
    assert.equal(resumed.calls[0].url, '/intents/77/demo-reconcile');

    const rejected = fixture([staged(77), ack, { body: { status: 'rejected_or_canceled' } }]);
    rejected.scope('all'); rejected.all();
    await rejected.submit();
    assert.equal(rejected.calls.length, 3);
    assert.match(rejected.output.textContent, /Remaining selected trades were not submitted/);

    const blocked = fixture([{ ok: false, body: { errors: { action: ['Position already open'] } } }]);
    blocked.scope('6'); blocked.all();
    await blocked.submit();
    assert.equal(blocked.calls.length, 1);
    assert.match(blocked.output.textContent, /Position already open/);

    const consent = fixture([]);
    consent.scope('6'); consent.all();
    consent.form.elements.authorize_demo_post.checked = false;
    await consent.submit();
    assert.equal(consent.calls.length, 0);
    const revoked = fixture([({ form }) => { form.elements.authorize_demo_post.checked = false; return staged(77); }]);
    revoked.scope('6'); revoked.all();
    await revoked.submit();
    assert.equal(revoked.calls.length, 1, 'Revoking consent prevents submission after staging');

    const external = fixture([]);
    external.scope('6'); external.one();
    external.coins[0].dataset.stageUrl = 'https://external.test/trade';
    await external.submit();
    assert.equal(external.calls.length, 0);
    const gate = fixture([], { gateOff: true });
    gate.scope('all'); gate.all(); await gate.submit();
    assert.equal(gate.coins.filter(c => c.checked).length, 12, 'Selection works with execution disabled');
    assert.equal(gate.calls.length, 0);
    const unauthorized = fixture([], { unauthorized: '6' });
    unauthorized.scope('6'); unauthorized.all(); await unauthorized.submit();
    assert.equal(unauthorized.calls.length, 0, 'Selection never grants execution permission');

    const stopped = fixture([({ events }) => { events.stop(); return staged(77); }]);
    stopped.scope('6'); stopped.all();
    await stopped.submit();
    assert.equal(stopped.calls.length, 1, 'Stop before dispatch leaves an unsubmitted, recoverable intent');
    const closed = fixture([staged(77), ({ events }) => { events.close(); return ack; }, settled]);
    closed.scope('6'); closed.all();
    await closed.submit();
    assert.equal(closed.calls.length, 3, 'Closing the dialog stops subsequent coin orders');

    const cancelled = fixture([{ body: { status: 'cancelled' } }], { existing: true });
    await cancelled.cancel();
    assert.equal(cancelled.calls[0].settings.method, 'DELETE');
    assert.equal(cancelled.reloads(), 1);
    console.log('PASS: exchange filtering, select-all for 3/12 allocations, sequential settlement, pause/continue, duplicate/timeout recovery, consent/gates, stop/close and cancellation (mocked DOM/HTTP)');
})().catch(error => { console.error(error); process.exitCode = 1; });

// Run: node tests/Browser/PurchaseSuccessTrackingTest.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const script = readFileSync(new URL('../../../assets/extra/js/purchase-success.js', import.meta.url), 'utf8');
assert.equal(script, readFileSync(new URL('../../public/assets/extra/js/purchase-success.js', import.meta.url), 'utf8'));
const purchase = {
    transaction_id: 'pslab-checkout-1', currency: 'USD', value: 20, tax: 2, total: 23,
    items: [{ item_id: '1', item_name: 'Pro', price: 20, quantity: 1 }],
};
const storage = () => {
    const values = new Map();
    return { getItem: key => values.get(key) ?? null, setItem: (key, value) => values.set(key, String(value)) };
};
function render(data, localStorage = storage(), sessionStorage = storage(), options = {}) {
    const calls = [], events = [], timers = [], listeners = [], pixelListeners = [];
    const context = {
        document: {
            readyState: options.loading ? 'loading' : 'complete',
            getElementById: () => ({ textContent: JSON.stringify(data) }),
            addEventListener: (event, callback) => listeners.push(callback),
            querySelector: () => ({ addEventListener: (event, callback) => pixelListeners.push(callback) }),
        },
        localStorage, sessionStorage,
        CustomEvent: class { constructor(type, options) { this.type = type; this.detail = options.detail; } },
        dispatchEvent: event => events.push(event),
        setTimeout: (callback, delay) => timers.push({ callback, delay }),
        location: { reload() {} },
    };
    if (!options.noPixel) {
        context.fbq = (...args) => calls.push(args);
        if (!options.queuedPixel) context.fbq.callMethod = () => {};
    }
    context.window = context;
    vm.createContext(context);
    vm.runInContext(script, context);
    return { context, calls, events, timers, listeners, pixelListeners };
}
const data = { purchase, google: 'G-TEST', meta: '123', reference: 'checkout-1', pending: false };
const remembered = storage();
const first = render(data, remembered, storage(), { loading: true });
assert.equal(first.calls.length, 0, 'Wait for extension initialization at DOMContentLoaded');
first.listeners.forEach(callback => callback());
assert.equal(first.calls.length, 1);
assert.equal(first.calls[0][1], 'Purchase');
assert.equal(first.calls[0][2].value, 23);
assert.equal(first.calls[0][3].eventID, purchase.transaction_id);
const ga = Array.from(first.context.dataLayer[0]);
assert.equal(ga[0], 'event');
assert.equal(ga[1], 'purchase');
assert.equal(ga[2].value, 20);
assert.equal(ga[2].tax, 2);
assert.equal(ga[2].send_to, 'G-TEST');
assert.equal(first.context.dataLayer[1].event, 'pslab_purchase');
assert.equal(first.events[0].type, 'pslab:purchase');
const refreshed = render(data, remembered);
assert.equal(refreshed.calls.length, 0);
assert.equal(refreshed.context.dataLayer, undefined, 'Refreshing does not enqueue duplicate conversions');
const next = render({ ...data, purchase: { ...purchase, transaction_id: 'pslab-checkout-2' } }, remembered);
assert.equal(next.calls.length, 1, 'A second purchase in the same browser is tracked');
const disabled = render({ ...data, google: null, meta: null });
assert.equal(disabled.calls.length, 0);
assert.equal(disabled.context.dataLayer.length, 1, 'Custom integrations can still use the purchase hook');
const lateStorage = storage();
render(data, lateStorage, storage(), { noPixel: true });
assert.equal(render(data, lateStorage).calls.length, 1, 'An unavailable pixel must not be marked as sent');
const queuedStorage = storage();
const queued = render(data, queuedStorage, storage(), { queuedPixel: true });
assert.equal(queued.calls.length, 0, 'The bootstrap placeholder is not a ready pixel');
assert.equal(queuedStorage.getItem('pslab:purchase:meta:123:' + purchase.transaction_id), null);
assert.equal(render(data, queuedStorage).calls.length, 1, 'A blocked SDK must not suppress a later ready visit');
const delayed = render(data, storage(), storage(), { queuedPixel: true });
assert.equal(delayed.calls.length, 0);
delayed.context.fbq.callMethod = () => {};
delayed.pixelListeners.forEach(callback => callback());
assert.equal(delayed.calls.length, 1, 'A late SDK load sends the purchase');
delayed.pixelListeners.forEach(callback => callback());
assert.equal(delayed.calls.length, 1, 'Repeated load callbacks cannot repeat a purchase');
const blockedStorage = { getItem() { throw Error('blocked'); }, setItem() { throw Error('blocked'); } };
assert.equal(render(data, blockedStorage).calls.length, 1);
for (const noPurchase of [{ ...data, purchase: null }, { ...data, pending: true }]) {
    const result = render(noPurchase);
    assert.equal(result.calls.length, 0);
    assert.equal(result.context.dataLayer, undefined);
}
const pendingStorage = storage();
for (let attempt = 0; attempt < 13; attempt++) {
    const pending = render({ ...data, pending: true }, storage(), pendingStorage);
    assert.equal(pending.timers.length, attempt < 12 ? 1 : 0, 'Confirmation polling is bounded');
}
assert.equal(render({ ...data, pending: true }, storage(), blockedStorage).timers.length, 0);
const trial = { transaction_id: 'pslab-trial-checkout-3', currency: 'USD', value: 0 };
const trialData = { ...data, purchase: null, trial };
const trialStorage = storage();
const started = render(trialData, trialStorage);
assert.equal(started.calls.length, 1);
assert.equal(started.calls[0][1], 'StartTrial');
assert.equal(started.calls[0][2].value, 0);
assert.equal(started.calls[0][2].currency, 'USD');
assert.equal(started.calls[0][3].eventID, trial.transaction_id);
assert.equal(started.context.dataLayer, undefined, 'Trials must never send GA purchase revenue');
assert.equal(started.events.length, 0, 'Trials must not dispatch the purchase hook');
assert.equal(render(trialData, trialStorage).calls.length, 0, 'Refreshing cannot repeat StartTrial');
assert.equal(render(data, trialStorage).calls[0][1], 'Purchase', 'A trial cannot suppress a later paid purchase');
const delayedTrialStorage = storage();
const delayedTrial = render(trialData, delayedTrialStorage, storage(), { queuedPixel: true });
assert.equal(delayedTrial.calls.length, 0);
assert.equal(delayedTrialStorage.getItem('pslab:trial:meta:123:' + trial.transaction_id), null);
delayedTrial.context.fbq.callMethod = () => {};
delayedTrial.pixelListeners.forEach(callback => callback());
delayedTrial.pixelListeners.forEach(callback => callback());
assert.equal(delayedTrial.calls.length, 1, 'A late Meta SDK sends StartTrial exactly once');
for (const excluded of [{ ...trialData, pending: true }, { ...trialData, meta: null }, { ...trialData, trial: null }]) {
    assert.equal(render(excluded).calls.length, 0);
}
assert.equal(render(trialData, blockedStorage).calls[0][1], 'StartTrial');
console.log('Purchase tracking passed: payloads, delayed/blocked Meta SDK, refresh deduplication, multiple purchases, disabled integrations, blocked storage, and bounded pending checks.');
console.log('StartTrial passed: zero value, confirmed payload, independent deduplication, late SDK, disabled pixel, pending checkout, and no purchase revenue.');

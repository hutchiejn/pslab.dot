// Run: node tests/Browser/MetaPixelFunnelTest.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const script = readFileSync(new URL('../../../assets/extra/js/meta-pixel-funnel.js', import.meta.url), 'utf8');
assert.equal(script, readFileSync(new URL('../../public/assets/extra/js/meta-pixel-funnel.js', import.meta.url), 'utf8'));

function run({ enabled = true, loading = false, observer = true, form = null, groups = [] } = {}) {
    const calls = [], listeners = [], observed = [], unobserved = [];
    let intersect;
    const context = {
        document: {
            readyState: loading ? 'loading' : 'complete',
            getElementById: () => form,
            querySelectorAll: () => groups,
            addEventListener: (event, callback) => listeners.push(callback),
        },
    };
    if (enabled) context.trackMetaPixelEvent = (...args) => calls.push(args);
    if (observer) context.IntersectionObserver = class {
        constructor(callback) { intersect = callback; }
        observe(group) { observed.push(group); }
        unobserve(group) { unobserved.push(group); }
    };
    context.window = context;
    vm.createContext(context);
    vm.runInContext(script, context);
    return { calls, listeners, observed, unobserved, context, intersect: entries => intersect(entries) };
}
const form = () => ({ dataset: { checkoutPlan: '14', checkoutValue: '200.50', checkoutCurrency: 'PHP' } });
const group = ids => ({ dataset: { metaPixelViewContent: JSON.stringify({
    content_ids: ids, content_type: 'product', content_name: 'Subscription plans', currency: 'PHP',
}) } });
const checkout = run({ form: form(), loading: true });
assert.equal(checkout.calls.length, 0);
checkout.listeners.forEach(callback => callback());
assert.equal(checkout.calls.length, 1);
assert.equal(checkout.calls[0][0], 'InitiateCheckout');
assert.equal(checkout.calls[0][1].currency, 'PHP');
assert.equal(checkout.calls[0][1].value, 200.50);
assert.equal(checkout.calls[0][1].content_ids[0], '14');
vm.runInContext(script, checkout.context);
checkout.listeners.forEach(callback => callback());
assert.equal(checkout.calls.length, 1, 'Repeated initialization cannot repeat checkout');

const monthly = group(['14']), yearly = group(['15']);
const pricing = run({ groups: [monthly, yearly] });
assert.equal(pricing.calls.length, 0, 'Offscreen and hidden plans are not yet viewed');
pricing.intersect([{ target: monthly, isIntersecting: false }, { target: yearly, isIntersecting: false }]);
assert.equal(pricing.calls.length, 0);
pricing.intersect([{ target: monthly, isIntersecting: true }]);
assert.equal(pricing.calls[0][0], 'ViewContent');
assert.equal(pricing.calls[0][1].content_ids[0], '14');
pricing.intersect([{ target: monthly, isIntersecting: true }, { target: yearly, isIntersecting: true }]);
assert.equal(pricing.calls.length, 2, 'Each newly visible billing group has one impression');
assert.equal(pricing.calls[1][1].content_ids[0], '15');
assert.equal(pricing.unobserved.length, 2);
assert.equal(run({ enabled: false, form: form(), groups: [group(['14'])] }).calls.length, 0);
assert.equal(run().calls.length, 0, 'Unrelated pages emit no funnel events');
assert.equal(run({ observer: false, form: form(), groups: [group(['14'])] }).calls[0][0], 'InitiateCheckout');
assert.ok([...checkout.calls, ...pricing.calls].every(([event]) => event !== 'Purchase'), 'Browsing and processing cannot emit a purchase');
const oldCheckout = readFileSync(new URL('../../resources/js/checkout.js', import.meta.url), 'utf8');
assert.equal(oldCheckout.includes('InitiateCheckout'), false, 'The old checkout entry must not emit a duplicate');
console.log('Meta funnel passed: visible plans, billing tabs, checkout currency/value, duplicate guards, disabled pixel, and paid-event separation.');

// Run: node tests/Browser/BotRiskConsentModalTest.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const template = readFileSync(new URL('../../resources/views/user/bots/partials/risk-consent.blade.php', import.meta.url), 'utf8');
const script = template.match(/<script>([\s\S]*?)<\/script>/)[1];

function control(properties = {}) {
    const listeners = new Map();
    return Object.assign({
        addEventListener(name, callback) { listeners.set(name, callback); },
        fire(name, event = {}) { listeners.get(name)?.(event); },
    }, properties);
}

function fixture({ bootstrap = true, loading = false, downstreamValid = true } = {}) {
    const windowListeners = new Map(), documentListeners = new Map(), deliveries = [];
    const modalElement = control();
    const confirmation = control({ checked: false, disabled: true, reportValidity() { return this.checked; } });
    const agree = control({ disabled: true });
    const submitter = { type: 'submit', name: 'save', value: 'bot' };
    const acceptance = { value: '', closest: () => form };
    let shown = 0, hidden = 0;
    const modal = { show() { shown++; }, hide() { hidden++; } };
    const form = {
        querySelector: () => submitter,
        requestSubmit(button) {
            const event = submit(form, button);
            if (!event.defaultPrevented && downstreamValid) deliveries.push({ value: acceptance.value, submitter: button });
        },
    };
    function submit(target = form, button = submitter) {
        const event = { target, submitter: button, defaultPrevented: false, stopped: false,
            preventDefault() { this.defaultPrevented = true; },
            stopImmediatePropagation() { this.stopped = true; },
        };
        windowListeners.get('submit')?.(event);
        return event;
    }
    const nodes = { 'bot-terms-accepted': acceptance, botRiskConsentModal: modalElement,
        'bot-risk-confirmation': confirmation, 'bot-risk-agree': agree };
    const context = {
        document: {
            readyState: loading ? 'loading' : 'complete',
            getElementById: id => nodes[id],
            body: { appendChild(element) { assert.equal(element, modalElement); } },
            addEventListener(name, callback) { documentListeners.set(name, callback); },
        },
        addEventListener(name, callback, capture) {
            if (name === 'submit') assert.equal(capture, true, 'Consent runs before document-level AJAX/processing handlers');
            windowListeners.set(name, callback);
        },
        bootstrap: bootstrap ? { Modal: { getOrCreateInstance: () => modal } } : undefined,
    };
    context.window = context;
    vm.runInNewContext(script, context);
    return { acceptance, confirmation, agree, modalElement, form, submitter, submit, deliveries,
        shown: () => shown, hidden: () => hidden,
        loaded: () => documentListeners.get('DOMContentLoaded')?.(),
        restore: () => windowListeners.get('pageshow')?.(),
        check() { confirmation.checked = true; confirmation.fire('change'); },
    };
}

const view = fixture({ loading: true });
assert.equal(view.confirmation.disabled, true);
view.loaded();
assert.equal(view.confirmation.disabled, false);
assert.equal(view.agree.disabled, true);
const first = view.submit();
assert.equal(first.defaultPrevented, true);
assert.equal(first.stopped, true, 'An unconfirmed attempt never reaches AJAX or processing handlers');
assert.equal(view.shown(), 1);
assert.equal(view.deliveries.length, 0);
view.agree.fire('click');
assert.equal(view.hidden(), 0, 'Agreement requires an explicit checkbox');
view.check();
assert.equal(view.agree.disabled, false);
view.modalElement.fire('hidden.bs.modal');
assert.equal(view.deliveries.length, 0, 'Cancel/close never sends the form');
assert.equal(view.confirmation.checked, false);

view.submit();
view.check();
view.agree.fire('click');
assert.equal(view.deliveries.length, 0, 'Wait for the dialog to close before restoring form validation');
view.modalElement.fire('hidden.bs.modal');
assert.equal(view.deliveries.length, 1);
assert.equal(view.deliveries[0].value, '1');
assert.equal(view.deliveries[0].submitter, view.submitter, 'Preserve the original submitter for native and AJAX owners');
assert.equal(view.acceptance.value, '', 'Acceptance is consumed for one attempt only');
assert.equal(view.confirmation.checked, false);
view.modalElement.fire('hidden.bs.modal');
assert.equal(view.deliveries.length, 1, 'A repeated close cannot duplicate creation');
assert.equal(view.submit().defaultPrevented, true, 'A second attempt must reopen the modal');
assert.equal(view.shown(), 3);
const unrelated = view.submit({});
assert.equal(unrelated.defaultPrevented, false, 'Unrelated forms remain untouched');

const invalid = fixture({ downstreamValid: false });
invalid.submit(); invalid.check(); invalid.agree.fire('click'); invalid.modalElement.fire('hidden.bs.modal');
assert.equal(invalid.deliveries.length, 0, 'Existing wizard/native validation may still reject the form');
assert.equal(invalid.acceptance.value, '');
assert.equal(invalid.submit().defaultPrevented, true, 'Fixing a validation error requires a new review');

const restored = fixture();
restored.submit(undefined, null); restored.check(); restored.agree.fire('click'); restored.restore();
restored.modalElement.fire('hidden.bs.modal');
assert.equal(restored.deliveries.length, 0, 'Back/forward restoration cannot preserve pending approval');
assert.equal(restored.acceptance.value, '');
assert.equal(restored.confirmation.checked, false);
assert.equal(fixture({ bootstrap: false }).acceptance.value, '', 'A missing modal library never grants consent');
console.log('Bot risk modal passed: capture ordering, explicit agreement, cancel, single-use approval, preserved submitter, validation retries, back/forward reset and unavailable Bootstrap.');

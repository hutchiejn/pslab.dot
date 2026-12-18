import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

// Browser-free test of the modal + the existing shared processing-submit handler.
// No network, Laravel runtime, or exchange access.
const root = path.resolve(import.meta.dirname, '../..');
const partial = fs.readFileSync(path.join(root, 'resources/views/user/bots/partials/multi-exchange-edit-safety-modal.blade.php'), 'utf8');
const modalSource = partial.match(/<script>([\s\S]*?)<\/script>/)?.[1];
assert.ok(modalSource, 'Modal script missing');
assert.match(partial, /data-processing-submit/);
assert.match(partial, /method="GET"/);
assert.doesNotMatch(partial, /spinner-border|data-multi-exchange-edit-loading/);
const commonSource = fs.readFileSync(path.join(root, '../assets/extra/js/processing-submit.js'), 'utf8');

const modalHandlers = new Map();
const documentHandlers = new Map();
const windowHandlers = new Map();
const pendingTimeouts = [];
const checks = Array.from({length: 3}, () => ({
  checked: false,
  handlers: new Map(),
  addEventListener(name, callback) { this.handlers.set(name, callback); },
}));
const buttonAttributes = new Map();
const proceed = {
  disabled: true,
  textContent: 'I understand — Continue to Edit',
  dataset: { processingText: 'Opening editor...' },
  matches(selector) { return selector === '[data-processing-submit]'; },
  setAttribute(name, value) { buttonAttributes.set(name, value); },
  removeAttribute(name) { buttonAttributes.delete(name); },
};
let rawAction = '#';
const navHandlers = new Map();
const navigateForm = {
  dataset: {},
  set action(value) { rawAction = value; },
  get action() { return rawAction; },
  getAttribute(name) { if (name === 'action') return rawAction; return null; },
  addEventListener(name, callback) { navHandlers.set(name, callback); },
  querySelector() { return proceed; },
};
const botName = { textContent: '' };
const modal = {
  querySelectorAll(selector) {
    assert.equal(selector, '[data-multi-exchange-edit-check]');
    return checks;
  },
  querySelector(selector) {
    if (selector === '[data-multi-exchange-edit-continue]') return proceed;
    if (selector === '[data-multi-exchange-edit-form]') return navigateForm;
    if (selector === '[data-multi-exchange-edit-name]') return botName;
    return null;
  },
  addEventListener(name, callback) { modalHandlers.set(name, callback); },
};
const document = {
  addEventListener(name, callback) {
    if (name === 'DOMContentLoaded') { callback(); return; }
    documentHandlers.set(name, callback);
  },
  getElementById(id) { return id === 'botMultiExchangeEditSafetyModal' ? modal : null; },
};
const window = {
  addEventListener(name, callback) { windowHandlers.set(name, callback); },
};
const context = { document, window, setTimeout(callback) { pendingTimeouts.push(callback); } };
vm.runInNewContext(commonSource, context);
vm.runInNewContext(modalSource, context);

const trigger = {
  href: '/user/bots/10/edit',
  matches(selector) { return selector === '[data-multi-exchange-edit]'; },
  getAttribute(name) { return name === 'data-bot-name' ? 'DEMO-4EX-MANUAL-TEST' : null; },
};
function submit() {
  const event = {
    target: navigateForm, submitter: proceed, defaultPrevented: false,
    preventDefault() { this.defaultPrevented = true; },
  };
  if (!proceed.disabled) {
    navHandlers.get('submit')(event);
    documentHandlers.get('submit')(event);
  } else {
    event.preventDefault();
  }
  return event;
}
modalHandlers.get('show.bs.modal')({relatedTarget: trigger, preventDefault() { throw Error('Valid trigger rejected'); }});
assert.equal(navigateForm.action, trigger.href);
assert.equal(botName.textContent, 'DEMO-4EX-MANUAL-TEST');
assert.equal(proceed.disabled, true);
assert.equal(submit().defaultPrevented, true);
for (const item of checks.slice(0,2)) { item.checked=true; item.handlers.get('change')(); }
assert.equal(proceed.disabled, true);
checks[2].checked=true; checks[2].handlers.get('change')();
assert.equal(proceed.disabled, false);
const navigation = submit();
assert.equal(navigation.defaultPrevented, false, 'GET navigation should proceed when all are checked');
assert.equal(navigateForm.dataset.isSubmitting, 'true', 'Shared processing-submit handler must own submission state');
assert.equal(pendingTimeouts.length, 1);
pendingTimeouts.shift()();
assert.equal(proceed.disabled, true);
assert.equal(proceed.textContent, 'Opening editor...');
assert.equal(buttonAttributes.get('aria-busy'), 'true');
const repeated = submit();
assert.equal(repeated.defaultPrevented, true, 'Repeated navigation must be blocked');
windowHandlers.get('pageshow')();
assert.equal(proceed.textContent, 'I understand — Continue to Edit');
assert.equal(buttonAttributes.has('aria-busy'), false);
assert.equal(proceed.disabled, false);
assert.equal(navigateForm.dataset.isSubmitting, undefined);
assert.equal(submit().defaultPrevented, false, 'Back/forward return must permit a new submit');
windowHandlers.get('pageshow')();
modalHandlers.get('show.bs.modal')({relatedTarget: trigger, preventDefault() { throw Error('Valid trigger rejected'); }});
assert.equal(proceed.disabled, true);
assert.ok(checks.every(x=>!x.checked));
let invalidPrevented = false;
modalHandlers.get('show.bs.modal')({relatedTarget:{matches:()=>false},preventDefault(){invalidPrevented=true;}});
assert.equal(invalidPrevented, true);
console.log('PASS: checklist, GET navigation, shared button processing, double-submit protection, back navigation reset, and invalid trigger.');

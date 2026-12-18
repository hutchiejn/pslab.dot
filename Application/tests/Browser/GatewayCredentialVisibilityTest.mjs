import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/views/admin/settings/gateways/edit.blade.php', import.meta.url), 'utf8');
const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];
const events = new Map(), formEvents = new Map();
const inputs = [{ type: 'password', value: 'fixture-secret-one' }, { type: 'password', value: 'fixture-secret-two' }];
const clicks = [];
const buttons = inputs.map((_, i) => {
    const attributes = { 'aria-controls': 'credential-' + i, 'aria-pressed': 'false' };
    return {
        dataset: { showText: 'Show', hideText: 'Hide', credentialLabel: 'Fixture key ' + i },
        textContent: 'Show',
        getAttribute: key => attributes[key],
        setAttribute: (key, value) => { attributes[key] = value; },
        addEventListener: (event, handler) => { if (event === 'click') clicks[i] = handler; },
    };
});
const form = {
    querySelectorAll: () => buttons,
    contains: input => inputs.includes(input),
    addEventListener: (event, handler) => formEvents.set(event, handler),
};
vm.runInNewContext(script, {
    document: { getElementById: id => id === 'vironeer-submited-form' ? form : inputs[Number(id.split('-')[1])] },
    window: { addEventListener: (event, handler) => events.set(event, handler) },
});

assert.deepEqual(inputs.map(input => input.type), ['password', 'password']);
clicks[0]();
assert.equal(inputs[0].type, 'text');
assert.equal(inputs[1].type, 'password');
assert.equal(buttons[0].textContent, 'Hide');
assert.equal(buttons[0].getAttribute('aria-pressed'), 'true');
assert.equal(buttons[0].getAttribute('aria-label'), 'Hide Fixture key 0');
clicks[0]();
assert.equal(inputs[0].type, 'password');
assert.equal(buttons[0].textContent, 'Show');
for (const reset of [events.get('pagehide'), events.get('pageshow'), formEvents.get('submit')]) {
    clicks[0]();
    clicks[1]();
    reset();
    assert.deepEqual(inputs.map(input => input.type), ['password', 'password']);
    assert.ok(buttons.every(button => button.getAttribute('aria-pressed') === 'false'));
}
assert.deepEqual(inputs.map(input => input.value), ['fixture-secret-one', 'fixture-secret-two']);
vm.runInNewContext(script, { document: { getElementById: () => null } });
console.log('Gateway credential checks passed: independent Show/Hide, accessible labels, submit and page restoration reset, and unchanged values.');

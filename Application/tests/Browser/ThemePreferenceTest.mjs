import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../../assets/extra/js/theme.js', import.meta.url), 'utf8');
function theme({ stored, cookie = '', pageDefault, systemDark = true, blockedStorage = false } = {}) {
    const classes = () => ({ toggle() {} });
    const root = { dataset: { defaultTheme: pageDefault }, classList: classes() };
    let systemChange;
    const document = { documentElement: root, body: { classList: classes() }, cookie, querySelectorAll: () => [], addEventListener() {} };
    const window = {
        localStorage: { getItem: () => { if (blockedStorage) throw Error('Blocked'); return stored; }, setItem() {} },
        matchMedia: () => ({ matches: systemDark, addEventListener: (_, callback) => { systemChange = callback; } }),
        dispatchEvent() {},
    };
    vm.runInNewContext(source, { window, document, CustomEvent: class {} });
    return { root, window, systemChange };
}
assert.equal(theme({ pageDefault: 'light' }).root.dataset.theme, 'light');
assert.equal(theme({ pageDefault: 'light', stored: 'dark' }).root.dataset.theme, 'dark');
assert.equal(theme({ pageDefault: 'light', cookie: 'Theme=dark' }).root.dataset.theme, 'dark');
assert.equal(theme({ pageDefault: 'light', stored: 'light', cookie: 'Theme=dark' }).root.dataset.theme, 'light');
assert.equal(theme({}).root.dataset.theme, 'dark');
assert.equal(theme({ systemDark: false }).root.dataset.theme, 'light');
assert.equal(theme({ pageDefault: 'invalid' }).root.dataset.theme, 'dark');
const page = theme({ pageDefault: 'light', blockedStorage: true });
page.systemChange();
assert.equal(page.root.dataset.theme, 'light');
page.window.PinescriptLabTheme.toggle();
assert.equal(page.root.dataset.theme, 'dark');
console.log('Theme preferences passed: page default, explicit choices, system preference, blocked storage, and toggle.');

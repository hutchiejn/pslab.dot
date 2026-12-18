import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

const source = fs.readFileSync(path.resolve(process.cwd(), '../assets/extra/js/bot-positions-table.js'), 'utf8');
function classes(initial = []) {
    const set = new Set(initial);
    return { contains: key => set.has(key), add: key => set.add(key), remove: key => set.delete(key), toggle(key, on) { if (on) set.add(key); else set.delete(key); }, entries: () => [...set] };
}
function eventTarget(base = {}) {
    const handlers = new Map();
    return Object.assign(base, { addEventListener(name, fn) { handlers.set(name, fn); }, fire(name) { const callback = handlers.get(name); assert.ok(callback, `${name} handler attached`); callback({ target: this }); } });
}
function record(id, exchange, state) {
    const details = { hidden: true, classList: classes(['d-none']), getAttribute: key => key === 'data-bot-position-details' ? String(id) : null };
    const button = eventTarget({ attrs: { 'aria-expanded': 'false' }, setAttribute(k, v) { this.attrs[k] = v; }, getAttribute(k) { return this.attrs[k]; } });
    const row = { hidden: state !== 'open', classList: classes(state === 'open' ? [] : ['d-none']), nextElementSibling: details,
        getAttribute(key) { return ({ 'data-bot-position-id': String(id), 'data-bot-position-state': state, 'data-bot-position-exchange': String(exchange) })[key] ?? null; },
        querySelector: key => key === '[data-bot-position-detail-toggle]' ? button : null };
    return { row, details, button };
}
const items = [record(103,18,'open'), record(104,19,'open'), record(105,20,'open'), record(106,21,'open'), record(100,19,'pending'), record(99,18,'history')];
const buttons = ['open','pending','history'].map(value => eventTarget({ attrs: { 'data-bot-positions-view': value }, classList: classes(), setAttribute(k,v){this.attrs[k]=v;}, getAttribute(k){return this.attrs[k];} }));
const select = eventTarget({ value:'all', options:[{value:'all'}, ...[18,19,20,21].map(x=>({value:String(x)}))] });
const empty = { classList: classes(['d-none']) };
const visible = { textContent: '' };
const links = [{ href: 'https://pscriptlab.test/user/bots/11?positions_page=2' }];
const workspace = { dataset: {},
    querySelectorAll(key) { if (key === '[data-bot-positions-view]') return buttons; if (key === 'tr[data-bot-position-id]') return items.map(x=>x.row); throw Error('Unexpected selector '+key); },
    querySelector(key) { if (key === '[data-bot-positions-exchange]') return select; if (key === '[data-bot-positions-empty]') return empty; if (key === '[data-bot-positions-visible]') return visible; throw Error('Unexpected selector '+key); },
    closest: () => ({ querySelectorAll: () => links }),
};
const browser = { location: { href:'https://pscriptlab.test/user/bots/11?positions_page=1', search:'?positions_page=1' }, history: { state:null, replacements: [], replaceState(_state, _title, path) { this.replacements.push(path); } } };
const context = { document: { readyState:'complete', querySelector: () => workspace, addEventListener(){} }, window:browser, URL, URLSearchParams };
context.globalThis = context;
vm.runInNewContext(source, context);
const ui = context.__pslabPositionsUi.init(workspace, browser.location, browser.history);
assert.equal(ui, null, 'duplicate init blocked');
assert.equal(items.filter(x=>!x.row.hidden).length,4, 'open selected by default');
assert.match(visible.textContent,/Showing 4 of 6/);
items[0].button.fire('click');
assert.equal(items[0].button.attrs['aria-expanded'],'true');
assert.equal(items[0].details.hidden,false,'details expand');
select.value = '19'; select.fire('change');
assert.equal(items.filter(x=>!x.row.hidden).length,1,'exchange filter limits open rows');
assert.equal(items[0].details.hidden,true,'changing filter collapses hidden details');
assert.ok(browser.history.replacements.at(-1).includes('position_exchange=19'));
buttons[1].fire('click');
assert.equal(items.filter(x=>!x.row.hidden).length,1,'pending Bybit appears');
assert.equal(items[4].row.hidden,false);
buttons[2].fire('click');
assert.equal(items.filter(x=>!x.row.hidden).length,0,'empty history Bybit');
assert.equal(empty.classList.contains('d-none'),false,'filter empty message visible');
assert.equal(items[4].row.hidden,true,'pending hidden in history view');
select.value = 'all'; select.fire('change');
assert.equal(items.filter(x=>!x.row.hidden).length,1,'history all shows only closed');
assert.ok(links[0].href.includes('position_view=history'), 'pagination carries filter');
assert.ok(!links[0].href.includes('position_exchange=19'), 'pagination removes old exchange filter');
assert.equal(items[5].row.hidden,false);
console.log('PASS: status/exchange filters, no matches, per-position details, URL/pagination, and idempotent initialization');

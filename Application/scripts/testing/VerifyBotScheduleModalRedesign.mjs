import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
import vm from 'node:vm';

const view = readFileSync(new URL('../../resources/views/user/bots/show.blade.php', import.meta.url), 'utf8');
const css = readFileSync(new URL('../../resources/views/user/bots/partials/scheduled-action-modal-styles.blade.php', import.meta.url), 'utf8');
const js = readFileSync(new URL('../../../assets/extra/js/bot-show.js', import.meta.url), 'utf8');

for (const marker of [
    'botScheduleActionForm', 'form="botScheduleActionForm"', '<x-slot:footer>',
    'bot-schedule-step', 'data-scheduled-target-scope', 'data-scheduled-scope-select',
    'data-scheduled-target-choice', 'name="target_ids[]"', 'data-scheduled-account-search',
    'data-scheduled-select-all', 'data-scheduled-clear-all', 'data-scheduled-footer-scope',
    'data-scheduled-live-warning', 'data-scheduled-position-binding-note',
    'data-scheduled-preview-text', 'data-scheduled-datetime', 'data-scheduled-percentage',
    'data-scheduled-sl-tp-section', 'data-ajax-submit',
    'data-processing-submit', "@foreach ($executionTargets->where('enabled', true)",
]) {
    assert.ok(view.includes(marker), `Missing view requirement: ${marker}`);
}
assert.equal((view.match(/class="bot-schedule-step"/g) || []).length, 3, 'Expected three concise steps');
const modalRegion = view.slice(view.indexOf('{{-- Schedule action modal: compact'), view.indexOf('{{-- Manual Scale-In confirmation --}}'));
assert.ok(modalRegion.indexOf('<x-slot:footer>') > modalRegion.indexOf('</form>'),
    'Footer must stay outside the scrolling form for a sticky modal layout');
assert.ok(css.includes('#botScheduleActionModal .modal-footer'), 'Fixed footer CSS missing');
assert.ok(css.includes('@media (max-width: 575.98px)'), 'Mobile layout CSS missing');

// Exercise the actual target-selection helper functions in isolation with seven mock targets.
const begin = js.indexOf('    function eligibleAccountBoxes() {');
const finish = js.indexOf('    function updatePreview() {', begin);
assert.ok(begin >= 0 && finish > begin, 'Account-selection logic missing');
const functions = js.slice(begin, finish);
const mkClassList = () => ({
    s: new Set(),
    toggle(name, on) { if (on) this.s.add(name); else this.s.delete(name); },
    contains(name) { return this.s.has(name); },
});
const accountRows = Array.from({ length: 7 }, (_, i) => ({
    textContent: `${i === 0 ? 'Binance Futures' : i === 1 ? 'Bybit Futures' : 'Account ' + i} / test-${i}`,
    classList: mkClassList(),
}));
const boxes = accountRows.map((row, i) => ({
    checked: false,
    disabled: true,
    getAttribute(name) { return name === 'data-scheduled-close-eligible' ? '1' : name === 'data-scheduled-target-live' && i === 2 ? '1' : '0'; },
    closest() { return row; },
}));
const scopeSelect = { value: 'all', setCustomValidity(message) { this.validation = message; } };
const scopeChoices = { classList: mkClassList() };
const scopeCount = { textContent: '' };
const scopeGuidance = { textContent: '' };
const footerScope = { textContent: '' };
const liveWarning = { classList: mkClassList() };
const positionBindingNote = { classList: mkClassList() };
const searchEmpty = { classList: mkClassList() };
const accountSearch = { value: '' };
const ctx = {
    scopeSelect, scopeChoices, scopeCheckboxes: boxes, scopeCount, scopeGuidance,
    footerScope, liveWarning, positionBindingNote, searchEmpty,
    accountSearch, accountRows, action: { value: 'close' }, accountPanel: { getAttribute() { return '1'; } },
    canScheduleOpen: true, legacyCloseEligible: false, allScopeOption: {textContent: ''}, submitButton: {disabled: false}, eligibilityNote: {textContent: ''},
};
vm.createContext(ctx);
vm.runInContext(`${functions}\nthis.syncScope=syncScope; this.filterAccountRows=filterAccountRows;`, ctx);
ctx.syncScope();
assert.equal(scopeCount.textContent, '7 of 7 open accounts');
assert.ok(footerScope.textContent.includes('7 open'));
assert.equal(liveWarning.classList.contains('d-none'), false);
assert.equal(scopeSelect.validation, '');

scopeSelect.value = 'selected';
ctx.syncScope();
assert.equal(scopeSelect.validation, 'Select at least one eligible execution account.');
assert.equal(liveWarning.classList.contains('d-none'), true);
assert.equal(boxes[0].disabled, false);
boxes[1].checked = true;
ctx.syncScope();
assert.equal(scopeSelect.validation, '');
assert.ok(footerScope.textContent.includes('1 selected'));
assert.equal(liveWarning.classList.contains('d-none'), true);
boxes[2].checked = true;
ctx.syncScope();
assert.equal(liveWarning.classList.contains('d-none'), false);

// Demonstrate a seven-account bot with only three accounts holding open positions.
boxes.forEach((checkbox, index) => {
    const originalGet = checkbox.getAttribute.bind(checkbox);
    checkbox.getAttribute = (name) => name === 'data-scheduled-close-eligible'
        ? ([1, 3, 6].includes(index) ? '1' : '0') : originalGet(name);
});
accountSearch.value = '';
ctx.action.value = 'close';
boxes[0].checked = true;
ctx.syncScope();
assert.equal(scopeCount.textContent, '1 of 3 open accounts');
assert.equal(boxes[0].checked, false, 'Closed Binance is deselected automatically');
assert.equal(boxes[0].disabled, true, 'Closed account cannot be reselected');
assert.ok(accountRows[0].classList.contains('d-none'), 'Closed account is hidden');
assert.equal(accountRows.filter(r => !r.classList.contains('d-none')).length, 3);
ctx.action.value = 'open';
ctx.syncScope();
assert.equal(accountRows.filter(r => !r.classList.contains('d-none')).length, 7,
    'OPEN can show every enabled account once the bot is flat');
ctx.canScheduleOpen = false;
ctx.syncScope();
assert.equal(ctx.submitButton.disabled, true, 'OPEN blocks submission while bot is not flat');
ctx.action.value = 'close';
ctx.syncScope();
assert.equal(ctx.submitButton.disabled, false, 'CLOSE of the original open account is allowed');

accountSearch.value = 'bybit';
ctx.filterAccountRows();
assert.equal(accountRows.filter(r => !r.classList.contains('d-none')).length, 1);
accountSearch.value = 'no matching account';
ctx.filterAccountRows();
assert.equal(searchEmpty.classList.contains('d-none'), false);
// Legacy single-account bots have no execution-target checklist, but must still be schedulable.
ctx.scopeCheckboxes = [];
ctx.accountRows = [];
ctx.scopeSelect.value = 'all';
ctx.legacyCloseEligible = true;
ctx.canScheduleOpen = false;
ctx.action.value = 'close';
ctx.syncScope();
assert.equal(ctx.submitButton.disabled, false, 'Legacy single-account CLOSE remains supported');
ctx.action.value = 'open';
ctx.syncScope();
assert.equal(ctx.submitButton.disabled, true, 'Legacy OPEN is blocked by its open position');
ctx.canScheduleOpen = true;
ctx.syncScope();
assert.equal(ctx.submitButton.disabled, false, 'Legacy flat bot can schedule OPEN');
console.log('PASS: 7 dynamic targets, filtered CLOSE, flat-only OPEN, safe selection and legacy one-account UI');

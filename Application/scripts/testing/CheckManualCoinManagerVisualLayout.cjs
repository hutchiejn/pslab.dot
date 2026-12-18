'use strict';
// Read-only source wiring checks for the dedicated Manual Multi-Coin manager UI.
// This does not certify rendered browser layout or trade execution behavior.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const view = fs.readFileSync(path.join(root, 'resources/views/user/bots/partials/manual-coin-targets.blade.php'), 'utf8');
const checks = [
  ['Spaced responsive coin selection cards', view.includes('grid-template-columns:repeat(2,minmax(0,1fr))') && view.includes('mc-coin-option') && view.includes('min-height:56px')],
  ['Added symbols have a distinct, readable status', view.includes('mc-coin-added') && view.includes("status.textContent = 'Added'") && view.includes('input.disabled = saved.has(')],
  ['Modal includes selected count and bulk selection controls', ['data-manual-coin-selected-count','data-manual-coin-select-visible','data-manual-coin-clear-selection'].every(s => view.includes(s))],
  ['Selections respect available allocation limit', view.includes('if (chosen.size >= remaining) break') && view.includes('chosen.size > remaining')],
  ['All-already-added guidance', view.includes('data-manual-coin-all-added') && view.includes('allAdded.hidden')],
  ['Filters are separated from editable table and resettable', view.includes('mc-filter-panel') && view.includes('mc-table-wrap') && view.includes('data-manual-coin-clear-filters')],
  ['Flat default with optional coin and exchange grouping', ['value="none"','value="coin"','value="exchange"'].every(s => view.includes(s)) && view.includes('counts.get(key) > 1')],
  ['Legacy CRUD forms and configuration-only safeguards preserved', view.includes('manual-coin-targets.bulk') && view.includes('manual-coin-targets.update') && view.includes('manual-coin-targets.destroy') && view.includes('Configuration only')],
];
let failures = 0;
for (const [label, ok] of checks) {
  process.stdout.write(`${ok ? 'PASS' : 'FAIL'}: ${label}\n`);
  if (!ok) failures++;
}
if (failures) { process.stderr.write(`FAIL: ${failures} layout source checks\n`); process.exitCode = 1; }
else process.stdout.write('PASS: 8/8 UI layout source checks. Confirm appearance and interaction in a real browser.\n');

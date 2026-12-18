'use strict';
// Read-only smoke checks for Multi-Coin Manager coin tile alignment and compact radii.
// This is source validation, not a substitute for a real browser inspection.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const file = path.join(root, 'resources/views/user/bots/partials/manual-coin-targets.blade.php');
const view = fs.readFileSync(file, 'utf8');
const checks = [
  ['Checkbox has a dedicated layout slot', view.includes("checkboxSlot.className = 'mc-coin-control'") && view.includes('label.append(checkboxSlot, text)')],
  ['Coin tiles reserve checkbox, symbol, and status columns', view.includes('grid-template-columns:20px minmax(0,1fr) auto') && view.includes('column-gap:14px')],
  ['Checkbox margin and positioning are normalized', view.includes('.mc-coin-control input[type="checkbox"]') && view.includes('margin:0;') && view.includes('position:static;')],
  ['Coin name and Added status have independent alignment', view.includes('.mc-coin-option .mc-coin-name') && view.includes('.mc-coin-option .mc-coin-added{justify-self:end')],
  ['Compact radius for panels, cards, and table', view.includes('.mc-panel{') && view.includes('.mc-table-wrap{') && view.includes('border-radius:6px')],
  ['Consistent sharp input and button corners', view.includes('.pslab-mc-manager .form-control,') && view.includes('.pslab-mc-manager .form-select,') && view.includes('.pslab-mc-manager .btn{border-radius:4px}')],
  ['Account symbol restrictions remain intact', view.includes('data-manual-symbol-map') && view.includes('input.disabled = saved.has(')],
  ['No execution-path changes in manager view', view.includes('Configuration only') && !view.includes('placeOrder(') && !view.includes('executeOrder(')],
];
let failed = 0;
for (const [label, passed] of checks) {
  console.log(`${passed ? 'PASS' : 'FAIL'}: ${label}`);
  if (!passed) failed++;
}
if (failed) { console.error(`FAILED: ${failed} source check(s).`); process.exitCode = 1; }
else console.log('PASS: 8/8 Multi-Coin Manager geometry source checks. Verify the layout in a real browser.');

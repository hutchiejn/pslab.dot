'use strict';
// Read-only deployment wiring checks; never opens exchanges or database.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const load = name => fs.readFileSync(path.join(root, name), 'utf8');
const routes = load('routes/web.php');
const ctrl = load('app/Http/Controllers/User/BotManualCoinTargetController.php');
const botCtrl = load('app/Http/Controllers/User/BotController.php');
const show = load('resources/views/user/bots/show.blade.php');
const page = load('resources/views/user/bots/manual-coins.blade.php');
const card = load('resources/views/user/bots/partials/manual-coin-summary-card.blade.php');
const manager = load('resources/views/user/bots/partials/manual-coin-targets.blade.php');
const checks = [
  ['Owner-scoped GET manager route', routes.includes("'BotManualCoinTargetController@index'") && routes.includes("name('manual-coins.index')") && ctrl.includes('authUser()->id') && ctrl.includes('is_child_bot')],
  ['Dedicated workspace renders allocation manager', page.includes("@include('user.bots.partials.manual-coin-targets')") && page.includes('Back to Bot Details')],
  ['Bot Details only loads compact card', show.includes("@include('user.bots.partials.manual-coin-summary-card')") && !show.includes("@include('user.bots.partials.manual-coin-targets')") && card.includes("route('user.bots.manual-coins.index', $bot)")],
  ['Heavy account and symbol options moved off Bot Details', !botCtrl.includes('availableSymbolsForAccounts(') && ctrl.includes('availableSymbolsForAccounts(')],
  ['Account-scoped selectable coin dialog', manager.includes('data-manual-coin-options') && manager.includes('data-manual-symbol-map') && manager.includes('data-manual-saved-pairs')],
  ['Filter and group saved allocations', ['data-manual-coin-symbol-filter','data-manual-coin-exchange-filter','data-manual-coin-status-filter','data-manual-coin-group','data-manual-coin-search'].every(s => manager.includes(s))],
  ['Writes redirect to dedicated page', ctrl.includes("route('user.bots.manual-coins.index', $bot)") && ctrl.includes('bulkCreate(')],
  ['Execution paths unchanged', routes.includes("'BotController@openPosition'") && routes.includes("'BotController@closePosition'") && routes.includes("'BotController@scaleIn'") && !/executeManualOpen\(|executeManualClose\(|::dispatch\(|->dispatch\(/.test(ctrl)],
];
let failed = 0;
for (const [label, check] of checks) {
 const success = Boolean(check);
 process.stdout.write(`${success ? 'PASS' : 'FAIL'}: ${label}\n`);
 if (!success) failed++;
}
if (failed) { process.stderr.write(`${failed} manager integration check(s) failed\n`); process.exitCode = 1; }
else process.stdout.write('PASS: 8/8 manager source checks. PHPUnit and browser verification are still required.\n');

'use strict';
// Read-only source wiring preflight. No exchange API / DB connections.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const load = file => fs.readFileSync(path.join(root, file), 'utf8');
const service = load('app/Services/TradingBots/BotManualCoinTargetService.php');
const controller = load('app/Http/Controllers/User/BotManualCoinTargetController.php');
const show = load('resources/views/user/bots/partials/manual-coin-targets.blade.php');
const exchanges = load('resources/views/user/exchange-accounts/create.blade.php');
const routes = load('routes/web.php');
const checks = [
 ['Explicit account symbol selection, not blank-as-all', service.includes('availableSymbolsForAccounts') && service.includes('$account->allowedSymbols()') && service.includes('!in_array($symbol, $allowed, true)')],
 ['Admin enabled exchange and market mode', service.includes('isExchangeAccessibleToUser') && service.includes('canExecuteInMode') && service.includes('is_visible')],
 ['Admin enabled symbols scoped to exchange', service.includes('app(SymbolService::class)->enabledOptions()') && service.includes('exchange_ids')],
 ['Validated single and atomic bulk configurations', service.includes('lockForUpdate()') && service.includes('bulkCreate(') && routes.includes('manual-coin-targets.bulk') && controller.includes('function bulkStore(')],
 ['Live account/symbol dropdowns, searchable and filtered', show.includes('data-manual-symbol-map') && show.includes('data-manual-coin-options') && show.includes('data-manual-coin-choice-search')],
 ['Allocation manager overview and filtering', show.includes('mc-stats') && show.includes('data-manual-coin-exchange-filter') && show.includes('data-manual-coin-symbol-filter') && show.includes('data-manual-coin-status-filter') && show.includes('data-manual-coin-search')],
 ['Revoked permissions shown without deleting existing positions', show.includes('Needs review') && service.includes('if ((bool) $data[\'enabled\'])')],
 ['Exchange account multi-select unchanged and explained', exchanges.includes('name="allowed_symbols[]"') && exchanges.includes('An empty selection retains the existing legacy behavior')],
 ['No new trading execution hook', !/executeManualOpen\(|executeManualClose\(|->execute\(|::dispatch\(|->dispatch\(/.test(service + controller) && show.includes('Configuration only')],
];
let failures = 0;
for (const [name, passed] of checks) {
  console.log(`${passed ? 'PASS' : 'FAIL'}: ${name}`);
  if (!passed) failures++;
}
if (failures) {
  console.error(`FAILED: ${failures} source wiring checks`);
  process.exitCode = 1;
} else console.log('PASS: 9/9 allowed-symbol UX source wiring checks. PHPUnit and browser verification still required.');

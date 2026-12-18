'use strict';

// Read-only source wiring check. Does not connect to any exchange or DB.
const fs = require('node:fs');
const path = require('node:path');
const base = path.resolve(__dirname, '../..');
function read(relative) {
  const full = path.join(base, relative);
  return fs.existsSync(full) ? fs.readFileSync(full, 'utf8') : '';
}
const cases = [
  ['Additive manual allocation migration', () => {
    const text = read('database/migrations/2026_10_26_170000_create_bot_manual_coin_targets_table.php');
    return text.includes("Schema::create('bot_manual_coin_targets'") && text.includes('bot_manual_coin_target_unique') && text.includes('bot_manual_coin_symbol_idx');
  }],
  ['Bot relation and config-only model', () => read('app/Models/Bot.php').includes('function manualCoinTargets()') && read('app/Models/BotManualCoinTarget.php').includes('class BotManualCoinTarget')],
  ['Account and symbol validation', () => {
    const src = read('app/Services/TradingBots/BotManualCoinTargetService.php');
    return src.includes('eligibleAccounts(') && src.includes('allowsSymbol(') && src.includes('isSpotMarket()') && src.includes('lockForUpdate()');
  }],
  ['Owner-only controller and configuration routes', () => {
    const src = read('app/Http/Controllers/User/BotManualCoinTargetController.php');
    const routes = read('routes/web.php');
    return src.includes('authUser()->id') && src.includes('is_child_bot') &&
       ['manual-coin-targets.store', 'manual-coin-targets.update', 'manual-coin-targets.destroy'].every(x => routes.includes(x));
  }],
  ['Dedicated manager UI and bounded filters', () => {
    const show = read('resources/views/user/bots/show.blade.php');
    const part = read('resources/views/user/bots/partials/manual-coin-targets.blade.php');
    const manager = read('resources/views/user/bots/manual-coins.blade.php');
    return show.includes("@include('user.bots.partials.manual-coin-summary-card')")
      && manager.includes("@include('user.bots.partials.manual-coin-targets')")
      && part.includes('data-manual-coin-symbol-filter') && part.includes('data-manual-coin-exchange-filter') && part.includes('Configuration only');
  }],
  ['Trading execution paths not used by new configuration', () => {
    const newSrc = read('app/Services/TradingBots/BotManualCoinTargetService.php') + read('app/Http/Controllers/User/BotManualCoinTargetController.php');
    const legacy = read('routes/web.php');
    return !/executeManualOpen\(|executeManualClose\(|executeManualScaleIn\(|->execute\(|::dispatch\(|->dispatch\(/.test(newSrc)
      && legacy.includes("'BotController@openPosition'")
      && legacy.includes("'BotController@closePosition'")
      && legacy.includes("'BotController@scaleIn'");
  }],
  ['Regression test included', () => read('tests/Feature/TradingBots/ManualMultiCoinConfigurationTest.php').includes('test_one_bot_can_save_independent_coin_and_exchange_allocations_without_changing_webhook_symbol')],
];
let failed = 0;
console.log('PScriptLab manual multi-coin configuration preflight (read-only)');
for (const [label, check] of cases) {
  const okay = !!check();
  console.log(`${okay ? 'PASS' : 'FAIL'}: ${label}`);
  if (!okay) failed += 1;
}
if (failed) {
  console.error(`FAILED: ${failed} check(s). Do not enable new trading paths.`);
  process.exitCode = 1;
} else {
  console.log('PASS: all 7 configuration components present. This is NOT an execution-safety certification.');
}

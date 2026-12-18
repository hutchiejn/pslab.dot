#!/usr/bin/env node
'use strict';
// Read-only source checks. No exchange calls or trades.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..', '..');
const read = rel => fs.readFileSync(path.join(root, rel), 'utf8');
const tests = [
  ['Staging remains durable and explicit', () => read('app/Services/TradingBots/BotManualCoinTradeIntentService.php').includes('function stage(')],
  ['Exchange submission hard gate remains closed', () => read('app/Services/TradingBots/BotManualCoinExecutionEnvelopeService.php').includes('SUBMISSION_ENABLED = false')],
  ['No legacy bot-symbol order mutation from rehearsal', () => {
    const s=read('app/Services/TradingBots/BotManualCoinOrderRehearsalService.php');
    return s.includes('function rehearse(') && s.includes('execution_enabled')
      && !/->placeMarketOrder\(|->changeLeverage\(|::dispatch\(|->dispatch\(/.test(s);
  }],
  ['Per-intent market quantity snapshot and symbol are used', () => {
    const s=read('app/Services/TradingBots/BotManualCoinOrderRehearsalService.php');
    return s.includes('margin_amount') && s.includes('leverage') && s.includes('symbol_info') && s.includes('estimated_base_quantity');
  }],
  ['CLOSE estimate uses linked position quantity', () => read('app/Services/TradingBots/BotManualCoinOrderRehearsalService.php').includes('$position->contracts')],
  ['Exchange fill evidence cannot become order submission', () => {
    const s=read('app/Services/TradingBots/BotManualCoinFillEvidenceService.php');
    return s.includes('FILLED') && s.includes('hash_equals') && s.includes("'position_recorded' => false");
  }],
  ['Accounting remains hypothetical and unit gated', () => {
    const s=read('app/Services/TradingBots/BotManualCoinAccountingRehearsalService.php');
    return s.includes("$verifiedQuantityUnit !== 'base'") && s.includes("'projected_net_pnl_usdt' => null")
      && s.includes("'position_recorded' => false") && !/->update\(|->create\(/.test(s);
  }],
  ['Legacy SLTP avoids owned manual-coin positions', () => {
    const s=read('app/Services/TradingBots/BotSlTpService.php');
    return s.includes('$position->manual_coin_target_id !== null') && s.includes('Legacy bot-level SL/TP cannot close a manual coin position');
  }],
  ['Manual-coin automation is not automatically activated', () => {
    const s=read('app/Services/TradingBots/BotManualCoinAutomationBoundaryService.php');
    return s.includes("'sltp_enabled' => false") && s.includes("'scheduled_actions_enabled' => false");
  }],
  ['Legacy copier refuses manual-coin propagation', () => {
    const s=read('app/Services/TradingBots/BotCopyTradeExecutionService.php');
    return s.includes("array_key_exists('manual_coin_target_id', $context)")
      && s.includes("array_key_exists('manual_coin_target_id', $parentContext)");
  }],
  ['Copy preview never dispatches jobs', () => {
    const s=read('app/Services/TradingBots/BotManualCoinCopyRoutePreviewService.php');
    return s.includes("'jobs_dispatched' => false") && !/::dispatch\(|->dispatch\(/.test(s);
  }],
  ['Operator rehearsal is explicitly offline', () => {
    const s=read('app/Console/Commands/RehearseManualCoinTradeIntent.php');
    return s.includes('bots:rehearse-manual-coin-intent') && s.includes('OFFLINE ONLY');
  }],
  ['New PHPUnit rehearsal coverage included', () => {
    const s=read('tests/Feature/TradingBots/ManualMultiCoinLifecycleRehearsalTest.php');
    return s.includes('test_open_estimate_is_scoped') && s.includes('test_verified_linear_close_can_project_gross');
  }],
];
let pass=0;
for (const [title,run] of tests){
  try { if(run()){console.log('PASS:',title);++pass;} else console.log('FAIL:',title); }
  catch(e){console.log('FAIL:',title,e.message)}
}
console.log(`PScriptLab manual-coin lifecycle rehearsal preflight: ${pass}/${tests.length}`);
console.log('Source checks only. Execution, SL/TP, copied orders and live trading are disabled.');
process.exitCode=pass===tests.length?0:1;

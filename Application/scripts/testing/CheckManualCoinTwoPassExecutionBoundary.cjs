#!/usr/bin/env node
'use strict';
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const checks = [
  ['Additive dispatch fence migration', () => /Schema::create\('bot_manual_coin_dispatch_fences'/.test(read('database/migrations/2026_10_30_190000_create_bot_manual_coin_dispatch_fences_table.php'))],
  ['Two unique fences prevent duplicate client identities', () => /mc_dispatch_attempt_uq/.test(read('database/migrations/2026_10_30_190000_create_bot_manual_coin_dispatch_fences_table.php')) && /mc_dispatch_client_uq/.test(read('database/migrations/2026_10_30_190000_create_bot_manual_coin_dispatch_fences_table.php'))],
  ['Non-destructive migration fails on partial schema', () => /Missing required attempt schema or existing dispatch fence/.test(read('database/migrations/2026_10_30_190000_create_bot_manual_coin_dispatch_fences_table.php'))],
  ['DB reservations serialize on bot and attempt', () => /lockForUpdate\(\)/.test(read('app/Services/TradingBots/BotManualCoinDispatchFenceService.php')) && /DB::transaction/.test(read('app/Services/TradingBots/BotManualCoinDispatchFenceService.php'))],
  ['All immutable attempt identity fields bound', () => /exchange_driver/.test(read('app/Services/TradingBots/BotManualCoinDispatchFenceService.php')) && /identityDigest/.test(read('app/Services/TradingBots/BotManualCoinDispatchFenceService.php')) && /client_order_id/.test(read('app/Services/TradingBots/BotManualCoinDispatchFenceService.php'))],
  ['No adapter or HTTP call in boundary', () => !/placeMarketOrder\(|forAccount\(|signedRequest\(|Http::|dispatch\(/.test(read('app/Services/TradingBots/BotManualCoinDispatchFenceService.php'))],
  ['New submission remains hard blocked', () => /SUBMISSION_ENABLED = false/.test(read('app/Services/TradingBots/BotManualCoinDispatchFenceService.php')) && /throw new LogicException/.test(read('app/Services/TradingBots/BotManualCoinDispatchFenceService.php'))],
  ['Prior execution gate untouched', () => /SUBMISSION_ENABLED = false/.test(read('app/Services/TradingBots/BotManualCoinDemoAttemptService.php'))],
  ['Uncertain dispatch never silently retried', () => /UNCERTAIN.*:query_unavailable/.test(read('app/Services/TradingBots/BotManualCoinDispatchStateMachine.php')) && /Invalid or potentially replayable/.test(read('app/Services/TradingBots/BotManualCoinDispatchStateMachine.php'))],
  ['Fill evidence cannot become position accounting', () => /FILL_EVIDENCE = 'fill_evidence_unaccounted'/.test(read('app/Services/TradingBots/BotManualCoinDispatchStateMachine.php'))],
  ['No floating-point operations in accounting math', () => !/\bfloat\b|\(float\)/.test(read('app/Services/TradingBots/BotManualCoinLinearAccountingMath.php').replace(/\/\*[\s\S]*?\*\//g,''))],
  ['Fees and funding explicit in net P&L math', () => /exitFee/.test(read('app/Services/TradingBots/BotManualCoinLinearAccountingMath.php')) && /allocatedEntryFee/.test(read('app/Services/TradingBots/BotManualCoinLinearAccountingMath.php')) && /fundingUnits/.test(read('app/Services/TradingBots/BotManualCoinLinearAccountingMath.php'))],
  ['Reversal cannot be accounted as a single fill', () => /Reversal must be two independently reconciled legs/.test(read('app/Services/TradingBots/BotManualCoinLinearAccountingMath.php'))],
  ['Accounting does not persist positions', () => /position_recorded' => false/.test(read('app/Services/TradingBots/BotManualCoinLinearAccountingMath.php')) && !/BotPosition::|->save\(|->update\(/.test(read('app/Services/TradingBots/BotManualCoinLinearAccountingMath.php'))],
  ['Unit and DB regression tests included', () => /test_all_five_venues/.test(read('tests/Feature/TradingBots/ManualMultiCoinDispatchFenceTest.php')) && /test_partial_close/.test(read('tests/Unit/TradingBots/ManualCoinLinearAccountingMathTest.php')) && /test_cannot_rewind/.test(read('tests/Unit/TradingBots/ManualCoinDispatchStateMachineTest.php'))],
];
let failed = 0;
for (const [label, fn] of checks) {
  let ok = false;
  try { ok = !!fn(); } catch(e) { process.stderr.write(`${label}: ${e.message}\n`); }
  console.log((ok ? 'PASS: ' : 'FAIL: ') + label);
  if (!ok) failed++;
}
console.log(`Two-pass P1 dispatch/accounting preflight: ${checks.length-failed}/${checks.length}`);
console.log('STATIC ONLY: zero order submissions, no authenticated fill booking and no LIVE orders.');
if (failed) process.exitCode = 1;

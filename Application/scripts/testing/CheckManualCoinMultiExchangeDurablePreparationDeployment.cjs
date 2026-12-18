#!/usr/bin/env node
'use strict';
// Static read-only preflight. Never contacts a database or exchange.
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const attempts = read('app/Services/TradingBots/BotManualCoinDemoAttemptService.php');
const plans = read('app/Services/TradingBots/BotManualCoinDemoOrderPlanService.php');
const model = read('app/Models/BotManualCoinExecutionAttempt.php');
const migration = read('database/migrations/2026_10_30_180000_add_exchange_driver_to_bot_manual_coin_execution_attempts.php');
const reconciliation = read('app/Services/TradingBots/BotManualCoinDemoReconciliationService.php');
const testAttempts = read('tests/Feature/TradingBots/ManualMultiCoinDemoAttemptReservationTest.php');
const testPlans = read('tests/Feature/TradingBots/ManualMultiCoinDemoOrderPlanTest.php');
const venues = ['BINANCE', 'BYBIT', 'BITGET', 'OKX', 'KUCOIN'];
const checks = [
  ['Five explicit Futures venue drivers', venues.every(v => attempts.includes('Exchange::DRIVER_' + v + '_FUTURES'))],
  ['No Spot, unknown or LIVE attempt reservation', attempts.includes('Exchange::MARKET_TYPE_FUTURES') && attempts.includes('$account->is_live !== false')],
  ['New attempt carries immutable exchange driver', attempts.includes("'exchange_driver' => $plan['exchange_driver']") && attempts.includes("'exchange_driver' => 'exchange_driver'")],
  ['Additive driver migration; no destructive auto repair', migration.includes('Schema::hasColumn') && migration.includes('throw new') && !migration.includes('dropIfExists')],
  ['Existing attempts with missing driver are not adopted', model.includes("'exchange_driver'") && attempts.includes('matchesPlan($row, $plan)')],
  ['Bot+intent locks and unique identities retained', attempts.includes('DB::transaction') && attempts.includes('lockForUpdate')],
  ['Reversal OPEN remains held', attempts.includes("$leg !== 'close'") && attempts.includes('Reversal OPEN remains held')],
  ['No exchange adapter calls in reservation', !/placeMarketOrder|queryOrder|forAccount|changeLeverage/.test(attempts)],
  ['Offline plan uses shared multi-exchange precision sizing', plans.includes('BotManualCoinMultiExchangeSizingService') && plans.includes('multiExchangeSizing->preview(')],
  ['Existing Binance order-plan calculation retained', plans.includes('quantity->calculate(')],
  ['Non-Binance digest binds contract count and venue', plans.includes('$digestInput[] = $venue') && plans.includes('$digestInput[] = $contractQuantity')],
  ['Offline plan requires immutable driver identity', plans.includes("'exchange_driver' => 'exchange_driver'")],
  ['Binance read-only reconciliation checks original driver', reconciliation.includes('attempt->exchange_driver !== Exchange::DRIVER_BINANCE_FUTURES')],
  ['No order/queue submission and hard no-submit gate', [attempts, plans].every(x => x.includes('SUBMISSION_ENABLED = false') && x.includes('function submit(')) && !/placeMarketOrder|dispatch\(|Http::|signedRequest/.test(attempts + plans)],
  ['Five-venue regressions plus driver drift test', testAttempts.includes("['binance', 'bybit', 'bitget', 'okx', 'kucoin']") && testAttempts.includes('test_venue_driver_drift_does_not_adopt_existing_reserved_attempt')],
  ['Five-venue durable offline plan regression', testPlans.includes("['binance', 'bybit', 'bitget', 'okx', 'kucoin']") && testPlans.includes('test_cross_exchange_contract_identity_drift_rejects_recording')],
];
let failed = 0;
for(const [name, passed] of checks) { console.log(`${passed ? 'PASS' : 'FAIL'}: ${name}`); if (!passed) failed++; }
console.log(`Multi-exchange durable preparation: ${checks.length - failed}/${checks.length}`);
console.log('STATIC ONLY: no manual coin order submission, accounting, reversal release, SL/TP or copier execution.');
process.exitCode = failed ? 1 : 0;

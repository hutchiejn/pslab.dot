#!/usr/bin/env node
// READ-ONLY source contracts. Never run database commands or submit orders.
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const read = rel => fs.readFileSync(path.join(root, rel), 'utf8');
const migration = read('database/migrations/2026_10_29_170000_create_bot_manual_coin_execution_attempts_table.php');
const svc = read('app/Services/TradingBots/BotManualCoinDemoAttemptService.php');
const model = read('app/Models/BotManualCoinExecutionAttempt.php');
const command = read('app/Console/Commands/ReserveManualCoinDemoAttempt.php');
const tests = read('tests/Feature/TradingBots/ManualMultiCoinDemoAttemptReservationTest.php');
const intent = read('app/Models/BotManualCoinTradeIntent.php');
const checks = [
  ['Additive attempts schema with explicit short FK', migration.includes('mc_attempt_intent_fk') && migration.includes('restrictOnDelete')],
  ['Unique parent/leg and client-order identity', migration.includes('mc_attempt_intent_leg_uq') && migration.includes('mc_attempt_client_order_uq')],
  ['No automatic partial schema deletion', migration.includes('Schema::hasTable') && migration.includes('throw new')],
  ['Serialized reservation locks bot and intent', svc.includes('lockForUpdate()') && svc.includes('DB::transaction')],
  ['No LIVE, unknown or unsupported Futures reservation', svc.includes('LIVE or unknown account modes cannot reserve') && ['BINANCE','BYBIT','BITGET','OKX','KUCOIN'].every(v=>svc.includes('DRIVER_'+v+'_FUTURES'))],
  ['No reversal OPEN before verified flat', svc.includes("$leg !== 'close'") && svc.includes('Reversal OPEN remains held')],
  ['Deterministic separate leg/order reference', svc.includes('reversalClientOrderId') && svc.includes('clientOrderId')],
  ['No exchange adapter calls in reservation', !/placeMarketOrder|queryOrder|forAccount|changeLeverage|->position\(/.test(svc)],
  ['Hard-closed order submission', svc.includes('SUBMISSION_ENABLED = false') && svc.includes('function submit(') && svc.includes('throw new LogicException')],
  ['Only operator invocation, explicit write flag', command.includes('confirm-database-only') && command.includes('READ ONLY')],
  ['No route, scheduler or worker registration', !read('app/Console/Kernel.php').includes('reserve-manual-coin-demo-attempt')],
  ['Attempt has typed model and intent relationship', model.includes('STATUS_RESERVED') && intent.includes('function executionAttempts()')],
  ['Regression coverage for identity and no submission', (tests.match(/function test_/g) || []).length >= 9 && tests.includes('noExchangeCalls')],
];
let errors = 0;
for (const [name, ok] of checks) { console.log((ok?'PASS':'FAIL') + ': ' + name); if (!ok) errors++; }
console.log(`Phase 2B demo attempt source preflight: ${checks.length - errors}/${checks.length}`);
console.log('STATIC ONLY: Reservations are NOT exchange orders. No real execution is enabled.');
if (errors) process.exitCode = 1;

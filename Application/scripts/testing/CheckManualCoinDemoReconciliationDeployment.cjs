#!/usr/bin/env node
'use strict';
// Read-only fail-closed source integration preflight; not exchange certification.
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '..', '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const service = read('app/Services/TradingBots/BotManualCoinDemoReconciliationService.php');
const command = read('app/Console/Commands/ReconcileManualCoinDemoAttempt.php');
const attempt = read('app/Services/TradingBots/BotManualCoinDemoAttemptService.php');
const tests = read('tests/Feature/TradingBots/ManualMultiCoinDemoReconciliationTest.php');
const checks = [
  ['TESTNET only and LIVE fail closed', /LIVE accounts are forbidden/.test(service) && /DRIVER_BINANCE_FUTURES/.test(service)],
  ['Current intent revalidated', service.includes('envelopes->inspect') && service.includes('pre_submission_checks_passed')],
  ['Exact immutable attempt identity compared', service.includes('client_order_id') && service.includes('manual_coin_target_id') && service.includes('bot_position_id') && service.includes('reduce_only')],
  ['Explicit signed GET authorization', service.includes('queryDemoExchange') && command.includes('query-demo-exchange')],
  ['Certified TESTNET endpoint before query', service.indexOf('assertTestnetEndpoint') < service.indexOf('queryOrder') && service.includes('VerifiesTestnetEndpoint')],
  ['Only queryOrder and position used on adapter', service.includes('adapter->queryOrder(') && service.includes('adapter->position(')],
  ['Missing order never proves absence', service.includes('never proves nonexistence') && service.includes('No authoritative order proof')],
  ['Existing strict fill proof reused', service.includes('fills->assess(') && service.includes('consistent_fill_evidence')],
  ['CLOSE requires verified flat and OPEN requires matching signed exposure', service.includes('exchange still reports exposure') && service.includes('matching signed exchange exposure')],
  ['Filled result remains explicitly unaccounted', service.includes('FILLED_BUT_UNACCOUNTED') && service.includes('safe_to_retry_or_submit')],
  ['No submission or accounting entry point', !/adapter->(?:placeMarketOrder|changeLeverage|addPositionMargin|cancelOpenOrders|placeStopLossOrder|placeTakeProfitOrder)\s*\(/.test(service) && !/\b(?:dispatch|updateOrCreate|firstOrCreate|->save\(|->update\(|DB::statement)\b/.test(service)],
  ['Original hard submit gate preserved', attempt.includes('SUBMISSION_ENABLED = false') && attempt.includes('not implemented')],
  ['Operator command has no scheduler or write flag', !command.includes('--apply') && !command.includes('--submit') && command.includes('READ ONLY')],
  ['Unit-level safety scenarios present', (tests.match(/public function test_/g) || []).length >= 8 && tests.includes('shouldNotReceive')],
];
let failed = 0;
for (const [name, ok] of checks) {
  console.log(`${ok ? 'PASS' : 'FAIL'}: ${name}`);
  if (!ok) failed++;
}
console.log(`Phase 2B DEMO reconciliation source preflight: ${checks.length - failed}/${checks.length}`);
console.log('STATIC ONLY: Does not establish exchange fill accounting, execution, or TESTNET runtime connectivity.');
process.exitCode = failed ? 1 : 0;

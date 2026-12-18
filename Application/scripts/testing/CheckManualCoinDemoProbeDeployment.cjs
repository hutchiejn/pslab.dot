'use strict';
// Static deployment preflight only. NEVER contacts exchange or application DB.
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const service = fs.readFileSync(path.join(root, 'app/Services/TradingBots/BotManualCoinDemoExchangeProbeService.php'), 'utf8');
const command = fs.readFileSync(path.join(root, 'app/Console/Commands/ProbeManualCoinDemoExchange.php'), 'utf8');
const test = fs.readFileSync(path.join(root, 'tests/Feature/TradingBots/ManualMultiCoinDemoExchangeProbeTest.php'), 'utf8');
const checks = [
  ['Reuses strict durable intent execution envelope', service.includes('$this->envelopes->inspect($intent)') && service.includes("pre_submission_checks_passed")],
  ['LIVE account blocked before adapter resolution', service.indexOf("$account->is_live") < service.indexOf('$this->exchanges->forAccount($account)')],
  ['Binance Futures only', service.includes('Exchange::DRIVER_BINANCE_FUTURES')],
  ['Explicit DEMO query flag', service.includes('--query-demo-exchange') && command.includes('{--query-demo-exchange')],
  ['Endpoint certification mandatory', service.includes('VerifiesTestnetEndpoint') && service.includes('assertTestnetEndpoint($account)')],
  ['Exact account adapter selection', service.includes('$this->exchanges->forAccount($account)')],
  ['Only read-only adapter methods used', ['symbolInfo(', 'latestPrice(', 'position(', 'queryOrder('].every(x => service.includes('$adapter->' + x)) && !['placeMarketOrder(', 'changeLeverage(', 'addPositionMargin(', 'cancelOpenOrders(', 'placeStopLossOrder(', 'placeTakeProfitOrder('].some(x => service.includes('$adapter->' + x))],
  ['Never marks order missing based on unsuccessful query', service.includes("$result['order_lookup_state'] = 'UNKNOWN'") && service.includes('do not submit or retry')],
  ['Reversal execution not inferred', service.includes('Reversal requires separate CLOSE and OPEN leg queries')],
  ['No HTTP action or scheduler registration', !service.includes('dispatch(') && !command.includes('dispatch(')],
  ['No state update in probe', !/\b(update|save|create|delete|insert)\s*\(/.test(service)],
  ['PHPUnit mocks prohibit order-changing calls', ['placeMarketOrder', 'changeLeverage', 'addPositionMargin'].every(x => test.includes("shouldNotReceive('"+x+"')"))],
];
let failures = 0;
for (const [label, pass] of checks) { console.log(`${pass?'PASS':'FAIL'}: ${label}`); if (!pass) failures++; }
console.log(`Phase 2B DEMO probe source preflight: ${checks.length-failures}/${checks.length}`);
if (failures) process.exit(1);
console.log('STATIC CHECK ONLY: Signed GET is opt-in; exchange orders and accounting remain disabled.');

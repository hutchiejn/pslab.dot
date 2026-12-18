#!/usr/bin/env node
'use strict';
// Static only. Does not connect to a database or any exchange.
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '..', '..');
const read = name => fs.readFileSync(path.join(root, name), 'utf8');
const service = read('app/Services/TradingBots/BotManualCoinDemoMarketAccountInspectionService.php');
const cmd = read('app/Console/Commands/InspectManualCoinDemoMarketAccount.php');
const tests = read('tests/Feature/TradingBots/ManualMultiCoinDemoMarketAccountInspectionTest.php');
const checks = [
  ['All five Futures drivers are mapped, not Spot', ['DRIVER_BINANCE_FUTURES','DRIVER_BYBIT_FUTURES','DRIVER_BITGET_FUTURES','DRIVER_OKX_FUTURES','DRIVER_KUCOIN_FUTURES'].every(k => service.includes('Exchange::'+k)) && !service.includes('DRIVER_BINANCE_SPOT')],
  ['Durable intent and current scoped envelope reused', service.includes('BotManualCoinExecutionEnvelopeService') && service.includes('$this->envelopes->inspect($intent)')],
  ['Owner, allocation and precise account rechecked', service.includes('pre_submission_checks_passed') && service.includes('exchange_api_key_id') && service.includes('user_id') && service.includes('exchange_id')],
  ['LIVE account refused before adapter resolution', service.indexOf('$account->is_live !== false') < service.indexOf('$this->exchanges->forAccount($account)')],
  ['No network without explicit CLI flags', cmd.includes('--query-public-market') && cmd.includes('--query-demo-account') && service.includes('!$queryPublicMarket && !$queryDemoAccount')],
  ['Public market query requests testnet mode', service.includes("->symbolInfo((string) $scope['symbol'], 'testnet')")],
  ['Actual market metadata assessor reused', service.includes('$this->assessor->inspect') && service.includes('market_metadata_complete')],
  ['Public metadata never proves freshness or endpoint', service.includes("'market_freshness_verified' => false") && service.includes("'public_market_endpoint_verified' => false")],
  ['Private signed GET requires explicit endpoint certificate', service.includes('instanceof VerifiesTestnetEndpoint') && service.includes('$adapter->assertTestnetEndpoint($account)')],
  ['Only non-mutating adapter entry points called', ['->symbolInfo(', '->testConnection(', '->position('].every(x => service.includes(x)) && !/->(?:placeMarketOrder|changeLeverage|addPositionMargin|cancelOpenOrders|placeStopLossOrder|placeTakeProfitOrder|queryOrder)\s*\(/.test(service)],
  ['No order permission or accounting results', service.includes('SUBMISSION_ENABLED = false') && service.includes("'orders_submitted' => 0") && service.includes("'manual_trading_state_written' => false")],
  ['Errors are sanitized', !service.includes('$e->getMessage()') && service.includes('catch (Throwable $e)')],
  ['Explicit submit hard gate', service.includes('public function submit(') && service.includes('throw new \\LogicException')],
  ['CLI is operator only, always diagnostic nonzero exit', cmd.includes('return self::FAILURE;') && !/scheduler|queue|route|dispatch\(/i.test(cmd.replace(/\/\*\*[\s\S]*?\*\//g,''))],
  ['Focused PHPUnit regression covers five venues and safety', ['test_each_of_five_futures_venues','test_live_account','test_disabled_allocation','test_adapter_without_endpoint_guard','test_guarded_adapter','test_no_method_can_submit'].every(s => tests.includes(s))],
];
let failed = 0;
for (const [label, good] of checks) { console.log(`${good ? 'PASS':'FAIL'}: ${label}`); if (!good) failed++; }
console.log(`Phase 2B multi-exchange market/account inspection preflight: ${checks.length-failed}/${checks.length}`);
console.log('STATIC ONLY: Public GET may be cached/live-public-host; private GET is limited to independently guarded adapters. Zero orders.');
process.exitCode = failed ? 1 : 0;

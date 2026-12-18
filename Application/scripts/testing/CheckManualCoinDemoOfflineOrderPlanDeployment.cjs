#!/usr/bin/env node
'use strict';
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const src = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const service = src('app/Services/TradingBots/BotManualCoinDemoOrderPlanService.php');
const qty = src('app/Services/TradingBots/BotManualCoinBinanceQuantityService.php');
const mig = src('database/migrations/2026_10_29_220000_create_bot_manual_coin_demo_order_plans_table.php');
const cli = src('app/Console/Commands/PlanManualCoinDemoAttempt.php');
const tests = src('tests/Feature/TradingBots/ManualMultiCoinDemoOrderPlanTest.php');
const pure = src('tests/Feature/TradingBots/ManualMultiCoinBinanceQuantityTest.php');
const checks = [
 ['Offline submission remains hard disabled', /SUBMISSION_ENABLED\s*=\s*false/.test(service) && /function submit\(/.test(service) && /throw new LogicException/.test(service)],
 ['Strict Binance market metadata and market lot', /PERPETUAL/.test(qty) && /MARKET_LOT_SIZE/.test(qty) && /TRADING/.test(qty)],
 ['Integer decimal arithmetic rather than float sizing', /quotientToEightDecimals/.test(qty) && /intdiv\(/.test(qty) && !/\(float\)/.test(qty)],
 ['CLOSE requires exact signed position and step', /Local position quantity and exchange exposure disagree/.test(qty) && /CLOSE quantity does not exactly match/.test(qty)],
 ['OPEN refuses existing exchange exposure', /OPEN requires verified exchange-flat state/.test(qty)],
 ['Exact immutable intent and attempt revalidation', /matchesAttempt\(/.test(service) && /attempts->inspect/.test(service)],
 ['Offline plan schema fail closed for existing table', /Schema::hasTable/.test(mig) && /throw new/.test(mig)],
 ['Short foreign key names and unique attempt/client ID', /mc_plan_attempt_fk/.test(mig) && /mc_plan_attempt_uq/.test(mig) && /mc_plan_order_id_uq/.test(mig)],
 ['Recorded data explicitly marked unverified', /operator_supplied_unverified/.test(service) && /exchange_evidence_verified' => false/.test(service)],
 ['No queue, network, adapter or order calls', !/placeMarketOrder|ExchangeManager|dispatch\(|Http::|signedRequest/.test(service+qty+cli)],
 ['Operator CLI has no write by default', /--record-offline-only/.test(cli) && /if \(\$this->option\('record-offline-only'\)\)/.test(cli)],
 ['Regression tests included', /function test_/.test(tests) && (pure.match(/function test_/g)||[]).length >= 10],
];
let errors = 0;
for(const [name,pass] of checks) { console.log((pass?'PASS: ':'FAIL: ')+name); if(!pass)errors++; }
console.log(`Manual Coin OFFLINE order plan source preflight: ${checks.length-errors}/${checks.length}`);
console.log('STATIC ONLY. No real exchange order submission, SL/TP, copier execution or accounting enabled.');
process.exitCode=errors?1:0;

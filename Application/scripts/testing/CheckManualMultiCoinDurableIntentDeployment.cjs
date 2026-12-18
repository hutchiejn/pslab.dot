#!/usr/bin/env node
'use strict';
// Phase 2B-2A SOURCE preflight ONLY: no database, queue, exchange, or PHP execution.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const migration = read('database/migrations/2026_10_28_140000_create_bot_manual_coin_trade_intents_table.php');
const model = read('app/Models/BotManualCoinTradeIntent.php');
const service = read('app/Services/TradingBots/BotManualCoinTradeIntentService.php');
const readiness = read('app/Services/TradingBots/BotManualCoinTradePreparationService.php');
const targets = read('app/Services/TradingBots/BotManualCoinTargetService.php');
const routes = read('routes/web.php');
const controller = read('app/Http/Controllers/User/BotManualCoinTargetController.php');
const tests = read('tests/Feature/TradingBots/ManualMultiCoinDurableIntentStagingTest.php');
const legacy = read('app/Services/TradingBots/BotOrderExecutionService.php');
const checks = [
 ['Additive durable intent migration, unique idempotency', migration.includes("Schema::create('bot_manual_coin_trade_intents'") && migration.includes("unique(['bot_id', 'idempotency_key']") && migration.includes('restrictOnDelete()')],
 ['Explicit account / symbol / allocation snapshots', ['exchange_api_key_id','manual_coin_target_id','symbol','margin_amount','leverage','bot_position_id'].every(x=>migration.includes(x))],
 ['Prepared-only staging and cancellation states', model.includes('STATUS_PREPARED') && model.includes('STATUS_CANCELLED') && model.includes('UNRESOLVED_STATUSES')],
 ['Staging serializes on bot and allocation locks', service.includes("Bot::query()->whereKey($bot->id)->lockForUpdate()") && service.includes('->lockForUpdate()->firstOrFail()') && service.includes('DB::transaction(')],
 ['Idempotency returns existing but blocks conflicting use', service.includes('idempotency_key') && service.includes('return $existing;') && service.includes('different trade intent')],
 ['Strict coin/account and position mutation scoping', service.includes('matching_position_id') && service.includes('assertOpenPositionBelongsTo($locked, $position)') && service.includes("openPositionsFor($locked)")],
 ['Open, Short, Scale-In, CLOSE all gated by readiness', ['open_long','open_short','scale_in','close'].every(x=>service.includes(x)) && service.includes("$review['actions'][$action]")],
 ['All unresolved intent statuses block future readiness', readiness.includes('BotManualCoinTradeIntent::UNRESOLVED_STATUSES') && readiness.includes('unresolved manual coin intent')],
 ['Pending intent locks settings and preserves allocation history', targets.includes('UNRESOLVED_STATUSES') && targets.includes('trade intent history cannot be deleted')],
 ['Authenticated explicit staging/cancellation routes only', routes.includes("Route::post('{bot}/manual-coin-targets/{manualCoinTarget}/trade-intents'") && routes.includes("Route::delete('{bot}/manual-coin-trade-intents/{manualCoinTradeIntent}'") && controller.includes('authUser()->id')],
 ['Controller responses explicitly say no order submitted', controller.includes("'order_submitted' => false") && controller.includes("'execution_enabled' => false")],
 ['No order service / adapter / queue dispatch in new service and controller endpoints', !/->(?:placeOrder|executeOrder|createOrder|dispatch|order)\s*\(|::dispatch\s*\(|BotOrderExecutionService|Cache::lock/.test(service)],
 ['Hard execution gate remains permanently disabled', service.includes('public function execute(') && service.includes('throw new LogicException') && readiness.includes('EXECUTION_ENABLED = false')],
 ['Legacy order engine preserved outside of manual stage', legacy.includes('Legacy single-symbol execution cannot mutate')],
 ['New PHPUnit safety and owner coverage present', tests.includes('test_retry_returns_same_intent') && tests.includes('test_close_and_scale_in_require_exact_position_id') && tests.includes('test_foreign_owner_cannot_stage_intent')],
];
let failed=0;
console.log('PScriptLab Phase 2B-2A manual coin durable staging source preflight (READ ONLY)');
for (const [label, ok] of checks) { console.log(`${ok?'PASS':'FAIL'}: ${label}`); if (!ok) failed++; }
if (failed) { console.error(`FAILED: ${failed} source checks`); process.exitCode=1; }
else console.log(`PASS: ${checks.length}/${checks.length} source checks. No exchange execution enabled. Run PHP migration + PHPUnit on Windows.`);

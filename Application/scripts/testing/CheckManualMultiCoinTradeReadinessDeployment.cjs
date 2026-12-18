#!/usr/bin/env node
'use strict';
// Phase 2B-1 source preflight. No exchange, queue, database or PHP execution.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const get = rel => fs.readFileSync(path.join(root, rel), 'utf8');
const service = get('app/Services/TradingBots/BotManualCoinTradePreparationService.php');
const controller = get('app/Http/Controllers/User/BotManualCoinTargetController.php');
const routes = get('routes/web.php');
const legacyEngine = get('app/Services/TradingBots/BotOrderExecutionService.php');
const config = get('app/Services/TradingBots/BotManualCoinTargetService.php');
const manager = get('resources/views/user/bots/partials/manual-coin-targets.blade.php');
const tests = get('tests/Feature/TradingBots/ManualMultiCoinTradePreparationTest.php');
const checks = [
  ['Readonly readiness service is permanently gated', service.includes('EXECUTION_ENABLED = false') && service.includes('assertExecutionEnabled(): never') && service.includes('throw new LogicException')],
  ['Explicit allocation, bot, exchange account and coin scope', service.includes('allocation->bot_id') && service.includes('exchange_api_key_id') && service.includes('symbol') && service.includes('openPositionsFor($allocation)')],
  ['Disabled allocations and revoked symbols fail review', service.includes('!$allocation->enabled') && service.includes('availableSymbolsForAccounts') && service.includes('isSpotMarket()')],
  ['Legacy positions and uncertain durable executions block preparation', service.includes('scope_review_required') && service.includes('STATUS_UNKNOWN') && service.includes('STATUS_EXCHANGE_FULFILLED')],
  ['Degraded Scale-In protection blocks action readiness', service.includes('PROTECTION_OK') && service.includes('PROTECTION_APPLICATION_ONLY') && service.includes('unresolved SL/TP protection')],
  ['Legacy ordinary execution rejects a manual-coin-owned position', legacyEngine.includes('position->manual_coin_target_id !== null') && legacyEngine.includes('Legacy single-symbol execution cannot mutate')],
  ['Used allocations cannot be deleted or orphaned', config.includes("where('manual_coin_target_id', $target->id)->exists()")],
  ['Owner-gated GET-only readiness route', routes.includes("Route::get('{bot}/manual-coin-targets/{manualCoinTarget}/trade-readiness'") && controller.includes('public function tradeReadiness(') && controller.includes('authUser()->id')],
  ['Read-only manager review action, no trade submission button', manager.includes('data-manual-coin-readiness') && manager.includes('Read-only preparation') && manager.includes('submission is disabled')],
  ['Isolated test coverage exists', tests.includes('test_scoped_positions_do_not_cross_coin_or_exchange') && tests.includes('test_allocations_with_historical_positions_cannot_be_deleted')],
  ['No execution invocation in new endpoint or service', !/executeManual(Open|Close|ScaleIn)\s*\(|->execute\s*\(|::dispatch\s*\(|->dispatch\s*\(|->placeOrder\s*\(|->order\s*\(/.test(service + controller)],
  ['No manual coin order POST route', !/manual-coin-targets\/\{manualCoinTarget\}\/(?:open|close|scale-in|execute|submit)/.test(routes)],
];
let bad = 0;
console.log('PScriptLab Manual Multi-Coin Phase 2B-1 readiness preflight (read-only)');
for (const [label, ok] of checks) { console.log(`${ok ? 'PASS' : 'FAIL'}: ${label}`); if (!ok) bad++; }
if (bad) { console.error(`FAIL: ${bad} readiness source checks failed.`); process.exitCode = 1; }
else console.log('PASS: 12/12 source checks. PHPUnit and browser tests still required. Order submission remains disabled.');

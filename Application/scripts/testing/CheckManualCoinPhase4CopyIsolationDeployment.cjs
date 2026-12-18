#!/usr/bin/env node
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const app = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(app, p), 'utf8');
const svc = read('app/Services/TradingBots/BotManualCoinPhase4CopyIsolationReviewService.php');
const legacy = read('app/Services/TradingBots/BotCopyTradeExecutionService.php');
const preview = read('app/Services/TradingBots/BotManualCoinCopyRoutePreviewService.php');
const unit = read('tests/Feature/TradingBots/ManualMultiCoinPhase4CopyIsolationReviewTest.php');
const tests = [
 ['All five supported Futures drivers explicit', ['binance_futures','bybit_futures','bitget_futures','okx_futures','kucoin_futures'].every(x=>svc.includes(x))],
 ['Only prepared OPEN intents structurally reviewed', svc.includes("['open_long', 'open_short']") && svc.includes('STATUS_PREPARED')],
 ['Parent exact account/coin allocation bound', svc.includes('$allocation->exchange_api_key_id') && svc.includes('$allocation->symbol !== $symbol')],
 ['Child exact symbol enforced', svc.includes('$child->symbol !== $symbol')],
 ['Account owner and bot relationship checked', svc.includes('$account->user_id') && svc.includes('$child->parent_bot_id') && svc.includes('$child->share_id')],
 ['Explicit child and parent symbol permission', svc.includes('explicitSymbol($account, $symbol)') && svc.includes('explicitSymbol($sourceAccount, $symbol)')],
 ['DEMO only both sides', svc.includes('$sourceAccount->is_live') && svc.includes('$account->is_live') && svc.includes('$child->is_live')],
 ['Subscription and pause authorization', svc.includes('$copier->parent_paused_at') && svc.includes('$copier->share->isActive()') && svc.includes('subscription?->isActive()')],
 ['Opt-in for multi-exchange', svc.includes('allow_copier_multi_exchange') && svc.includes('$sourceDriver !== $childDriver')],
 ['One-way isolated scope required', svc.includes('MARGIN_MODE_ISOLATED') && svc.includes("$child->bot_type !== 'oneway'")],
 ['Duplicate child copier guarded', svc.includes('array_count_values') && svc.includes('Duplicate subscriptions')],
 ['Unattributed child open exposure blocks', svc.includes('BotPosition::query()') && svc.includes('Existing or unattributed child exposure')],
 ['Child unresolved intents block', svc.includes('UNRESOLVED_STATUSES')],
 ['All child routes bounded', svc.includes('MAX_COPIERS = 200') && svc.includes('route_scan_truncated')],
 ['Identity digest binds all parent and child IDs', ['parent_intent_id','source_allocation_id','source_account_id','child_bot_id','child_account_id','copier_id','source_symbol'].every(x => svc.includes("'"+x+"'"))],
 ['No signed fill or child execution authorization', svc.includes("'parent_fill_authenticated' => false") && svc.includes("'copy_execution_authorized' => false")],
 ['No child intent or job on route preview', svc.includes("'child_intent_created' => false") && svc.includes("'jobs_dispatched' => false")],
 ['Hard execution gate', svc.includes('public function submit(): never') && svc.includes('throw new LogicException')],
 ['No network/adapter/position mutation in review', !/->(placeMarketOrder|send|post|put|delete|dispatch|update|save|create)\s*\(/.test(svc) && !svc.includes('ExchangeManager') && !svc.includes('Http::')],
 ['Legacy manual-copy guard untouched', legacy.includes("array_key_exists('manual_coin_target_id', $context)") && legacy.includes("array_key_exists('manual_coin_target_id', $parentContext)")],
 ['Existing route preview remains read-only', preview.includes("'execution_enabled' => false")],
 ['Integration tests cover five venues and safety cases', ['all_five_futures_venues','wrong_coin','cross_exchange_requires','paused_subscription','duplicate_child_subscriptions','production_copy_submit'].every(x=>unit.includes(x))],
];
let failed = 0;
for (const [name, good] of tests) {
 console.log(`${good ? 'PASS' : 'FAIL'}: ${name}`);
 if (!good) failed++;
}
console.log(`Phase 4 copy-isolation preflight: ${tests.length - failed}/${tests.length}`);
console.log('READ-ONLY: no copied orders, authenticated parent fills, child intents, position booking or LIVE trading.');
if (failed) process.exit(1);

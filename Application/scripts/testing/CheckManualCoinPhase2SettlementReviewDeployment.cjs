#!/usr/bin/env node
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const calc = read('app/Services/TradingBots/BotManualCoinExactFillSetReview.php');
const service = read('app/Services/TradingBots/BotManualCoinSettlementReviewService.php');
const model = read('app/Models/BotManualCoinSettlementReview.php');
const migration = read('database/migrations/2026_11_02_160000_create_bot_manual_coin_settlement_reviews_table.php');
const unit = read('tests/Unit/TradingBots/ManualCoinExactFillSetReviewTest.php');
const feature = read('tests/Feature/TradingBots/ManualMultiCoinSettlementReviewTest.php');
const tests = [
 ['Five explicit futures venues', ['binance_futures','bybit_futures','bitget_futures','okx_futures','kucoin_futures'].every(x => calc.includes(x))],
 ['Hard rejects reverse single-leg settlement', calc.includes("['open_long', 'open_short', 'scale_in', 'close']") && calc.includes('two independent legs')],
 ['Fill list bounded at 128', calc.includes('MAX_TRADES = 128') && calc.includes('array_is_list')],
 ['Repeated native trade ID refused', calc.includes('isset($ids[$tradeId])')],
 ['All fill identities checked', ['exchange_order_id','symbol','side'].every(x => calc.includes(x))],
 ['Exact terminal quantity required', calc.includes('$sumQty !== $expectedQuantity') && calc.includes("'FILLED'")],
 ['Missing or non-USDT fee refused', calc.includes("$trade['fee_currency'] ?? null") && calc.includes("'USDT'")],
 ['Explicit signed funding and allocated entry fee', calc.includes("$bundle['funding_usdt']") && calc.includes('allocated_entry_fee_usdt')],
 ['No scientific or float amount coercion', !/\(float\)|floatval\(|is_numeric\(/.test(calc) && calc.includes('preg_match')],
 ['Fixed-point overflow guarded', calc.includes('PHP_INT_MAX') && calc.includes('multiplyScaled')],
 ['Math engine still no authoritative booking', calc.includes("'evidence_authenticated' => false") && calc.includes("'pnl_booked' => false")],
 ['No adapter or network in calculator or journal', !/ExchangeManager|placeMarketOrder|Http::|GuzzleHttp|curl_|queryOrder|->send\(/.test(calc+service)],
 ['DB locks before immutable review write', service.includes('lockForUpdate') && service.includes('DB::transaction')],
 ['Fence, account, owner and demo driver revalidated', service.includes('$this->fences->inspect') && service.includes('identity_digest') && service.includes('is_live !== false')],
 ['Review remains source-labelled unverified', service.includes('operator_supplied_unverified') && model.includes('unverified_review_only')],
 ['One review per fence, restrict-on-delete foreign keys', migration.includes("$table->unique('manual_coin_dispatch_fence_id'") && (migration.match(/restrictOnDelete/g)||[]).length === 2],
 ['Immutable model and disabled booking', model.includes('updating(') && model.includes('deleting(') && service.includes('AUTHENTICATED_BOOKING_ENABLED = false') && service.includes('function book(')],
 ['Neither service changes trading positions', !/BotPosition::|->position->|bot_positions|->placeMarketOrder\(/.test(service+calc)],
 ['Unit tests check five venues, full close, duplicates, fees, funding', ['test_all_five_venues','test_short_full_close','test_duplicate_native','test_non_usdt_fee','test_missing_funding'].every(x=>unit.includes(x))],
 ['Feature tests check idempotence, conflicts, LIVE drift and hard booking', ['test_replay_returns','test_conflicting_evidence','test_live_account','test_immutable_row'].every(x=>feature.includes(x))],
];
let failures=0;
for (const [name, ok] of tests) { console.log(`${ok ? 'PASS' : 'FAIL'}: ${name}`); if (!ok) failures++; }
console.log(`Phase 2 settlement review source checks: ${tests.length-failures}/${tests.length}`);
console.log('UNVERIFIED REVIEW ONLY: no authenticated fills, position booking, exchange submission, LIVE, copier or SL/TP.');
if (failures) process.exitCode=1;

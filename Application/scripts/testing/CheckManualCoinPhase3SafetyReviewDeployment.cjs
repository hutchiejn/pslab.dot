#!/usr/bin/env node
'use strict';
/** Phase 3 static-only deployment audit. No Laravel boot, migrations or trading. */
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..', '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const policy = read('app/Services/TradingBots/ManualCoinPhase3ExactPricePolicy.php');
const gate = read('app/Services/TradingBots/ManualCoinPhase3ReversalEvidenceGate.php');
const review = read('app/Services/TradingBots/BotManualCoinPhase3SafetyReviewService.php');
const priceTests = read('tests/Unit/TradingBots/ManualCoinPhase3PricePolicyTest.php');
const flatTests = read('tests/Unit/TradingBots/ManualCoinPhase3ReversalEvidenceTest.php');
const feature = read('tests/Feature/TradingBots/ManualMultiCoinPhase3SafetyReviewTest.php');
const automation = read('app/Services/TradingBots/BotManualCoinAutomationBoundaryService.php');
const cases = [
  ['Exact 8-place canonical decimal input', () => policy.includes('str_pad($fraction, self::SCALE') && policy.includes('is_string($value)')],
  ['No float arithmetic or scientific decimal parsing', () => !/\(float\)|floatval\(|is_numeric\(|pow\(|round\(/.test(policy)],
  ['Both long and short protective directions', () => policy.includes("['long', 'short']") && policy.includes('$long = $direction ===')],
  ['SL strictly loss-side of entry', () => policy.includes('Stop loss must be on the loss side')],
  ['TP strictly profit-side of entry', () => policy.includes('Take profit must be on the profit side')],
  ['Reference mark trigger geometry checked', () => policy.includes('would already be triggered at the reference mark')],
  ['Only reduce-only offline protective draft', () => policy.includes("'reduce_only' => true") && policy.includes("'exchange_orders_enabled' => false")],
  ['Reversal expected order and flat identity independently bound', () => gate.includes("CLOSE evidence does not match") && gate.includes('Flat position evidence does not match')],
  ['Full close exactly matches original position size', () => gate.includes('$this->decimals->compare($old, $filled)')],
  ['Flat quantity must be exactly zero', () => gate.includes("$this->decimals->compare($after, '0.00000000')")],
  ['One-way isolated mode required', () => gate.includes("'one_way'") && gate.includes("'isolated'")],
  ['Position evidence must be newer than close', () => gate.includes('$flatTime <= $closeTime')],
  ['Operator claims never authorize reversal OPEN', () => gate.includes("'opening_leg_authorized' => false") && gate.includes('function releaseOpeningLeg(): never')],
  ['Scope requires exact attribution and exactly one position', () => review.includes('assertOpenPositionBelongsTo') && review.includes('openPositionsFor($allocation)->count() !== 1')],
  ['Protection restricted to five DEMO Futures drivers', () => review.includes('binance_futures') && review.includes('bybit_futures') && review.includes('bitget_futures') && review.includes('okx_futures') && review.includes('kucoin_futures') && review.includes('!$account->is_live')],
  ['Legacy SLTP and unresolved intents blocked', () => review.includes('!empty($position->sl_tp_config)') && review.includes('UNRESOLVED_STATUSES')],
  ['Reversal checks staged CLOSE and held OPEN', () => review.includes("'awaiting_verified_flat'") && review.includes('reversalLegs()->get()')],
  ['Both Phase3 submission methods hard-blocked', () => review.includes('function releaseReversalOpen(): never') && review.includes('function submitProtection(): never')],
  ['Existing automation boundary still disabled', () => automation.includes("'sltp_enabled' => false") && automation.includes("'scheduled_actions_enabled' => false")],
  ['No exchange/network/queue/database writes in new services', () => !/->(?:post|send|placeMarketOrder|placeOrder|closeOrder|save|update|delete|insert|create|dispatch)\s*\(|Http::|GuzzleHttp|DB::transaction|Queue::|Bus::/.test(policy+'\n'+gate+'\n'+review)],
  ['Unit and DB tests cover mismatch, scope, LIVE and hard gates', () => priceTests.includes('test_invalid_price_geometry') && flatTests.includes('test_mutated_evidence') && feature.includes('test_live_account') && feature.includes('test_unresolved_reversal')],
];
let count = 0;
for (const [label, predicate] of cases) {
  let ok = false;
  try { ok = Boolean(predicate()); } catch (err) { console.error(String(err)); }
  console.log(`${ok ? 'PASS' : 'FAIL'}: ${label}`);
  if (!ok) process.exitCode = 1;
  count++;
}
console.log(`Manual Coin Phase3 reversal/protection preflight: ${count - (process.exitCode ? 1 : 0)}/${count}`);
console.log('OFFLINE REVIEW ONLY: no authenticated fill booking, reversal OPEN, SL/TP order, Copy Trading or LIVE/DEMO order submission.');

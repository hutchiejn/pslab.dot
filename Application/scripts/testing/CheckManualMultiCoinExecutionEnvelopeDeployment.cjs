#!/usr/bin/env node
'use strict';
// Read-only Phase 2B-2B1 source contract checks. Does not connect to any exchange.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..', '..');
const read = rel => fs.readFileSync(path.join(root, rel), 'utf8');
const checks = [
  ['Existing intent staging and hard submit gate retained', () => {
    const s = read('app/Services/TradingBots/BotManualCoinTradeIntentService.php');
    return s.includes('function stage(') && s.includes('function cancel(')
      && s.includes('function execute(') && s.includes('throw new LogicException');
  }],
  ['Deterministic account/coin-specific client order reference', () => {
    const s = read('app/Services/TradingBots/BotManualCoinExecutionEnvelopeService.php');
    return s.includes('function clientOrderId(') && s.includes('hash(\'sha256\'')
      && s.includes('$intent->exchange_api_key_id') && s.includes('$intent->symbol')
      && s.includes('base_convert(');
  }],
  ['Intent snapshot revalidated against current allocation', () => {
    const s = read('app/Services/TradingBots/BotManualCoinExecutionEnvelopeService.php');
    return ['margin_amount', 'leverage', 'exchange_api_key_id', 'manual_coin_target_id', 'bot_position_id', 'symbol']
      .every(x => s.includes(x));
  }],
  ['Only inspected intent excluded from unresolved check', () => {
    const s = read('app/Services/TradingBots/BotManualCoinTradePreparationService.php');
    return s.includes('?int $excludeIntentId = null')
      && s.includes("->where('id', '!=', $excludeIntentId)")
      && s.includes('UNRESOLVED_STATUSES');
  }],
  ['Strict coin/account position verification preserved', () => {
    const s = read('app/Services/TradingBots/BotManualCoinPositionScopeService.php');
    return s.includes('function assertOpenPositionBelongsTo(')
      && s.includes("->where('execution_symbol', $allocation->symbol)");
  }],
  ['Exchange response must have normalized FILLED proof', () => {
    const s = read('app/Services/TradingBots/BotManualCoinFillEvidenceService.php');
    return s.includes("$status !== 'FILLED'") && s.includes('normalized_order')
      && s.includes('hash_equals(') && s.includes('canonical symbol evidence is missing')
      && s.includes('filled_quantity') && s.includes('average_fill_price');
  }],
  ['Submission and accounting remain disabled', () => {
    const s = read('app/Services/TradingBots/BotManualCoinExecutionEnvelopeService.php');
    return s.includes('SUBMISSION_ENABLED = false') && s.includes('function submit(')
      && s.includes('throw new \\LogicException(')
      && s.includes("'quantity_resolved' => false")
      && s.includes("'order_submitted' => false");
  }],
  ['Read-only operator diagnostic present', () => {
    const s = read('app/Console/Commands/ReviewManualCoinTradeIntent.php');
    return s.includes('bots:review-manual-coin-intent')
      && s.includes('$envelopes->inspect($intent)')
      && s.includes('READ ONLY:');
  }],
  ['No new order-submitting HTTP routes', () => {
    const s = read('routes/web.php');
    return s.includes('manual-coin-trade-intents.stage')
      && !s.includes('manual-coin-trade-intents.submit')
      && !s.includes('manual-coin-trade-intents.execute');
  }],
  ['No new exchange adapters, queue jobs, webhook or copier modifications', () => {
    const a = read('app/Services/TradingBots/BotManualCoinExecutionEnvelopeService.php');
    const b = read('app/Services/TradingBots/BotManualCoinFillEvidenceService.php');
    return !/->placeMarketOrder\(|->queryOrder\(|->dispatch\(|::dispatch\(|->propagateToChildren\(/.test(a+b);
  }],
  ['New PHPUnit tests cover intent review and evidence rejection', () => {
    const s = read('tests/Feature/TradingBots/ManualMultiCoinExecutionEnvelopeTest.php');
    return s.includes('test_prepared_open_gets_stable_client_reference')
      && s.includes('test_same_symbol_different_account')
      && s.includes('test_uncertain_partial_missing_identity')
      && s.includes('test_scale_in_and_close_require_matching_staged_position');
  }],
];
let passed = 0;
for (const [name, validate] of checks) {
  try {
    if (validate()) { console.log('PASS:', name); passed++; }
    else console.log('FAIL:', name);
  } catch (e) { console.log('FAIL:', name, e.message); }
}
console.log(`PScriptLab Phase 2B-2B1 preflight: ${passed}/${checks.length} checks.`);
console.log('This is static source verification only. PHPUnit, adapter tests and DEMO are still required. Exchange submission is disabled.');
if (passed !== checks.length) process.exitCode = 1;

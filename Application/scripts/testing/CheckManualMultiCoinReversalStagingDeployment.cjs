#!/usr/bin/env node
'use strict';
// Read-only source contract checks; these do not prove exchange execution safety.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..', '..');
const text = p => fs.readFileSync(path.join(root, p), 'utf8');
const intent = text('app/Services/TradingBots/BotManualCoinTradeIntentService.php');
const envelope = text('app/Services/TradingBots/BotManualCoinExecutionEnvelopeService.php');
const plan = text('app/Services/TradingBots/BotManualCoinTradePreparationService.php');
const reversal = text('app/Services/TradingBots/BotManualCoinReversalRehearsalService.php');
const cases = [
  ['Durable two-leg migration with uniqueness', () => {
    const s = text('database/migrations/2026_10_28_170000_create_bot_manual_coin_reversal_legs_table.php');
    return s.includes('bot_manual_coin_reversal_legs') && s.includes("['manual_coin_trade_intent_id', 'leg']") && s.includes('client_order_id');
  }],
  ['Typed leg model with opposite-opening hold', () => {
    const s = text('app/Models/BotManualCoinReversalLeg.php');
    return s.includes('AWAITING_VERIFIED_FLAT') && s.includes('reduce_only');
  }],
  ['One atomic parent intent with two staged legs', () => intent.includes("$action === 'reverse'") && intent.includes("$intent->reversalLegs()->create(") && intent.includes('DB::transaction(')],
  ['Reversal requires exact current position', () => intent.includes("['scale_in', 'close', 'reverse']") && intent.includes('assertOpenPositionBelongsTo')],
  ['Migration is mandatory for staging', () => intent.includes("Schema::hasTable('bot_manual_coin_reversal_legs')")],
  ['Idempotency and cancellation remain guarded', () => intent.includes("$existing->reversalLegs()->count() !== 2") && intent.includes('BotManualCoinReversalLeg::CANCELLED')],
  ['Distinct deterministic IDs for each leg', () => envelope.includes('reversalClientOrderId(') && envelope.includes("$leg === 'close' ? 'c' : 'o'")],
  ['Changed/missing leg is blocked by envelope', () => envelope.includes('Reversal requires exactly two immutable durable legs') && envelope.includes('Reversal ' + "'" + ' . strtoupper($leg)')],
  ['Review blocks spot reversal and missing positions', () => plan.includes("'reverse' => $this->action($reverseBlockers)") && plan.includes('Spot accounts cannot reverse')],
  ['Operator preview shows reduce-only close and held open', () => reversal.includes("'reduce_only' => true") && reversal.includes("'opening_leg_authorized' => false") && reversal.includes('requires_verified_flat_exchange_position')],
  ['Accounting blocks single-fill reversal projection', () => text('app/Services/TradingBots/BotManualCoinAccountingRehearsalService.php').includes('Reversal accounting requires separate verified CLOSE and OPEN fills')],
  ['Owner-checked POST stages only and UI remains review-only', () => {
    const c=text('app/Http/Controllers/User/BotManualCoinTargetController.php');
    const ui=text('resources/views/user/bots/partials/manual-coin-targets.blade.php');
    return c.includes('in:open_long,open_short,scale_in,close,reverse') && c.includes("'order_submitted' => false")
      && ui.includes('REVERSE · Close then opposite OPEN') && !ui.includes('data-manual-coin-submit-order');
  }],
  ['Submission remains permanently disabled in both services', () => envelope.includes('SUBMISSION_ENABLED = false') && intent.includes('Manual multi-coin exchange submission is disabled')],
  ['New isolated PHPUnit tests included', () => {
    const s=text('tests/Feature/TradingBots/ManualMultiCoinReversalStagingTest.php');
    return s.includes('test_long_reversal_stages_exactly_two') && s.includes('test_spot_disabled_wrong_coin') && s.includes('test_reversal_never_submits');
  }],
];
let pass=0;
for (const [label, check] of cases) {
 try { if (check()) { console.log('PASS:',label); pass++; } else console.log('FAIL:', label); }
 catch(e){console.log('FAIL:',label,e.message)}
}
console.log(`PScriptLab Multi-Coin REVERSAL staging preflight: ${pass}/${cases.length}. No exchange submission enabled.`);
process.exitCode=pass===cases.length?0:1;

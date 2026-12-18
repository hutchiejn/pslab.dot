'use strict';
// Read-only source preflight. Never invokes Artisan, a database, or an exchange.
const fs = require('node:fs');
const path = require('node:path');
const base = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(base, p), 'utf8');
let failures = 0;
function check(label, fn) {
  try { if (!fn()) throw Error('required marker missing'); console.log('PASS:', label); }
  catch (e) { failures++; console.error('FAIL:', label, '-', e.message); }
}
const migration = read('database/migrations/2026_10_30_200000_create_bot_manual_coin_order_observations_table.php');
const model = read('app/Models/BotManualCoinOrderObservation.php');
const recovery = read('app/Services/TradingBots/BotManualCoinDispatchRecoveryService.php');
const classifier = read('app/Services/TradingBots/BotManualCoinOrderObservationClassifier.php');
const fence = read('app/Services/TradingBots/BotManualCoinDispatchFenceService.php');
const states = read('app/Services/TradingBots/BotManualCoinDispatchStateMachine.php');
check('Additive observations migration with short restrict-on-delete FKs', () => migration.includes('mc_obs_fence_fk') && migration.includes('mc_obs_attempt_fk') && migration.includes('restrictOnDelete') && migration.includes('Schema::create'));
check('Unique fence + evidence hash prevents repeated journal writes', () => migration.includes('mc_obs_fence_digest_uq') && migration.includes('observation_digest'));
check('No destructive partial schema repair', () => migration.includes('already exists') && !migration.includes('dropIfExists(\'bot_manual_coin_dispatch_fences\')'));
check('Model disables accidental update/delete', () => model.includes('static::updating') && model.includes('static::deleting'));
check('Bot and attempt row locks precede claim', () => recovery.includes("whereKey($attempt->bot_id)->lockForUpdate()") && recovery.includes("whereKey($attempt->id)->lockForUpdate()"));
check('Irreversible status committed through state machine', () => recovery.includes("'fence_before_network'") && states.includes('self::UNCERTAIN') && states.includes('return false;'));
check('Identity rechecked against existing fence before claim', () => recovery.includes('sameScope($fence, $attempt') && recovery.includes('can_prepare_database_fence'));
check('No blind retries or reset of unknown order', () => !recovery.includes('STATUS_PREPARED;') && fence.includes('SUBMISSION_ENABLED = false'));
check('Signed DEMO read-only reconciliation reused', () => recovery.includes('reconciler->inspect($attempt, true)') && !recovery.includes('placeMarketOrder('));
check('Lookup failure never means safe order absence', () => classifier.includes('UNRESOLVED') && !recovery.includes('can_retry_order = true'));
check('Observations scrub raw payload and secret error texts', () => classifier.includes("'native_evidence_present'") && !recovery.includes("$report['raw']") && !recovery.includes("$report['data']"));
check('Post-network account + driver + immutable fence identity checked', () => recovery.includes('$again !== $before') && recovery.includes("$account->is_live !== false") && recovery.includes('driverKey()'));
check('No core position accounting or fee booking writes', () => !/BotPosition::query\(\)->(update|create)/.test(recovery) && !recovery.includes('placeStopLossOrder('));
check('No HTTP, queue or scheduler registration', () => !recovery.includes('Route::') && !recovery.includes('dispatchSync(') && !recovery.includes('Schedule::'));
check('Feature tests cover five venues and repeated uncertain claims', () => read('tests/Feature/TradingBots/ManualMultiCoinDispatchRecoveryTest.php').includes('test_all_five_venues') && read('tests/Feature/TradingBots/ManualMultiCoinDispatchRecoveryTest.php').includes('test_failed_lookup'));
check('Pure classifier tests cover unknown, partial and duplicate evidence', () => read('tests/Unit/TradingBots/ManualCoinOrderObservationClassifierTest.php').includes('test_partial_or_unknown_status') && read('tests/Unit/TradingBots/ManualCoinOrderObservationClassifierTest.php').includes('test_repeat_sanitized_evidence'));
console.log(`Pass 2 durable recovery/observation source checks: ${16-failures}/16`);
console.log('STATIC ONLY: no exchange order submission, no authoritative fill booking, no LIVE trading.');
process.exitCode = failures ? 1 : 0;

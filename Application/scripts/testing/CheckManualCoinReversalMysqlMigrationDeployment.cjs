#!/usr/bin/env node
'use strict';
// READ-ONLY source verification; does not access the database or change migrations.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..', '..');
const m = fs.readFileSync(path.join(root, 'database/migrations/2026_10_28_170000_create_bot_manual_coin_reversal_legs_table.php'), 'utf8');
const checks = [
  ['Short explicit MySQL foreign-key name', () => m.includes("$table->foreign('manual_coin_trade_intent_id', 'mc_rev_intent_fk')") && 'mc_rev_intent_fk'.length <= 64],
  ['Correct parent key and restrict-on-delete', () => m.includes("->references('id')->on('bot_manual_coin_trade_intents')") && m.includes('->restrictOnDelete()')],
  ['No inferred overlong foreign-key constraint', () => !m.includes("->constrained('bot_manual_coin_trade_intents')")],
  ['Fail-closed on existing partial table', () => m.includes("Schema::hasTable('bot_manual_coin_reversal_legs')") && m.includes('already exists while its migration is pending')],
  ['No automatic table destruction or destructive repair', () => !m.includes('Schema::drop(') && m.indexOf('Schema::dropIfExists(') > m.indexOf('public function down()')],
  ['Existing two-leg unique key preserved', () => m.includes("$table->unique(['manual_coin_trade_intent_id', 'leg'], 'manual_coin_reverse_one_leg_each')")],
];
let count = 0;
for (const [label, test] of checks) {
  try { if (test()) { ++count; console.log('PASS:', label); } else { console.error('FAIL:', label); } }
  catch (e) { console.error('FAIL:', label, e.message); }
}
console.log(`Reversal MySQL migration source preflight: ${count}/${checks.length}`);
console.log('Read-only checks. Back up and review partial table before rerunning migration.');
process.exitCode = count === checks.length ? 0 : 1;

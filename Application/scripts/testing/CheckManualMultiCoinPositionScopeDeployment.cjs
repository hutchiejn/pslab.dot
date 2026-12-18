#!/usr/bin/env node
'use strict';
/** Read-only structural preflight. Does not claim actual trading safety. */
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '..', '..');
const checks = [
  ['Additive nullable position identity migration', 'database/migrations/2026_10_27_180000_add_manual_coin_identity_to_bot_positions.php', ["'manual_coin_target_id'", "'execution_symbol'", "'execution_exchange_api_key_id'", '->nullable()', 'bot_position_coin_account_lookup']],
  ['Position ownership model and relationships', 'app/Models/BotPosition.php', ["'manual_coin_target_id'", "'execution_symbol'", "'execution_exchange_api_key_id'", 'function manualCoinTarget()', 'function executionExchangeAccount()']],
  ['Strict account and symbol scoped position lookup', 'app/Services/TradingBots/BotManualCoinPositionScopeService.php', ["where('bot_id'", "where('manual_coin_target_id'", "where('execution_exchange_api_key_id'", "where('execution_symbol'", "whereNull('price_exit')", 'assertPositionBelongsTo(']],
  ['Unattributed legacy positions fail closed', 'app/Services/TradingBots/BotManualCoinPositionScopeService.php', ['unscoped_or_mismatched_open_positions', 'scope_review_required', 'open_position_sample_truncated', "'execution_enabled' => false"]],
  ['Owner-restricted read-only scope API', 'app/Http/Controllers/User/BotManualCoinTargetController.php', ['function scopeAudit(', 'response()->json($scope->audit($bot))', 'abort_unless($bot instanceof Bot']],
  ['Scope audit route separate from legacy trading', 'routes/web.php', ['manual-coins/scope-audit', "BotManualCoinTargetController@scopeAudit", "'BotController@openPosition'", "'BotController@scaleIn'"]],
  ['Manager audit is on-demand not page-load', 'resources/views/user/bots/manual-coins.blade.php', ['manual-coins.scope-audit', 'Read-only position ownership audit']],
  ['Read-only audit operator command', 'app/Console/Commands/AuditManualCoinPositionScope.php', ['bots:audit-manual-coin-scope', '$scope->audit($bot)', 'READ ONLY']],
  ['Isolation regression tests included', 'tests/Feature/TradingBots/ManualMultiCoinPositionIsolationFoundationTest.php', ['test_btc_and_eth_across_accounts_are_never_cross_selected', 'test_wrong_coin_account_and_missing_identity_fail_closed', 'test_additive_identity_is_nullable_and_does_not_relabel_historical_positions']],
];
let failures = 0;
console.log('PScriptLab Manual Multi-Coin Phase 2A position-identity preflight (read-only)');
for (const [label, relative, markers] of checks) {
  const file = path.join(root,relative);
  let text;
  try { text = fs.readFileSync(file,'utf8'); }
  catch { failures++; console.log(`FAIL: ${label}\n  Missing file: ${relative}`); continue; }
  const missing = markers.filter(m=>!text.includes(m));
  if(missing.length) { failures++; console.log(`FAIL: ${label}\n  Missing markers: ${missing.join(', ')}`); }
  else console.log(`PASS: ${label}`);
}
// Explicitly verify that the new controller exposes no multi-coin execution endpoint.
const routes = fs.readFileSync(path.join(root,'routes/web.php'),'utf8');
if (/manual-coins\/(?:open|close|scale-in|execute)/.test(routes)) { failures++; console.log('FAIL: Multi-coin order route unexpectedly enabled'); }
else console.log('PASS: Multi-coin order submission remains disabled');
if(failures) { console.error(`FAILED: ${failures} component(s).`); process.exitCode=1; }
else console.log('PASS: all 10 position-scope source checks. Run migration review, PHPUnit, and read-only DB audit before further work.');

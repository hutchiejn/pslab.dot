'use strict';
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = name => fs.readFileSync(path.join(root, name), 'utf8');
const execution = read('app/Services/TradingBots/BotManualCoinDemoExecutionService.php');
const transport = read('app/Services/TradingBots/BotManualCoinRestrictedDemoPost.php');
const accounting = read('app/Services/TradingBots/BotManualCoinVerifiedAccountingService.php');
const migration = read('database/migrations/2026_11_02_180000_create_manual_coin_demo_accounting.php');
const tests = read('tests/Feature/TradingBots/ManualMultiCoinAuthenticatedDemoLifecycleTest.php');
const controller = read('app/Http/Controllers/User/BotManualCoinDemoController.php');
const settings = read('app/Services/TradingBots/BotSettingsService.php');
const checks = [
  ['DEMO defaults off with separate operator and account allow lists', /DEMO_EXECUTION_ENABLED', false/.test(read('config/manual_coin_execution.php')) && execution.includes('->manualCoinDemoSettings()') && execution.includes("$policy['operator_ids']") && execution.includes("$policy['account_ids']")],
  ['Explicit admin DEMO policy is shared and freshly rechecked before wire claims', settings.includes('function manualCoinDemoSettings(') && settings.includes("Settings::query()->where('key', 'trading_bots')->sharedLock()->first(['value'])") && transport.includes('->manualCoinDemoSettings()') && read('resources/views/admin/bots/testing-access.blade.php').includes('manual_coin_demo[demo_enabled]') && tests.includes('test_admin_revocation_after_execution_commit_prevents_the_wire_claim')],
  ['LIVE, absent consent, and unsupported venues fail closed', execution.includes('!$consent') && execution.includes('$account->is_live !== false') && execution.includes("['binance_futures', 'bybit_futures', 'bitget_futures', 'okx_futures']")],
  ['Exchange resolution uses the existing manager and capability contract', read('app/Services/Exchanges/ExchangeManager.php').includes('ProvidesManualCoinDemoExecution') && execution.includes('->manualCoinDemoForAccount(')],
  ['Existing intent, compiler, signer and write-ahead fence reused', ['->reserve(', '->compile(', '->sign(', '->markSendMayHaveOccurred('].every(s => execution.includes(s))],
  ['Outermost commit and durable single wire claim precede POST', transport.includes('transactionLevel() !== 0') && transport.includes('$row->wire_claimed_at !== null') && transport.indexOf('$row->wire_claimed_at = now()') < transport.indexOf("->send('POST'")],
  ['Signed identity, certification lifetime and current credentials rechecked', ['signed_request_digest', 'certified_at_ms', 'credentialDigest', 'fence_digest'].every(s => transport.includes(s))],
  ['Acknowledgement never books a position or enables a retry', execution.includes("'position_accounted' => false") && execution.includes("'retry_allowed' => false")],
  ['Accounting fetches evidence itself and has no public array booking API', /public function reconcile\(BotManualCoinDemoExecution \$execution\): array/.test(accounting) && accounting.includes('->evidence($account, $attempt)') && accounting.includes('private function bookEvidence(')],
  ['Fill and funding uniqueness scoped to account and symbol', migration.includes("['exchange_api_key_id', 'symbol', 'trade_id']") && migration.includes("['exchange_api_key_id', 'symbol', 'native_id']")],
  ['Exact arithmetic and transactional account/position locks', accounting.includes('bcadd(') && accounting.includes('bcdiv(') && accounting.includes('lockForUpdate()') && !/\(float\)/.test(accounting)],
  ['Unverified review booking remains denied', /public function book\([\s\S]*?\): never/.test(read('app/Services/TradingBots/BotManualCoinSettlementReviewService.php'))],
  ['Reversal requires settled close, accounting, and independent flat before continuation', execution.includes("$close['status'] !== 'settled'") && execution.includes("!$close['funding_verified']") && execution.includes('continuation_intent_id') && execution.includes('return $this->execute($continuation')],
  ['Legacy mutation guard and existing execution locks retained', read('app/Services/TradingBots/BotOrderExecutionService.php').includes('A manual coin intent requires completion') && execution.includes("'bot_execution_'")],
  ['Owner checks on endpoints; background work needs a separate default-off gate', controller.includes('private function assertOwner(') && controller.includes("'accepted'") && /BACKGROUND_ENABLED', false/.test(read('config/manual_coin_execution.php')) && read('app/Console/Commands/MaintainManualCoinDemo.php').includes("$policy['background_enabled'] !== true")],
  ['Private production HTTP has no event dispatcher; tests prohibit stray requests', read('app/Services/Exchanges/Support/ManualCoinAuthenticatedDemoRead.php').includes('new \\Illuminate\\Http\\Client\\Factory()') && tests.includes('test_private_production_http_factory_cannot_broadcast_sensitive_exchange_requests') && tests.includes('Http::preventStrayRequests()')],
  ['Real workflow, partial fills, reversals, timeout and ownership tests exist', ['test_owner_http_workflow', 'test_partial_close', 'test_reversal_closes', 'test_timeout_remains', 'test_unauthorized_owner'].every(s => tests.includes(s))],
  ['Release remains blocked with explicit implementation limits', read('app/Services/TradingBots/BotManualCoinPhase5ReleaseReadinessService.php').includes("'status' => 'BLOCKED'") && read('app/Services/TradingBots/BotManualCoinPhase5ReleaseReadinessService.php').includes("'external_demo_acceptance_recorded' => false")],
  ['Four native clients implement position protection and exact cancellation drafts', ['Binance','Bybit','Bitget','Okx'].every(v => { const s = read(`app/Services/Exchanges/${v}/${v}ManualCoinDemoClient.php`); return s.includes('implements ManualCoinDemoProtectionClient') && s.includes('function protectionDraft(') && s.includes('function cancellationDraft('); })],
  ['Protection cancellation is durably claimed and exact native children are bound', transport.includes('$row->cancel_claimed_at !== null') && transport.includes("$payload !== $expected['body']") && accounting.includes('execution_order_ids') && accounting.includes('native_execution_order_id')],
  ['Protective fill legs reconcile to one independently checked exposure batch', accounting.includes('Combined protective fills do not reconcile') && accounting.includes('private function reconcileProtectionPosition(')],
  ['Durable follower events and parent/child cycle identities have uniqueness constraints', read('database/migrations/2026_11_02_190000_create_manual_coin_copy_lifecycle.php').includes("['parent_execution_id', 'copier_id']") && read('database/migrations/2026_11_02_190000_create_manual_coin_copy_lifecycle.php').includes("['copier_id', 'parent_position_id']")],
  ['Follower consent/provenance and own credentials are checked again before wire claim', transport.includes('->assertChildIntent($attempt->intent)') && read('app/Services/TradingBots/BotManualCoinCopyExecutionService.php').includes('cross_exchange_authorized') && read('app/Services/TradingBots/BotManualCoinCopyExecutionService.php').includes('credentialDigest(')],
  ['Native partials, short protection, copied accounting and outbox crash regression checks exist', ['test_native_partial_stop', 'test_short_position_protection', 'test_settled_parent_creates', 'test_enabled_background_repairs', 'test_resuming_copy_grant'].every(s => tests.includes(s))],
  ['Legacy minute P&L and close fallback cannot overwrite the verified manual ledger', (read('app/Console/Commands/UpdateBotPositionsPnl.php').match(/whereNull\('manual_coin_target_id'\)/g) || []).length === 2 && read('app/Services/TradingBots/BotPositionCloseSyncService.php').includes("if ($position->manual_coin_target_id !== null) { return 'skipped'; }") && tests.includes('test_legacy_minute_pnl_and_close_sync')],
  ['Parent and follower workspaces share native protection controls', read('resources/views/user/bots/manual-coin-copy.blade.php').includes('manual-coin-position-protection') && read('resources/views/user/bots/partials/manual-coin-demo-lifecycle.blade.php').includes('manual-coin-position-protection') && tests.includes('test_follower_has_its_own_native')],
];
let failed = 0;
for (const [label, ok] of checks) {
  console.log(`${ok ? 'PASS' : 'FAIL'}: ${label}`);
  if (!ok) failed++;
}
console.log(`Authenticated DEMO lifecycle source preflight: ${checks.length - failed}/${checks.length}`);
console.log('Source checks are not DEMO acceptance. KuCoin remains disabled; four-venue protection/copy paths require external DEMO and MySQL concurrency verification. LIVE stays disabled.');
if (failed) process.exitCode = 1;

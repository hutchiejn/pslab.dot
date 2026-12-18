#!/usr/bin/env node
'use strict';
const fs = require('fs');
const path = require('path');
const base = path.resolve(__dirname, '../..');
const load = (name) => fs.readFileSync(path.join(base, name), 'utf8');
const s = load('app/Services/TradingBots/BotManualCoinPhase5ReleaseReadinessService.php');
const c = load('app/Console/Commands/AuditManualCoinReleaseReadiness.php');
const unit = load('tests/Unit/TradingBots/ManualCoinPhase5ReleasePolicyTest.php');
const feature = load('tests/Feature/TradingBots/ManualMultiCoinPhase5ReleaseReadinessTest.php');
const gate = (n) => load('app/Services/TradingBots/' + n + '.php');
const tests = [
 ['Five explicit Futures venues', () => ['binance_futures','bybit_futures','bitget_futures','okx_futures','kucoin_futures'].every(v => s.includes("'"+v+"'"))],
 ['All external acceptance categories are explicitly blocked', () => ['REAL_DEMO_SUBMISSION_NOT_CERTIFIED','KUCOIN_SUPPORTED_DEMO_ENDPOINT_UNAVAILABLE','MYSQL_CONCURRENCY_AND_CRASH_ACCEPTANCE_NOT_RECORDED','REVERSAL_EXCHANGE_ACCEPTANCE_NOT_RECORDED','NATIVE_PROTECTION_EXCHANGE_ACCEPTANCE_NOT_RECORDED','CROSS_EXCHANGE_COPY_ACCEPTANCE_NOT_RECORDED','FIVE_VENUE_DEMO_ACCEPTANCE_NOT_RECORDED','SECURITY_AND_ROLLBACK_SIGNOFF_NOT_RECORDED'].every(v=>s.includes(v))],
 ['No DEMO or LIVE authorization from audit', () => s.includes("'demo_orders_authorized' => false") && s.includes("'live_orders_authorized' => false")],
 ['No accounting, copier, reversal or SLTP authorization', () => ['position_booking_authorized','reversal_open_authorized','sltp_orders_authorized','copy_orders_authorized'].every(v=>s.includes("'"+v+"' => false"))],
 ['Audit itself forbids replay and rollout', () => s.includes("'rollback_or_retry_authorized' => false") && /function authorizeDemo\(\): never/.test(s) && /function authorizeLive\(\): never/.test(s)],
 ['Existing DEMO and booking hard gates inspected', () => ['BotManualCoinDemoAttemptService::SUBMISSION_ENABLED === false','BotManualCoinExecutionEnvelopeService::SUBMISSION_ENABLED === false','BotManualCoinRestrictedDemoPost::SUBMISSION_ENABLED === false','BotManualCoinOneShotDemoTransport::SUBMISSION_ENABLED === false','BotManualCoinSettlementReviewService::AUTHENTICATED_BOOKING_ENABLED === false'].every(v => s.includes(v))],
 ['Gate drift causes added release blocker', () => s.includes('HARD_SUBMISSION_OR_BOOKING_GUARD_REGRESSION') && s.includes('if (!$hardGatesClosed)')],
 ['Required migration-backed tables checked', () => ['bot_manual_coin_trade_intents','bot_manual_coin_execution_attempts','bot_manual_coin_dispatch_fences','bot_manual_coin_order_observations','bot_manual_coin_settlement_reviews'].every(v=>s.includes("'"+v+"'"))],
 ['Read-only DB aggregation, not row enumeration', () => s.includes('Schema::hasTable(') && s.includes('DB::table(') && /->count\(\)/.test(s) && !/DB::(?:insert|update|delete|statement|transaction)\(/.test(s) && !/->(?:update|insert|create|save|delete|truncate)\(/.test(s)],
 ['No raw account credentials, query errors or API responses', () => !/\$e->getMessage\(\)|\$exception->getMessage\(\)|api_key|api_secret|passphrase|credentials|raw_payload|client_order_id/.test(s.replace(/\/\*[\s\S]*?\*\//g,''))],
 ['Unexpected DB errors sanitized and fail closed', () => s.includes('catch (\\Throwable)') && s.includes("'DATABASE_INSPECTION_FAILED'") && s.includes("'database_status'] = 'unavailable'")],
 ['Unresolved/uncertain dispatch counts reported', () => s.includes('UNRESOLVED_DISPATCHES_REQUIRE_INDIVIDUAL_RECONCILIATION') && s.includes('BotManualCoinDispatchFence::STATUS_SEND_UNCERTAIN')],
 ['No real network or queue from new service', () => !/Guzzle|Http::|curl_|Client\(|dispatch\(|Queue::|Bus::|ExchangeManager/.test(s)],
 ['CLI command read-only and nonzero when BLOCKED', () => c.includes('bots:audit-manual-coin-release') && c.includes('return self::FAILURE;') && !c.includes('return self::SUCCESS;')],
 ['Machine-readable JSON mode without raw messages', () => c.includes('{--json') && c.includes('JSON_THROW_ON_ERROR') && !/getMessage\(\)|exception/.test(c)],
 ['No new HTTP route, scheduler, or queue registration', () => !load('routes/web.php').includes('audit-manual-coin-release') && !load('app/Console/Kernel.php').includes('audit-manual-coin-release')],
 ['Existing transport gates remain disabled', () => ['BotManualCoinDemoAttemptService','BotManualCoinExecutionEnvelopeService','BotManualCoinRestrictedDemoPost','BotManualCoinOneShotDemoTransport'].every(n=>/public const SUBMISSION_ENABLED = false;/.test(gate(n)))],
 ['Existing accounting still unverified', () => gate('BotManualCoinSettlementReviewService').includes('public const AUTHENTICATED_BOOKING_ENABLED = false;') && /function book\([\s\S]*?\): never/.test(gate('BotManualCoinSettlementReviewService'))],
 ['Reversal OPEN remains blocked', () => /function releaseOpeningLeg\(\): never/.test(gate('ManualCoinPhase3ReversalEvidenceGate'))],
 ['Independent SLTP and copier execution still blocked', () => /function submitProtection\(\): never/.test(gate('BotManualCoinPhase3SafetyReviewService')) && /function submit\(\): never/.test(gate('BotManualCoinPhase4CopyIsolationReviewService'))],
 ['Standalone release policy regression test present', () => unit.includes('test_release_blockers_explicitly_include_every_unfinished_lifecycle') && unit.includes('test_audit_cannot_authorize_live')],
 ['Feature checks no writes and CLI nonzero', () => feature.includes('DB::listen') && feature.includes('assertSame(1, $exit') && feature.includes("assertFalse($report['demo_orders_authorized'])")],
];
let failed=0;
for (const [name, check] of tests) {
  let ok = false;
  try {ok = Boolean(check());} catch (error) { console.error('CHECK ERROR: '+name+': '+error.message); }
  console.log((ok ? 'PASS: ' : 'FAIL: ')+name);
  if (!ok) failed++;
}
console.log(`Phase 5 release security preflight: ${tests.length - failed}/${tests.length}`);
console.log('BLOCKED BY DESIGN: never enables DEMO, LIVE, booking, reversal, protection or copied orders.');
if(failed) process.exitCode=1;

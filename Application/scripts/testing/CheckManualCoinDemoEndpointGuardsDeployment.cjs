#!/usr/bin/env node
'use strict';
// Static and read-only. No Laravel bootstrap, database, HTTP, or exchange order calls.
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '..', '..');
const get = p => fs.readFileSync(path.join(root, p), 'utf8');
const contract = get('app/Services/Exchanges/Contracts/VerifiesTestnetEndpoint.php');
const policy = get('app/Services/Exchanges/Support/ManualCoinDemoEndpointPolicy.php');
const bybit = get('app/Services/Exchanges/Bybit/Adapters/BybitFuturesAdapter.php');
const okx = get('app/Services/Exchanges/Okx/Adapters/OkxFuturesAdapter.php');
const kucoin = get('app/Services/Exchanges/Kucoin/Adapters/KucoinFuturesAdapter.php');
const okxSigner = get('app/Services/Exchanges/Okx/Adapters/Concerns/SignsOkxRequests.php');
const inspector = get('app/Services/TradingBots/BotManualCoinDemoMarketAccountInspectionService.php');
const tests = get('tests/Feature/TradingBots/ManualMultiCoinDemoEndpointGuardsTest.php');
const probes = [['Bybit', bybit], ['OKX', okx], ['KuCoin', kucoin]];
const checks = [
 ['Explicit independent read-only endpoint contract', contract.includes('assertTestnetEndpoint(ExchangeApiKey $account)')],
 ['All three Futures adapters implement guard', probes.every(([,s]) => /implements ExchangeAdapter, VerifiesTestnetEndpoint/.test(s) && s.includes('public function assertTestnetEndpoint('))],
 ['LIVE and ambiguous account state refused', probes.every(([,s]) => s.includes('$account->is_live !== false'))],
 ['HTTPS, exact hosts, no URL tricks', ['https', 'in_array', "isset($parts['port'])", "isset($parts['user'])", "isset($parts['pass'])", "isset($parts['query'])", "isset($parts['fragment'])", "($parts['path']"].every(m => policy.includes(m))],
 ['Bybit every configured/cached/fallback destination checked', bybit.includes('bybitSignedBaseUrls($account, self::EXCHANGE_NAME)') && bybit.includes('foreach ($candidates as $candidate)') && bybit.includes('api-testnet.bybit.com') && bybit.includes('api-demo.bybit.com') && !bybit.slice(bybit.indexOf('public function assertTestnetEndpoint'), bybit.indexOf('public function supportsNativeProtectionOrders')).includes('api.bybit.com')],
 ['OKX allowlisted shared hosts plus simulation header', okx.includes("'www.okx.com'") && okx.includes("'us.okx.com'") && okx.includes("'eea.okx.com'") && okx.includes('okxSignedHeaders($account') && okx.includes("['x-simulated-trading']") && okxSigner.includes("$headers['x-simulated-trading'] = '1'")],
 ['KuCoin signed GET only on official Futures sandbox', kucoin.includes("'api-sandbox-futures.kucoin.com'") && !kucoin.slice(kucoin.indexOf('public function assertTestnetEndpoint'),kucoin.indexOf('public function supportsNativeProtectionOrders')).includes('api-futures.kucoin.com')],
 ['Inspector still guards before signed GET', inspector.indexOf('$adapter->assertTestnetEndpoint($account)') < inspector.indexOf('$adapter->testConnection($account)') && inspector.includes('$account->is_live !== false')],
 ['Inspector remains hard disabled and diagnostic only', inspector.includes('SUBMISSION_ENABLED = false') && inspector.includes('orders_submitted') && inspector.includes('throw new \\LogicException')],
 ['New code does not modify order placement or route registrations', probes.every(([,s]) => s.includes('public function placeMarketOrder')) && !/->(?:placeMarketOrder|changeLeverage|addPositionMargin|cancelOpenOrders|placeStopLossOrder|placeTakeProfitOrder)\s*\(/.test(inspector)],
 ['Safety test includes fallback/unknown/OKX simulation/URL injection', ['test_bybit_rejects_cached_production_endpoint', 'test_all_three_refuse_live_and_unknown_account_modes', 'test_okx_demo_signed_get_header_is_always_one', 'test_url_policy_blocks_port_auth_path_query_fragment'].every(s => tests.includes(s))],
];
let bad=0;
for (const [label,ok] of checks) {console.log(`${ok?'PASS':'FAIL'}: ${label}`); if(!ok)bad++}
console.log(`Multi-exchange DEMO endpoint guard preflight: ${checks.length-bad}/${checks.length}`);
console.log('STATIC ONLY: Neither authenticated connectivity nor order permission established. Orders remain disabled.');
process.exitCode=bad?1:0;

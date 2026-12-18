#!/usr/bin/env node
'use strict';

// Offline source boundary check; no Laravel boot, network, migrations or secrets.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = (p) => fs.readFileSync(path.join(root, p), 'utf8');
const orchestration = read('app/Services/TradingBots/BotManualCoinOneShotMockDispatchFlow.php');
const fence = read('app/Services/TradingBots/BotManualCoinDispatchRecoveryService.php');
const signer = read('app/Services/Exchanges/Support/ManualCoinOneShotSignedRequestFactory.php');
const mock = read('app/Services/TradingBots/BotManualCoinOneShotDemoTransport.php');
const feature = read('tests/Feature/TradingBots/ManualMultiCoinOneShotMockDispatchFlowTest.php');
const assertions = [
 ['TESTING environment required before any work', /environment\('testing'\)/.test(orchestration) && orchestration.indexOf("environment('testing')") < orchestration.indexOf('->preview(')],
 ['Only Guzzle MockHandler is accepted', /MockHandler \$handler/.test(orchestration)],
 ['Draft checked before signer', orchestration.indexOf('->preview(') < orchestration.indexOf('->sign(')],
 ['Signer checked before irreversible claim', orchestration.indexOf('->sign(') < orchestration.indexOf('->markSendMayHaveOccurred(')],
 ['Uncertain committed before mock POST', orchestration.indexOf('->markSendMayHaveOccurred(') < orchestration.indexOf('->simulateSignedPost(')],
 ['Fence rechecked after claim', /STATUS_SEND_UNCERTAIN/.test(orchestration) && /dispatch_identity_digest/.test(orchestration) && /fence_id/.test(orchestration)],
 ['Real submission explicitly denied', /public function submit\([\s\S]*?\): never/.test(orchestration) && /throw new LogicException\('One-shot rehearsal cannot submit/.test(orchestration)],
 ['No embedded HTTP or exchange adapter', !/(?:new Client\(|Http::|->placeMarketOrder\(|->queryOrder\(|ExchangeManager|->request\('POST')/.test(orchestration)],
 ['Redacted result, not signed request', /'retry_allowed' => false/.test(orchestration) && /'position_accounted' => false/.test(orchestration) && !/return \$signed/.test(orchestration)],
 ['No position, P&L, SL/TP or copy mutation', !/(?:BotPosition|placeStopLossOrder|placeTakeProfitOrder|CopyTrade|->position\(\)|->placeMarketOrder\(|->submit\()/i.test(orchestration)],
 ['Durable DB transaction and lock exist', /DB::transaction/.test(fence) && /lockForUpdate\(\)/.test(fence)],
 ['Signed request factory remains disabled', /SUBMISSION_ENABLED = false/.test(signer) && /'submission_enabled' => false/.test(signer)],
 ['Mock-only transport remains disabled', /SUBMISSION_ENABLED = false/.test(mock) && /public function submit\(array \$signedRequest\): never/.test(mock)],
 ['No real network fallback in orchestration', !/(?:curl_|file_get_contents\(|stream_socket_|GuzzleHttp\\Client)/.test(orchestration)],
 ['Five venues tested as mock integration', /foreach \(array_keys\(self::HOSTS\)/.test(feature) && /binance/.test(feature) && /bybit/.test(feature) && /bitget/.test(feature) && /okx/.test(feature) && /kucoin/.test(feature)],
 ['In-memory callback proves fence-before-POST', /function \(RequestInterface \$request\)/.test(feature) && /STATUS_SEND_UNCERTAIN/.test(feature)],
 ['Timeout and replay rejection regressions included', /test_transport_exception_never_retries_or_rearms_dispatch/.test(feature) && /\$mock->count\(\)/.test(feature)],
 ['Wrong host, LIVE and tampered scope tested', /test_wrong_host/.test(feature) && /test_live_account_switch/.test(feature) && /test_tampered_worksheet/.test(feature)],
 ['Existing DB fixtures drop child observations before parent fence', [
   'ManualMultiCoinCrossExchangeReconciliationTest.php',
   'ManualMultiCoinDemoAttemptReservationTest.php',
   'ManualMultiCoinDispatchFenceTest.php',
   'ManualMultiCoinNativeOrderDraftTest.php',
   'ManualMultiCoinDemoReconciliationTest.php',
   'ManualMultiCoinDemoOrderPlanTest.php',
 ].every(f => {
   const code = read('tests/Feature/TradingBots/' + f);
   const child = code.indexOf("Schema::dropIfExists('bot_manual_coin_order_observations')");
   const parent = code.indexOf("Schema::dropIfExists('bot_manual_coin_dispatch_fences')");
   return child >= 0 && parent > child;
 })],
];
let good = 0;
for (const [label, pass] of assertions) {
  console.log(`${pass ? 'PASS' : 'FAIL'}: ${label}`);
  if (pass) good++;
}
console.log(`Manual Coin mock dispatch integration preflight: ${good}/${assertions.length}`);
console.log('TESTING + MockHandler ONLY: no actual DEMO/LIVE POST, verified fills, position booking, SL/TP or copy trading.');
if (good !== assertions.length) process.exitCode = 1;

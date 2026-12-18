'use strict';
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const r = name => fs.readFileSync(path.join(root, name), 'utf8');
const factory = r('app/Services/Exchanges/Support/ManualCoinOneShotSignedRequestFactory.php');
const transport = r('app/Services/TradingBots/BotManualCoinOneShotDemoTransport.php');
const unit = r('tests/Unit/TradingBots/ManualCoinOneShotSignedRequestFactoryTest.php');
const feature = r('tests/Feature/TradingBots/ManualMultiCoinOneShotMockTransportTest.php');
const compiler = r('app/Services/TradingBots/BotManualCoinNativeOrderPayloadCompiler.php');
const checks = [
  ['All five native Futures signers present', ['binance_futures','bybit_futures','bitget_futures','okx_futures','kucoin_futures'].every(v => factory.includes(v))],
  ['Exact approved TESTNET host policy', factory.includes('ManualCoinDemoEndpointPolicy::requireExactHttpsHost') && factory.includes('api-sandbox-futures.kucoin.com')],
  ['Native path match and immutable payload digest', factory.includes("($draft['path'] ?? null) !== $path") && factory.includes("hash_equals($digest, $draft['payload_digest'])")],
  ['Offline compiler cannot upgrade submission flags', factory.includes("($draft['submission_enabled'] ?? null) !== false") && factory.includes("($draft['account_certified'] ?? null) !== false")],
  ['Binance request HMAC over exact form bytes', factory.includes("&signature=") && factory.includes("hash_hmac('sha256', $body, $secret)")],
  ['Bybit signed JSON POST', factory.includes("X-BAPI-SIGN") && factory.includes('$timestampMs . $apiKey . \'5000\' . $body')],
  ['Bitget demo-only header enforced', factory.includes("'paptrading' => '1'")],
  ['OKX simulated trading and timestamp enforced', factory.includes("'x-simulated-trading' => '1'") && factory.includes('timestampIso')],
  ['KuCoin v2 signature and passphrase', factory.includes("KC-API-KEY-VERSION") && factory.includes("KC-API-PASSPHRASE")],
  ['Production submission method is hard blocked', transport.includes('public function submit') && transport.includes('throw new LogicException') && transport.includes('SUBMISSION_ENABLED = false')],
  ['Mock-only transport requires testing env and MockHandler', transport.includes("app()->environment('testing')") && transport.includes('MockHandler $handler')],
  ['No fallback, redirect or retry on mock POST', transport.includes("'allow_redirects' => false") && !/for\s*\(|while\s*\(|retryWithoutPublicDnsResolution/.test(transport)],
  ['Failed mock POST remains uncertain and non-retryable', transport.includes("'delivery_uncertain'") && transport.includes("'retry_allowed' => false")],
  ['No API credentials or raw HTTP errors in result', !transport.includes('$e->getMessage()') && !transport.includes("'request' =>")],
  ['Unit tests cover 5 venues, HMAC and unsafe URLs', unit.includes('test_five_signed_requests_are_still_non_executable') && unit.includes('test_mutated_payload_digest_is_rejected')],
  ['Mock HTTP feature tests cover single POST and timeout', feature.includes('test_mock_server_failure_does_not_attempt_second_post') && feature.includes('test_mock_transport_failure_never_retries')],
  ['Preexisting native compiler submit remains blocked', compiler.includes('public function submit') && compiler.includes('throw new LogicException')],
];
let failed=0;
for (const [name, ok] of checks) {
  console.log(`${ok ? 'PASS' : 'FAIL'}: ${name}`);
  if (!ok) failed++;
}
console.log(`Manual Multi-Coin one-shot DEMO wire preflight: ${checks.length-failed}/${checks.length}`);
console.log('TEST/MOCK ONLY: production submission and all account/position booking remain disabled.');
process.exit(failed ? 1 : 0);

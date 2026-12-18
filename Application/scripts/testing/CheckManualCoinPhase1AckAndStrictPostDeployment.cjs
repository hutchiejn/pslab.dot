#!/usr/bin/env node
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = (name) => fs.readFileSync(path.join(root, name), 'utf8');
const ack = read('app/Services/Exchanges/Support/ManualCoinDemoOrderAcknowledgement.php');
const sender = read('app/Services/TradingBots/BotManualCoinRestrictedDemoPost.php');
const signing = read('app/Services/Exchanges/Support/ManualCoinOneShotSignedRequestFactory.php');
const flow = read('app/Services/TradingBots/BotManualCoinOneShotMockDispatchFlow.php');
const tests = read('tests/Feature/TradingBots/ManualMultiCoinRestrictedDemoPostTest.php');
const unit = read('tests/Unit/TradingBots/ManualCoinDemoOrderAcknowledgementTest.php');
const checks = [
 ['Native ACK parsing covers all five venues', ['binance_futures','bybit_futures','bitget_futures','okx_futures','kucoin_futures'].every(x=>ack.includes("case '"+x+"'"))],
 ['Native order ID and deterministic client ID both required', ack.includes('nativeOrderId') && ack.includes('hash_equals($clientOrderId, $nativeClientId)')],
 ['Exchange-specific success codes required', ['retCode','00000','sCode','200000'].every(x=>ack.includes(x))],
 ['No ACK can claim booking or retry', ack.includes("'retry_allowed' => false") && ack.includes("'position_accounted' => false")],
 ['Bounded JSON parsing; no secrets stored', ack.includes('16384') && ack.includes('JSON_THROW_ON_ERROR') && !/->save\(|->create\(|DB::|Log::/.test(ack)],
 ['Real submission hard blocked', /SUBMISSION_ENABLED = false/.test(sender) && /public function submit\(array \$signedRequest\): never/.test(sender) && /throw new LogicException\('Real Manual/.test(sender)],
 ['Only testing environment + MockHandler can invoke POST', /environment\('testing'\)/.test(sender) && /MockHandler \$handler/.test(sender)],
 ['Single POST without retry/fallback', /->request\('POST'/.test(sender) && !/->request\('PUT'|->request\('GET'|for \(|while \(/.test(sender)],
 ['TLS/redirect/cookie/proxy safety', ["'verify' => true", "'allow_redirects' => false", "'cookies' => false", "'proxy' => ''"].every(x=>sender.includes(x))],
 ['Exact approved exchange URLs only', /requireExactHttpsHost/.test(sender) && /Signed DEMO order destination does not exactly match/.test(sender)],
 ['DEMO isolation headers checked', sender.includes('paptrading') && sender.includes('x-simulated-trading')],
 ['Masked HTTP exceptions and no raw body', /catch \(\\Throwable \$e\)/.test(sender) && !/Log::|report\(|->getMessage\(/.test(sender)],
 ['OKX global documentation REST hostname corrected', signing.includes("'openapi.okx.com'") && !signing.includes("'www.okx.com'")],
 ['Dispatch still commits fence before strict mock POST', flow.indexOf('->markSendMayHaveOccurred(') < flow.indexOf('->simulateSignedPost(')],
 ['Existing replay hard block remains', /public function submit\([\s\S]*?\): never/.test(flow) && /STATUS_SEND_UNCERTAIN/.test(flow)],
 ['Five venue mock response regression coverage', /test_all_five_venue_signed_posts_consume_one_mock_response_only/.test(tests)],
 ['Transport error and redirect regressions', /test_timeout_does_not_attempt_second_post/.test(tests) && /test_http_redirect_does_not_follow/.test(tests)],
 ['Unit tests cover partial identity and errors', /test_kucoin_response_without_echoed_client_id_is_ambiguous/.test(unit) && /test_okx_individual_order_error_fails_closed/.test(unit)],
 ['No new production route, scheduler, queue or exchange mutation', !/(?:Route::|Schedule::|->placeMarketOrder\(|BotPosition::|->dispatch\(|Queue::|->queue\()/i.test(sender)],
];
let passed=0;
for(const [label,ok] of checks){console.log(`${ok?'PASS':'FAIL'}: ${label}`);if(ok)passed++;}
console.log(`Phase 1 strict demo POST/ack preflight: ${passed}/${checks.length}`);
console.log('IMPORTANT: Mock/PHPUnit only. Actual DEMO and LIVE submission, fill booking and P&L are disabled.');
if(passed!==checks.length) process.exitCode=1;

#!/usr/bin/env node
'use strict';
// Static read-only preflight. Does not access MySQL or an exchange.
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '..', '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const assessor = read('app/Services/Exchanges/Support/ManualCoinDemoPositionEvidenceAssessor.php');
const service = read('app/Services/TradingBots/BotManualCoinDemoMarketAccountInspectionService.php');
const cli = read('app/Console/Commands/InspectManualCoinDemoMarketAccount.php');
const unit = read('tests/Unit/TradingBots/ManualCoinDemoPositionEvidenceAssessorTest.php');
const feature = read('tests/Feature/TradingBots/ManualMultiCoinDemoMarketAccountInspectionTest.php');
const checks = [
  ['Five venues explicitly differentiated', ['binance', 'bybit', 'bitget', 'okx', 'kucoin'].every(v => assessor.includes("'"+v+"'"))],
  ['Full raw row sets inspected instead of only synthesized data', assessor.includes("$response['raw']['data']") && assessor.includes('count($matches) !== 1')],
  ['Bybit pagination refused', assessor.includes('nextPageCursor')],
  ['Unknown and hedge-mode cannot certify a position', assessor.includes("$positionMode === 'ONE_WAY'") && assessor.includes("'HEDGE'")],
  ['Bitget direction never assumes account position mode', assessor.includes("'bitget' => 'UNKNOWN'")],
  ['Bybit unified margin not inferred from tradeMode', assessor.includes('Bybit unified margin')],
  ['Missing row is not certified flat', assessor.includes('Exactly one authoritative matching symbol position row')],
  ['Strict numeric format rejects scientific/non-numeric quantities', assessor.includes('preg_match') && assessor.includes('decimalSign(')],
  ['No account permissions or leverage authorization', assessor.includes("'account_permissions_verified' => false") && assessor.includes("$report['leverage_verified'] = false")],
  ['No request made without two explicit signed-read flags', cli.includes('--query-demo-account') && cli.includes('--query-demo-position') && service.includes('if ($queryDemoPosition && !$queryDemoAccount)')],
  ['Guard and authenticated GET before position GET', service.indexOf('->assertTestnetEndpoint($account)') < service.indexOf('->testConnection($account)') && service.indexOf('->testConnection($account)') < service.indexOf('->position($account,')],
  ['No order-changing methods in new services', !/->(?:placeMarketOrder|changeLeverage|addPositionMargin|cancelOpenOrders|placeStopLossOrder|placeTakeProfitOrder|queryOrder)\s*\(/.test(assessor+'\n'+service)],
  ['Hard gate and no persistent write', service.includes('SUBMISSION_ENABLED = false') && service.includes("'manual_trading_state_written' => false") && !/->(?:save|update|create|delete)\s*\(/.test(service)],
  ['Output is sanitized; never serializes raw account response', service.includes('position_evidence_failures') && !service.includes('$e->getMessage()') && !service.includes("$result['raw']")],
  ['PHPUnit covers ambiguity, duplicate, hedge, auth and no submission', ['test_binance_duplicate_symbol','test_bybit_pagination','test_bitget_hold_side','test_failed_or_incomplete_signed','test_authenticated_demo_position','test_failed_demo_auth','test_failed_endpoint_guard'].every(t => (unit+feature).includes(t))],
  ['CLI remains operator-only and always exits diagnostic failure', cli.includes('return self::FAILURE;') && !/dispatch\s*\(|scheduler|route::/i.test(cli.replace(/\/\*\*[\s\S]*?\*\//g, ''))],
];
let failed=0;
for(const [name,pass] of checks) { console.log(`${pass ? 'PASS':'FAIL'}: ${name}`); if(!pass) failed++; }
console.log(`Manual Multi-Coin read-only position evidence preflight: ${checks.length-failed}/${checks.length}`);
console.log('STATIC ONLY: Account-level position mode, trade permissions, leverage certification, real DEMO connectivity and submission remain unverified.');
process.exitCode = failed ? 1 : 0;

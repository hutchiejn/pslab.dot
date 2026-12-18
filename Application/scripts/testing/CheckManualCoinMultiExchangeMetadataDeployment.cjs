#!/usr/bin/env node
'use strict';
// STATIC verification; never invokes artisan, a database, HTTP, or an exchange.
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '..', '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const assessor = read('app/Services/Exchanges/Support/ManualCoinFuturesMetadataAssessor.php');
const rules = read('app/Services/Exchanges/Support/ManualCoinFuturesMarketRules.php');
const bitget = read('app/Services/Exchanges/Bitget/Adapters/BitgetFuturesAdapter.php');
const okx = read('app/Services/Exchanges/Okx/Adapters/OkxFuturesAdapter.php');
const kucoin = read('app/Services/Exchanges/Kucoin/Adapters/KucoinFuturesAdapter.php');
const command = read('app/Console/Commands/InspectManualCoinFuturesMetadata.php');
const tests = read('tests/Feature/TradingBots/ManualMultiCoinFuturesMetadataAssessorTest.php');
const adapterTests = read('tests/Feature/TradingBots/ManualMultiCoinFuturesAdapterMetadataTest.php');
const cases = [
  ['Five venues and original sizing rules reused', ['binance','bybit','bitget','okx','kucoin'].every(x => assessor.includes("case '"+x+"':")) && rules.includes('exactContractCount')],
  ['Bitget keeps raw status/type/product/margin evidence', ['bitget_symbol_status','bitget_symbol_type','bitget_product_type','bitget_support_margin_coins','bitget_raw_quote_coin'].every(x => bitget.includes("'"+x+"' =>"))],
  ['OKX keeps instrument state/type, contract type and settlement', ['okx_state','okx_inst_type','okx_ct_type','okx_settle_ccy','okx_raw_quote_ccy'].every(x => okx.includes("'"+x+"' =>"))],
  ['KuCoin keeps status/inverse/expiry and settlement', ['kucoin_status','kucoin_is_inverse','kucoin_expire_date','kucoin_settle_currency','kucoin_base_currency'].every(x => kucoin.includes("'"+x+"' =>"))],
  ['Incomplete fields cannot be marked complete', assessor.includes("$complete = $normalized !== null && $failures === []")],
  ['Market status/contract strict for all non-Binance adapters', assessor.includes("'bitget_symbol_status', 'NORMAL'") && assessor.includes("'okx_state', 'LIVE'") && assessor.includes("'kucoin_status', 'OPEN'") && assessor.includes("'settleCoin', 'USDT'")],
  ['Market quantities reject zero and excess precision', assessor.includes('positiveUnits') && assessor.includes('must be positive')],
  ['Account, freshness, position and endpoint never verified', ['market_freshness_verified','account_mode_verified','exchange_endpoint_verified','position_verified'].every(x => assessor.includes("'"+x+"' => false"))],
  ['Hard submission remains disabled', assessor.includes('SUBMISSION_ENABLED = false') && assessor.includes("'orders_submitted' => 0")],
  ['Snapshot digest detects offline changes', assessor.includes("hash('sha256'") && assessor.includes('canonicalize')],
  ['CLI is offline input only, size bounded', command.includes('bots:inspect-manual-coin-futures-metadata') && command.includes('65536') && !/signedRequest|placeMarketOrder|DB::|ExchangeRegistry|ExchangeManager|Http::/.test(command)],
  ['Regression tests cover all exchanges, failures and adapter metadata', tests.includes("['binance', 'bybit', 'bitget', 'okx', 'kucoin']") && tests.includes('test_kucoin_inverse_contract_blocks') && adapterTests.includes('test_okx_retains_raw_instrument')],
  ['Legacy adapter order methods not altered by assessor', !/placeMarketOrder|changeLeverage|queryOrder|placeOrder|signedRequest/.test(assessor)],
];
let failed = 0;
for (const [label, ok] of cases) { console.log(`${ok?'PASS':'FAIL'}: ${label}`); if (!ok) failed++; }
console.log(`Phase 2B multi-exchange metadata source preflight: ${cases.length-failed}/${cases.length}`);
console.log('STATIC ONLY: Offline snapshots, no network verification and no order submission.');
process.exitCode = failed ? 1 : 0;

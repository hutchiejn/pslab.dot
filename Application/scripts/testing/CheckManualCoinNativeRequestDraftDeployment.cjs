'use strict';
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const read = (name) => fs.readFileSync(path.join(root, name), 'utf8');
const compiler = read('app/Services/TradingBots/BotManualCoinNativeOrderPayloadCompiler.php');
const draft = read('app/Services/TradingBots/BotManualCoinNativeOrderDraftService.php');
const unit = read('tests/Unit/TradingBots/ManualCoinNativeOrderPayloadCompilerTest.php');
const feature = read('tests/Feature/TradingBots/ManualMultiCoinNativeOrderDraftTest.php');
const fence = read('app/Services/TradingBots/BotManualCoinDispatchFenceService.php');
const cases = [
  ['All five venue drafts', ['binance_futures','bybit_futures','bitget_futures','okx_futures','kucoin_futures'].every(x=>compiler.includes(x))],
  ['Exact native client order IDs', ['newClientOrderId','orderLinkId','clientOid','clOrdId'].every(x=>compiler.includes(x))],
  ['No legacy order adapter invocation', !/->placeMarketOrder\(|->changeLeverage\(|use App\\Services\\Exchanges\\ExchangeManager|Http::|GuzzleHttp/.test(compiler + draft)],
  ['No floating quantity arithmetic', !/\(float\)|floatval\(|round\(|\b(float)\b/.test(compiler)],
  ['Market only and deterministic scope digest', compiler.includes("'payload_digest'") && compiler.includes('JSON_THROW_ON_ERROR')],
  ['Rejects wrong side / reduce-only', compiler.includes('$expectedSide') && compiler.includes('$reduceOnly !== $closing')],
  ['Exact contract units for OKX / KuCoin', compiler.includes('exact venue contract count') && compiler.includes('Fractional KuCoin contracts')],
  ['Bitget classic one-way tradeSide omitted', compiler.includes("'USDT-FUTURES'") && !compiler.includes("'tradeSide' =>")],
  ['One-way position fields', compiler.includes("'positionIdx' => 0") && compiler.includes("'posSide' => 'net'")],
  ['Immutable fence review reused', draft.includes('BotManualCoinDispatchFenceService') && draft.includes('identity_digest')],
  ['Offline worksheet scope rechecked', ['attempt_id','account_id','client_order_id','offline_preview_computable'].every(x=>draft.includes(x))],
  ['No uncertainty rewind / LIVE bypass', draft.includes('STATUS_PREPARED') && draft.includes('can_prepare_database_fence')],
  ['Both submit methods permanently blocked', compiler.includes('public function submit') && draft.includes('public function submit') && compiler.includes('throw new LogicException') && draft.includes('throw new LogicException')],
  ['Existing fence hard submit unchanged', fence.includes('public function submit') && fence.includes('throw new LogicException')],
  ['Unit and feature coverage', unit.includes('test_submit_is_always_disabled') && feature.includes('test_uncertain_dispatch_cannot_generate_new_draft') && feature.includes('test_live_account_change_rejects_draft')],
  ['No HTTP, queue, or scheduler introduced', !/routes\/|schedule\(|dispatch\(|Http::|->post\(/.test(compiler + draft)],
];
let failed=0;
for(const [name,good] of cases) { console.log(`${good ? 'PASS' : 'FAIL'}: ${name}`); if(!good)failed++; }
console.log(`Native request-draft source preflight: ${cases.length-failed}/${cases.length}`);
console.log('OFFLINE ONLY: No DEMO/LIVE submission, no authenticated fill booking, and no P&L persistence.');
process.exit(failed?1:0);

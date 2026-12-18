const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const native = read('app/Services/TradingBots/BotManualCoinCrossExchangeOrderEvidenceService.php');
const service = read('app/Services/TradingBots/BotManualCoinCrossExchangeReconciliationService.php');
const command = read('app/Console/Commands/InspectManualCoinCrossExchangeOrder.php');
const unit = read('tests/Unit/TradingBots/ManualCoinCrossExchangeOrderEvidenceTest.php');
const feature = read('tests/Feature/TradingBots/ManualMultiCoinCrossExchangeReconciliationTest.php');
const checks = [
  ['Five explicit Futures drivers', ['binance_futures','bybit_futures','bitget_futures','okx_futures','kucoin_futures'].every(x=>native.includes(x))],
  ['Native order IDs checked', ['clientOrderId','orderLinkId','clientOid','clOrdId','orderId','ordId'].every(x=>native.includes(x))],
  ['Native venue instrument binding', native.includes('USDT-SWAP') && native.includes('substr($symbol, 0, -4)')],
  ['Native side and market order checks', native.includes("'Invalid order side.'") && native.includes('market order type not proven')],
  ['Explicit one-way vs hedge check', native.includes('Native order data cannot prove supported one-way')],
  ['Reduce-only matching', native.includes('reduce-only evidence is missing')],
  ['Terminal fill status is not accounting', native.includes("'position_accounted' => false") && native.includes("'reconciliation_required' => true")],
  ['KuCoin ambiguous contract refused', native.includes('KuCoin native contract identity needs independent')],
  ['No exchange/order send methods in native classifier', !/placeMarketOrder|changeLeverage|DB::|queryOrder\(/.test(native)],
  ['DB intent and fence rechecked before adapter', service.indexOf('Dispatch fence is missing') < service.indexOf('forAccount($account)')],
  ['LIVE account rejected before adapter', service.indexOf('$account->is_live !== false') < service.indexOf('forAccount($account)')],
  ['Only signed endpoint-guarded read', service.includes('VerifiesTestnetEndpoint') && service.indexOf('assertTestnetEndpoint($account)') < service.indexOf('queryOrder($account')],
  ['No network without explicit flag', service.includes('if (!$queryDemoExchange)') && service.indexOf('if ($blockers !== [])') < service.indexOf('forAccount($account)')],
  ['Cross-exchange service contains no persistence or adapter order mutation', !/->(create|save|update|delete|placeMarketOrder|changeLeverage|cancelOpenOrders)\(/.test(service)],
  ['Submission gate and no retry', service.includes('public const SUBMISSION_ENABLED = false') && service.includes("'can_retry_order' => false") && service.includes('public function submit(')],
  ['Operator CLI returns diagnostic failure', command.includes('return self::FAILURE;') && command.includes('--query-demo-exchange')],
  ['Unit safety coverage exists', unit.includes('test_normalized_fill_claim_is_never_authoritative') && unit.includes('test_partial_fills_do_not_complete')],
  ['Feature safety coverage exists', feature.includes('test_live_account_refuses_adapter') && feature.includes('test_changed_fence_identity')],
];
let failed = 0;
for (const [title, ok] of checks) { console.log(`${ok ? 'PASS' : 'FAIL'}: ${title}`); if (!ok) failed++; }
console.log(`Cross-exchange order evidence preflight: ${checks.length-failed}/${checks.length}`);
console.log('NO submission, no authenticated fill booking, no retry, no SL/TP or copy orders.');
process.exitCode = failed ? 1 : 0;

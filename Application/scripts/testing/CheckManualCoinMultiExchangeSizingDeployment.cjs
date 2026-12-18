#!/usr/bin/env node
'use strict';
// Source-only. Does not load Laravel, connect to a database or use an exchange.
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '..', '..');
const read = (p) => fs.readFileSync(path.join(root, p), 'utf8');
const rules = read('app/Services/Exchanges/Support/ManualCoinFuturesMarketRules.php');
const sizing = read('app/Services/TradingBots/BotManualCoinMultiExchangeSizingService.php');
const adapter = read('app/Services/Exchanges/Kucoin/Adapters/KucoinFuturesAdapter.php');
const cli = read('app/Console/Commands/PreviewManualCoinMultiExchangeSizing.php');
const tests = read('tests/Feature/TradingBots/ManualMultiCoinMultiExchangeSizingTest.php');
const cases = [
  ['All five exchange rule paths present', ['binance','bybit','bitget','okx','kucoin'].every(k => rules.includes("'"+k+"'"))],
  ['Market identity and quote explicitly checked', rules.includes('Market symbol does not exactly match') && rules.includes("$marketQuote !== 'USDT'")],
  ['Vendor-specific contract units isolated in exchange support', rules.includes('exactContractCount') && !sizing.includes('okx_ct_val') && !sizing.includes('kucoin_contract_multiplier')],
  ['Fixed-point contract multiplication and exact ratio', rules.includes('intdiv(PHP_INT_MAX, $b)') && rules.includes('requires precision beyond eight decimals')],
  ['No fractional-contract CLOSE silently rounded', rules.includes('Base quantity cannot be represented by an exact contract lot.') && rules.includes('KuCoin requires a whole number of contracts.')],
  ['Original Binance quantity calculator reused', sizing.includes('BotManualCoinBinanceQuantityService') && sizing.includes('$this->calculator->calculate(')],
  ['Close side and reduce-only are directional', sizing.includes("$direction === 'long' ? 'SELL' : 'BUY'") && sizing.includes("'reduce_only' => $closing")],
  ['Offline output has hard disabled exchange submission', sizing.includes('SUBMISSION_ENABLED = false') && sizing.includes("'market_evidence_verified' => false") && sizing.includes("'orders_submitted' => 0")],
  ['KuCoin adapter adds immutable contract metadata', ['kucoin_contract_multiplier','kucoin_contract_lot_size','kucoin_contract_symbol','kucoin_max_market_contracts'].every(x=>adapter.includes(x))],
  ['CLI is purely offline with no database/adapter access', cli.includes('bots:preview-manual-coin-multi-exchange') && !/DB::|ExchangeRegistry|ExchangeManager|placeMarketOrder|signedRequest|Http::/.test(cli)],
  ['Regression scenarios cover five exchanges and close math', tests.includes("['binance', 'bybit', 'bitget', 'okx', 'kucoin']") && tests.includes('test_close_short_is_buy_reduce_only_and_exact') && tests.includes('test_kucoin_close_cannot_round_partial_contract')],
];
let fail = 0;
for (const [name, good] of cases) {
  console.log(`${good ? 'PASS' : 'FAIL'}: ${name}`);
  if (!good) fail++;
}
console.log(`PScriptLab cross-exchange offline sizing source preflight: ${cases.length-fail}/${cases.length}`);
console.log('STATIC ONLY: No exchange submission, account verification, or live market certification.');
process.exitCode = fail ? 1 : 0;

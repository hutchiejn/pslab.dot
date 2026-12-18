// Extract and evaluate the exact preview functions embedded in the Blade view,
// without DOM, Laravel, network, credentials, or exchange integration.
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import assert from 'node:assert/strict';
const blade = readFileSync(resolve('resources/views/user/bots/show.blade.php'), 'utf8');
function extract(name) {
  const start = blade.indexOf('function ' + name + '(');
  assert.ok(start >= 0, `Missing ${name} in Blade`);
  const open = blade.indexOf('{', start);
  let depth = 0;
  for (let i = open; i < blade.length; i++) {
    if (blade[i] === '{') depth++;
    if (blade[i] === '}' && --depth === 0) return blade.slice(start, i + 1);
  }
  throw new Error('Unterminated JS function ' + name);
}
const names = ['format', 'estimate', 'movementLabel', 'adverseMoveWarning'];
const fnCode = names.map(extract).join('\n');
const fns = new Function(fnCode + '\nreturn {estimate, movementLabel, adverseMoveWarning};')();
const { estimate, movementLabel, adverseMoveWarning } = fns;
let cases = 0;
for (const direction of [1, -1]) {
  const tp = estimate('roi_percentage', 50, 50000, 1, direction, false, 10);
  assert.equal(tp.price, 50000 * (1 + direction * .05)); cases++;
  assert.equal(tp.pnl, 2500); cases++;
  assert.equal(tp.marketPercent, 5); cases++;
  assert.match(movementLabel(tp), /5% market move/); cases++;
  assert.ok(blade.includes('>Percentage (%)</option>')); cases++;
  const sl = estimate('roi_percentage', 50, 50000, 1, direction, true, 10);
  assert.equal(sl.price, 50000 * (1 - direction * .05)); cases++;
  assert.equal(sl.pnl, -2500); cases++;
  assert.equal(adverseMoveWarning(sl), ''); cases++;
  const old = estimate('percentage', 5, 50000, 1, direction, false, 10);
  assert.equal(old.price, tp.price); cases++;
}
const risky = estimate('percentage', 35, .02462, 609, -1, true, 10);
assert.match(adverseMoveWarning(risky), /liquidation may occur/); cases++;
assert.equal(risky.price, .033237); cases++;
assert.match(movementLabel(risky), /350% ROI/); cases++;
assert.equal((blade.match(/>Percentage \(\%\)<\/option>/g) || []).length, 2); cases++;
assert.ok(blade.includes('10% Percentage (%) means a 10% price move')); cases++;
assert.ok(blade.includes('Existing leveraged ROI (%) — preserved')); cases++;
assert.ok(blade.includes('data-sltp-target-leverage')); cases++;
assert.ok(blade.includes('function updatePercentageHint(prefix)')); cases++;
assert.ok(!blade.includes('ROI (%) — leverage-adjusted</option>')); cases++;
assert.ok(blade.includes('value="percentage" {{ $bot->stop_loss_type') && blade.includes('>Percentage (%)</option>')); cases++;
assert.match(blade, /<option value="roi_percentage" selected>Existing leveraged ROI/); cases++;
// Exercise the exact in-page explanation against single-target, multi-target, and legacy states.
const hintCode = extract('updatePercentageHint');
const hintBuilder = new Function('form', 'positionRows', 'configuredTargets', 'defaultLeverage',
  'format', hintCode + '\nreturn updatePercentageHint;');
function previewHint(type, value, targets = [], positions = [], defaultLeverage = 10) {
  const hint = { hidden: true, textContent: '', innerHTML: '' };
  const inputs = {
    '[name="take_profit_type"]': { value: type },
    '[name="take_profit_value"]': { value: String(value) },
    '[data-sltp-percentage-hint="take_profit"]': hint,
  };
  const form = { querySelector: selector => inputs[selector] };
  const update = hintBuilder(form, positions, targets, defaultLeverage,
    (n, decimals) => Number(n).toLocaleString('en-US', { maximumFractionDigits: decimals }));
  update('take_profit');
  return hint;
}
// New Percentage (%) is a direct market-price trigger, not ROI / leverage.
for (const lev of [2, 4, 10]) {
  const tp = estimate('percentage', 5, 50000, 1, 1, false, lev);
  assert.equal(tp.price, 52500); cases++;
  assert.equal(tp.marketPercent, 5); cases++;
  assert.match(movementLabel(tp), new RegExp((5 * lev) + '% ROI')); cases++;
}
const tenX = previewHint('percentage', 10);
assert.equal(tenX.hidden, false); cases++;
assert.match(tenX.textContent, /10% price move/); cases++;
assert.match(tenX.textContent, /100% ROI/); cases++;
assert.match(tenX.innerHTML, /<table/); cases++;
assert.match(tenX.innerHTML, /Market move/); cases++;
assert.match(tenX.innerHTML, /Est. ROI/); cases++;
const multi = previewHint('percentage', 5, [
  { dataset: { sltpTargetName: 'Binance Futures', sltpTargetLeverage: '2' } },
  { dataset: { sltpTargetName: 'Bitget Futures', sltpTargetLeverage: '4' } },
]);
assert.match(multi.textContent, /Binance Futures \(2x\): 5% price move ≈ 10% ROI/); cases++;
assert.match(multi.textContent, /Bitget Futures \(4x\): 5% price move ≈ 20% ROI/); cases++;
// Existing ROI remains accurately previewed until a user explicitly changes its type.
const existing = previewHint('roi_percentage', 10, [
  { dataset: { sltpTargetName: 'Binance Futures', sltpTargetLeverage: '10' } },
]);
assert.match(existing.textContent, /Existing leveraged ROI \(unchanged\)/); cases++;
assert.match(existing.textContent, /1% price move ≈ 10% ROI/); cases++;
assert.match(existing.innerHTML, /Existing leveraged ROI — preserved/); cases++;
// Escape exchange-provided names before HTML rendering.
const suspicious = previewHint('percentage', 5, [
  { dataset: { sltpTargetName: '<script>bad</script>', sltpTargetLeverage: '2' } },
]);
assert.ok(!suspicious.innerHTML.includes('<script>')); cases++;
assert.ok(suspicious.innerHTML.includes('&lt;script&gt;')); cases++;
assert.equal(previewHint('target_price', 50000).hidden, true); cases++;
console.log(`PASS: ${cases} isolated SL/TP market-percentage interface checks using the actual Blade JS. No network or DOM used.`);

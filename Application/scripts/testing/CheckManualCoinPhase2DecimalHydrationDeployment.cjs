#!/usr/bin/env node
'use strict';

// Phase 2 regression guard: Eloquent DECIMAL hydration must be string-valued.
// Static check only: does not connect to exchanges or change a database.
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..', '..');
const model = fs.readFileSync(path.join(root, 'app', 'Models', 'BotManualCoinSettlementReview.php'), 'utf8');
const feature = fs.readFileSync(path.join(root, 'tests', 'Feature', 'TradingBots', 'ManualMultiCoinSettlementReviewTest.php'), 'utf8');
const settlement = fs.readFileSync(path.join(root, 'app', 'Services', 'TradingBots', 'BotManualCoinSettlementReviewService.php'), 'utf8');

const financialFields = [
  'filled_quantity_base', 'average_price_usdt', 'trade_fees_usdt',
  'allocated_entry_fee_usdt', 'funding_usdt',
  'projected_position_quantity_base', 'projected_entry_usdt',
  'projected_gross_pnl_usdt', 'projected_net_pnl_usdt',
];
let passed = 0;
function check(label, ok) {
  if (!ok) { console.error('FAIL: ' + label); process.exitCode = 1; }
  else { console.log('PASS: ' + label); passed++; }
}
check('Nine financial fields exist on settlement model', financialFields.every(f => model.includes("'" + f + "' => 'decimal:8'")));
check('Trade count cast as integer', model.includes("'trade_count' => 'integer'"));
check('No financial casts to float/double/real', !/=>\s*['"](?:float|double|real)(?::\d+)?['"]/.test(model));
check('Quantities and weighted price asserted as fixed-width strings',
  feature.includes("assertSame('0.00200000', $stored->filled_quantity_base)")
  && feature.includes("assertSame('51000.00000000', $stored->average_price_usdt)"));
check('Fees and funding asserted as fixed-width strings',
  feature.includes("assertSame('0.03000000', $stored->trade_fees_usdt)")
  && feature.includes("assertSame('0.00000000', $stored->funding_usdt)"));
check('Projected position and entry asserted as fixed-width strings',
  feature.includes("assertSame('0.00200000', $stored->projected_position_quantity_base)")
  && feature.includes("assertSame('51000.00000000', $stored->projected_entry_usdt)"));
check('OPEN realized P&L remains null',
  feature.includes('assertNull($stored->projected_gross_pnl_usdt)')
  && feature.includes('assertNull($stored->projected_net_pnl_usdt)'));
check('Immutable model behavior preserved', model.includes('static::updating') && model.includes('static::deleting'));
check('Unverified evidence cannot book positions',
  settlement.includes('public const AUTHENTICATED_BOOKING_ENABLED = false')
  && settlement.includes('public function book(')
  && settlement.includes('throw new LogicException('));
check('Source journal remains operator-supplied unverified',
  settlement.includes("'source' => 'operator_supplied_unverified'"));
console.log(`Phase 2 decimal model hydration preflight: ${passed}/10`);
console.log('READ-ONLY SOURCE CHECK: no migrations, network, fills, positions or P&L booking.');
if (process.exitCode) process.exit(process.exitCode);

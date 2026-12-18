#!/usr/bin/env node
'use strict';
// Read-only source contract for PScriptLab Multi-Coin toast feedback.
const fs = require('fs');
const path = require('path');
const app = path.resolve(__dirname, '../..');
const read = rel => fs.readFileSync(path.join(app, rel), 'utf8');
const controller = read('app/Http/Controllers/User/BotManualCoinTargetController.php');
const manager = read('resources/views/user/bots/partials/manual-coin-targets.blade.php');
const scripts = read('resources/views/global/scripts.blade.php');
const checks = [
  ['Four successful operations use the existing toast', (controller.match(/toastr\(\)->success\(/g)||[]).length===4],
  ['Global toast renderer retained', scripts.includes('@toastrRender')],
  ['Legacy inline success flash removed', !controller.includes('manual_coin_notice') && !manager.includes('manual_coin_notice')],
  ['Validation errors remain visible', manager.includes('alert alert-danger')],
  ['No trading execution changed', !controller.includes('executeManualOpen(') && !controller.includes('dispatch(')],
];
let failed = 0;
for (const [label, pass] of checks) { console.log(`${pass ? 'PASS' : 'FAIL'}: ${label}`); if (!pass) failed++; }
if (failed) process.exit(1);
console.log(`PASS: ${checks.length}/${checks.length} Multi-Coin toast wiring checks`);

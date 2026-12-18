'use strict';
// Read-only deployment preflight. Run from anywhere with:
// node scripts/testing/CheckPositionsAjaxDeployment.cjs
const fs = require('node:fs');
const path = require('node:path');
const app = path.resolve(__dirname, '..', '..');
const project = path.resolve(app, '..');
const checks = [
  {name: 'Shared positions fragment', file: 'resources/views/user/bots/partials/position-explorer.blade.php', must: ['data-bot-positions-fragment', 'data-bot-positions-view="history"', 'data-bot-positions-exchange', 'data-bot-positions-pagination']},
  {name: 'Bot Details renders fragment and inline handler', file: 'resources/views/user/bots/show.blade.php', must: ["@include('user.bots.partials.position-explorer')", "@include('user.bots.partials.positions-inline-navigation')"]},
  {name: 'Authenticated fragment response and server filtering', file: 'app/Http/Controllers/User/BotController.php', must: ["request()->header('X-PSLab-Positions') === 'fragment'", "response()->view('user.bots.partials.position-explorer'", '->forBotView($bot, $positionView, $targetId)']},
  {name: 'Capture-phase no-reload browser handler', file: 'resources/views/user/bots/partials/positions-inline-navigation.blade.php', must: ['window.__pslabPositionsInlineNavigationV1 = true', "'X-PSLab-Positions': 'fragment'", "document.addEventListener('click'", 'event.preventDefault()']},
  {name: 'Vite JS entry point', file: 'resources/js/bot-show.js', must: ["import '../../../assets/extra/js/bot-positions-table.js'", "import '../../../assets/extra/js/bot-position-pnl.js'"]},
  {name: 'Positions client navigation', file: '../assets/extra/js/bot-positions-table.js', must: ["'X-PSLab-Positions': 'fragment'", 'bot:positions-updated', 'region.innerHTML = updated.innerHTML']},
  {name: 'P&L update after AJAX swap', file: '../assets/extra/js/bot-position-pnl.js', must: ["document.addEventListener('bot:positions-updated', refresh)", 'const liveTable = currentTable()']},
  {name: 'Positions status count service', file: 'app/Services/TradingBots/BotPositionOverviewCountService.php', must: ['forBotView(']},
];
let failed = 0;
console.log('PScriptLab positions AJAX deployment preflight (read-only)');
for (const check of checks) {
  const full = path.resolve(app, check.file);
  if (!fs.existsSync(full)) {
    failed++;
    console.error(`MISSING: ${check.name}\n  ${path.relative(project,full)}`);
    continue;
  }
  const source = fs.readFileSync(full, 'utf8');
  const missing = check.must.filter(x => !source.includes(x));
  if (missing.length) {
    failed++;
    console.error(`INCOMPLETE: ${check.name}\n  ${path.relative(project, full)}\n  Missing markers: ${missing.join(' | ')}`);
  } else {
    console.log(`PASS: ${check.name}`);
  }
}
if (failed) {
  console.error(`\nFAILED: ${failed} integration component(s). Do not change PHPUnit assertions. Merge the indicated component(s) from the complete AJAX implementation before rerunning tests.`);
  process.exitCode = 1;
} else {
  console.log('\nPASS: all AJAX integration source components found. Run Laravel feature tests and then verify no full page reload in browser.');
}

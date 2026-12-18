#!/usr/bin/env node
'use strict';

// Read-only integration check: no queue execution, database access, or orders.
const fs = require('node:fs');
const path = require('node:path');
const app = path.resolve(__dirname, '../..');
const checks = [
  ['Allowlisted target-only coverage persistence', 'app/Services/TradingBots/BotCopyExecutionCoverageService.php', ['target_results', 'bot_execution_target_id', "'completion_status'", 'latestForBotIds', 'Unknown exchange']],
  ['Post-execution snapshot in isolated copier job', 'app/Jobs/ExecuteChildBotAction.php', ['BotCopyExecutionCoverageService::class', 'skipped_insufficient_balance']],
  ['Copier pages load latest results', 'app/Services/TradingBots/BotCopierDisplayService.php', ['latestForBotIds', 'copy_execution_summary']],
  ['Child Bot Details displays coverage', 'resources/views/user/bots/show.blade.php', ['childCopyExecutionSummary', 'copy-execution-coverage']],
  ['Master shares display coverage', 'resources/views/user/bots/shares.blade.php', ['copy-execution-coverage', 'copy_execution_summary']],
  ['Read-only per-exchange UI', 'resources/views/user/bots/partials/copy-execution-coverage.blade.php', ['Last copied signal', 'Insufficient funds', 'will not replay automatically']],
  ['Existing Telegram category preserved', 'app/Services/Telegram/TelegramNotificationRouter.php', ["'copy_open_skipped_insufficient_balance' => 'copy_skipped'"]],
  ['Actionable Telegram copy skip', 'app/Services/Telegram/TelegramActivityMessageFormatter.php', ['copySkippedActivity', 'will not replay automatically']],
];
let failures = 0;
for (const [description, filename, needles] of checks) {
  const filepath = path.resolve(app, filename);
  const source = fs.existsSync(filepath) ? fs.readFileSync(filepath, 'utf8') : '';
  const missing = needles.filter((needle) => !source.includes(needle));
  if (missing.length) {
    console.error(`FAIL: ${description}\n  ${filename}\n  Missing: ${missing.join(', ')}`);
    failures++;
  } else {
    console.log(`PASS: ${description}`);
  }
}
if (failures) {
  console.error(`\nFAILED: ${failures} coverage integration check(s)`);
  process.exitCode = 1;
} else {
  console.log('\nPASS: all copy-coverage source components found. Run PHPUnit and DEMO browser acceptance next.');
}

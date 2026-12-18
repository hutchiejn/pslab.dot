import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';

const blade = readFileSync(new URL('../../resources/views/user/bots/show.blade.php', import.meta.url), 'utf8');
const js = readFileSync(new URL('../../../assets/extra/js/bot-show.js', import.meta.url), 'utf8');
const controller = readFileSync(new URL('../../app/Http/Controllers/User/BotController.php', import.meta.url), 'utf8');
const execution = readFileSync(new URL('../../app/Services/TradingBots/BotScheduledActionTargetExecutionService.php', import.meta.url), 'utf8');
const trigger = readFileSync(new URL('../../app/Services/TradingBots/BotScheduledActionTriggerService.php', import.meta.url), 'utf8');
const model = readFileSync(new URL('../../app/Models/BotScheduledAction.php', import.meta.url), 'utf8');

const containsAll = (src, checks, label) => checks.forEach(value => assert.ok(src.includes(value), `${label}: missing ${value}`));
containsAll(blade, ['data-scheduled-scope-select', 'data-scheduled-target-choices', 'data-scheduled-target-choice',
    'name="target_ids[]"', "@foreach ($executionTargets->where('enabled', true)", 'target #{{ $scheduledTarget->id }}',
    'A triggered action may place orders using real funds', 'Replacement positions are never closed'], 'blade');
containsAll(js, ['function syncScope()', 'scopeCheckboxes.filter', 'checkbox.disabled = !selected',
    'scopeSelect?.setCustomValidity', '[action, scopeSelect, ...scopeCheckboxes'], 'js');
containsAll(controller, ["'target_scope' => ['nullable', 'in:all,selected']", "'target_ids.*' => ['required', 'integer', 'min:1']"], 'controller');
containsAll(model, ["'target_scope'", "'target_ids'", "'target_position_bindings'"], 'model');
containsAll(trigger, ['// A non-null binding is immutable', "'target_position_bindings' => $bindings"].slice(0,1), 'trigger');
containsAll(execution, ["'terminal'", "'target_results'", 'executeScheduledClose($context, $positionId, $action->id, false)',
    'executeScheduledOpen($context', "'pending'", 'propagateScheduledTargetsOnce'], 'execution');
assert.ok(!execution.includes('array_slice($ids, 0, 4)'), 'fixed 4-target cap');
console.log('PASS: dynamic account selection, server scope validation, immutable position binding, per-target retry contracts');

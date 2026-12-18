<div id="bot-execution-rules" class="bot-execution-rules">
    <div class="bot-rule-grid">
        <div>
            <label class="form-label" for="botSavedTradingMode">Trading Mode</label>
            <input id="botSavedTradingMode" class="form-control form-control-sm" value="<?php echo e(ucfirst($bot->bot_type)); ?>" readonly>
        </div>
        <div>
            <label class="form-label" for="botSavedMarginMode">Margin Mode</label>
            <input id="botSavedMarginMode" class="form-control form-control-sm" value="<?php echo e($isSpotBot ? 'Not applicable (Spot)' : ($hasReviewedMarginMode ? $marginModeLabel : 'Needs review')); ?>" readonly>
        </div>
    </div>
    <?php if (! ($bot->is_child_bot)): ?>
        <p class="bot-rule-help">Change trading or margin mode in <a href="<?php echo e(route('user.bots.edit', $bot)); ?>">Edit Bot</a> using the existing position and exchange checks.</p>
    <?php endif; ?>
    <?php if(!$isSpotBot && !$bot->is_child_bot): ?>
    <form id="bot-entry-direction" method="POST" <?php if($executionSettingsEditable): ?> action="<?php echo e(route('user.bots.entry-direction.update', $bot)); ?>" <?php endif; ?> class="bot-rule-form">
        <?php echo csrf_field(); ?>
        <?php echo method_field('PATCH'); ?>
        <label class="form-label" for="botEntryDirection">Entry Direction Allowed</label>
        <select id="botEntryDirection" name="entry_direction" class="form-select form-select-sm" aria-describedby="botEntryDirectionHelp" <?php if(!$executionSettingsEditable): echo 'disabled'; endif; ?>>
            <?php $__currentLoopData = \App\Models\Bot::ENTRY_DIRECTIONS; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <option value="<?php echo e($value); ?>" <?php if(old('entry_direction', $bot->entry_direction ?? 'both') === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
        <p id="botEntryDirectionHelp" class="bot-rule-help">Applies to new entry alerts. Existing positions can still close.</p>
        <?php $__errorArgs = ['entry_direction'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-danger small"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
        <?php if($executionSettingsEditable): ?>
            <button type="submit" class="btn btn-primary btn-sm">Save Entry Direction</button>
        <?php endif; ?>
    </form>
    <?php else: ?>
    <div id="bot-entry-direction">
        <label class="form-label" for="botEntryDirection">Entry Direction Allowed</label>
        <input id="botEntryDirection" class="form-control form-control-sm" value="<?php echo e($isSpotBot ? 'Long only (Spot)' : 'Managed by parent bot'); ?>" readonly>
    </div>
    <?php endif; ?>
    <div class="bot-rule-grid">
        <form id="bot-execution-end-date" method="POST" <?php if($executionSettingsEditable): ?> action="<?php echo e(route('user.bots.execution-end-date.update', $bot)); ?>" <?php endif; ?> class="bot-rule-form">
            <?php echo csrf_field(); ?>
            <?php echo method_field('PATCH'); ?>
            <label class="form-label" for="botExecutionEndDate">Execution Cutoff Date</label>
            <input id="botExecutionEndDate" type="date" name="execution_end_date" class="form-control form-control-sm" value="<?php echo e(old('execution_end_date', $bot->execution_end_date)); ?>" aria-describedby="botExecutionEndDateHelp" <?php if(!$executionSettingsEditable): echo 'disabled'; endif; ?>>
            <?php $__errorArgs = ['execution_end_date'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-danger small"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
            <?php if($executionSettingsEditable): ?>
                <button type="submit" class="btn btn-primary btn-sm">Save Cutoff Date</button>
            <?php endif; ?>
        </form>
        <form id="bot-entry-execution-limit" method="POST" <?php if($executionSettingsEditable): ?> action="<?php echo e(route('user.bots.entry-execution-limit.update', $bot)); ?>" <?php endif; ?> class="bot-rule-form">
            <?php echo csrf_field(); ?>
            <?php echo method_field('PATCH'); ?>
            <label class="form-label" for="botEntryExecutionLimit">Max Entry Limit</label>
            <input id="botEntryExecutionLimit" type="number" name="entry_execution_limit" min="1" max="1000000" step="1" class="form-control form-control-sm" value="<?php echo e(old('entry_execution_limit', $bot->entry_execution_limit)); ?>" placeholder="Unlimited" aria-describedby="botEntryExecutionLimitHelp" <?php if(!$executionSettingsEditable): echo 'disabled'; endif; ?>>
            <?php $__errorArgs = ['entry_execution_limit'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-danger small"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
            <?php if($executionSettingsEditable): ?>
                <button type="submit" class="btn btn-primary btn-sm">Save Entry Limit</button>
            <?php endif; ?>
        </form>
    </div>
    <div class="bot-rule-notes"><h6 class="bot-rule-heading">Cutoff &amp; limit details</h6>
        <p id="botExecutionEndDateHelp" class="bot-rule-help">Cutoff includes this date in <?php echo e($bot->execution_end_timezone ?? $botTimezoneService->resolveForUser(authUser())); ?>. Clear it to remove the cutoff.</p>
        <p id="botEntryExecutionLimitHelp" class="bot-rule-help">Counts one successful entry signal across all accounts. Clear for unlimited entries; the existing count is retained.</p>
    </div>
    <?php if($bot->entry_execution_tracking_started_at): ?>
        <p class="bot-rule-help"><?php echo e($entryExecutionUsage['completed']); ?> successful <?php if($bot->entry_execution_limit !== null): ?> / <?php echo e($bot->entry_execution_limit); ?> <?php endif; ?> · <?php echo e(max(0, $entryExecutionUsage['occupied'] - $entryExecutionUsage['completed'])); ?> reserved</p>
    <?php endif; ?>
    <?php if($executionCutoffRestriction ?? null): ?><p class="text-warning small"><?php echo e($executionCutoffRestriction); ?></p><?php endif; ?>
    <?php if($entryExecutionLimitRestriction ?? null): ?><p class="text-warning small"><?php echo e($entryExecutionLimitRestriction); ?></p><?php endif; ?>
    <?php if(!$executionSettingsEditable): ?>
        <p class="bot-rule-help mb-0">Execution settings are currently read-only.</p>
    <?php endif; ?>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\execution-rules.blade.php ENDPATH**/ ?>
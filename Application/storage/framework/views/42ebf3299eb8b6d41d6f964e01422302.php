

<?php $__env->startSection('title', admin_lang('Testing Access')); ?>

<?php $__env->startSection('content'); ?>
    <div class="card custom-card">
        <div class="card-header">
            <h5 class="card-title mb-0"><?php echo e(admin_lang('Testing Access')); ?></h5>
        </div>
        <div class="card-body">
            <?php if($errors->any()): ?>
                <div class="alert alert-danger">
                    <strong><?php echo e(admin_lang('Settings were not saved.')); ?></strong>
                    <ul class="mb-0 mt-2">
                        <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <li><?php echo e($error); ?></li>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form action="<?php echo e(route('admin.trading-bots.testing-access.update')); ?>" method="POST">
                <?php echo csrf_field(); ?>
                <?php
                    $selectedBotUsers = collect(old('testing_user_allowlist_ids', $botSettings['testing_user_allowlist_ids'] ?? []))
                        ->map(fn ($id) => (int) $id)
                        ->all();

                    $selectedExchangeUsers = collect(old('exchange_development_stage_user_ids', $botSettings['exchange_development_stage_user_ids'] ?? []))
                        ->map(fn ($id) => (int) $id)
                        ->all();
                ?>

                <div class="row g-4">
                    <div class="col-12">
                        <h6 class="mb-2"><?php echo e(admin_lang('Bot Pages Allowlist')); ?></h6>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="testing_user_allowlist_enabled" value="1"
                                <?php echo e(old('testing_user_allowlist_enabled', !empty($botSettings['testing_user_allowlist_enabled'])) ? 'checked' : ''); ?>>
                            <label class="form-check-label"><?php echo e(admin_lang('Enable Testing User Allowlist')); ?></label>
                            <small class="d-block text-muted">When enabled, only selected users can access bot pages.</small>
                        </div>
                        <label class="form-label"><?php echo e(admin_lang('Testing Users (Allowed)')); ?></label>
                        <select name="testing_user_allowlist_ids[]" class="form-select" multiple size="10">
                            <?php $__currentLoopData = $testingUsers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $testingUser): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php
                                    $userLabel = trim(($testingUser->firstname ?? '') . ' ' . ($testingUser->lastname ?? ''));
                                    $userLabel = $userLabel !== '' ? $userLabel : ('User #' . $testingUser->id);
                                ?>
                                <option value="<?php echo e($testingUser->id); ?>"
                                    <?php echo e(in_array((int) $testingUser->id, $selectedBotUsers, true) ? 'selected' : ''); ?>>
                                    #<?php echo e($testingUser->id); ?> - <?php echo e($userLabel); ?> (<?php echo e($testingUser->email); ?>)
                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <div class="form-text">Required when the allowlist toggle is enabled.</div>
                    </div>

                    <div class="col-12">
                        <hr class="my-4">
                        <h6 class="mb-2"><?php echo e(admin_lang('Exchange Access (Development Stage)')); ?></h6>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="exchange_development_stage_enabled" value="1"
                                <?php echo e(old('exchange_development_stage_enabled', !empty($botSettings['exchange_development_stage_enabled'])) ? 'checked' : ''); ?>>
                            <label class="form-check-label"><?php echo e(admin_lang('Enable Exchange Development Stage')); ?></label>
                            <small class="d-block text-muted">When enabled, only selected users can access the Exchange API Keys pages on the user side.</small>
                        </div>
                        <label class="form-label"><?php echo e(admin_lang('Allowed Users (Exchange)')); ?></label>
                        <select name="exchange_development_stage_user_ids[]" class="form-select" multiple size="10">
                            <?php $__currentLoopData = $testingUsers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $testingUser): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php
                                    $userLabel = trim(($testingUser->firstname ?? '') . ' ' . ($testingUser->lastname ?? ''));
                                    $userLabel = $userLabel !== '' ? $userLabel : ('User #' . $testingUser->id);
                                ?>
                                <option value="<?php echo e($testingUser->id); ?>"
                                    <?php echo e(in_array((int) $testingUser->id, $selectedExchangeUsers, true) ? 'selected' : ''); ?>>
                                    #<?php echo e($testingUser->id); ?> - <?php echo e($userLabel); ?> (<?php echo e($testingUser->email); ?>)
                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <div class="form-text">Required when exchange development stage is enabled.</div>
                    </div>
                </div>

                <div class="mt-4">
                    <button class="btn btn-primary"><?php echo e(admin_lang('Save Settings')); ?></button>
                    <a href="<?php echo e(route('admin.trading-bots.settings')); ?>" class="btn btn-secondary"><?php echo e(admin_lang('Back to Settings')); ?></a>
                </div>
            </form>
        </div>
    </div>
<?php $__env->stopSection(); ?>


<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\bots\testing-access.blade.php ENDPATH**/ ?>
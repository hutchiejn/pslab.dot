

<?php $__env->startSection('title', admin_lang('Exchange Settings') . ' - ' . $exchange->name); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $normalizedName = strtolower($exchange->name);
        $isBinanceSpot = str_contains($normalizedName, 'binance') && str_contains($normalizedName, 'spot');
        $isBinance = str_contains($normalizedName, 'binance');
        $adminSystemTimezone = trim((string) data_get(settings('general'), 'timezone', ''));
        $adminSystemTimezone = in_array($adminSystemTimezone, \DateTimeZone::listIdentifiers(), true)
            ? $adminSystemTimezone
            : config('app.timezone', 'UTC');
        $retirementDeadlineValue = old(
            'retirement_deadline_at',
            !empty($exchangeSettings->retirement_deadline_at)
                ? \Carbon\Carbon::parse($exchangeSettings->retirement_deadline_at, 'UTC')
                    ->setTimezone($adminSystemTimezone)
                    ->format('Y-m-d\TH:i')
                : ''
        );
    ?>

    <div class="card custom-card">
        <div class="card-header">
            <h6 class="card-title mb-0"><?php echo e($exchange->name); ?> <?php echo e(admin_lang('Settings')); ?></h6>
            <p class="text-muted small mb-0 mt-1">
                <?php echo e(admin_lang('Configure exchange-specific connectivity and execution settings for')); ?> <?php echo e($exchange->name); ?>

            </p>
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

            <form action="<?php echo e(route('admin.exchanges.settings.update', $exchange)); ?>" method="POST">
                <?php echo csrf_field(); ?>

                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="form-check form-switch mb-3">
                            <input type="checkbox" name="enabled" class="form-check-input" value="1"
                                <?php echo e(old('enabled', $exchangeSettings->enabled ?? true) ? 'checked' : ''); ?>>
                            <label class="form-check-label"><?php echo e($exchange->name); ?> <?php echo e(admin_lang('enabled')); ?></label>
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input type="checkbox" name="testnet_enabled" class="form-check-input" value="1"
                                <?php echo e(old('testnet_enabled', $exchangeSettings->testnet_enabled ?? true) ? 'checked' : ''); ?>>
                            <label class="form-check-label">
                                <?php echo e(admin_lang('Allow testnet / demo')); ?>

                            </label>
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input type="checkbox" name="live_enabled" class="form-check-input" value="1"
                                <?php echo e(old('live_enabled', $exchangeSettings->live_enabled ?? false) ? 'checked' : ''); ?>>
                            <label class="form-check-label"><?php echo e(admin_lang('Allow live trading')); ?></label>
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input type="checkbox" name="development_stage_enabled" class="form-check-input" value="1"
                                <?php echo e(old('development_stage_enabled', $exchangeSettings->development_stage_enabled ?? false) ? 'checked' : ''); ?>>
                            <label class="form-check-label"><?php echo e(admin_lang('Development stage (restricted user access)')); ?></label>
                        </div>
                        <?php
                            $selectedDevelopmentUsers = old(
                                'development_stage_user_ids',
                                is_array($exchangeSettings->development_stage_user_ids ?? null)
                                    ? $exchangeSettings->development_stage_user_ids
                                    : []
                            );
                            $selectedDevelopmentUserIds = collect($selectedDevelopmentUsers)
                                ->map(fn ($id) => (int) $id)
                                ->all();
                        ?>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Allowed testing users (email)')); ?></label>
                            <select name="development_stage_user_ids[]" class="form-select" multiple size="8">
                                <?php $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $user): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <?php
                                        $userLabel = trim((string) (($user->firstname ?? '') . ' ' . ($user->lastname ?? '')));
                                        $userLabel = $userLabel !== '' ? $userLabel . ' - ' . $user->email : $user->email;
                                    ?>
                                    <option value="<?php echo e($user->id); ?>" <?php echo e(in_array((int) $user->id, $selectedDevelopmentUserIds, true) ? 'selected' : ''); ?>>
                                        <?php echo e($userLabel); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                            <div class="form-text">
                                When development stage is ON, only selected users can access this exchange on user pages.
                                Leave empty only when development stage is OFF.
                            </div>
                        </div>

                        <hr class="my-4">
                        <h6 class="mb-3"><?php echo e(admin_lang('Retirement state')); ?></h6>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Exchange lifecycle state')); ?></label>
                            <select name="retirement_state" class="form-select" required>
                                <?php
                                    $retirementState = old('retirement_state', $exchangeSettings->retirement_state ?? 'active');
                                ?>
                                <option value="active" <?php echo e($retirementState === 'active' ? 'selected' : ''); ?>>Active (Normal)</option>
                                <option value="creation_blocked" <?php echo e($retirementState === 'creation_blocked' ? 'selected' : ''); ?>>Creation Blocked (Existing bots can still run)</option>
                                <option value="retired" <?php echo e($retirementState === 'retired' ? 'selected' : ''); ?>>Retired (Execution disabled)</option>
                            </select>
                            <div class="form-text">Use Creation Blocked to stop new API keys/bots while allowing existing bots to execute.</div>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input type="checkbox" name="retirement_email_enabled" class="form-check-input" value="1"
                                <?php echo e(old('retirement_email_enabled', $exchangeSettings->retirement_email_enabled ?? true) ? 'checked' : ''); ?>>
                            <label class="form-check-label"><?php echo e(admin_lang('Send retirement reminder emails')); ?></label>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div>
                            <label class="form-label"><?php echo e(admin_lang('Retirement deadline')); ?></label>
                            <input type="datetime-local" name="retirement_deadline_at" class="form-control"
                                value="<?php echo e($retirementDeadlineValue); ?>">
                            <div class="form-text">Optional. This field uses the system timezone from General Settings: <strong><?php echo e($adminSystemTimezone); ?></strong>.</div>
                        </div>

                        <div class="mt-3">
                            <label class="form-label"><?php echo e(admin_lang('Reminder countdown days')); ?></label>
                            <input type="text" name="retirement_notice_days" class="form-control"
                                value="<?php echo e(old('retirement_notice_days', $exchangeSettings->retirement_notice_days ?? '30,14,7,3,1,0')); ?>"
                                placeholder="30,14,7,3,1,0">
                            <div class="form-text">Comma-separated non-negative days before deadline.</div>
                        </div>
                    </div>

                    <?php if($isBinanceSpot): ?>
                        <div class="col-md-6">
                            <label class="form-label"><?php echo e(admin_lang('Binance Spot Demo Base URL')); ?></label>
                            <input type="url" name="demo_base_url" class="form-control"
                                value="<?php echo e(old('demo_base_url', $exchangeSettings->demo_base_url ?? 'https://demo-api.binance.com')); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?php echo e(admin_lang('Legacy Spot Testnet Base URL')); ?></label>
                            <input type="url" name="legacy_testnet_base_url" class="form-control"
                                value="<?php echo e(old('legacy_testnet_base_url', $exchangeSettings->legacy_testnet_base_url ?? '')); ?>"
                                placeholder="https://testnet.binance.vision">
                            <div class="form-text">Optional override for legacy Spot testnet keys.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?php echo e(admin_lang('Binance Spot Live Base URL')); ?></label>
                            <input type="url" name="live_base_url" class="form-control"
                                value="<?php echo e(old('live_base_url', $exchangeSettings->live_base_url ?? 'https://api.binance.com')); ?>" required>
                        </div>
                    <?php elseif($isBinance): ?>
                        <div class="col-md-6">
                            <label class="form-label"><?php echo e(admin_lang('Binance Futures Testnet Base URL')); ?></label>
                            <input type="url" name="testnet_base_url" class="form-control"
                                value="<?php echo e(old('testnet_base_url', $exchangeSettings->testnet_base_url ?? 'https://testnet.binancefuture.com')); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?php echo e(admin_lang('Binance Futures Demo Base URL')); ?></label>
                            <input type="url" name="demo_base_url" class="form-control"
                                value="<?php echo e(old('demo_base_url', $exchangeSettings->demo_base_url ?? 'https://demo-fapi.binance.com')); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?php echo e(admin_lang('Binance Futures Live Base URL')); ?></label>
                            <input type="url" name="live_base_url" class="form-control"
                                value="<?php echo e(old('live_base_url', $exchangeSettings->live_base_url ?? 'https://fapi.binance.com')); ?>" required>
                        </div>
                    <?php else: ?>
                        <div class="col-md-6">
                            <label class="form-label"><?php echo e(admin_lang('Testnet / Demo Base URL')); ?></label>
                            <input type="url" name="testnet_base_url" class="form-control"
                                value="<?php echo e(old('testnet_base_url', $exchangeSettings->testnet_base_url ?? '')); ?>"
                                placeholder="https://testnet.example.com" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label"><?php echo e(admin_lang('Live Base URL')); ?></label>
                            <input type="url" name="live_base_url" class="form-control"
                                value="<?php echo e(old('live_base_url', $exchangeSettings->live_base_url ?? '')); ?>"
                                placeholder="https://api.example.com" required>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="alert alert-info mt-4 mb-0">
                    These settings are exchange-specific only. They control add/edit API key mode options, connection testing, bot activation/resume, and webhook trade execution for this exchange. Global bot policy, webhook security, symbols, and bot type availability remain under Trading Bot Settings.
                </div>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary"><?php echo e(admin_lang('Save Settings')); ?></button>
                    <a href="<?php echo e(route('admin.exchanges.index')); ?>" class="btn btn-secondary"><?php echo e(admin_lang('Back to Exchanges')); ?></a>
                </div>
            </form>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\exchanges\settings.blade.php ENDPATH**/ ?>
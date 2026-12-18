

<?php $__env->startSection('title', admin_lang('Trading Bot Settings')); ?>

<?php $__env->startSection('content'); ?>
    <div class="card custom-card">
        <div class="card-header">
            <h5 class="card-title mb-0"><?php echo e(admin_lang('Trading Bot Policy')); ?></h5>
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

            <form action="<?php echo e(route('admin.trading-bots.settings.update')); ?>" method="POST">
                <?php echo csrf_field(); ?>

                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="enabled" value="1"
                                <?php echo e(!empty($botSettings['enabled']) ? 'checked' : ''); ?>>
                            <label class="form-check-label"><?php echo e(admin_lang('Trading bot automation enabled')); ?></label>
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="global_kill_switch" value="1"
                                <?php echo e(!empty($botSettings['global_kill_switch']) ? 'checked' : ''); ?>>
                            <label class="form-check-label"><?php echo e(admin_lang('Emergency kill switch')); ?></label>
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="webhook_ip_whitelist_enabled" value="1"
                                <?php echo e(!empty($botSettings['webhook_ip_whitelist_enabled']) ? 'checked' : ''); ?>>
                            <label class="form-check-label"><?php echo e(admin_lang('Enable TradingView IP Whitelisting')); ?></label>
                            <small class="d-block text-muted">Blocks fake payloads using the configured TradingView CIDR ranges. Disable only for local testing.</small>
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="manual_test_payloads_enabled" value="1"
                                <?php echo e(!empty($botSettings['manual_test_payloads_enabled']) ? 'checked' : ''); ?>>
                            <label class="form-check-label"><?php echo e(admin_lang('Manual Test Payloads')); ?></label>
                            <small class="d-block text-muted">Show or hide the manual webhook test payloads on the user bot detail page.</small>
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input type="hidden" name="execution_settings_editable" value="0">
                            <input id="execution-settings-editable" class="form-check-input" type="checkbox" role="switch"
                                name="execution_settings_editable" value="1" aria-describedby="execution-settings-editable-help"
                                <?php if(old('execution_settings_editable', $botSettings['execution_settings_editable'])): echo 'checked'; endif; ?>>
                            <label for="execution-settings-editable" class="form-check-label"><?php echo e(admin_lang('Allow execution settings for all bots')); ?></label>
                            <small id="execution-settings-editable-help" class="d-block text-muted">
                                <?php echo e(admin_lang('Show entry direction, end date, and successful entry limit controls on each bot’s detail page. Turn off to grant access per bot from the Bots list. Saved restrictions continue to apply.')); ?>

                            </small>
                        </div>
                        <div class="alert alert-light border mb-0">
                            <div class="fw-semibold"><?php echo e(admin_lang('Testing access controls')); ?></div>
                            <div class="text-muted small">
                                Manage bot and exchange development allowlists under
                                <a href="<?php echo e(route('admin.trading-bots.testing-access')); ?>"><?php echo e(admin_lang('Testing Access')); ?></a>.
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Max Leverage')); ?></label>
                            <input type="number" name="max_leverage" class="form-control" min="1" max="125"
                                value="<?php echo e(old('max_leverage', $botSettings['max_leverage'])); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Max Fixed Investment')); ?></label>
                            <input type="number" step="0.01" name="max_fixed_investment" class="form-control" min="1"
                                value="<?php echo e(old('max_fixed_investment', $botSettings['max_fixed_investment'])); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="min-parent-margin" class="form-label">Minimum Parent Margin (USDT)</label>
                            <input id="min-parent-margin" type="number" step="0.00000001" name="min_parent_margin" class="form-control" min="0.01"
                                value="<?php echo e(old('min_parent_margin', $botSettings['min_parent_margin'] ?? 1)); ?>" required>
                            <div class="form-text">Minimum initial allocation per exchange target for parent bots. Exchange order minimums may be higher.</div>
                        </div>
                        <div class="mb-3">
                            <label for="min-copier-margin" class="form-label">Minimum Copier Margin (USDT)</label>
                            <input id="min-copier-margin" type="number" step="0.00000001" name="min_copier_margin" class="form-control" min="0.01"
                                value="<?php echo e(old('min_copier_margin', $botSettings['min_copier_margin'] ?? 1)); ?>" required>
                            <div class="form-text">Minimum initial allocation per exchange target for copied bots.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Max Daily Orders Per Bot')); ?></label>
                            <input type="number" name="max_daily_orders" class="form-control" min="1"
                                value="<?php echo e(old('max_daily_orders', $botSettings['max_daily_orders'])); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Auto-pause After Failed Orders')); ?></label>
                            <input type="number" name="auto_pause_after_failures" class="form-control" min="1"
                                value="<?php echo e(old('auto_pause_after_failures', $botSettings['auto_pause_after_failures'])); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Webhook Timestamp Max Skew (Seconds)')); ?></label>
                            <input type="number" name="webhook_timestamp_max_skew_seconds" class="form-control" min="0"
                                value="<?php echo e(old('webhook_timestamp_max_skew_seconds', $botSettings['webhook_timestamp_max_skew_seconds'] ?? 0)); ?>">
                            <div class="form-text">Set to 0 to disable timestamp freshness checks.</div>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label"><?php echo e(admin_lang('Exchange API Key Whitelist IPs')); ?></label>
                        <textarea name="exchange_api_key_whitelist_ips" class="form-control" rows="3"
                            placeholder="3.121.67.74&#10;18.156.88.234"><?php echo e(old('exchange_api_key_whitelist_ips', $botSettings['exchange_api_key_whitelist_ips'] ?? '')); ?></textarea>
                        <div class="form-text mb-3">Users will copy these server IP addresses into the exchange API key whitelist before saving credentials.</div>

                        <label class="form-label"><?php echo e(admin_lang('TradingView Allowed IPs / CIDRs')); ?></label>
                        <textarea name="tradingview_allowed_cidrs" class="form-control" rows="5"
                            placeholder="52.89.214.238/32&#10;34.212.75.30/32"><?php echo e(old('tradingview_allowed_cidrs', $botSettings['tradingview_allowed_cidrs'] ?? '')); ?></textarea>
                        <div class="form-text">Use one CIDR per line or comma-separated values. Leave empty to skip IP whitelist checks even when the whitelist toggle is enabled.</div>
                    </div>
                </div>

                <hr class="my-4">

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h5 class="mb-1"><?php echo e(admin_lang('Available Bot Types')); ?></h5>
                        <p class="text-muted mb-0">Disabled bot types disappear from the user bot wizard. At least one bot type must remain enabled.</p>
                    </div>
                    <span class="badge bg-secondary"><?php echo e(count($botTypeOptions)); ?> bot types</span>
                </div>

                <div class="table-responsive mb-3">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th><?php echo e(admin_lang('Enabled')); ?></th>
                                <th><?php echo e(admin_lang('Bot Type')); ?></th>
                                <th><?php echo e(admin_lang('Description')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__currentLoopData = $botTypeOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type => $option): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td>
                                        <input type="hidden" name="bot_types[<?php echo e($type); ?>][is_enabled]" value="0">
                                        <input class="form-check-input" type="checkbox" name="bot_types[<?php echo e($type); ?>][is_enabled]" value="1"
                                            <?php echo e(old('bot_types.' . $type . '.is_enabled', $option['is_enabled']) ? 'checked' : ''); ?>>
                                    </td>
                                    <td><strong><?php echo e($option['label']); ?></strong></td>
                                    <td class="text-muted"><?php echo e($option['description']); ?></td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>

                <div class="alert alert-warning mt-4">
                    Live trading should remain disabled until testnet execution, webhook logs, emergency pause controls, and the primary webhook URL rollout are verified.
                </div>

                <button class="btn btn-primary"><?php echo e(admin_lang('Save Settings')); ?></button>
            </form>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.application', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\bots\settings.blade.php ENDPATH**/ ?>
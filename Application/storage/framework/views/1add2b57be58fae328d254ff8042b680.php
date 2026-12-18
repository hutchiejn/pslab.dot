<?php $__env->startSection('title', 'Telegram Settings'); ?>
<?php $__env->startSection('container', 'dash-container-small'); ?>
<?php $__env->startSection('content'); ?>
    <?php ($isConnected = $connection && $connection->is_active); ?>
    <div class="settings telegram-settings">
        <div class="row g-3">
            <?php echo $__env->make('user.includes.settings-sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <div class="col-lg-8 col-xxl-9">
                <div class="card-v p-0">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0">Telegram Notifications</h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                                <div>
                                    <div class="small text-muted mb-1">Status</div>
                                    <?php if($isConnected): ?>
                                        <span class="badge bg-success">Connected</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Not Connected</span>
                                    <?php endif; ?>
                                </div>
                                <?php if($isConnected && $connection->telegram_username): ?>
                                    <div class="text-end">
                                        <div class="small text-muted mb-1">Telegram account</div>
                                        <div class="fw-semibold"><?php echo e('@' . $connection->telegram_username); ?></div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <p class="text-muted mb-4">
                                Connect your Telegram account securely through the Tradeless Telegram Bot. You will
                                never be asked for your Telegram password or Telegram API credentials.
                            </p>

                            <div class="alert alert-info mb-4">
                                Bot activity notifications are delivered asynchronously through the application queue.
                            </div>

                            <?php if($isConnected): ?>
                                <form action="<?php echo e(route('user.settings.telegram.preferences')); ?>" method="POST"
                                    class="telegram-preferences-panel border rounded p-3 mb-4">
                                    <?php echo csrf_field(); ?>
                                    <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
                                        <div>
                                            <div class="telegram-preference-title fw-semibold">Master notifications</div>
                                            <div class="small text-muted">Immediately pause or resume all Telegram delivery.</div>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input type="hidden" name="notifications_enabled" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch"
                                                id="telegram-notifications-enabled" name="notifications_enabled" value="1"
                                                <?php if(old('notifications_enabled', $connection->notifications_enabled)): echo 'checked'; endif; ?>>
                                            <label class="visually-hidden" for="telegram-notifications-enabled">
                                                Enable Telegram notifications
                                            </label>
                                        </div>
                                    </div>

                                    <div class="row g-3">
                                        <?php $__currentLoopData = $notificationPreferenceLabels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <div class="col-md-6">
                                                <div class="telegram-preference-card d-flex align-items-center justify-content-between gap-3 border rounded p-3 h-100">
                                                    <label class="telegram-preference-label mb-0" for="telegram-preference-<?php echo e($key); ?>"><?php echo e($label); ?></label>
                                                    <div class="form-check form-switch m-0">
                                                        <input type="hidden" name="preferences[<?php echo e($key); ?>]" value="0">
                                                        <input class="form-check-input" type="checkbox" role="switch"
                                                            id="telegram-preference-<?php echo e($key); ?>"
                                                            name="preferences[<?php echo e($key); ?>]" value="1"
                                                            <?php if(old('preferences.' . $key, $notificationPreferences[$key])): echo 'checked'; endif; ?>>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </div>

                                    <button type="submit" class="btn btn-primary ldp-btn-gradient btn-md mt-3">
                                        Save Notification Preferences
                                    </button>
                                </form>
                            <?php endif; ?>

                            <div class="d-flex flex-wrap gap-2">
                                <form action="<?php echo e(route('user.settings.telegram.connect')); ?>" method="POST"
                                    target="_blank" rel="noopener">
                                    <?php echo csrf_field(); ?>
                                    <button type="submit" class="btn btn-primary ldp-btn-gradient btn-md"
                                        <?php if(!$telegramAvailable): echo 'disabled'; endif; ?>>
                                        <?php echo e($isConnected ? 'Reconnect Telegram' : 'Connect Telegram'); ?>

                                    </button>
                                </form>

                                <?php if($isConnected): ?>
                                    <form action="<?php echo e(route('user.settings.telegram.test')); ?>" method="POST">
                                        <?php echo csrf_field(); ?>
                                        <button type="submit" class="btn btn-outline-primary btn-md">Send Test Message</button>
                                    </form>
                                    <form action="<?php echo e(route('user.settings.telegram.disconnect')); ?>" method="POST">
                                        <?php echo csrf_field(); ?>
                                        <button type="submit" class="btn btn-outline-danger btn-md">Disconnect</button>
                                    </form>
                                <?php endif; ?>
                            </div>

                            <?php if (! ($telegramAvailable)): ?>
                                <p class="small text-muted mt-3 mb-0">
                                    Telegram connection is not configured yet.
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\settings\telegram.blade.php ENDPATH**/ ?>
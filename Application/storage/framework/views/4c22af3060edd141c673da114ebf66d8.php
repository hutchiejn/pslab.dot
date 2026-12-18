
<?php $__env->startSection('title', admin_lang('Popup Settings')); ?>
<?php $__env->startSection('back', route('admin.settings.sales-notifications.index')); ?>
<?php $__env->startSection('container', 'container-max-lg'); ?>
<?php $__env->startSection('content'); ?>
    <?php
        $currentSoundUrl = !empty($popupSettings->sound_path)
            ? getLinkFromStorageProvider($popupSettings->sound_path)
            : null;
        $currentSoundName = $popupSettings->sound_path
            ? basename($popupSettings->sound_path)
            : null;
    ?>
    <form id="vironeer-submited-form" action="<?php echo e(route('admin.settings.sales-notifications.popup-settings.update')); ?>"
        method="POST" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <div class="card custom-card mb-4">
            <div class="card-header">
                <i class="fas fa-bell me-2"></i><?php echo e(admin_lang('Popup Overview')); ?>

            </div>
            <div class="card-body p-4">
                <p class="text-secondary mb-4">
                    <?php echo e(admin_lang('Control how the sales notification popup appears on public pages. Real mode is reserved for future implementation.')); ?>

                </p>
                <div class="row g-4">
                    <div class="col-12">
                        <label class="form-label"><?php echo e(admin_lang('Popup status')); ?> :</label>
                        <select name="is_enabled" class="form-select">
                            <option value="1" <?php echo e((string) old('is_enabled', (int) $popupSettings->is_enabled) === '1' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('On')); ?>

                            </option>
                            <option value="0" <?php echo e((string) old('is_enabled', (int) $popupSettings->is_enabled) === '0' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Off')); ?>

                            </option>
                        </select>
                        <div class="form-text mt-2">
                            <?php echo e(admin_lang('On means the sales notification popup is enabled. Off means the popup is disabled across the public storefront.')); ?>

                        </div>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Mode')); ?> :</label>
                        <select name="mode" class="form-select">
                            <option value="manual" <?php echo e(old('mode', $popupSettings->mode) == 'manual' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Manual')); ?>

                            </option>
                            <option value="real" <?php echo e(old('mode', $popupSettings->mode) == 'real' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Real')); ?>

                            </option>
                        </select>
                        <div class="form-text">
                            <?php echo e(admin_lang('Manual mode uses your saved sales notifications. Real mode remains reserved for future implementation.')); ?>

                        </div>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Wait before next popup seconds')); ?> :</label>
                        <input type="number" name="delay_seconds" class="form-control"
                            value="<?php echo e(old('delay_seconds', $popupSettings->delay_seconds)); ?>" min="1" max="300" required>
                        <div class="form-text">
                            <?php echo e(admin_lang('Set how many seconds the page waits after one popup fully disappears before showing the next one. This does not control how long the current popup stays visible.')); ?>

                        </div>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Popup visible seconds')); ?> :</label>
                        <input type="number" name="display_seconds" class="form-control"
                            value="<?php echo e(old('display_seconds', $popupSettings->display_seconds ?? \App\Models\SalesNotificationSetting::defaultAttributes()['display_seconds'])); ?>"
                            min="1" max="300" required>
                        <div class="form-text">
                            <?php echo e(admin_lang('Set how many seconds each popup stays on screen before it disappears.')); ?>

                        </div>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Limit repeats per visitor')); ?> :</label>
                        <select name="limit_once_per_ip" class="form-select">
                            <option value="1" <?php echo e((string) old('limit_once_per_ip', (int) ($popupSettings->limit_once_per_ip ?? \App\Models\SalesNotificationSetting::defaultAttributes()['limit_once_per_ip'])) === '1' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('On')); ?>

                            </option>
                            <option value="0" <?php echo e((string) old('limit_once_per_ip', (int) ($popupSettings->limit_once_per_ip ?? \App\Models\SalesNotificationSetting::defaultAttributes()['limit_once_per_ip'])) === '0' ? 'selected' : ''); ?>>
                                <?php echo e(admin_lang('Off')); ?>

                            </option>
                        </select>
                        <div class="form-text">
                            <?php echo e(admin_lang('On shows each popup only once per visitor IP per day. Off allows repeat popups for the same visitor.')); ?>

                        </div>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label"><?php echo e(admin_lang('Recent subscriptions base')); ?> :</label>
                        <input type="number" name="recent_subscriptions_base" class="form-control"
                            value="<?php echo e(old('recent_subscriptions_base', $popupSettings->recent_subscriptions_base ?? \App\Models\SalesNotificationSetting::DEFAULT_RECENT_SUBSCRIPTIONS_BASE)); ?>"
                            min="1" max="1000000" required>
                        <div class="form-text">
                            <?php echo e(admin_lang('Set the minimum count shown for the current pricing plan. Matching fake customer rows only increase the last-24-hours subscription number from this base.')); ?>

                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label"><?php echo e(admin_lang('Popup sound')); ?> :</label>
                        <input type="file" name="sound" class="form-control" accept=".mp3,.ogg,.wav,audio/*">
                        <div class="form-text">
                            <?php echo e(admin_lang('Upload one global sound file for the sales popup. Supported formats: MP3, OGG, WAV. Max size: 5 MB.')); ?>

                        </div>

                        <?php if($currentSoundUrl): ?>
                            <div class="border rounded p-3 mt-3">
                                <div class="d-flex flex-column gap-2">
                                    <div>
                                        <span class="fw-semibold"><?php echo e(admin_lang('Current sound')); ?>:</span>
                                        <span><?php echo e($currentSoundName); ?></span>
                                    </div>
                                    <audio controls preload="none" class="w-100">
                                        <source src="<?php echo e($currentSoundUrl); ?>">
                                        <?php echo e(admin_lang('Your browser does not support audio playback.')); ?>

                                    </audio>
                                    <div class="form-check mt-1">
                                        <input class="form-check-input" type="checkbox" name="remove_sound"
                                            value="1" id="remove_popup_sound"
                                            <?php echo e(old('remove_sound') ? 'checked' : ''); ?>>
                                        <label class="form-check-label" for="remove_popup_sound">
                                            <?php echo e(admin_lang('Remove the current popup sound')); ?>

                                        </label>
                                    </div>
                                    <div class="form-text">
                                        <?php echo e(admin_lang('Upload a new file to replace the current sound, or check the box above to remove it entirely.')); ?>

                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="form-text mt-2">
                                <?php echo e(admin_lang('No popup sound has been uploaded yet.')); ?>

                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 align-items-stretch">
            <div class="col-lg-6 d-flex">
                <div class="card custom-card w-100 h-100">
                    <div class="card-header">
                        <i class="fas fa-user me-2"></i><?php echo e(admin_lang('Name Display')); ?>

                    </div>
                    <div class="card-body p-4 d-flex flex-column">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label"><?php echo e(admin_lang('Name format')); ?> :</label>
                                <select name="name_format" class="form-select">
                                    <option value="initial" <?php echo e(old('name_format', $popupSettings->name_format) == 'initial' ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Initial')); ?>

                                    </option>
                                    <option value="full" <?php echo e(old('name_format', $popupSettings->name_format) == 'full' ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Full')); ?>

                                    </option>
                                </select>
                            </div>
                        </div>
                        <div class="form-text mt-auto pt-3">
                            <?php echo e(admin_lang('Choose whether the popup shows full customer names or initials only.')); ?>

                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 d-flex">
                <div class="card custom-card w-100 h-100">
                    <div class="card-header">
                        <i class="fas fa-location-dot me-2"></i><?php echo e(admin_lang('Popup Position')); ?>

                    </div>
                    <div class="card-body p-4 d-flex flex-column">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label"><?php echo e(admin_lang('Vertical position')); ?> :</label>
                                <select name="position_vertical" class="form-select">
                                    <option value="top"
                                        <?php echo e(old('position_vertical', $popupSettings->position_vertical) == 'top' ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Top')); ?>

                                    </option>
                                    <option value="bottom"
                                        <?php echo e(old('position_vertical', $popupSettings->position_vertical) == 'bottom' ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Bottom')); ?>

                                    </option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label"><?php echo e(admin_lang('Horizontal position')); ?> :</label>
                                <select name="position_horizontal" class="form-select">
                                    <option value="left"
                                        <?php echo e(old('position_horizontal', $popupSettings->position_horizontal) == 'left' ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Left')); ?>

                                    </option>
                                    <option value="right"
                                        <?php echo e(old('position_horizontal', $popupSettings->position_horizontal) == 'right' ? 'selected' : ''); ?>>
                                        <?php echo e(admin_lang('Right')); ?>

                                    </option>
                                </select>
                            </div>
                        </div>
                        <div class="form-text mt-auto pt-3">
                            <?php echo e(admin_lang('Set which corner of the public site should anchor the sales popup.')); ?>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\extra\sales-notifications\popup-settings.blade.php ENDPATH**/ ?>
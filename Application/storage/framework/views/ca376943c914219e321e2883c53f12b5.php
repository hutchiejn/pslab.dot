
<?php $__env->startSection('title', lang('Settings', 'account')); ?>
<?php $__env->startSection('container', 'dash-container-small'); ?>
<?php $__env->startSection('content'); ?>
    <div class="settings">
        <div class="row g-3">
            <?php echo $__env->make('user.includes.settings-sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <div class="col-lg-8 col-xxl-9">
                <div class="card-v p-0">
                    <div class="settings-box">
                        <div class="settings-box-header border-bottom px-4 py-4">
                            <h6 class="mb-0"><?php echo e(lang('Account details', 'account')); ?></h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <form id="deatilsForm" action="<?php echo e(route('user.settings.details.update')); ?>" method="POST"
                                enctype="multipart/form-data">
                                <?php echo csrf_field(); ?>
                                <input id="change_avatar" type="file" name="avatar"
                                    accept="image/jpg, image/jpeg, image/png" hidden />
                                <div class="row row-cols-1 row-cols-sm-2 g-3 mb-3">
                                    <div class="col">
                                        <label class="form-label text-dark"><?php echo e(lang('First Name', 'forms')); ?></label>
                                        <input type="firstname" name="firstname" class="form-control form-control-md"
                                            placeholder="<?php echo e(lang('First Name', 'forms')); ?>" maxlength="50"
                                            value="<?php echo e($user->firstname); ?>" required>
                                    </div>
                                    <div class="col">
                                        <label class="form-label text-dark"><?php echo e(lang('Last Name', 'forms')); ?></label>
                                        <input type="lastname" name="lastname" class="form-control form-control-md"
                                            placeholder="<?php echo e(lang('Last Name', 'forms')); ?>" maxlength="50"
                                            value="<?php echo e($user->lastname); ?>" required>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label text-dark"><?php echo e(lang('Email address', 'forms')); ?></label>
                                    <input type="email" name="email" class="form-control form-control-md"
                                        placeholder="<?php echo e(lang('Email address', 'forms')); ?>" value="<?php echo e($user->email); ?>"
                                        required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label text-dark"><?php echo e(lang('Address line 1', 'forms')); ?></label>
                                    <input type="text" name="address_1" class="form-control form-control-md"
                                        value="<?php echo e(@$user->address->address_1); ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label text-dark"><?php echo e(lang('Address line 2', 'forms')); ?> :</label>
                                    <input type="text" name="address_2" class="form-control form-control-md"
                                        placeholder="<?php echo e(lang('Apartment, suite, etc. (optional)', 'account')); ?>"
                                        value="<?php echo e(@$user->address->address_2); ?>">
                                </div>
                                <div class="row">
                                    <div class="col-lg-4">
                                        <div class="mb-3">
                                            <label class="form-label text-dark"><?php echo e(lang('City', 'forms')); ?></label>
                                            <input type="text" name="city" class="form-control form-control-md"
                                                value="<?php echo e(@$user->address->city); ?>" required>
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="mb-3">
                                            <label class="form-label text-dark"><?php echo e(lang('State', 'forms')); ?></label>
                                            <input type="text" name="state" class="form-control form-control-md"
                                                value="<?php echo e(@$user->address->state); ?>" required>
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="mb-3">
                                            <label class="form-label text-dark"><?php echo e(lang('Postal code', 'forms')); ?></label>
                                            <input type="text" name="zip" class="form-control form-control-md"
                                                value="<?php echo e(@$user->address->zip); ?>" required>
                                        </div>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label text-dark"><?php echo e(lang('Country', 'forms')); ?></label>
                                    <select id="country" name="country" class="form-select form-select-md" required>
                                        <?php $__currentLoopData = countries(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $country): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <option value="<?php echo e($country->id); ?>"
                                                <?php echo e($country->name == @$user->address->country ? 'selected' : ''); ?>>
                                                <?php echo e($country->name); ?>

                                            </option>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </select>
                                </div>
                                <div class="mb-4">
                                    <label class="form-label text-dark"><?php echo e(lang('Timezone', 'forms')); ?></label>
                                    <select id="timezone" name="timezone" class="form-select form-select-md">
                                        <?php $__currentLoopData = timezonesArray(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $timezoneKey => $timezoneValue): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <option value="<?php echo e($timezoneKey); ?>"
                                                <?php echo e($timezoneKey == $selectedTimezone ? 'selected' : ''); ?>>
                                                <?php echo e($timezoneValue); ?>

                                            </option>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </select>
                                    <div class="form-text">
                                        <?php echo e(lang('Timezone is suggested from your country, but you can change it manually.', 'account')); ?>

                                    </div>
                                </div>
                                <button class="btn btn-primary ldp-btn-gradient btn-md"><?php echo e(lang('Save Changes', 'account')); ?></button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const countrySelect = document.getElementById('country');
            const timezoneSelect = document.getElementById('timezone');
            const countryTimezoneMap = <?php echo json_encode($countryTimezoneMap ?? [], 15, 512) ?>;

            if (!countrySelect || !timezoneSelect) {
                return;
            }

            countrySelect.addEventListener('change', function () {
                const suggestedTimezone = countryTimezoneMap[this.value];

                if (suggestedTimezone) {
                    timezoneSelect.value = suggestedTimezone;
                }
            });
        });
    </script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\settings\index.blade.php ENDPATH**/ ?>

<?php $__env->startSection('section', admin_lang('Users')); ?>
<?php $__env->startSection('title', $user->name . ' | Details'); ?>
<?php $__env->startSection('back', route('admin.users.index')); ?>
<?php $__env->startSection('content'); ?>
    <div class="row">
        <div class="col-lg-3">
            <?php echo $__env->make('admin.includes.userlist', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>
        <div class="col-lg-9">
            <form id="vironeer-submited-form" action="<?php echo e(route('admin.users.update', $user->id)); ?>" method="POST">
                <?php echo csrf_field(); ?>
                <?php echo method_field('PUT'); ?>
                <div class="card custom-card mb-3">
                    <div class="card-header"><?php echo e(admin_lang('Actions')); ?></div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-lg-4 my-1">
                                <label class="form-label"><?php echo e(admin_lang('Account status')); ?> : </label>
                                <input type="checkbox" name="status" data-toggle="toggle"
                                    data-on="<?php echo e(admin_lang('Active')); ?>" data-off="<?php echo e(admin_lang('Banned')); ?>"
                                    <?php echo e($user->status ? 'checked' : ''); ?>>
                            </div>
                            <div class="col-lg-4 my-1">
                                <label class="form-label"><?php echo e(admin_lang('Email status')); ?> : </label>
                                <input type="checkbox" name="email_status" data-toggle="toggle"
                                    data-on="<?php echo e(admin_lang('Verified')); ?>" data-off="<?php echo e(admin_lang('Unverified')); ?>"
                                    <?php echo e(!is_null($user->email_verified_at) ? 'checked' : ''); ?>>
                            </div>
                            <div class="col-lg-4 my-1">
                                <label class="form-label"><?php echo e(admin_lang('Two-Factor Authentication')); ?> : </label>
                                <input id="2faCheckbox" type="checkbox" name="google2fa_status" data-toggle="toggle"
                                    data-on="<?php echo e(admin_lang('Active')); ?>" data-off="<?php echo e(admin_lang('Disabled')); ?>"
                                    <?php echo e($user->google2fa_status ? 'checked' : ''); ?>>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card custom-card">
                    <div class="card-header"><?php echo e(admin_lang('Account details')); ?></div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-lg-6">
                                <div class="mb-3">
                                    <label class="form-label"><?php echo e(admin_lang('Firstname')); ?> :<span
                                            class="red">*</span></label>
                                    <input type="firstname" name="firstname" class="form-control form-control-lg"
                                        value="<?php echo e($user->firstname); ?>" required>
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="mb-3">
                                    <label class="form-label"><?php echo e(admin_lang('Lastname')); ?> :<span
                                            class="red">*</span></label>
                                    <input type="lastname" name="lastname" class="form-control form-control-lg"
                                        value="<?php echo e($user->lastname); ?>" required>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('E-mail Address')); ?> :<span
                                    class="red">*</span></label>
                            <div class="input-group mb-3">
                                <input type="email" name="email" class="form-control form-control-lg"
                                    value="<?php echo e($user->email); ?>" required>
                                <button class="btn btn-primary" type="button" data-bs-toggle="modal"
                                    data-bs-target="#sendMailModal"><i
                                        class="far fa-paper-plane me-2"></i><?php echo e(admin_lang('Send Email')); ?></button>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Address line 1')); ?> :</label>
                            <input type="text" name="address_1" class="form-control form-control-lg"
                                value="<?php echo e(@$user->address->address_1); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Address line 2')); ?> :</label>
                            <input type="text" name="address_2" class="form-control form-control-lg"
                                placeholder="<?php echo e(admin_lang('Apartment, suite, etc. (optional)')); ?>"
                                value="<?php echo e(@$user->address->address_2); ?>">
                        </div>
                        <div class="row">
                            <div class="col-lg-4">
                                <div class="mb-3">
                                    <label class="form-label"><?php echo e(admin_lang('City')); ?> :</label>
                                    <input type="text" name="city" class="form-control form-control-lg"
                                        value="<?php echo e(@$user->address->city); ?>">
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="mb-3">
                                    <label class="form-label"><?php echo e(admin_lang('State')); ?> :</label>
                                    <input type="text" name="state" class="form-control form-control-lg"
                                        value="<?php echo e(@$user->address->state); ?>">
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="mb-3">
                                    <label class="form-label"><?php echo e(admin_lang('Postal code')); ?> :</label>
                                    <input type="text" name="zip" class="form-control form-control-lg"
                                        value="<?php echo e(@$user->address->zip); ?>">
                                </div>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label"><?php echo e(admin_lang('Country')); ?> :</label>
                            <select name="country" class="form-select form-control-lg">
                                <option value="" selected disabled><?php echo e(admin_lang('Choose')); ?></option>
                                <?php $__currentLoopData = countries(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $country): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($country->id); ?>" <?php if($country->name == @$user->address->country): ?> selected <?php endif; ?>>
                                        <?php echo e($country->name); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                        <hr>
                        <div class="row">
                            <div class="col-lg-6">
                                <div class="mb-3">
                                    <label class="form-label"><?php echo e(admin_lang('Referral Code')); ?> :</label>
                                    <input type="text" class="form-control form-control-lg" value="<?php echo e($user->referral_code); ?>" readonly>
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="mb-3">
                                    <label class="form-label"><?php echo e(admin_lang('Affiliate Commission Percentage Override')); ?> :</label>
                                    <input type="number" name="affiliate_commission_percentage" class="form-control form-control-lg"
                                        value="<?php echo e(old('affiliate_commission_percentage', $user->affiliate_commission_percentage)); ?>"
                                        min="0" max="100" step="0.01" placeholder="<?php echo e(admin_lang('Use global default when empty')); ?>">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label"><?php echo e(admin_lang('Referral URL')); ?> :</label>
                            <input type="text" class="form-control form-control-lg" value="<?php echo e($user->referral_url); ?>" readonly>
                        </div>
                        <div class="mb-0">
                            <label class="form-label"><?php echo e(admin_lang('Referrer')); ?> :</label>
                            <input type="text" class="form-control form-control-lg"
                                value="<?php echo e($user->referrer ? $user->referrer->name . ' (' . $user->referrer->email . ')' : admin_lang('No referrer attached')); ?>" readonly>
                        </div>
                    </div>
                </div>
            </form>
            <div class="card custom-card mb-3">
                <div class="card-header"><?php echo e(admin_lang('Bot Demo Visibility')); ?></div>
                <div class="card-body">
                    <p class="mb-2"><?php echo e(admin_lang('Hide bots and bot history from before the selected month in this user’s bot pages. Hidden active bots continue trading.')); ?></p>
                    <form action="<?php echo e(route('admin.users.bot-demo-visibility', $user)); ?>" method="POST">
                        <?php echo csrf_field(); ?>
                        <label class="form-label" for="botDemoFromMonth"><?php echo e(admin_lang('First visible month')); ?></label>
                        <input id="botDemoFromMonth" type="month" name="from_month" class="form-control mb-2"
                            value="<?php echo e(old('from_month', $user->bot_demo_from_month)); ?>" required>
                        <?php $__errorArgs = ['from_month'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?> <p class="text-danger mb-2"><?php echo e($message); ?></p> <?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-primary" type="submit" name="action" value="apply"><?php echo e(admin_lang('Apply cutoff')); ?></button>
                            <?php if($user->bot_demo_from_month): ?>
                                <button class="btn btn-outline-secondary" type="submit" name="action" value="restore" formnovalidate><?php echo e(admin_lang('Restore full history')); ?></button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="sendMailModal" tabindex="-1" aria-labelledby="sendMailModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="sendMailModalLabel"><?php echo e(admin_lang('Send Mail to ')); ?><?php echo e($user->email); ?>

                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="<?php echo e(route('admin.users.sendmail', $user->id)); ?>" method="POST">
                    <?php echo csrf_field(); ?>
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-lg-6">
                                <div class="mb-3">
                                    <label class="form-label"><?php echo e(admin_lang('Subject')); ?> : <span
                                            class="red">*</span></label>
                                    <input type="subject" name="subject" class="form-control form-control-lg" required>
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="mb-3">
                                    <label class="form-label"><?php echo e(admin_lang('Reply to')); ?> : <span
                                            class="red">*</span></label>
                                    <input type="email" name="reply_to" class="form-control form-control-lg"
                                        value="<?php echo e(authAdmin()->email); ?>" required>
                                </div>
                            </div>
                        </div>
                        <textarea name="message" rows="10" class="ckeditor"></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-primary btn-lg"><?php echo e(admin_lang('Send')); ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/ckeditor.js')); ?>"></script>
        <script src="<?php echo e(asset('assets/vendor/libs/ckeditor/plugins/uploadAdapterPlugin.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\users\edit\index.blade.php ENDPATH**/ ?>
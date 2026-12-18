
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
                            <h6 class="mb-0"><?php echo e(lang('2FA Authentication', 'account')); ?></h6>
                        </div>
                        <div class="settings-box-body p-4">
                            <p class="text-muted">
                                <?php echo e(lang('2fa top description', 'account')); ?>

                            </p>
                            <div class="row my-3">
                                <div class="col-lg-5 m-auto">
                                    <?php if(!$user->google2fa_status): ?>
                                        <div class="text-center mb-2">
                                            <?php echo $QR_Image; ?>

                                        </div>
                                        <div class="input-group mb-3">
                                            <input id="input-link" type="text" class="form-control form-control-md"
                                                value="<?php echo e($user->google2fa_secret); ?>" readonly>
                                            <button type="button" class="btn btn-light btn-copy"
                                                data-clipboard-target="#input-link" title="Copy 2FA secret"
                                                aria-label="Copy 2FA secret"><i
                                                    class="far fa-clone"></i></button>
                                        </div>
                                        <a href="#" class="btn btn-primary ldp-btn-gradient btn-md w-100" data-bs-toggle="modal"
                                            data-bs-target="#towfactorModal"><?php echo e(lang('Enable 2FA Authentication', 'account')); ?></a>
                                    <?php else: ?>
                                        <a href="#" class="btn btn-danger ldp-btn-gradient btn-md w-100" data-bs-toggle="modal"
                                            data-bs-target="#towfactorDisableModal"><?php echo e(lang('Disable 2FA Authentication', 'account')); ?></a>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <p class="text-muted mb-2">
                                <?php echo e(lang('2fa bottom description', 'account')); ?>:
                            </p>
                            <li class="mb-1"><a target="_blank"
                                    href="https://apps.apple.com/us/app/google-authenticator/id388497605"><?php echo e(lang('Google Authenticator for iOS', 'account')); ?></a>
                            </li>
                            <li class="mb-1"><a target="_blank"
                                    href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2&hl=en&gl=US"><?php echo e(lang('Google Authenticator for Android', 'account')); ?></a>
                            </li>
                            <li class="mb-1"><a target="_blank"
                                    href="https://apps.apple.com/us/app/microsoft-authenticator/id983156458"><?php echo e(lang('Microsoft Authenticator for iOS', 'account')); ?></a>
                            </li>
                            <li><a target="_blank"
                                    href="https://play.google.com/store/apps/details?id=com.azure.authenticator&hl=en_US&gl=US"><?php echo e(lang('Microsoft Authenticator for Android', 'account')); ?></a>
                            </li>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php if(!$user->google2fa_status): ?>
        <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'towfactorModal','showCloseButton' => false,'bodyClass' => '']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'towfactorModal','showCloseButton' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(false),'bodyClass' => '']); ?>
            <form action="<?php echo e(route('user.settings.2fa.enable')); ?>" method="POST" data-ajax-submit>
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(lang('OTP Code', 'forms')); ?></label>
                    <input type="text" name="otp_code" class="form-control form-control-md input-numeric"
                        placeholder="••• •••" maxlength="6" required>
                </div>
                <div class="d-flex justify-content-between">
                    <button type="submit"
                        class="btn btn-primary ldp-btn-gradient btn-md w-100 me-2" data-processing-submit data-processing-text="Processing..."><?php echo e(lang('Enable', 'account')); ?></button>
                    <button type="button" class="btn btn-secondary btn-md w-100 ms-2"
                        data-bs-dismiss="modal"><?php echo e(lang('Close')); ?></button>
                </div>
            </form>
         <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
    <?php else: ?>
        <?php if (isset($component)) { $__componentOriginal9f64f32e90b9102968f2bc548315018c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal9f64f32e90b9102968f2bc548315018c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.modal','data' => ['id' => 'towfactorDisableModal','showCloseButton' => false,'bodyClass' => '']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('modal'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['id' => 'towfactorDisableModal','showCloseButton' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(false),'bodyClass' => '']); ?>
            <form action="<?php echo e(route('user.settings.2fa.disable')); ?>" method="POST" data-ajax-submit>
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    <label class="form-label"><?php echo e(lang('OTP Code', 'forms')); ?></label>
                    <input type="text" name="otp_code" class="form-control form-control-md input-numeric"
                        placeholder="••• •••" maxlength="6" required>
                </div>
                <div class="d-flex justify-content-between">
                    <button type="submit"
                        class="btn btn-primary ldp-btn-gradient btn-md w-100 me-2" data-processing-submit data-processing-text="Processing..."><?php echo e(lang('Disable', 'account')); ?></button>
                    <button type="button" class="btn btn-secondary btn-md w-100 ms-2"
                        data-bs-dismiss="modal"><?php echo e(lang('Close')); ?></button>
                </div>
            </form>
         <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $attributes = $__attributesOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__attributesOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal9f64f32e90b9102968f2bc548315018c)): ?>
<?php $component = $__componentOriginal9f64f32e90b9102968f2bc548315018c; ?>
<?php unset($__componentOriginal9f64f32e90b9102968f2bc548315018c); ?>
<?php endif; ?>
    <?php endif; ?>
    <?php $__env->startPush('scripts_libs'); ?>
        <script src="<?php echo e(asset('assets/vendor/libs/clipboard/clipboard.min.js')); ?>"></script>
    <?php $__env->stopPush(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\settings\2fa.blade.php ENDPATH**/ ?>
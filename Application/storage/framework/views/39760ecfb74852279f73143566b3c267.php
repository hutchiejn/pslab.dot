<div class="col-lg-4 col-xxl-3">
    <div class="card-v p-4">
        <div class="settings-side">
            <div class="settings-user">
                <div class="settings-user-img mb-3">
                    <img id="avatar_preview" src="<?php echo e(asset(authUser()->avatar)); ?>" alt="<?php echo e(authUser()->name); ?>" />
                    <?php if(request()->routeIs('user.settings.index')): ?>
                        <div class="settings-user-img-change">
                            <label for="change_avatar">
                                <i class="fa fa-camera"></i>
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="settings-user-title">
                    <p class="mb-0 h5 text-center"><?php echo e(authUser()->name); ?></p>
                </div>
            </div>
            <div class="settings-links">
                <a href="<?php echo e(route('user.settings.index')); ?>"
                    class="settings-link <?php echo e(request()->routeIs('user.settings.index') ? 'active' : ''); ?>">
                    <i class="fa fa-edit"></i><?php echo e(lang('Account details', 'account')); ?>

                </a>

                <a href="<?php echo e(route('user.bots.index')); ?>"
                    class="settings-link <?php echo e(request()->routeIs('user.bots.*') ? 'active' : ''); ?>">
                    <i class="fas fa-robot"></i>Trading Bots
                </a>
                <?php if(!isset($exchangeAccessAllowed) || $exchangeAccessAllowed): ?>
                    <a href="<?php echo e(route('user.exchange-accounts.index')); ?>"
                        class="settings-link <?php echo e(request()->routeIs('user.exchange-accounts.*') ? 'active' : ''); ?>">
                        <i class="fas fa-plug"></i>Exchange
                    </a>
                <?php endif; ?>
                <a href="<?php echo e(route('user.settings.affiliate')); ?>"
                    class="settings-link <?php echo e(request()->routeIs('user.settings.affiliate') || request()->routeIs('user.settings.affiliate.*') ? 'active' : ''); ?>">
                    <i class="fa-solid fa-link"></i>Affiliate
                </a>
                <a href="<?php echo e(route('user.settings.telegram')); ?>"
                    class="settings-link <?php echo e(request()->routeIs('user.settings.telegram*') ? 'active' : ''); ?>">
                    <i class="fa-brands fa-telegram"></i>Telegram
                </a>
                <a href="<?php echo e(route('user.settings.subscription')); ?>"
                    class="settings-link <?php echo e(request()->routeIs('user.settings.subscription') ? 'active' : ''); ?>">
                    <i class="fa-regular fa-gem"></i><?php echo e(lang('My Subscription', 'account')); ?>

                </a>
                <a href="<?php echo e(route('user.settings.billing')); ?>"
                    class="settings-link <?php echo e(request()->routeIs('user.settings.billing') || request()->routeIs('user.settings.billing.*') ? 'active' : ''); ?>">
                    <i class="fa-solid fa-credit-card"></i>Billing Center
                </a>
                <a href="<?php echo e(route('user.settings.payment-history')); ?>"
                    class="settings-link <?php echo e(request()->routeIs('user.settings.payment-history') ? 'active' : ''); ?>">
                    <i class="fa-solid fa-receipt"></i><?php echo e(lang('Payment History', 'account')); ?>

                </a>
                <a href="<?php echo e(route('user.settings.password')); ?>"
                    class="settings-link <?php echo e(request()->routeIs('user.settings.password') ? 'active' : ''); ?>">
                    <i class="fas fa-sync-alt"></i><?php echo e(lang('Change Password', 'account')); ?>

                </a>
                <a href="<?php echo e(route('user.settings.2fa')); ?>"
                    class="settings-link <?php echo e(request()->routeIs('user.settings.2fa') ? 'active' : ''); ?>">
                    <i class="fas fa-fingerprint"></i><?php echo e(lang('2FA Authentication', 'account')); ?>

                </a>
            </div>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\includes\settings-sidebar.blade.php ENDPATH**/ ?>

<?php
    $compactNavigation = (bool) ($modernNavigation ?? false);
    $isImpersonatingSession = app(\App\Services\Impersonation\ImpersonationService::class)->isImpersonating(request());
?>

<div class="drop-down user-menu ms-3" data-dropdown="" data-dropdown-position="top">
    <button type="button" class="drop-down-btn" aria-expanded="false" aria-controls="navbar-account-menu" aria-label="<?php echo e(lang('Account', 'account')); ?>">
        <img src="<?php echo e(asset(authUser()->avatar)); ?>" alt="" class="user-img">
        <span class="user-name"><?php echo e($compactNavigation ? lang('Account', 'account') : authUser()->name); ?></span>
        <?php if($compactNavigation): ?><span class="nav-mobile-account-name"><?php echo e(authUser()->name); ?></span><?php endif; ?>
        <i class="fa fa-angle-down ms-2 nav-account-chevron" aria-hidden="true"></i>
    </button>
    <div class="drop-down-menu<?php echo e($compactNavigation ? ' nav-account-panel' : ''); ?>" id="navbar-account-menu">
        <?php if($compactNavigation): ?>
            <div class="nav-account-identity">
                <img src="<?php echo e(asset(authUser()->avatar)); ?>" alt="" width="40" height="40" class="nav-account-avatar">
                <div class="nav-account-name"><strong><?php echo e(authUser()->name); ?></strong><span><?php echo e(lang('My account', 'account')); ?></span></div>
            </div>
            <div class="nav-section-label"><?php echo e(lang('Workspace')); ?></div>
        <?php endif; ?>
        <a href="<?php echo e(route('user.dashboard.index')); ?>" class="drop-down-item" <?php if(request()->routeIs('user.dashboard.index')): ?> aria-current="page" <?php endif; ?>>
            <i class="fa-solid fa-gauge" aria-hidden="true"></i>
            <span><?php echo e(lang('Dashboard', 'dashboard')); ?></span>
        </a>
        <a href="<?php echo e(route('user.bots.index')); ?>" class="drop-down-item" <?php if(request()->routeIs('user.bots.*')): ?> aria-current="page" <?php endif; ?>>
            <i class="fas fa-robot" aria-hidden="true"></i>
            <span><?php echo e($compactNavigation ? lang('Bot List') : lang('Trading Bots')); ?></span>
        </a>
        <a href="<?php echo e(route('user.operations.index')); ?>" class="drop-down-item">
            <i class="fas fa-tasks"></i>
            <span>Operations</span>
        </a>
        <?php if(!isset($exchangeAccessAllowed) || $exchangeAccessAllowed): ?>
            <a href="<?php echo e(route('user.exchange-accounts.index')); ?>" class="drop-down-item">
                <i class="fas fa-plug"></i>
                <span>Exchange</span>
            </a>
        <?php endif; ?>
        <?php if($compactNavigation): ?>
            <div class="nav-section-label nav-account-separator"><?php echo e(lang('Account', 'account')); ?></div>
        <a href="<?php echo e(route('user.settings.index')); ?>" class="drop-down-item" <?php if(request()->routeIs('user.settings.index')): ?> aria-current="page" <?php endif; ?>>
            <i class="fa-solid fa-user" aria-hidden="true"></i>
            <span><?php echo e(lang('Profile', 'account')); ?> <span class="nav-profile-settings">&amp; <?php echo e(lang('Settings', 'account')); ?></span></span>
        </a>
            <a href="<?php echo e(route('user.settings.billing')); ?>" class="drop-down-item"><i class="fa fa-credit-card" aria-hidden="true"></i><span><?php echo e(lang('Subscription & Billing')); ?></span></a>
        <?php endif; ?>
        <a href="<?php echo e(route('user.settings.affiliate')); ?>" class="drop-down-item">
            <i class="fa-solid fa-link"></i>
            <span>Affiliate</span>
        </a>
        <?php if (! ($compactNavigation)): ?>
        <a href="<?php echo e(route('user.settings.index')); ?>" class="drop-down-item">
            <i class="fa fa-cog"></i>
            <span><?php echo e(lang('Settings', 'account')); ?></span>
        </a>
        <?php endif; ?>
        <?php if($compactNavigation): ?><div class="nav-account-signout-separator" aria-hidden="true"></div><?php endif; ?>
        <?php if($isImpersonatingSession): ?>
            <a href="#"
                onclick="event.preventDefault(); document.getElementById('leave-impersonation-form').submit();"
                class="drop-down-item text-danger nav-account-signout">
                <i class="fa fa-user-secret"></i>
                <span>Leave impersonation</span>
            </a>
        <?php else: ?>
            <a href="#" onclick="event.preventDefault(); document.getElementById('logout-form').submit();"
                class="drop-down-item text-danger nav-account-signout">
                <i class="fa fa-power-off"></i>
                <span><?php echo e(lang('Logout', 'auth')); ?></span>
            </a>
        <?php endif; ?>
    </div>
</div>
<form id="logout-form" class="d-inline" action="<?php echo e(route('logout')); ?>" method="POST">
    <?php echo csrf_field(); ?>
</form>
<form id="leave-impersonation-form" class="d-inline" action="<?php echo e(route('user.impersonation.leave')); ?>" method="POST">
    <?php echo csrf_field(); ?>
</form>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\global\user-menu.blade.php ENDPATH**/ ?>
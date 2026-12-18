<?php

    $workspaceNavbar = $navigationContext === 'workspace';
    $sharedSettings = $settings ?? null;
    $navbarMenuLinks = $navbarMenuLinks ?? collect();
    $marketplaceAvailable = (bool) ($marketplaceAvailable ?? false);
    $siteName = data_get($sharedSettings, 'general.site_name', config('app.name', 'Tradeless'));
    $registrationEnabled = (bool) data_get($sharedSettings, 'actions.registration_status', false);
    $toolOnlyNavbar = !$workspaceNavbar && !empty($toolOnlyNavbar);
    $affiliateNavbar = !$workspaceNavbar && !$toolOnlyNavbar && request()->routeIs('affiliates', 'affiliates.terms');
    $modernNavigation = !$toolOnlyNavbar && !$affiliateNavbar;
    $logoUrl = $toolOnlyNavbar ? ($mainHomeUrl ?? route('home')) : route('home');
    $homeUrl = $mainHomeUrl ?? route('home');
    $loginUrl = $toolOnlyNavbar ? ($mainLoginUrl ?? route('login')) : route('login');
    $registerUrl = $toolOnlyNavbar ? ($mainRegisterUrl ?? route('register')) : route('register');
    $toolOnlyAuthenticatedIdentity = $toolOnlyNavbar
        ? ($authenticatedIdentity ?? app(\App\Services\ToolAuthenticationService::class)->authenticatedIdentity())
        : null;
?>
<div class="nav-bar <?php echo e($workspaceNavbar ? 'is-fixed' : 'public-site-navbar'); ?> <?php echo e(!$workspaceNavbar && !empty($navbarScrolling) ? 'scrolling' : ''); ?> <?php echo e($affiliateNavbar ? 'affiliate-navbar' : ''); ?>" <?php if($modernNavigation): ?> data-nav-design="026c" data-nav-mobile="026d" <?php endif; ?> data-shared-navigation="<?php echo e($workspaceNavbar ? 'workspace' : ($toolOnlyNavbar ? 'tester' : 'public')); ?>">
    <div class="container">
        <div class="nav-bar-container">
            <a href="<?php echo e($logoUrl); ?>" class="logo" aria-label="<?php echo e($siteName); ?> home">
                <?php echo $__env->make('includes.brand', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            </a>
            <div class="nav-bar-menu" id="navbarMenu">
                <div class="overlay"></div>
                <div class="nav-bar-links" <?php if($modernNavigation): ?> id="navbar-drawer-panel" <?php endif; ?>>
                    <div class="nav-bar-menu-header">
                        <?php if($modernNavigation): ?>
                            <span class="nav-mobile-heading"><?php echo e($siteName); ?><small><?php echo e(lang('Navigation')); ?></small></span>
                        <?php endif; ?>
                        <button class="nav-bar-menu-close ms-auto"
                                type="button"
                                aria-label="Close navigation menu">
                            <i class="fa fa-times"></i>
                        </button>
                    </div>
                    <nav class="nav-bar-primary" aria-label="Primary navigation">
                    <?php if($toolOnlyNavbar): ?>
                        <a href="<?php echo e($homeUrl); ?>" class="link">
                            <div class="link-title">
                                <span><?php echo e(lang('Back to Homepage')); ?></span>
                            </div>
                        </a>
                    <?php elseif($affiliateNavbar): ?>
                        <?php $__currentLoopData = ['how-it-works' => 'How It Works', 'commission' => 'Commission', 'benefits' => 'Benefits', 'affiliate-faq' => 'FAQ']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $anchor => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <a href="<?php echo e(route('affiliates')); ?>#<?php echo e($anchor); ?>" class="link"><div class="link-title"><span><?php echo e($label); ?></span></div></a>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    <?php else: ?>
                        <?php echo $__env->make('includes.navigation.primary', [
                            'includePublicExtras' => true,
                        ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    <?php endif; ?>
                    </nav>
                    <?php if($modernNavigation && auth()->check()): ?>
                        <div class="nav-mobile-account" data-nav-account-slot></div>
                    <?php endif; ?>
                    <div class="nav-bar-utilities" aria-label="Display and language preferences">
                        <?php if($modernNavigation): ?><div class="nav-mobile-section-label"><?php echo e(lang('Preferences')); ?></div><?php endif; ?>
                        <?php if (! ($toolOnlyNavbar)): ?>
                            <?php echo $__env->make('global.language-menu', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        <?php endif; ?>
                        <div class="nav-bar-theme">
                            <?php echo $__env->make('includes.theme-toggle', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        </div>
                    </div>
                    <?php if (! ($workspaceNavbar)): ?>
                    <div class="nav-bar-auth">
                    <?php if($toolOnlyNavbar): ?>
                        <a href="<?php echo e($loginUrl); ?>"
                            class="link-btn <?php echo e(empty($toolOnlyAuthenticatedIdentity) ? '' : 'd-none'); ?>"
                            id="testerNavbarLoginLink">
                            <span class="btn ldp-btn-outline btn-md ldp-signin-btn"><?php echo e(lang('Sign In', 'auth')); ?></span>
                        </a>
                        <?php if($registrationEnabled): ?>
                            <a href="<?php echo e($registerUrl); ?>"
                                class="link-btn <?php echo e(empty($toolOnlyAuthenticatedIdentity) ? '' : 'd-none'); ?>"
                                id="testerNavbarRegisterLink">
                                <span class="btn ldp-btn-gradient btn-md"><?php echo e(lang('Sign Up', 'auth')); ?></span>
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if(auth()->guard()->guest()): ?>
                            <?php if($affiliateNavbar): ?>
                                <a href="<?php echo e($loginUrl); ?>" class="btn ldp-btn-outline btn-md ldp-signin-btn affiliate-nav-login">Login</a>
                                <?php if($registrationEnabled): ?><a href="<?php echo e($registerUrl); ?>" class="btn ldp-btn-gradient btn-md affiliate-nav-cta">Become an Affiliate <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
                            <?php else: ?>
                            <a href="<?php echo e($loginUrl); ?>" class="link-btn">
                                <span class="btn ldp-btn-outline btn-md ldp-signin-btn"><?php echo e(lang('Sign In', 'auth')); ?></span>
                            </a>
                            <?php if($registrationEnabled): ?>
                                <a href="<?php echo e($registerUrl); ?>" class="link-btn">
                                    <span class="btn ldp-btn-gradient btn-md"><?php echo e(lang('Sign Up', 'auth')); ?></span>
                                </a>
                            <?php endif; ?>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if(auth()->check() && $affiliateNavbar): ?>
                            <a href="<?php echo e(route('user.settings.affiliate')); ?>" class="btn ldp-btn-gradient btn-md affiliate-nav-cta">Affiliate Center <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                        <?php endif; ?>
                    <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="nav-bar-actions">
                <?php if($toolOnlyNavbar): ?>
                    <span id="testerSignedInBadge"
                        class="btn ldp-btn-outline btn-md d-none"
                        aria-live="polite">
                        <?php echo e(lang('Signed In', 'auth')); ?>

                    </span>
                    <?php echo $__env->make('includes.tradingview-tester-user-menu', [
                        'authenticatedIdentity' => $toolOnlyAuthenticatedIdentity,
                    ], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <?php else: ?>
                    <?php if(auth()->guard()->check()): ?>
                        <?php echo $__env->make('global.user-menu', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    <?php endif; ?>
                <?php endif; ?>
                <button class="nav-bar-menu-btn"
                        type="button"
                        aria-label="Toggle navigation menu"
                        aria-expanded="false"
                        aria-controls="navbarMenu">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <rect x="3" y="6" width="18" height="2" rx="1" fill="currentColor"/>
                        <rect x="3" y="11" width="18" height="2" rx="1" fill="currentColor"/>
                        <rect x="3" y="16" width="18" height="2" rx="1" fill="currentColor"/>
                    </svg>
                </button>
            </div>
        </div>
    </div>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\includes\navigation\shared.blade.php ENDPATH**/ ?>
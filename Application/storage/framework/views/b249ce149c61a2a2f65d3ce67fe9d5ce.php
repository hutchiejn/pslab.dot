<!DOCTYPE html>
<html lang="<?php echo e(getLang()); ?>" class="psl-modal-stable psl-public-modal-theme">

<head>
    <?php echo $__env->make('global.head', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php $__env->startPush('styles'); ?>
        <?php echo app('Illuminate\Foundation\Vite')('resources/css/auth.css'); ?>
    <?php $__env->stopPush(); ?>
    <?php echo $__env->make('global.styles', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo head_code(); ?>

</head>

<body class="<?php echo e(request()->routeIs('login', 'register', 'register.success') ? 'auth-entry-page' : ''); ?>">
    <?php
        $authReturnTo = old('return_to', $returnTo ?? request()->query('return_to'));
        $loginLink = route('login') . ($authReturnTo ? '?return_to=' . urlencode($authReturnTo) : '');
        $registerLink = route('register') . ($authReturnTo ? '?return_to=' . urlencode($authReturnTo) : '');
        $siteName = data_get($settings ?? null, 'general.site_name', config('app.name', 'Tradeless'));
        $darkLogo = asset(data_get($settings ?? null, 'media.dark_logo', 'images/logo-dark.png'));
        $lightLogo = asset(data_get($settings ?? null, 'media.light_logo', 'images/logo-light.png'));
        $languageMenuEnabled = (bool) data_get($settings ?? null, 'actions.language_menu_status', false)
            && count($languages ?? []) > 1;
        $registrationEnabled = (bool) data_get($settings ?? null, 'actions.registration_status', true);
    ?>
    <div class="sign">
        <nav class="sign-nav">
            <div class="container h-100">
                <div class="row row-cols-auto justify-content-between align-items-center flex-nowrap h-100">
                    <div class="col sign-nav-brand">
                        <a class="logo" href="<?php echo e(route('home')); ?>">
                            <img class="logo-dark" src="<?php echo e($darkLogo); ?>"
                                alt="<?php echo e($siteName); ?>" />
                            <img class="logo-light d-none" src="<?php echo e($lightLogo); ?>"
                                alt="<?php echo e($siteName); ?>" />
                        </a>
                    </div>
                    <div class="col">
                        <div class="row row-cols-auto g-2 align-items-center flex-nowrap">
                            <div class="col">
                                <?php echo $__env->make('includes.theme-toggle', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                            </div>
                            <?php if($languageMenuEnabled): ?>
                                <div class="col">
                                    <div class="auth-dropdown lang me-2" data-dropdown>
                                        <div class="auth-dropdown-btn">
                                            <img src="<?php echo e(getLangFlag()); ?>" alt="<?php echo e(getLangName()); ?>" />
                                            <span><?php echo e(getLangName()); ?></span>
                                            <i class="fa fa-chevron-down fa-sm"></i>
                                        </div>
                                        <div class="auth-dropdown-menu">
                                            <?php $__currentLoopData = $languages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $language): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <a href="<?php echo e(langURL($language->code)); ?>"
                                                    class="auth-dropdown-item <?php echo e(getLang() == $language->code ? 'active' : ''); ?>">
                                                    <img src="<?php echo e(asset($language->flag)); ?>"
                                                        alt="<?php echo e($language->name); ?>" />
                                                    <span><?php echo e($language->name); ?></span>
                                                </a>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <div class="col">
                                <?php if(auth()->guard()->check()): ?>
                                    <form class="d-inline" action="<?php echo e(route('logout')); ?>" method="POST">
                                        <?php echo csrf_field(); ?>
                                        <button class="sign-btn"><i class="fas fa-sign-out-alt"></i><span
                                                class="ms-2 d-none d-sm-inline-block"><?php echo e(lang('Logout', 'auth')); ?></span></button>
                                    </form>
                                <?php else: ?>
                                    <?php if(request()->routeIs('register')): ?>
                                        <a href="<?php echo e($loginLink); ?>" class="btn btn-outline-primary ldp-btn-gradient">
                                            <i class="fa fa-sign-in"></i>
                                            <span
                                                class="ms-1 d-none d-sm-inline-block"><?php echo e(lang('Sign In', 'auth')); ?></span>
                                        </a>
                                    <?php elseif(request()->routeIs('login')): ?>
                                        <?php if($registrationEnabled): ?>
                                            <a href="<?php echo e($registerLink); ?>" class="btn btn-outline-primary ldp-btn-gradient">
                                                <i class="fas fa-user-plus"></i>
                                                <span
                                                    class="ms-1 d-none d-sm-inline-block"><?php echo e(lang('Sign Up', 'auth')); ?></span>
                                            </a>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <a href="<?php echo e($loginLink); ?>" class="btn btn-outline-primary ldp-btn-gradient">
                                            <i class="fa fa-sign-in"></i>
                                            <span
                                                class="ms-1 d-none d-sm-inline-block"><?php echo e(lang('Sign In', 'auth')); ?></span>
                                        </a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </nav>
        <div class="sign-body my-auto">
            <div class="container">
                <?php echo $__env->yieldContent('content'); ?>
            </div>
        </div>
        <footer class="sign-footer mt-auto">
            <div class="container">
                <div class="text-center">
                    <p class="text-muted mb-3 mb-md-0">&copy; <span data-year></span>
                        <?php echo e($siteName); ?> - <?php echo e(lang('All rights reserved')); ?>.</p>
                </div>
            </div>
        </footer>
    </div>
    <?php $__env->startPush('scripts'); ?>
        
        <?php echo app('Illuminate\Foundation\Vite')('resources/js/auth.js'); ?>
    <?php $__env->stopPush(); ?>
    <?php echo $__env->make('configurations.config', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('configurations.widgets', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('global.scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <script>
        window.addEventListener('pageshow', function(event) {
            if (event.persisted) {
                window.location.reload();
            }
        });
    </script>
    <?php if($errors->any()): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    toastr.error('<?php echo e($error); ?>')
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            });
        </script>
    <?php elseif(session('status')): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                toastr.success('<?php echo e(session('status')); ?>')
            });
        </script>
    <?php elseif(session('resent')): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                toastr.success('<?php echo e(lang('Link has been resend Successfully', 'auth')); ?>')
            });
        </script>
    <?php endif; ?>
</body>

</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\layouts\auth.blade.php ENDPATH**/ ?>
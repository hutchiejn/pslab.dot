<?php echo $__env->make('includes.navbar', [
    'navbarScrolling' => true,
    'toolOnlyNavbar' => true,
    'mainHomeUrl' => $mainHomeUrl ?? route('home'),
    'mainLoginUrl' => $mainLoginUrl ?? route('login'),
    'mainRegisterUrl' => $mainRegisterUrl ?? route('register'),
], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\includes\tradingview-tester-navbar.blade.php ENDPATH**/ ?>
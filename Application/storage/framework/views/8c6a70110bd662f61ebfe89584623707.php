<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Signing Out...</title>
<?php echo $__env->make('global.apple-touch-icon', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
</head>
<body>
    <form id="logoutBridgeForm" method="POST" action="<?php echo e($logoutUrl); ?>">
        <?php echo csrf_field(); ?>
        <?php if(!empty($returnTo)): ?>
            <input type="hidden" name="return_to" value="<?php echo e($returnTo); ?>">
        <?php endif; ?>
    </form>
    <script>
        document.getElementById('logoutBridgeForm').submit();
    </script>
    <noscript>
        <p>Continue to sign out.</p>
        <button type="submit" form="logoutBridgeForm">Sign out</button>
    </noscript>
</body>
</html>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\auth\logout-bridge.blade.php ENDPATH**/ ?>
<?php
    $brandName = data_get($settings ?? null, 'general.site_name', config('app.name', 'Tradeless'));
    $lightThemeLogo = asset(data_get($settings ?? null, 'media.dark_logo', 'images/logo-dark.png'));
    $darkThemeLogo = asset(data_get($settings ?? null, 'media.light_logo', 'images/logo-light.png'));
?>
<img class="logo-dark"
     src="<?php echo e($lightThemeLogo); ?>"
     alt="<?php echo e($brandName); ?>">
<img class="logo-light d-none"
     src="<?php echo e($darkThemeLogo); ?>"
     alt="<?php echo e($brandName); ?>">
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\includes\brand.blade.php ENDPATH**/ ?>
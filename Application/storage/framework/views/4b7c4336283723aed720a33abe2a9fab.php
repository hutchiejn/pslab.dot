<?php
   
    $sharedSettings = $settings ?? null;
    $primaryColor = data_get($sharedSettings, 'colors.secondary_color', data_get(settings('colors'), 'secondary_color', '#8b5cf6'));
    $secondaryColor = data_get($sharedSettings, 'colors.primary_color', data_get(settings('colors'), 'primary_color', '#6f42c1'));
    $themeMode = data_get($sharedSettings, 'theme.mode_default', data_get(settings('theme'), 'mode_default', 'dark'));
    $pageDefaultTheme = trim($__env->yieldContent('default_theme'));
?>
<script>
    "use strict";
    const config = {
        lang: "<?php echo e(getLang()); ?>",
        baseURL: "<?php echo e(url('/')); ?>",
        countryCode: "<?php echo e(ipInfo()->location->country_code == 'Other' ? 'US' : ipInfo()->location->country_code); ?>",
        primaryColor: "<?php echo e($primaryColor); ?>",
        secondaryColor: "<?php echo e($secondaryColor); ?>",
        themeMode: <?php if($pageDefaultTheme): ?> document.documentElement.dataset.theme || <?php echo json_encode($pageDefaultTheme, 15, 512) ?> <?php else: ?> <?php echo json_encode($themeMode, 15, 512) ?> <?php endif; ?>,
        copiedToClipboardSuccess: "<?php echo e(lang('Copied to clipboard')); ?>",
        actionConfirm: "<?php echo e(lang('Are you sure?')); ?>",
        generatorPromptError: "<?php echo e(lang('Enter what do you want to generate', 'home page')); ?>",
        generatorSamplesError: "<?php echo e(lang('Please choose how many samples you want to generate', 'home page')); ?>",
        generatorSizeError: "<?php echo e(lang('Image size cannot be empty', 'home page')); ?>",
        translates: {
            viewImage: "<?php echo e(lang('View Image')); ?>",
        }
    };
</script>
<?php echo $__env->yieldPushContent('config'); ?>
<script>
    "use strict";
    let configObjects = JSON.stringify(config),
        getConfig = JSON.parse(configObjects);
</script>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\configurations\config.blade.php ENDPATH**/ ?>
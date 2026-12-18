<?php
    $siteName = data_get($settings ?? null, 'general.site_name', config('app.name', 'Tradeless'));
?>
<footer class="dash-footer">
    <div class="container-lg">
        <div class="dash-footer-copyright text-center">
            <p class="mb-0">&copy; <span data-year></span>
                <?php echo e($siteName); ?> - <?php echo e(lang('All rights reserved')); ?>.</p>
        </div>
    </div>
</footer>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\includes\footer.blade.php ENDPATH**/ ?>
<li class="list-group-item">
    <div class="row g-2 align-items-center">
        <div class="col-12 col-lg-8">
            <label for="is_visible" class="col-form-label d-block"><strong><?php echo e(admin_lang('Show plan')); ?></strong></label>
            <small><?php echo e(admin_lang('Show this plan in customer plan listings. Existing subscriptions and renewals keep working when hidden.')); ?></small>
        </div>
        <div class="col-12 col-lg-4">
            <input type="hidden" name="is_visible" value="0">
            <input type="checkbox" id="is_visible" name="is_visible" value="1" data-toggle="toggle"
                data-on="<?php echo e(admin_lang('Visible')); ?>" data-off="<?php echo e(admin_lang('Hidden')); ?>"
                <?php echo e(old('is_visible', $isVisible) ? 'checked' : ''); ?>>
        </div>
    </div>
</li>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\plans\visibility.blade.php ENDPATH**/ ?>
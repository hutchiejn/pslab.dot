<hr class="my-4">
<h5 class="mb-3"><?php echo e(admin_lang('Navigation presentation')); ?></h5>
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label" for="menu-placement"><?php echo e(admin_lang('Placement')); ?></label>
        <select id="menu-placement" name="placement" class="form-select" required aria-describedby="placement-help">
            <?php $__currentLoopData = ['auto' => 'Automatic (recommended)', 'primary' => 'Primary navigation', 'more' => 'More dropdown']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <option value="<?php echo e($value); ?>" <?php if(old('placement', $navbarMenu->placement ?? 'auto') === $value): echo 'selected'; endif; ?>><?php echo e(admin_lang($label)); ?></option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
        <div class="form-text" id="placement-help"><?php echo e(admin_lang('Applies to individual links. Promoted links use the saved menu order, after fixed workspace links. Excess primary links and labels longer than 20 display-width units move into More.')); ?></div>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="menu-audience"><?php echo e(admin_lang('Audience')); ?></label>
        <select id="menu-audience" name="audience" class="form-select" required aria-describedby="audience-help">
            <?php $__currentLoopData = ['all' => 'Everyone', 'guest' => 'Guests only', 'user' => 'Signed-in users only', 'hidden' => 'Hidden']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <option value="<?php echo e($value); ?>" <?php if(old('audience', $navbarMenu->audience ?? 'all') === $value): echo 'selected'; endif; ?>><?php echo e(admin_lang($label)); ?></option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
        <div class="form-text" id="audience-help"><?php echo e(admin_lang('A hidden or restricted group also hides its children. Visibility does not grant or revoke route permissions.')); ?></div>
    </div>
</div>
<div class="note note-info mt-3 mb-0">
    <?php echo e(admin_lang('Dashboard and Trading Bots remain fixed for signed-in users. Tools and Learn catalog entries are managed separately from custom navigation links. Moving a directory link into More makes it a direct link.')); ?>

</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\navigation\navbarMenu\presentation-fields.blade.php ENDPATH**/ ?>
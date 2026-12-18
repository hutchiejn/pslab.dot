<div class="bot-exchange-filter mb-3">
    <label class="bot-exchange-filter-label" for="<?php echo e($selectId); ?>">
        <i class="fas fa-layer-group me-1" aria-hidden="true"></i> Execution scope
    </label>
    <select id="<?php echo e($selectId); ?>" class="form-select form-select-sm bot-exchange-select" data-bot-exchange-select aria-describedby="<?php echo e($selectId); ?>-help">
        <?php $__currentLoopData = $analytics['options']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $option): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <option value="<?php echo e($option['key']); ?>"><?php echo e($option['label']); ?></option>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </select>
    <p class="bot-exchange-filter-hint mb-0" id="<?php echo e($selectId); ?>-help">One strategy and webhook; each target has independent trading results. The selected scope applies to both sections.</p>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\exchange-scope-selector.blade.php ENDPATH**/ ?>
<?php $__currentLoopData = $fields; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $field): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <div class="<?php echo \Illuminate\Support\Arr::toCssClasses(['ct-wide' => !empty($field['multiline'])]); ?>">
        <label for="ct-<?php echo e($key); ?>"><?php echo e($field['label']); ?></label>
        <?php if($key === 'side'): ?>
            <div class="ct-segments" role="group" aria-label="<?php echo e($field['label']); ?>">
                <?php $__currentLoopData = $field['options']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $choice): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <label><input type="radio" id="<?php echo e($loop->first ? 'ct-side' : 'ct-side-short'); ?>" name="side" value="<?php echo e($choice); ?>" <?php if($choice === $field['value']): echo 'checked'; endif; ?>><span><?php echo e($choice); ?></span></label>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        <?php elseif(isset($field['options'])): ?>
            <select class="form-select" id="ct-<?php echo e($key); ?>" name="<?php echo e($key); ?>">
                <?php $__currentLoopData = $field['options']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $option): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option <?php if($option === $field['value']): echo 'selected'; endif; ?>><?php echo e($option); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        <?php elseif(!empty($field['multiline'])): ?>
            <textarea class="form-control" rows="3" id="ct-<?php echo e($key); ?>" name="<?php echo e($key); ?>" required><?php echo e($field['value']); ?></textarea>
        <?php else: ?>
            <input class="form-control" id="ct-<?php echo e($key); ?>" type="number" step="any" name="<?php echo e($key); ?>" value="<?php echo e($field['value']); ?>" required>
        <?php endif; ?>
    </div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\tools\partials\fields.blade.php ENDPATH**/ ?>
<?php if($children->isNotEmpty()): ?>
    <div class="editorial-guide-children">
        <p>Supporting guides (<?php echo e($children->count()); ?>)</p>
        <ul>
            <?php $__currentLoopData = $children->take(3); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $child): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <li><a href="<?php echo e($child->publicUrl()); ?>"><?php echo e($child->title); ?></a></li>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </ul>
        <?php if($children->count() > 3): ?><a class="editorial-action" href="<?php echo e($parentUrl); ?>">View all supporting guides</a><?php endif; ?>
    </div>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\guides\editorial-children.blade.php ENDPATH**/ ?>
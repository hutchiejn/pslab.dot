<nav class="article-reader-toc mt-2" aria-label="On this page">
    <ul class="list-unstyled mb-0">
        <?php $__currentLoopData = $readingSections; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $section): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <li class="<?php echo e($section['level'] > 2 ? 'article-toc-nested' : ''); ?>">
                <a class="article-toc-link" href="#<?php echo e($section['id']); ?>"><?php echo e($section['label']); ?></a>
            </li>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </ul>
</nav>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\blog\includes\article-toc.blade.php ENDPATH**/ ?>
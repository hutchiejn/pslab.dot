<div class="editorial-listing-meta">
    <?php if($article->parent_article_id): ?><span>Supporting guide</span>
    <?php elseif($article->silo_path): ?><span>Core guide</span>
    <?php else: ?><span><?php echo e(lang('Article', 'blog')); ?></span><?php endif; ?>
    <?php if($article->difficulty): ?><span><?php echo e(ucfirst($article->difficulty)); ?></span><?php endif; ?>
    <?php if($article->created_at): ?><time datetime="<?php echo e($article->created_at->toDateString()); ?>"><?php echo e($article->created_at->format('M j, Y')); ?></time><?php endif; ?>
</div>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\blog\includes\listing-meta.blade.php ENDPATH**/ ?>
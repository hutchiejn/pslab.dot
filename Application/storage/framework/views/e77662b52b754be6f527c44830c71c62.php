<?php if($bot->is_child_bot): ?>
    <?php
        $parent = $bot->parentBot;
        $parentName = $parent && $parent->is_public && filled($parent->public_title)
            ? $parent->public_title
            : $parent?->name;
    ?>
    <div class="bot-row-meta text-break mb-1" data-parent-bot-reference>
        <i class="fas fa-copy me-1" aria-hidden="true"></i><span>Parent bot:</span>
        <strong class="bot-row-value"><?php echo e(filled($parentName) ? $parentName : 'Unavailable'); ?></strong>
    </div>
<?php endif; ?>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\parent-bot-reference.blade.php ENDPATH**/ ?>
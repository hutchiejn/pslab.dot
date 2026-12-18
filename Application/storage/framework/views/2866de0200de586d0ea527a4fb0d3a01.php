<span class="dd-nodrag d-none d-md-inline-flex gap-1 ms-2">
    <span class="badge bg-light text-dark border"><?php echo e(admin_lang(['auto' => 'Automatic', 'primary' => 'Primary', 'more' => 'More'][$menu->placement ?? 'auto'] ?? 'Automatic')); ?></span>
    <span class="badge <?php echo e(($menu->audience ?? 'all') === 'hidden' ? 'bg-secondary' : 'bg-light text-dark border'); ?>"><?php echo e(admin_lang(['all' => 'Everyone', 'guest' => 'Guests', 'user' => 'Signed in', 'hidden' => 'Hidden'][$menu->audience ?? 'all'] ?? 'Hidden')); ?></span>
</span>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\navigation\navbarMenu\presentation-badges.blade.php ENDPATH**/ ?>
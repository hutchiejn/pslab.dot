<?php $__env->startSection('title', 'Affiliate Marketing Materials'); ?>
<?php $__env->startSection('link', route('admin.affiliates.materials.create')); ?>
<?php $__env->startSection('content'); ?>
    <?php if(session('status')): ?><div class="alert alert-success" role="status"><?php echo e(session('status')); ?></div><?php endif; ?>
    <div class="card custom-card">
        <div class="card-header d-flex flex-wrap justify-content-between gap-3"><span>Marketing Materials</span><a href="<?php echo e(route('admin.affiliates.materials.create')); ?>">Upload creative</a></div>
        <div class="card-body"><p class="text-secondary mb-0">Publish approved artwork for signed-in affiliates. Originals and previews are stored privately. PNG, JPG, WEBP and PDF, up to 20 MB.</p></div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Creative</th><th>Category</th><th>File</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $materials; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $material): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td><div class="d-flex gap-3 align-items-center">
                                <?php if($material->thumbnail_path || $material->format !== 'pdf'): ?><img src="<?php echo e(route('admin.affiliates.materials.preview', $material)); ?>" alt="" width="72" height="54" style="object-fit:contain" loading="lazy"><?php else: ?><i class="fa-regular fa-file-pdf fa-2x" aria-hidden="true"></i><?php endif; ?>
                                <div><strong><?php echo e($material->title); ?></strong><small class="d-block text-muted">Updated <?php echo e(dateFormat($material->updated_at)); ?></small></div>
                            </div></td>
                            <td><?php echo e(\App\Models\AffiliateMaterial::CATEGORIES[$material->category]); ?></td>
                            <td><?php echo e(strtoupper($material->format)); ?><small class="d-block text-muted"><?php if($material->width): ?><?php echo e($material->width); ?> × <?php echo e($material->height); ?> px · <?php endif; ?><?php echo e(number_format($material->size / 1024)); ?> KB</small></td>
                            <td><span class="badge <?php echo e($material->is_published ? 'bg-success' : 'bg-secondary'); ?>"><?php echo e($material->is_published ? 'Published' : 'Unpublished'); ?></span></td>
                            <td><div class="d-flex flex-wrap gap-2">
                                <a href="<?php echo e(route('admin.affiliates.materials.preview', $material)); ?>" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener">Preview</a>
                                <a href="<?php echo e(route('admin.affiliates.materials.edit', $material)); ?>" class="btn btn-sm btn-primary">Edit</a>
                                <form method="POST" action="<?php echo e(route('admin.affiliates.materials.destroy', $material)); ?>"><?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?><button class="btn btn-sm btn-outline-danger vironeer-able-to-delete">Delete</button></form>
                            </div></td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr><td colspan="5" class="text-center py-5"><i class="fa-regular fa-folder-open fa-2x mb-3" aria-hidden="true"></i><h2 class="h5">No marketing materials yet</h2><p class="text-muted">Upload your first approved creative. Save it unpublished until it is ready.</p><a class="btn btn-primary" href="<?php echo e(route('admin.affiliates.materials.create')); ?>">Upload creative</a></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer"><?php echo e($materials->links()); ?></div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.grid', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\affiliates\materials\index.blade.php ENDPATH**/ ?>
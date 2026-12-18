
<?php $__env->startSection('title', admin_lang('Image Deatils') . ' | #' . hashid($generatedImage->id)); ?>
<?php $__env->startSection('back', route('admin.images.index')); ?>
<?php $__env->startSection('content'); ?>
    <?php if($generatedImage->user): ?>
        <div class="card custom-card mb-3">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <a href="<?php echo e(route('admin.users.edit', $generatedImage->user->id)); ?>">
                            <img class="border rounded-circle border-2" src="<?php echo e(asset($generatedImage->user->avatar)); ?>"
                                width="60" height="60">
                        </a>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <a href="<?php echo e(route('admin.users.edit', $generatedImage->user->id)); ?>" class="text-dark">
                            <h5 class="mb-1">
                                <?php echo e($generatedImage->user->name); ?>

                            </h5>
                            <p class="mb-0 text-muted"><?php echo e($generatedImage->user->email); ?></p>
                        </a>
                    </div>
                    <div class="flex-grow-3 ms-3">
                        <a href="<?php echo e(route('admin.users.edit', $generatedImage->user->id)); ?>" class="btn btn-dark"
                            target="_blank"><i class="fa fa-eye me-2"></i><?php echo e(admin_lang('View details')); ?></a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body text-center">
                    <div class="file d-flex h-100 justify-content-center align-items-center">
                        <img src="<?php echo e($generatedImage->getMainImageLink()); ?>" alt="<?php echo e($generatedImage->prompt); ?>"
                            class="responsive-image">
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <ul class="custom-list-group list-group list-group-flush">
                    <li class="list-group-item">
                        <?php if($generatedImage->visibility): ?>
                            <a href="<?php echo e(route('images.show', hashid($generatedImage->id))); ?>" target="_blank"
                                class="btn btn-primary btn-lg w-100 mb-3"><i
                                    class="fas fa-external-link-alt me-2"></i><?php echo e(admin_lang('Preview')); ?></a>
                        <?php endif; ?>
                        <a href="<?php echo e(route('admin.images.download', $generatedImage->id)); ?>"
                            class="btn btn-dark btn-lg w-100 mb-3"><i
                                class="fas fa-download me-2"></i><?php echo e(admin_lang('Download')); ?></a>
                        <form action="<?php echo e(route('admin.images.destroy', $generatedImage->id)); ?>" method="POST">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button class="vironeer-able-to-delete btn btn-danger btn-lg w-100"><i
                                    class="far fa-trash-alt me-2"></i><?php echo e(admin_lang('Delete')); ?></button>
                        </form>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <strong><?php echo e(admin_lang('ID')); ?></strong>
                        <span>#<?php echo e(hashid($generatedImage->id)); ?></span>
                    </li>
                    <li class="list-group-item">
                        <div> <strong><?php echo e(admin_lang('Prompt')); ?></strong></div>
                        <span><?php echo e($generatedImage->prompt); ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <strong><?php echo e(admin_lang('Size')); ?></strong>
                        <span><?php echo e($generatedImage->size); ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <strong><?php echo e(admin_lang('Storage')); ?></strong>
                        <span>
                            <?php if($generatedImage->storageProvider->alias == 'local'): ?>
                                <span><i
                                        class="fas fa-server me-2"></i><?php echo e($generatedImage->storageProvider->alias); ?></span>
                            <?php else: ?>
                                <a class="text-dark capitalize"
                                    href="<?php echo e(route('admin.settings.storage.edit', $generatedImage->storageProvider->id)); ?>">
                                    <i class="fas fa-server me-2"></i><?php echo e($generatedImage->storageProvider->alias); ?>

                                </a>
                            <?php endif; ?>
                        </span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <strong><?php echo e(admin_lang('Upload date')); ?></strong>
                        <span><?php echo e(dateFormat($generatedImage->created_at)); ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <strong><?php echo e(admin_lang('Expiry date')); ?></strong>
                        <span><?php echo e($generatedImage->expiry_at ? dateFormat($generatedImage->expiry_at) : admin_lang('Unlimited time')); ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <strong><?php echo e(admin_lang('Downloads')); ?></strong>
                        <span><?php echo e(formatNumber($generatedImage->downloads)); ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <strong><?php echo e(admin_lang('Views')); ?></strong>
                        <span><?php echo e(formatNumber($generatedImage->views)); ?></span>
                    </li>
                </ul>
                <div class="card-body border-top">
                    <form id="vironeer-submited-form" action="<?php echo e(route('admin.images.update', $generatedImage->id)); ?>"
                        method="POST">
                        <?php echo csrf_field(); ?>
                        <label class="form-label"><?php echo e(admin_lang('Visibility')); ?> : </label>
                        <input type="checkbox" name="visibility" data-toggle="toggle" data-on="<?php echo e(admin_lang('Public')); ?>"
                            data-off="<?php echo e(admin_lang('Private')); ?>" <?php echo e($generatedImage->visibility ? 'checked' : ''); ?>>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('admin.layouts.form', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\Images\edit.blade.php ENDPATH**/ ?>
<?php $__env->startSection('title', 'Affiliate'); ?>
<?php $__env->startPush('styles'); ?>
    <link rel="stylesheet" href="<?php echo e(asset('assets/extra/css/affiliate-center.css')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/css/affiliate-center.css'))); ?>">
<?php $__env->stopPush(); ?>
<?php $__env->startPush('scripts'); ?>
    <script defer src="<?php echo e(asset('assets/extra/js/affiliate-materials.js')); ?>?v=<?php echo e(filemtime(public_path('assets/extra/js/affiliate-materials.js'))); ?>"></script>
<?php $__env->stopPush(); ?>
<?php $__env->startSection('content'); ?>
    <div class="settings affiliate-ui">
        <div class="row g-3">
            <?php echo $__env->make('user.includes.settings-sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <div class="col-lg-8 col-xxl-9">
                <?php echo $__env->make('user.settings.partials.affiliate-tabs', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                <div class="card-v p-4 mb-4">
                    <h1 class="h4 mb-2">Marketing Materials</h1>
                    <p class="text-muted mb-4">Download approved assets to promote Tradeless. Keep the official artwork unchanged and include your affiliate disclosure.</p>
                    <form method="GET" action="<?php echo e(route('user.settings.affiliate.materials')); ?>" class="row g-3" data-material-search>
                        <div class="col-md-6">
                            <label for="material-search" class="form-label">Search materials</label>
                            <input type="search" id="material-search" name="q" maxlength="120" class="form-control" placeholder="Search by title" value="<?php echo e(request('q')); ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="material-category" class="form-label">Category</label>
                            <select id="material-category" name="category" class="form-select">
                                <option value="">All Materials</option>
                                <?php $__currentLoopData = \App\Models\AffiliateMaterial::CATEGORIES; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($key); ?>" <?php if(request('category') === $key): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex align-items-end"><button type="submit" class="btn btn-primary w-100">Search</button></div>
                        <p class="text-muted mb-0" role="status" data-library-loading hidden>Loading materials…</p>
                    </form>
                    <?php if($errors->any()): ?><div class="alert alert-danger mt-3 mb-0"><?php echo e($errors->first()); ?></div><?php endif; ?>
                </div>
                <div class="affiliate-material-grid">
                    <?php $__empty_1 = true; $__currentLoopData = $materials; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $material): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <article class="card-v p-0 affiliate-material-card">
                            <a class="affiliate-material-preview" href="<?php echo e(route('user.settings.affiliate.materials.preview', $material)); ?>" target="_blank" rel="noopener" aria-label="Preview <?php echo e($material->title); ?> (opens in a new tab)">
                                <?php if($material->thumbnail_path || $material->format !== 'pdf'): ?>
                                    <img src="<?php echo e(route('user.settings.affiliate.materials.preview', $material)); ?>" alt="<?php echo e($material->title); ?>" loading="lazy" data-material-image>
                                    <span class="affiliate-material-unavailable" hidden>Preview unavailable. Try downloading the original.</span>
                                <?php else: ?>
                                    <span class="affiliate-document"><i class="fa-regular fa-file-pdf" aria-hidden="true"></i><span>Preview PDF</span></span>
                                <?php endif; ?>
                            </a>
                            <div class="p-4">
                                <span class="affiliate-kicker text-muted"><?php echo e(\App\Models\AffiliateMaterial::CATEGORIES[$material->category]); ?></span>
                                <h2 class="h6 my-2"><?php echo e($material->title); ?></h2>
                                <?php if($material->description): ?><p class="text-muted small mb-3"><?php echo e($material->description); ?></p><?php endif; ?>
                                <p class="text-muted small"><?php echo e(strtoupper($material->format)); ?> <?php if($material->width): ?> · <?php echo e($material->width); ?> × <?php echo e($material->height); ?> px <?php endif; ?> · <?php echo e(number_format($material->size / 1024)); ?> KB</p>
                                <a class="btn btn-outline-primary w-100" href="<?php echo e(route('user.settings.affiliate.materials.download', $material)); ?>"><i class="fa-solid fa-download me-2" aria-hidden="true"></i>Download</a>
                            </div>
                        </article>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <div class="card-v p-5 text-center affiliate-empty">
                            <i class="fa-regular fa-folder-open mb-3" aria-hidden="true"></i>
                            <h2 class="h5"><?php echo e(request()->filled('q') || request()->filled('category') ? 'No matching materials' : 'Your resource library is on its way'); ?></h2>
                            <p class="text-muted mb-3"><?php echo e(request()->filled('q') || request()->filled('category') ? 'Try another search or view all categories.' : 'Approved promotional assets will appear here when they are published. You can start sharing your referral link now.'); ?></p>
                            <a href="<?php echo e(request()->filled('q') || request()->filled('category') ? route('user.settings.affiliate.materials') : route('user.settings.affiliate')); ?>"><?php echo e(request()->filled('q') || request()->filled('category') ? 'Clear filters' : 'Get your referral link'); ?></a>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="mt-4"><?php echo e($materials->links()); ?></div>
            </div>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('user.layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\settings\affiliate-materials.blade.php ENDPATH**/ ?>

<?php $__env->startSection('title', lang('Scripts')); ?>

<?php $__env->startSection('content'); ?>

<header class="header">
    <div class="wrapper">
        <div class="container">
            <div class="wrapper-content">
                <div class="wrapper-container">
                    <div class="text-center">
                        <h1 class="title mb-3"><?php echo e(lang('Trading Scripts')); ?></h1>
                        <p class="mb-0 text-muted">
                            <?php echo e(lang('Browse our collection of trading indicators and strategies')); ?>

                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>


<div class="section pt-4 pb-0">
    <div class="container">
        <div class="card-v border p-4 mb-4">
            <form method="GET" action="<?php echo e(route('scripts.index')); ?>">
                <div class="row g-3 align-items-end">
                    
                    <div class="col-md-3">
                        <label class="text-dark form-label"><?php echo e(lang('Search')); ?></label>
                        <input type="text" name="search" class="form-control" placeholder="<?php echo e(lang('Search scripts...')); ?>" value="<?php echo e(request('search')); ?>">
                    </div>
                    
                    
                    <div class="col-md-3">
                        <label class="text-dark form-label"><?php echo e(lang('Market')); ?></label>
                        <select name="market" class="form-select">
                            <option value=""><?php echo e(lang('All Markets')); ?></option>
                            <?php $__currentLoopData = $markets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $market): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($market->id); ?>" <?php echo e(request('market') == $market->id ? 'selected' : ''); ?>>
                                <?php echo e($market->name); ?>

                            </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    
                    
                    <div class="col-md-2">
                        <label class="text-dark form-label"><?php echo e(lang('Category')); ?></label>
                        <select name="category" class="form-select">
                            <option value=""><?php echo e(lang('All Categories')); ?></option>
                            <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($category->id); ?>" <?php echo e(request('category') == $category->id ? 'selected' : ''); ?>>
                                <?php echo e($category->name); ?>

                            </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    
                    
                    <div class="col-md-2">
                        <label class="text-dark form-label"><?php echo e(lang('Type')); ?></label>
                        <select name="type" class="form-select">
                            <option value=""><?php echo e(lang('All Types')); ?></option>
                            <?php $__currentLoopData = \App\Models\Script::getTypes(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($key); ?>" <?php echo e(request('type') == $key ? 'selected' : ''); ?>>
                                <?php echo e($label); ?>

                            </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    
                    
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary ldp-btn-gradient w-100">
                            <i class="fas fa-search me-1"></i><?php echo e(lang('Filter')); ?>

                        </button>
                    </div>
                </div>
                
                
                <div class="mt-3 d-flex flex-wrap gap-2">
                    <a href="<?php echo e(route('scripts.index', ['free' => 1])); ?>" 
                       class="btn btn-sm ldp-btn-gradient <?php echo e(request('free') ? 'btn-primary' : 'btn-outline-primary'); ?>">
                        <i class="fas fa-gift me-1"></i><?php echo e(lang('Free Scripts')); ?>

                    </a>
                    <a href="<?php echo e(route('scripts.index', ['paid' => 1])); ?>" 
                       class="btn btn-sm ldp-btn-gradient <?php echo e(request('paid') ? 'btn-success' : 'btn-outline-success'); ?>">
                        <i class="fas fa-star me-1"></i><?php echo e(lang('Paid Scripts')); ?>

                    </a>
                    <?php if(request()->hasAny(['search', 'category', 'type', 'free', 'paid'])): ?>
                    <a href="<?php echo e(route('scripts.index')); ?>" class="btn btn-sm btn-outline-secondary ldp-btn-gradient ms-auto">
                        <i class="fas fa-times me-1"></i><?php echo e(lang('Clear Filters')); ?>

                    </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>


<div class="section pt-0">
    <div class="container">
        <div class="section-inner">
            <?php if($scripts->count() > 0): ?>
            <div class="section-body">
                <div class="scripts-grid" id="strategyGrid">
                    <?php $__currentLoopData = $scripts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $script): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php echo $__env->make('scripts.partials.script-card', ['script' => $script], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
                
                
                <?php if($scripts->hasPages()): ?>
                <div class="d-flex justify-content-center mt-5">
                    <?php echo e($scripts->links()); ?>

                </div>
                <?php endif; ?>
            </div>
            <?php else: ?>
            
            <div class="section-body">
                <div class="card-v border p-5 text-center">
                    <i class="fas fa-search fa-3x text-muted mb-3"></i>
                    <h4><?php echo e(lang('No scripts found')); ?></h4>
                    <p class="text-muted"><?php echo e(lang('Try adjusting your filters or search terms')); ?></p>
                    <a href="<?php echo e(route('scripts.index')); ?>" class="btn btn-primary ldp-btn-gradient mt-3"><?php echo e(lang('View All Scripts')); ?></a>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>


<?php echo $__env->make('landing.components.modal', ['strategy' => (object)[]], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>

<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.front', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\scripts\index.blade.php ENDPATH**/ ?>
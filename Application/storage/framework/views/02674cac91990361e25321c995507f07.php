<form action="<?php echo e(route('articles.index')); ?>" method="GET" class="card p-3 mb-3" data-editorial-filters>
    <input type="hidden" name="lang" value="<?php echo e($languageCode); ?>">
    <div class="row g-3 align-items-end">
        <div class="col-sm-6 col-lg-4">
            <label for="filter-category" class="form-label">Category</label>
            <select id="filter-category" name="category" class="form-select">
                <option value="">All categories</option>
                <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($category->id); ?>" <?php if((string) ($filters['category'] ?? '') === (string) $category->id): echo 'selected'; endif; ?>><?php echo e($category->name); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </div>
        <?php $__currentLoopData = ['visibility' => ['Published status', ['published' => 'Publicly visible', 'draft' => 'Draft', 'hidden' => 'Hidden by draft pillar']], 'kind' => ['Article type', ['pillar' => 'Core guide', 'supporting' => 'Supporting guide', 'blog' => 'Regular blog']], 'difficulty' => ['Difficulty', array_combine(\App\Models\BlogArticle::DIFFICULTIES, array_map('ucfirst', \App\Models\BlogArticle::DIFFICULTIES))], 'featured' => ['Featured', ['1' => 'Featured', '0' => 'Not featured']], 'cover' => ['Cover', ['missing' => 'Missing cover', 'present' => 'Has cover']]]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $name => [$label, $options]): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <div class="col-sm-6 col-lg-4">
                <label for="filter-<?php echo e($name); ?>" class="form-label"><?php echo e($label); ?></label>
                <select id="filter-<?php echo e($name); ?>" name="<?php echo e($name); ?>" class="form-select">
                    <option value="">All</option>
                    <?php $__currentLoopData = $options; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $text): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($value); ?>" <?php if((string) ($filters[$name] ?? '') === (string) $value): echo 'selected'; endif; ?>><?php echo e($text); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
        <button class="btn btn-primary" type="submit">Apply filters</button>
        <a class="btn btn-secondary" href="<?php echo e(route('articles.index', ['lang' => $languageCode])); ?>">Reset</a>
        <span class="small text-muted ms-auto"><?php echo e($articles->count()); ?> matching articles</span>
    </div>
</form>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\admin\blog\articles\partials\filters.blade.php ENDPATH**/ ?>